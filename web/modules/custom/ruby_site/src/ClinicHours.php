<?php

declare(strict_types=1);

namespace Drupal\ruby_site;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ImmutableConfig;

/**
 * The clinic's opening hours in the page's language.
 */
final class ClinicHours {

  /**
   * Hours for a language: its own text when staff filled it in, else English.
   */
  public static function forLanguage(ImmutableConfig|Config $clinic, string $langcode): string {
    $english = (string) $clinic->get('opening_hours');
    if ($langcode === 'en') {
      return $english;
    }
    $translated = trim((string) $clinic->get('opening_hours_' . $langcode));
    return $translated !== '' ? $translated : $english;
  }

}
