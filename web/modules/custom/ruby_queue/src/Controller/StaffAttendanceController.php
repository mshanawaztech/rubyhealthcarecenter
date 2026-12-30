<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Utility\Html;
use Drupal\Core\Url;
use Drupal\ruby_queue\Entity\StaffAttendanceCorrection;
use Drupal\ruby_queue\StaffAttendanceManager;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attendance kiosk and missed-punch review.
 */
final class StaffAttendanceController extends ControllerBase {

  public function __construct(
    private readonly StaffAttendanceManager $attendance,
    private readonly CsrfTokenGenerator $csrfToken,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_queue.attendance_manager'),
      $container->get('csrf_token'),
    );
  }

  /**
   * The clinic attendance screen with the rotating QR code.
   */
  public function kiosk(): array {
    $image_url = Url::fromRoute('ruby_queue.attendance_qr')->toString();
    return [
      'description' => [
        '#markup' => '<p>' . $this->t('Staff scan this QR code while at the clinic. It refreshes every 2½ minutes and requires an authenticated staff account.') . '</p>',
      ],
      'qr' => [
        '#markup' => '<p><img src="' . Html::escape($image_url) . '" alt="' . $this->t('Rotating staff attendance QR code') . '"></p>',
      ],
      '#attached' => [
        'html_head' => [
          [
            [
              '#tag' => 'meta',
              '#attributes' => ['http-equiv' => 'refresh', 'content' => '150'],
            ],
            'ruby_staff_attendance_refresh',
          ],
        ],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * The current attendance QR code as an SVG image.
   */
  public function qr(): Response {
    $url = Url::fromRoute('ruby_queue.attendance_punch', [
      'token' => $this->attendance->currentToken(),
    ], ['absolute' => TRUE])->toString();
    $qr = new QrCode(
      data: $url,
      encoding: new Encoding('UTF-8'),
      errorCorrectionLevel: ErrorCorrectionLevel::Medium,
      size: 360,
      margin: 12,
      roundBlockSizeMode: RoundBlockSizeMode::Margin,
      foregroundColor: new Color(0, 0, 0),
      backgroundColor: new Color(255, 255, 255),
    );
    $result = (new SvgWriter())->write($qr);
    return new Response($result->getString(), 200, [
      'Content-Type' => $result->getMimeType(),
      'Cache-Control' => 'no-store, private',
      'X-Robots-Tag' => 'noindex, nofollow',
      'Referrer-Policy' => 'no-referrer',
    ]);
  }

  /**
   * Lists attendance correction requests for approval.
   */
  public function corrections(): array {
    $storage = $this->entityTypeManager()->getStorage('ruby_attendance_correction');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->sort('created', 'DESC')
      ->range(0, 200)
      ->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $correction) {
      $staff = $correction->get('staff')->entity;
      $status = (string) $correction->get('status')->value;
      $actions = [];
      if ($status === 'pending') {
        foreach (['approve' => $this->t('Approve'), 'reject' => $this->t('Reject')] as $decision => $label) {
          $actions[] = [
            '#type' => 'link',
            '#title' => $label,
            '#url' => Url::fromRoute('ruby_queue.attendance_correction_decide', [
              'ruby_attendance_correction' => $correction->id(),
              'decision' => $decision,
            ], ['query' => ['token' => $this->csrfToken->get('ruby_queue.attendance_correction_decide')]]),
            '#attributes' => ['class' => ['button', 'button--small']],
          ];
        }
      }
      $rows[] = [
        $staff?->getDisplayName() ?? $this->t('Deleted account'),
        $correction->get('attendance_date')->value,
        $correction->get('requested_check_in')->value ?: '—',
        $correction->get('requested_check_out')->value ?: '—',
        (string) $correction->get('reason')->value,
        ucfirst($status),
        ['data' => ['#type' => 'container', '#attributes' => ['class' => ['rq-actions']]] + $actions],
      ];
    }
    return [
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Staff member'),
          $this->t('Clinic date'),
          $this->t('Requested check-in'),
          $this->t('Requested check-out'),
          $this->t('Reason'),
          $this->t('Status'),
          $this->t('Actions'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No missed-punch corrections have been requested.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Approves or rejects an attendance correction request.
   */
  public function decideCorrection(StaffAttendanceCorrection $ruby_attendance_correction, string $decision): RedirectResponse {
    if ($ruby_attendance_correction->get('status')->value !== 'pending') {
      $this->messenger()->addWarning($this->t('This correction request has already been reviewed.'));
      return $this->redirect('ruby_queue.attendance_corrections');
    }
    if ($decision === 'approve') {
      try {
        $this->attendance->approveCorrection($ruby_attendance_correction, (int) $this->currentUser()->id());
      }
      catch (\RuntimeException $exception) {
        $this->messenger()->addError($exception->getMessage());
        return $this->redirect('ruby_queue.attendance_corrections');
      }
      $this->messenger()->addStatus($this->t('Attendance correction approved and recorded.'));
    }
    else {
      try {
        $this->attendance->rejectCorrection($ruby_attendance_correction, (int) $this->currentUser()->id());
      }
      catch (\RuntimeException $exception) {
        $this->messenger()->addError($exception->getMessage());
        return $this->redirect('ruby_queue.attendance_corrections');
      }
      $this->messenger()->addStatus($this->t('Attendance correction rejected.'));
    }
    return $this->redirect('ruby_queue.attendance_corrections');
  }

}
