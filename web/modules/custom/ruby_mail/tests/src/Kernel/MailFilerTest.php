<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_mail\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_mail\Entity\MailLink;
use Drupal\ruby_mail\MailFiler;
use Drupal\ruby_queue\Entity\Patient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * New inbox emails are filed against the patient by sender address only.
 */
#[Group('ruby_mail')]
#[RunTestsInSeparateProcesses]
final class MailFilerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'datetime', 'ruby_queue', 'ruby_mail'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'ruby_patient', 'ruby_mail_link'] as $type) {
      $this->installEntitySchema($type);
    }
  }

  /**
   * Matches the sender, keeps only a pointer, and never files twice.
   */
  public function testFiling(): void {
    $patient = Patient::create(['first_name' => 'Asha', 'mobile' => '9876543210', 'email' => 'asha@example.com']);
    $patient->save();
    $filer = $this->container->get('ruby_mail.filer');
    $items = [
      ['uid' => 7, 'from' => 'Asha R <Asha@Example.com>', 'subject' => 'My fever report', 'date' => 1767000000],
      ['uid' => 8, 'from' => 'stranger@example.net', 'subject' => 'Hello', 'date' => 1767000100],
    ];
    $this->assertSame(1, $filer->fileItems($items));
    $this->assertSame(0, $filer->fileItems($items), 'Already looked at.');
    $this->assertSame(8, $this->container->get('state')->get(MailFiler::LAST_UID));

    $links = $filer->linksFor('ruby_patient', (int) $patient->id());
    $this->assertCount(1, $links);
    $link = reset($links);
    $this->assertSame('asha@example.com', $link->get('from_email')->value);
    $this->assertSame(7, (int) $link->get('uid_in_box')->value);
    $this->assertArrayNotHasKey('subject', $link->getFields(), 'No subject or text is stored.');
    $this->assertCount(1, MailLink::loadMultiple());
    $this->assertSame('', MailFiler::emailFrom('not an address'));
  }

}
