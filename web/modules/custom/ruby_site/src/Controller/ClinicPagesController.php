<?php

namespace Drupal\ruby_site\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Provides the Ruby public launch pages.
 */
class ClinicPagesController extends ControllerBase {

  /** Build render arrays for public pages. */
  private function page($template, array $variables = []) {
    $build = [
      '#theme' => $template,
      '#attached' => ['library' => ['ruby_site/launch-pages']],
    ];
    // Template variables must be passed as '#'-prefixed render array keys.
    foreach ($variables as $name => $value) {
      $build['#' . $name] = $value;
    }
    return $build;
  }

  public function home() {
    return $this->page('ruby_home', [
      'address' => '2-76/7/A, C. Anjaiah Nagar, Gachibowli, Hyderabad, Telangana 500032',
    ]);
  }

  public function services() {
    return $this->page('ruby_services');
  }

  public function doctors() {
    return $this->page('ruby_doctors');
  }

  public function healthCamp() {
    return $this->page('ruby_health_camp');
  }

  public function contact() {
    return $this->page('ruby_contact', [
      'address' => '2-76/7/A, C. Anjaiah Nagar, Gachibowli, Hyderabad, Telangana 500032',
      'email' => 'info@rubyhealthcarecenter.com',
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
