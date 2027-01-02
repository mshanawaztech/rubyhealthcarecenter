<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_site\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every clinic module in the code is switched on in the exported config.
 *
 * A module missing from core.extension.yml ships its code but is never
 * installed by a deploy, and a local config import switches it off again.
 */
#[Group('ruby_site')]
#[RunTestsInSeparateProcesses]
final class ModulesEnabledTest extends KernelTestBase {

  /**
   * Each web/modules/custom/ruby_* module is listed in core.extension.yml.
   */
  public function testCustomModulesAreEnabled(): void {
    $extension = Yaml::decode((string) file_get_contents(DRUPAL_ROOT . '/../config/sync/core.extension.yml'));
    $enabled = array_keys($extension['module'] ?? []);
    $found = 0;
    foreach (glob(DRUPAL_ROOT . '/modules/custom/ruby_*/*.info.yml') as $info) {
      $module = basename($info, '.info.yml');
      $found++;
      $this->assertContains($module, $enabled, "$module is in config/sync/core.extension.yml.");
    }
    $this->assertGreaterThan(10, $found, 'The clinic modules were found.');
  }

}
