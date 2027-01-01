<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ruby_site\ClinicHours;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Opening hours in the page's language, with English as the fallback.
 */
#[Group('ruby_site')]
#[RunTestsInSeparateProcesses]
final class ClinicHoursTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'ruby_site'];

  /**
   * Own text when filled in, English otherwise; the deploy step fills it.
   */
  public function testHours(): void {
    $english = "Morning OPD: 9:00 AM – 2:00 PM\nEvening OPD: 4:00 PM – 9:30 PM";
    $this->config('ruby_site.settings')
      ->set('opening_hours', $english)
      ->set('opening_hours_hi', 'सुबह: 9–2')
      ->set('opening_hours_te', '')
      ->save();
    $clinic = $this->config('ruby_site.settings');
    $this->assertSame($english, ClinicHours::forLanguage($clinic, 'en'));
    $this->assertSame('सुबह: 9–2', ClinicHours::forLanguage($clinic, 'hi'));
    $this->assertSame($english, ClinicHours::forLanguage($clinic, 'te'), 'Empty box: English.');

    \Drupal::moduleHandler()->loadInclude('ruby_site', 'php', 'ruby_site.deploy');
    ruby_site_deploy_10004_translated_hours();
    $clinic = $this->config('ruby_site.settings');
    $this->assertSame('सुबह: 9–2', $clinic->get('opening_hours_hi'), 'A filled box is kept.');
    $this->assertSame("ఉదయం OPD: 9:00 AM – 2:00 PM\nసాయంత్రం OPD: 4:00 PM – 9:30 PM", $clinic->get('opening_hours_te'));
    $this->assertSame("صبح کی OPD: 9:00 AM – 2:00 PM\nشام کی OPD: 4:00 PM – 9:30 PM", $clinic->get('opening_hours_ur'));
  }

}
