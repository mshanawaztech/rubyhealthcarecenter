<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_finance\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_finance\Entity\Expense;
use Drupal\ruby_queue\Entity\Patient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Collections minus expenses, and break-even patients a day.
 */
#[Group('ruby_finance')]
#[RunTestsInSeparateProcesses]
final class FinanceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_finance'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user',
      'ruby_patient',
      'ruby_visit',
      'ruby_visit_log',
      'ruby_staff_leave',
      'ruby_clinic_holiday',
      'ruby_expense',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue']);
  }

  /**
   * The month's money and break-even.
   */
  public function testMonth(): void {
    $queue = $this->container->get('ruby_queue.manager');
    $finance = $this->container->get('ruby_finance.finance');
    $today = $queue->today();
    $month = substr($today, 0, 7);
    foreach (['cash' => 500, 'upi' => 450, 'free' => 0] as $method => $fee) {
      $visit = $queue->addToQueue(Patient::create([
        'first_name' => $method,
        'mobile' => '98765' . str_pad((string) $fee, 5, '0'),
      ]), []);
      $queue->recordPayment($visit, $method, $fee);
      foreach (['called', 'with_doctor', 'completed'] as $status) {
        $queue->moveTo($visit, $status);
      }
    }
    Expense::create(['spent_on' => $today, 'category' => 'rent', 'amount' => 1900, 'note' => 'Rent'])->save();
    $removed = Expense::create(['spent_on' => $today, 'category' => 'other', 'amount' => 999]);
    $removed->save();
    $finance->toggle((int) $removed->id(), TRUE);

    $f = $finance->month($month);
    $this->assertSame(950.0, $f['collected']);
    $this->assertSame(3, $f['seen']);
    $this->assertSame(1900.0, $f['expense_total'], 'Removed expenses are left out.');
    $this->assertSame(-950.0, $f['profit']);
    $this->assertSame(475.0, $f['average_fee']);
    $this->assertSame(4, $f['break_even_per_day'], '₹1,900 ÷ ₹475 ÷ 1 day open.');
  }

}
