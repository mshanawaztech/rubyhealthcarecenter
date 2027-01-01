<?php

namespace Drupal\ruby_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ruby_site\ClinicHours;

/**
 * Provides the Ruby public launch pages.
 */
class ClinicPagesController extends ControllerBase {

  /**
   * Builds the render array for a public page template.
   */
  private function page($template, array $variables = []) {
    $clinic = $this->config('ruby_site.settings');
    $build = [
      '#theme' => $template,
      '#attached' => ['library' => ['ruby_site/launch-pages']],
      '#cache' => ['tags' => $clinic->getCacheTags()],
    ];
    // Template variables must be passed as '#'-prefixed render array keys.
    foreach ($variables as $name => $value) {
      $build['#' . $name] = $value;
    }
    return $build;
  }

  /**
   * The home page.
   */
  public function home() {
    $clinic = $this->config('ruby_site.settings');
    $booking = $this->config('ruby_booking.settings');
    $build = $this->page('ruby_home', [
      'address' => $clinic->get('address'),
      'opening_hours' => ClinicHours::forLanguage($clinic, $this->languageManager()->getCurrentLanguage()->getId()),
      'services' => $this->listing('ruby_services'),
      'booking_open' => (bool) $booking->get('enabled'),
    ]);
    $build['#cache']['tags'] = array_merge($build['#cache']['tags'], $booking->getCacheTags());
    return $build;
  }

  /**
   * The services page.
   */
  public function services() {
    return $this->page('ruby_services', ['listing' => $this->listing('ruby_services')]);
  }

  /**
   * The doctors page.
   */
  public function doctors() {
    return $this->page('ruby_doctors', ['listing' => $this->listing('ruby_doctors')]);
  }

  /**
   * The free health camp page.
   */
  public function healthCamp() {
    return $this->page('ruby_health_camp', [
      'listing' => $this->listing('ruby_health_camp'),
      'address' => $this->config('ruby_site.settings')->get('address'),
    ]);
  }

  /**
   * Renders a listing View, or NULL if it doesn't exist yet.
   */
  private function listing(string $view_id) {
    return views_embed_view($view_id, 'default');
  }

  /**
   * The contact page, with the call-back form.
   */
  public function contact() {
    $clinic = $this->config('ruby_site.settings');
    return $this->page('ruby_contact', [
      'address' => $clinic->get('address'),
      'email' => $clinic->get('email'),
      'phone' => $clinic->get('phone'),
      'opening_hours' => ClinicHours::forLanguage($clinic, $this->languageManager()->getCurrentLanguage()->getId()),
      'callback_form' => [
        '#type' => 'webform',
        '#webform' => 'callback_request',
      ],
    ]);
  }

  /**
   * The privacy policy.
   */
  public function privacy() {
    return $this->page('ruby_privacy', ['translated' => $this->languageManager()->getCurrentLanguage()->getId() !== 'en']);
  }

  /**
   * The terms of use.
   */
  public function terms() {
    return $this->page('ruby_terms', ['translated' => $this->languageManager()->getCurrentLanguage()->getId() !== 'en']);
  }

  /**
   * The medical disclaimer.
   */
  public function disclaimer() {
    return $this->page('ruby_disclaimer', ['translated' => $this->languageManager()->getCurrentLanguage()->getId() !== 'en']);
  }

  /**
   * Accessibility statement.
   */
  public function accessibility() {
    return $this->page('ruby_accessibility');
  }

}
