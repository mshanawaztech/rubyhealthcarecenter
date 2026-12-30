<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_careers\Kernel;

use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_careers\Entity\Application;
use Drupal\ruby_careers\Entity\JobPost;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Applications, the pipeline, offers and replies, logins and CV deletion.
 */
#[Group('ruby_careers')]
#[RunTestsInSeparateProcesses]
final class HiringManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'file', 'options', 'ruby_careers'];

  /**
   * The hiring manager.
   *
   * @var \Drupal\ruby_careers\HiringManager
   */
  private $hiring;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    foreach (['ruby_job', 'ruby_job_application', 'ruby_job_offer'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['ruby_careers']);
    Role::create(['id' => 'doctor', 'label' => 'Doctor'])->save();
    $this->hiring = $this->container->get('ruby_careers.hiring');
  }

  /**
   * Only open posts within their closing date are listed.
   */
  public function testOpenJobs(): void {
    $open = $this->job();
    $this->job(['status' => 'draft']);
    $this->job(['closes' => '2000-01-01']);
    $this->assertEquals([$open->id()], array_keys($this->hiring->openJobs()));
  }

  /**
   * Applying saves the details and emails the applicant and the clinic.
   */
  public function testApply(): void {
    $application = $this->apply();
    $this->assertSame('new', $application->stage());
    $this->assertSame('9876543210', $application->get('mobile')->value);
    $this->assertNotEmpty($application->get('consent')->value);
    $this->assertCount(1, $this->mails('application_received'));
    $this->assertCount(1, $this->mails('application_alert'));

    $closed = $this->job(['status' => 'closed']);
    $this->expectException(\RuntimeException::class);
    $this->hiring->apply($closed, ['first_name' => 'X', 'mobile' => '9876543210', 'email' => 'x@example.com'], NULL, '10.0.0.2');
  }

  /**
   * Stage changes and notes are dated and kept in order.
   */
  public function testStagesAndNotes(): void {
    $application = $this->apply();
    $this->hiring->setStage($application, 'shortlisted', 'Strong CV.');
    $this->hiring->markRegistrationChecked($application, 'TSMC online register');
    $notes = (string) $application->get('notes')->value;
    $this->assertStringContainsString('Stage: New → Shortlisted. Strong CV.', $notes);
    $this->assertStringContainsString('Registration checked: TSMC online register', $notes);
    $this->assertNotEmpty($application->get('registration_checked')->value);

    $this->hiring->inviteToInterview($application, 1798700000, 'The clinic', '');
    $this->assertSame('interview', $application->stage());
    $this->assertCount(1, $this->mails('interview_invite'));
  }

  /**
   * An offer fills the template, is sent as a link, and records the reply.
   */
  public function testOfferAcceptedOnline(): void {
    $application = $this->apply();
    $offer = $this->hiring->saveDraft($application, [
      'position' => 'Day-shift General Physician',
      'start_date' => '2027-02-01',
      'pay' => '₹80,000 per month',
      'hours' => 'Mon to Sat, 9 AM to 1 PM',
      'probation' => '3 months',
      'notice' => '30 days',
      'respond_by' => '2027-01-15',
    ]);
    $letter = (string) $offer->get('letter')->value;
    $this->assertStringContainsString('Dear Asha Rao,', $letter);
    $this->assertStringContainsString('Start date: 1 February 2027', $letter);
    $this->assertStringContainsString('₹80,000 per month', $letter);
    $this->assertStringNotContainsString('[extra_terms]', $letter);

    $this->hiring->sendOffer($offer);
    $this->assertSame('sent', $offer->status());
    $this->assertSame('offered', $this->reload($application)->stage());
    $mail = $this->mails('offer_ready')[0];
    $this->assertStringContainsString('/offer/' . $offer->get('token')->value, (string) $mail['body']);
    $this->assertStringNotContainsString('80,000', (string) $mail['body'], 'Pay stays off email.');

    $found = $this->hiring->offerByToken((string) $offer->get('token')->value);
    $this->assertSame($offer->id(), $found?->id());
    $this->hiring->respond($found, TRUE, 'Asha Rao', '10.0.0.9');
    $this->assertSame('accepted', $found->status());
    $this->assertSame('hired', $this->reload($application)->stage());
    $this->assertCount(1, $this->mails('offer_reply'));

    $this->expectException(\RuntimeException::class);
    $this->hiring->respond($found, FALSE, 'Asha Rao', '10.0.0.9');
  }

  /**
   * A withdrawn offer can't be answered.
   */
  public function testWithdrawnOffer(): void {
    $application = $this->apply();
    $offer = $this->hiring->saveDraft($application, [
      'position' => 'Nurse',
      'start_date' => '2027-02-01',
      'respond_by' => '2027-01-15',
    ]);
    $this->hiring->sendOffer($offer);
    $this->hiring->withdrawOffer($offer);
    $this->expectException(\RuntimeException::class);
    $this->hiring->respond($offer, TRUE, 'Asha', '10.0.0.9');
  }

  /**
   * A new joiner gets one active login with the chosen role.
   */
  public function testStaffLogin(): void {
    $application = $this->apply();
    $account = $this->hiring->createStaffAccount($application, 'doctor');
    $this->assertTrue($account->isActive());
    $this->assertTrue($account->hasRole('doctor'));
    $this->assertSame('asha.rao', $account->getAccountName());
    $this->assertSame($account->id(), $application->get('staff_account')->target_id);
    $this->expectException(\RuntimeException::class);
    $this->hiring->createStaffAccount($application, 'doctor');
  }

  /**
   * Admin is never a role a joiner can be given.
   */
  public function testNoAdminLogins(): void {
    $this->expectException(\RuntimeException::class);
    $this->hiring->createStaffAccount($this->apply(), 'administrator');
  }

  /**
   * CVs older than the keep period are deleted; newer ones stay.
   */
  public function testOldCvsDeleted(): void {
    $old = $this->apply();
    $new = $this->apply('Ravi', '9876500000', 'ravi@example.com');
    foreach ([$old, $new] as $application) {
      $file = File::create(['uri' => 'public://cv-' . $application->id() . '.pdf', 'status' => 1]);
      $file->save();
      $application->set('cv', $file->id())->save();
    }
    $old->set('created', $this->container->get('datetime.time')->getRequestTime() - 200 * 86400)->save();
    $this->assertSame(1, $this->hiring->purgeOldCvs());
    $this->assertNull($this->reload($old)->get('cv')->target_id);
    $this->assertNotNull($this->reload($new)->get('cv')->target_id);
    $this->assertStringContainsString('CV deleted after 180 days', (string) $this->reload($old)->get('notes')->value);
  }

  /**
   * Saves a job post, open by default.
   */
  private function job(array $values = []): JobPost {
    $job = JobPost::create($values + [
      'title' => 'General Physician',
      'role_type' => 'doctor',
      'employment_type' => 'FULL_TIME',
      'status' => 'open',
    ]);
    $job->save();
    return $job;
  }

  /**
   * Applies to a new open job.
   */
  private function apply(string $first = 'Asha', string $mobile = '+91 98765 43210', string $email = 'asha@example.com'): Application {
    return $this->hiring->apply($this->job(), [
      'first_name' => $first,
      'last_name' => $first === 'Asha' ? 'Rao' : 'Kumar',
      'mobile' => $mobile,
      'email' => $email,
      'qualifications' => 'MBBS',
    ], NULL, '10.0.0.' . random_int(2, 250));
  }

  /**
   * Reloads an application.
   */
  private function reload(Application $application): Application {
    return $this->container->get('entity_type.manager')->getStorage('ruby_job_application')->loadUnchanged($application->id());
  }

  /**
   * Collected emails with a key.
   */
  private function mails(string $key): array {
    $all = $this->container->get('state')->get('system.test_mail_collector', []);
    return array_values(array_filter($all, fn($mail) => ($mail['key'] ?? '') === $key));
  }

}
