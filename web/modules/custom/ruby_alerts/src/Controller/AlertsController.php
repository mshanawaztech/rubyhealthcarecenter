<?php

declare(strict_types=1);

namespace Drupal\ruby_alerts\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_alerts\AlertManager;
use Drupal\ruby_alerts\Entity\Alert;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * The list of website alerts for staff.
 */
final class AlertsController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(private readonly AlertManager $alerts) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_alerts.manager'));
  }

  /**
   * Alerts, with what shows today.
   */
  public function list(): array {
    $build['#cache']['max-age'] = 0;
    $build['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add an alert'),
      '#url' => Url::fromRoute('ruby_alerts.add'),
      '#attributes' => ['class' => ['button', 'button--primary']],
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];
    $build['alerts'] = $this->table($this->alerts->alerts(), 'remove');
    $removed = $this->alerts->alerts(TRUE);
    if ($removed) {
      $build['removed_title'] = ['#markup' => '<h2>' . $this->t('Removed (can be restored)') . '</h2>'];
      $build['removed'] = $this->table($removed, 'restore');
    }
    return $build;
  }

  /**
   * Removes or restores an alert.
   */
  public function toggle(int $id, string $action): RedirectResponse {
    if ($this->alerts->toggle($id, $action === 'remove')) {
      $this->messenger()->addStatus($action === 'remove'
        ? $this->t('Alert removed. You can restore it below.')
        : $this->t('Alert restored.'));
    }
    return $this->redirect('ruby_alerts.list');
  }

  /**
   * A table of alerts.
   *
   * @param \Drupal\ruby_alerts\Entity\Alert[] $alerts
   *   The alerts.
   * @param string $action
   *   The link to show: 'remove' or 'restore'.
   */
  private function table(array $alerts, string $action): array {
    $today = $this->alerts->today();
    $rows = [];
    foreach ($alerts as $alert) {
      $dates = trim(($alert->get('starts')->value ?: '…') . ' – ' . ($alert->get('ends')->value ?: '…'));
      $rows[] = [
        $alert->get('message')->value,
        Alert::LEVELS[$alert->get('level')->value] ?? '',
        $dates,
        $action === 'remove' && $alert->showsOn($today) ? $this->t('Showing now') : $this->t('Not showing'),
        [
          'data' => [
            'edit' => [
              '#type' => 'link',
              '#title' => $this->t('Change'),
              '#url' => Url::fromRoute('ruby_alerts.edit', ['ruby_alert' => $alert->id()]),
              '#suffix' => ' · ',
              '#access' => $action === 'remove',
            ],
            'toggle' => [
              '#type' => 'link',
              '#title' => $action === 'remove' ? $this->t('Remove') : $this->t('Restore'),
              '#url' => Url::fromRoute('ruby_alerts.toggle', ['id' => $alert->id(), 'action' => $action]),
            ],
          ],
        ],
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Message'), $this->t('Level'), $this->t('Dates'), $this->t('Today'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('No alerts. Add one for a closure, a holiday or urgent news.'),
    ];
  }

}
