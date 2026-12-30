<?php

declare(strict_types=1);

namespace Drupal\ruby_portal\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Portal dashboard and explicitly disabled integration placeholders.
 */
final class PortalController extends ControllerBase {

  /**
   * Lists the portal features that are not switched on yet, and why.
   */
  public function dashboard(): array {
    $features = [
      'Online booking' => 'Needs doctor rosters, availability and email-code sign-in.',
      'Payments' => 'Gateway adapters remain disabled until KYC and secrets are configured.',
      'Patient records' => 'Private storage and consent controls must be reviewed before use.',
      'Digital orders' => 'Needs partner directory and expiring consent links.',
      'Ask Ruby' => 'Needs clinic-approved FAQ text and a reviewed emergency policy.',
      'Promotions' => 'Needs legal approval of offer wording.',
      'Telecaller' => 'Needs call logging and approved staff workflow.',
      'Careers' => 'Needs job, application and retention rules.',
      'Payroll' => 'Needs pay model decisions and payroll provider setup.',
      'ABDM' => 'Unavailable until certification and provider credentials.',
    ];
    $items = [];
    foreach ($features as $title => $reason) {
      $items[] = [
        '#markup' => '<article><h2>' . $title . '</h2><p><strong>'
          . $this->t('Disabled') . '</strong> - ' . $reason . '</p></article>',
      ];
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['ruby-portal-dashboard']],
      'notice' => [
        '#markup' => '<p>' . $this->t('These portal surfaces are code placeholders. They do not process real patient data or accept live payments.') . '</p>',
      ],
      'features' => $items,
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * The page shown for a portal feature that is not switched on yet.
   */
  public function placeholder(string $feature): array {
    return [
      '#markup' => '<p><strong>' . $this->t('Not enabled') . '</strong></p><p>'
        . $this->t('@feature is present as a disabled integration surface and has not been connected to live services.', ['@feature' => ucfirst($feature)])
        . '</p>',
      '#cache' => ['max-age' => 0],
    ];
  }

}
