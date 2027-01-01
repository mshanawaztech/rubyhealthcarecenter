<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\Entity\Booking;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The patient's private booking page.
 */
final class BookingController extends ControllerBase {

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   */
  public function __construct(BookingManager $bookings) {
    $this->bookings = $bookings;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_booking.manager'));
  }

  /**
   * Shows a booking with links to change or cancel it.
   */
  public function manage(string $token): array {
    $booking = $this->bookings->loadByToken($token);
    if (!$booking) {
      throw new NotFoundHttpException();
    }
    $build = $this->details($booking) + $this->actions($booking, $token);
    // Other modules (payments) can add to the page, such as "Pay online".
    foreach ($this->moduleHandler()->invokeAll('ruby_booking_page', [$booking]) as $key => $extra) {
      $build['extra_' . $key] = $extra;
    }
    return self::page($build);
  }

  /**
   * Wraps a booking page: no caching, never indexed.
   */
  public static function page(array $build): array {
    $build['#attached']['library'][] = 'ruby_booking/booking';
    $build['#attached']['html_head'][] = [
      ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
      'ruby_booking_noindex',
    ];
    $build['#cache']['max-age'] = 0;
    $build['#prefix'] = '<div class="rb-page">';
    $build['#suffix'] = '</div>';
    return $build;
  }

  /**
   * The booking's details as a short list.
   */
  private function details(Booking $booking): array {
    $last = (string) $booking->get('last_name')->value;
    $name = $booking->get('first_name')->value . ($last !== '' ? ' ' . mb_substr($last, 0, 1) . '.' : '');
    $rows = [
      [$this->t('Reference'), $booking->label()],
      [$this->t('Patient'), $name],
      [
        $this->t('When'),
        $this->bookings->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value),
      ],
      [$this->t('Visit'), Booking::visitTypeLabels()[$booking->get('visit_type')->value] ?? ''],
      [$this->t('Status'), Booking::statusLabels()[$booking->status()] ?? $booking->status()],
    ];
    $items = [];
    foreach ($rows as [$label, $value]) {
      $safe = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
      $items[] = ['#markup' => '<strong>' . $label . ':</strong> ' . $safe];
    }
    $build['details'] = ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['rb-details']]];
    if ($booking->isOpen()) {
      $build['how'] = [
        '#markup' => '<p>' . $this->t('Come to Ruby Health Care Center, 2-76/7/A, C. Anjaiah Nagar, Gachibowli, and give your reference at reception. You get your token number when you arrive.') . '</p>',
      ];
    }
    return $build;
  }

  /**
   * Change and cancel buttons while the booking is open.
   */
  private function actions(Booking $booking, string $token): array {
    if (!$booking->isOpen()) {
      return ['again' => ['#markup' => '<p><a class="button" href="' . Url::fromRoute('ruby_booking.book')->toString() . '">' . $this->t('Book again') . '</a></p>']];
    }
    return [
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['rb-actions']],
        'change' => [
          '#type' => 'link',
          '#title' => $this->t('Change day or time'),
          '#url' => Url::fromRoute('ruby_booking.change', ['token' => $token]),
          '#attributes' => ['class' => ['button']],
        ],
        'cancel' => [
          '#type' => 'link',
          '#title' => $this->t('Cancel booking'),
          '#url' => Url::fromRoute('ruby_booking.cancel', ['token' => $token]),
          '#attributes' => ['class' => ['button']],
        ],
      ],
    ];
  }

}
