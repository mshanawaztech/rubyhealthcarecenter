<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_engage\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_queue\Entity\Patient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The "your turn" link, reminders and the after-visit email.
 */
#[Group('ruby_engage')]
#[RunTestsInSeparateProcesses]
final class EngagementTest extends KernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_booking', 'ruby_engage'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      'user', 'ruby_patient', 'ruby_visit', 'ruby_visit_log', 'ruby_staff_leave',
      'ruby_clinic_holiday', 'ruby_booking', 'ruby_feedback',
    ];
    foreach ($types as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_queue', 'ruby_booking', 'ruby_engage']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Place in line counts only those ahead; the link stays the same.
   */
  public function testTurnLink(): void {
    $queue = $this->container->get('ruby_queue.manager');
    $engage = $this->container->get('ruby_engage.engagement');
    $first = $queue->addToQueue(Patient::create(['first_name' => 'A', 'mobile' => '9876500001']), []);
    $second = $queue->addToQueue(Patient::create([
      'first_name' => 'B',
      'mobile' => '9876500002',
      'email' => 'b@example.com',
    ]), []);
    $this->assertCount(1, $this->getMails(['key' => 'turn_link']), 'A patient with an email gets the link on joining.');

    $url = $engage->turnUrl($second)->toString();
    $this->assertSame($url, $engage->turnUrl($second)->toString(), 'Same link while it lasts.');
    $token = basename(parse_url($url, PHP_URL_PATH));
    $this->assertSame((int) $second->id(), (int) $engage->visitFor('turn', $token)->id());
    $this->assertNull($engage->visitFor('turn', 'not-a-real-token-xxxxxxxxxxxxxxxxxxxxxx'));

    $this->assertSame(1, $engage->turnState($second)['ahead']);
    $queue->moveTo($first, 'called');
    $this->assertSame(0, $engage->turnState($second)['ahead']);
    $this->assertArrayNotHasKey('name', $engage->turnState($second), 'No names on the page.');
  }

  /**
   * The after-visit email goes once, to everyone seen, with the review link.
   */
  public function testAfterVisitAndReminders(): void {
    $queue = $this->container->get('ruby_queue.manager');
    $engage = $this->container->get('ruby_engage.engagement');
    $this->config('ruby_engage.settings')
      ->set('reminder_after', '00:00')
      ->set('feedback_after', '00:00')
      ->set('google_review_url', 'https://g.page/r/example/review')
      ->save();
    $visit = $queue->addToQueue(Patient::create([
      'first_name' => 'Asha',
      'mobile' => '9876500003',
      'email' => 'asha@example.com',
    ]), []);
    foreach (['called', 'with_doctor', 'completed'] as $status) {
      $queue->moveTo($visit, $status);
    }
    $tomorrow = (new \DateTimeImmutable($queue->today()))->modify('+1 day')->format('Y-m-d');
    Booking::create([
      'ref' => 'RBREMIND',
      'token' => bin2hex(random_bytes(24)),
      'first_name' => 'Ravi',
      'mobile' => '9876500004',
      'email' => 'ravi@example.com',
      'visit_type' => 'general',
      'booking_date' => $tomorrow,
      'shift' => 'morning',
      'status' => 'booked',
    ])->save();

    $sent = $engage->cron();
    $this->assertSame(1, $sent['booking_reminder']);
    $this->assertSame(1, $sent['feedback']);
    $this->assertSame([], $engage->cron(), 'Only once a day.');
    $mail = $this->getMails(['key' => 'feedback'])[0];
    $this->assertStringContainsString('https://g.page/r/example/review', $mail['body']);
    $this->assertStringContainsString('/feedback/', $mail['body']);
    $this->assertStringNotContainsString('diagnosis', strtolower($mail['body']));
  }

}
