<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_alerts\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_alerts\Entity\Alert;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Alerts show in their dates, in the page's language, urgent first.
 */
#[Group('ruby_alerts')]
#[RunTestsInSeparateProcesses]
final class AlertsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_alerts'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('ruby_alert');
    $this->installConfig(['ruby_queue']);
  }

  /**
   * Dates, language fallback, order, links, remove and restore.
   */
  public function testCurrent(): void {
    $alerts = $this->container->get('ruby_alerts.manager');
    Alert::create([
      'message' => 'Closed on 26 January.',
      'message_hi' => '26 जनवरी को बंद।',
      'level' => 'info',
      'starts' => '2027-01-20',
      'ends' => '2027-01-26',
      'link' => '/contact',
    ])->save();
    $urgent = Alert::create([
      'message' => 'Phones are down today.',
      'level' => 'urgent',
      'link' => 'javascript:alert(1)',
    ]);
    $urgent->save();
    Alert::create(['message' => 'Old news.', 'ends' => '2027-01-01'])->save();
    Alert::create(['message' => 'Switched off.', 'active' => FALSE])->save();

    $after = array_column($alerts->current('en', '2027-01-27'), 'text');
    $this->assertSame(['Phones are down today.'], $after, 'After the end date only the open-ended alert shows.');

    $rows = $alerts->current('hi', '2027-01-22');
    $this->assertSame(['Phones are down today.', '26 जनवरी को बंद।'], array_column($rows, 'text'), 'Urgent first; Hindi text where given, English otherwise.');
    $this->assertFalse($rows[0]['closable'], 'Urgent cannot be closed.');
    $this->assertNull($rows[0]['link'], 'Only site paths and https links are kept.');
    $this->assertTrue($rows[1]['closable']);
    $this->assertStringEndsWith('/contact', (string) $rows[1]['link']);
    $this->assertSame(['Closed on 26 January.'], array_column(array_slice($alerts->current('te', '2027-01-22'), 1), 'text'), 'No Telugu text: English.');

    $alerts->toggle((int) $urgent->id(), TRUE);
    $this->assertCount(1, $alerts->current('en', '2027-01-22'), 'Removed alerts are hidden.');
    $this->assertCount(1, $alerts->alerts(TRUE), 'And listed as removed.');
    $alerts->toggle((int) $urgent->id(), FALSE);
    $this->assertCount(2, $alerts->current('en', '2027-01-22'));
    $this->assertGreaterThanOrEqual(60, $alerts->secondsToMidnight());
  }

}
