<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\StaffLeaveRequest;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Lists and reviews staff leave requests.
 */
final class StaffLeaveController extends ControllerBase {

  public function __construct(
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('datetime.time'),
    );
  }

  /**
   * Lists staff leave requests for the roster manager.
   */
  public function requests(): array {
    $storage = $this->entityTypeManager()->getStorage('ruby_staff_leave');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->sort('created', 'DESC')
      ->range(0, 200)
      ->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $request) {
      $staff = $request->get('staff')->entity;
      $status = (string) $request->get('status')->value;
      $actions = [];
      if ($status === 'pending') {
        foreach (['approve' => $this->t('Approve'), 'reject' => $this->t('Reject')] as $decision => $label) {
          $actions[] = [
            '#type' => 'link',
            '#title' => $label,
            '#url' => Url::fromRoute('ruby_queue.staff_leave_decision', [
              'ruby_staff_leave' => $request->id(),
              'decision' => $decision,
            ]),
            '#attributes' => ['class' => ['button', 'button--small']],
          ];
        }
      }
      $rows[] = [
        $staff?->getDisplayName() ?? $this->t('Deleted account'),
        $request->get('start_date')->value,
        $request->get('end_date')->value,
        (string) $request->get('reason')->value,
        ucfirst($status),
        $request->get('reviewed_by')->entity?->getDisplayName() ?? '',
        ['data' => ['#type' => 'container', '#attributes' => ['class' => ['rq-actions']]] + $actions],
      ];
    }
    return [
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Staff member'),
          $this->t('First day'),
          $this->t('Last day'),
          $this->t('Reason'),
          $this->t('Status'),
          $this->t('Reviewed by'),
          $this->t('Actions'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No leave requests have been submitted.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Approves or rejects a leave request.
   */
  public function decide(StaffLeaveRequest $ruby_staff_leave, string $decision): RedirectResponse {
    if ($ruby_staff_leave->get('status')->value !== 'pending') {
      $this->messenger()->addWarning($this->t('This leave request has already been reviewed.'));
      return $this->redirect('ruby_queue.staff_leave');
    }
    $ruby_staff_leave
      ->set('status', $decision === 'approve' ? 'approved' : 'rejected')
      ->set('reviewed_by', $this->currentUser()->id())
      ->set('reviewed', $this->time->getRequestTime())
      ->save();
    $this->messenger()->addStatus($decision === 'approve'
      ? $this->t('Leave approved. Roster capacity will reflect the absence on those dates.')
      : $this->t('Leave request rejected.'));
    return $this->redirect('ruby_queue.staff_leave');
  }

}
