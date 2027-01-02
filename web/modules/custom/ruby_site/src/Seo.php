<?php

declare(strict_types=1);

namespace Drupal\ruby_site;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * What search engines and link previews are told about each page.
 *
 * Search descriptions are translated like the pages themselves. Pages a
 * patient reaches through a private link are never indexed.
 */
final class Seo {

  /**
   * Public pages that are not content entities, by route name.
   *
   * Content entities (doctor and service pages) get their language links from
   * core's content translation.
   */
  public const PUBLIC_ROUTES = [
    'ruby_site.services',
    'ruby_site.doctors',
    'ruby_site.health_camp',
    'ruby_site.contact',
    'ruby_site.privacy',
    'ruby_site.terms',
    'ruby_site.disclaimer',
    'ruby_site.accessibility',
    'ruby_booking.book',
    'ruby_care.packages',
    'ruby_careers.careers',
  ];

  /**
   * Pages for one patient or applicant, reached by a private link or a login.
   */
  public const PRIVATE_ROUTES = [
    'ruby_booking.mine',
    'ruby_booking.manage',
    'ruby_booking.cancel',
    'ruby_booking.change',
    'ruby_engage.turn',
    'ruby_engage.feedback',
    'ruby_careers.offer_reply',
    'ruby_payments.pay',
    'ruby_payments.return',
    'ruby_payments.receipt',
    'ruby_records.partner',
  ];

  /**
   * Open Graph locales for the site's languages.
   */
  public const LOCALES = [
    'en' => 'en_IN',
    'te' => 'te_IN',
    'hi' => 'hi_IN',
    'ur' => 'ur_IN',
  ];

  /**
   * The search description for a page, or NULL to keep the default.
   */
  public static function description(?string $route, bool $front = FALSE): ?TranslatableMarkup {
    if ($front) {
      return new TranslatableMarkup('OPD clinic in Gachibowli, Hyderabad: general medicine, pediatric OPD, diabetes and blood pressure care, and health check-ups. Morning and evening shifts.');
    }
    return match ($route) {
      'ruby_site.services' => new TranslatableMarkup('General and pediatric OPD, diabetes and blood pressure care, health check-ups, minor procedures and follow-ups at Ruby Health Care Center, Gachibowli.'),
      'ruby_site.doctors' => new TranslatableMarkup('Meet the doctors at Ruby Health Care Center, Gachibowli: general medicine and pediatric OPD, with qualifications and medical council registration numbers.'),
      'ruby_site.health_camp' => new TranslatableMarkup('Free sugar, blood pressure and basic health check-up camp on the opening day of Ruby Health Care Center, Gachibowli, Hyderabad.'),
      'ruby_site.contact' => new TranslatableMarkup('Address, timings and a call-back request form for Ruby Health Care Center, 2-76/7/A, C. Anjaiah Nagar, Gachibowli, Hyderabad 500032.'),
      'ruby_site.privacy' => new TranslatableMarkup('How Ruby Health Care Center collects, uses and protects your personal information.'),
      'ruby_site.terms' => new TranslatableMarkup('Terms of use for the Ruby Health Care Center website.'),
      'ruby_site.disclaimer' => new TranslatableMarkup('Medical disclaimer for information on the Ruby Health Care Center website.'),
      'ruby_site.accessibility' => new TranslatableMarkup('How the Ruby Health Care Center website works for people with disabilities, and how to tell us about a problem.'),
      'ruby_booking.book' => new TranslatableMarkup('Book a consultation at Ruby Health Care Center, Gachibowli, online: choose the morning or evening OPD and pay at the clinic.'),
      'ruby_care.packages' => new TranslatableMarkup('Fixed-price health check-up packages with a doctor consultation at Ruby Health Care Center, Gachibowli.'),
      'ruby_careers.careers' => new TranslatableMarkup('Jobs at Ruby Health Care Center, an OPD clinic in Gachibowli, Hyderabad.'),
      default => NULL,
    };
  }

  /**
   * Whether a page belongs to one person and must stay out of search.
   *
   * @param string|null $route
   *   The route name.
   * @param bool $has_token
   *   Whether the route has a private {token} in its path.
   */
  public static function isPrivate(?string $route, bool $has_token = FALSE): bool {
    return $has_token || in_array($route, self::PRIVATE_ROUTES, TRUE);
  }

  /**
   * Schema.org medical specialties for a doctor's free-text speciality.
   *
   * @return string[]
   *   Zero or more of PrimaryCare and Pediatric.
   */
  public static function specialties(string $text): array {
    $text = strtolower($text);
    $out = [];
    if (preg_match('/general|family|internal|physician|medicine/', $text)) {
      $out[] = 'PrimaryCare';
    }
    if (preg_match('/p(a)?ediatric|child/', $text)) {
      $out[] = 'Pediatric';
    }
    return $out;
  }

}
