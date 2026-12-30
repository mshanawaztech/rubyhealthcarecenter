<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Lists and removes clinic holidays.
 */
final class ClinicHolidayController extends ControllerBase {

  /**
   * Lists clinic holidays with a remove link.
   */
  public function listing(): array {
    $storage = $this->entityTypeManager()->getStorage('ruby_clinic_holiday');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->sort('holiday_date')
      ->range(0, 500)
      ->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $holiday) {
      $rows[] = [
        $holiday->get('holiday_date')->value,
        $holiday->get('label')->value,
        $holiday->get('created_by')->entity?->getDisplayName() ?? '',
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Remove'),
            '#url' => Url::fromRoute('ruby_queue.clinic_holiday_remove', ['ruby_clinic_holiday' => $holiday->id()]),
            '#attributes' => ['class' => ['button', 'button--small']],
          ],
        ],
      ];
    }
    return [
      'add' => [
        '#type' => 'link',
        '#title' => $this->t('Add holiday'),
        '#url' => Url::fromRoute('ruby_queue.clinic_holiday_add'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Date'), $this->t('Holiday'), $this->t('Added by'), $this->t('Actions')],
        '#rows' => $rows,
        '#empty' => $this->t('No clinic holidays are configured.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Removes a clinic holiday (CSRF-protected link).
   */
  public function remove(int $ruby_clinic_holiday): RedirectResponse {
    $holiday = $this->entityTypeManager()->getStorage('ruby_clinic_holiday')->load($ruby_clinic_holiday);
    if (!$holiday) {
      $this->messenger()->addError($this->t('The holiday no longer exists.'));
      return $this->redirect('ruby_queue.clinic_holidays');
    }
    $holiday->delete();
    $this->messenger()->addStatus($this->t('Clinic holiday removed.'));
    return $this->redirect('ruby_queue.clinic_holidays');
  }

}
