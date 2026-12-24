<?php

namespace Drupal\ruby_site\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Provides the Ruby public launch pages.
 */
class ClinicPagesController extends ControllerBase {

  /** Build render arrays for public pages. */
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

  public function home() {
    $clinic = $this->config('ruby_site.settings');
    return $this->page('ruby_home', [
      'address' => $clinic->get('address'),
      'opening_hours' => $clinic->get('opening_hours'),
      'services' => $this->listing('ruby_services'),
    ]);
  }

  public function services() {
    return $this->page('ruby_services', ['listing' => $this->listing('ruby_services')]);
  }

  public function doctors() {
    return $this->page('ruby_doctors', ['listing' => $this->listing('ruby_doctors')]);
  }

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

  public function contact() {
    $clinic = $this->config('ruby_site.settings');
    return $this->page('ruby_contact', [
      'address' => $clinic->get('address'),
      'email' => $clinic->get('email'),
      'phone' => $clinic->get('phone'),
      'opening_hours' => $clinic->get('opening_hours'),
      'callback_form' => [
        '#type' => 'webform',
        '#webform' => 'callback_request',
      ],
    ]);
  }

  public function privacy() {
    return $this->page('ruby_privacy');
  }

  public function terms() {
    return $this->page('ruby_terms');
  }

  public function disclaimer() {
    return $this->page('ruby_disclaimer');
  }
}
