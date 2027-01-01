<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Reception: today's online bookings, check-in, and the days ahead.
 */
final class ReceptionBookingsController extends ControllerBase {

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * The reception queue.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The reception queue.
   */
  public function __construct(BookingManager $bookings, QueueManager $queue) {
    $this->bookings = $bookings;
    $this->queue = $queue;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_booking.manager'), $container->get('ruby_queue.manager'));
  }

  /**
   * Today's bookings with a check-in button, then the coming days.
   */
  public function list(): array {
    $today = $this->queue->today();
    $build['#attached']['library'][] = 'ruby_booking/booking';
    $build['#cache']['max-age'] = 0;
    if (!$this->bookings->isEnabled()) {
      $note = $this->t('Online booking is switched off, so patients cannot book on the website. Bookings made earlier still show here.');
      $build['off'] = ['#markup' => '<p class="rb-note">' . $note . '</p>'];
    }
    $build['today'] = ['#markup' => '<h2>' . $this->t('Today') . '</h2>'];
    $rows = [];
    foreach ($this->bookings->forDate($today) as $booking) {
      $rows[] = $this->row($booking, TRUE);
    }
    $build['today_list'] = [
      '#type' => 'table',
      '#header' => $this->header(TRUE),
      '#rows' => $rows,
      '#empty' => $this->t('No bookings for today.'),
      '#attributes' => ['class' => ['rb-table']],
    ];

    $build['ahead'] = ['#markup' => '<h2>' . $this->t('Coming days') . '</h2>'];
    $rows = [];
    $day = new \DateTimeImmutable($today);
    for ($i = 1; $i <= 7; $i++) {
      foreach ($this->bookings->forDate($day->modify("+$i day")->format('Y-m-d')) as $booking) {
        $rows[] = $this->row($booking, FALSE);
      }
    }
    $build['ahead_list'] = [
      '#type' => 'table',
      '#header' => $this->header(FALSE),
      '#rows' => $rows,
      '#empty' => $this->t('No bookings for the next 7 days.'),
      '#attributes' => ['class' => ['rb-table']],
    ];
    return $build;
  }

  /**
   * Checks a booking in and adds the patient to today's queue.
   */
  public function checkIn(Booking $ruby_booking): RedirectResponse {
    try {
      $visit = $this->bookings->checkIn($ruby_booking);
      $this->messenger()->addStatus($this->t('@name is checked in with token @token.', [
        '@name' => $ruby_booking->fullName(),
        '@token' => $visit->get('token')->value,
      ]));
      return $this->redirect('ruby_queue.reception');
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }
    return $this->redirect('ruby_booking.reception');
  }

  /**
   * Table header.
   */
  private function header(bool $today): array {
    $header = [
      $this->t('Reference'),
      $this->t('Patient'),
      $this->t('Mobile'),
      $this->t('Visit'),
      $today ? $this->t('Shift') : $this->t('When'),
      $this->t('Status'),
    ];
    if ($today) {
      $header[] = '';
    }
    return $header;
  }

  /**
   * One booking as a table row.
   */
  private function row(Booking $booking, bool $today): array {
    $date = (string) $booking->get('booking_date')->value;
    $shift = (string) $booking->get('shift')->value;
    $row = [
      $booking->label(),
      $booking->fullName(),
      $booking->get('mobile')->value,
      Booking::VISIT_TYPES[$booking->get('visit_type')->value] ?? '',
      $today ? ($shift === 'evening' ? $this->t('Evening') : $this->t('Morning')) : $this->bookings->slotLabel($date, $shift),
      implode(' · ', array_merge(
        [Booking::STATUSES[$booking->status()] ?? $booking->status()],
        $booking->isPhone() ? [(string) $this->t('By phone')] : [],
        $this->moduleHandler()->invokeAll('ruby_booking_note', [$booking]),
      )),
    ];
    if ($today) {
      $row[] = $booking->status() === 'booked' ? [
        'data' => [
          '#type' => 'link',
          '#title' => $this->t('Check in'),
          '#url' => Url::fromRoute('ruby_booking.check_in', ['ruby_booking' => $booking->id()]),
          '#attributes' => ['class' => ['button', 'button--small', 'button--primary']],
        ],
      ] : '';
    }
    return $row;
  }

}
