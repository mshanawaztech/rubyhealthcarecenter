<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Missing clinic settings are filled from module defaults.
 */
#[Group('ruby_site')]
#[RunTestsInSeparateProcesses]
final class FillSettingsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'ruby_site', 'ruby_assistant'];

  /**
   * Only missing keys are added; saved values are kept.
   */
  public function testFillsOnlyMissingKeys(): void {
    \Drupal::moduleHandler()->loadInclude('ruby_site', 'module');
    $this->config('ruby_assistant.settings')->setData(['enabled' => TRUE, 'medicine_words' => []])->save();

    $added = ruby_site_fill_settings(['ruby_assistant', 'node']);

    $config = $this->config('ruby_assistant.settings');
    $this->assertTrue($config->get('enabled'), 'A saved value is kept.');
    $this->assertSame([], $config->get('medicine_words'), 'A saved empty list is kept.');
    $this->assertContains('chest pain', $config->get('emergency_words'));
    $this->assertSame(90, $config->get('keep_unanswered_days'));
    $this->assertNotContains('enabled', $added['ruby_assistant']);
    $this->assertArrayNotHasKey('node', $added);
    $this->assertSame([], ruby_site_fill_settings(['ruby_assistant']), 'Nothing left to add.');
  }

}
