<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\Controller\BookingController;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lets the patient cancel from their private link.
 */
final class CancelBookingForm extends FormBase {

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * Constructs the form.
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
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_booking_cancel';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $token = ''): array {
    $booking = $this->bookings->loadByToken($token);
    if (!$booking) {
      throw new NotFoundHttpException();
    }
    $back = Url::fromRoute('ruby_booking.manage', ['token' => $token]);
    if (!$booking->isOpen()) {
      $text = $this->t('This booking can no longer be cancelled. <a href=":url">Back to your booking</a>.', [
        ':url' => $back->toString(),
      ]);
      $form['done'] = ['#markup' => '<p>' . $text . '</p>'];
      return BookingController::page($form);
    }
    $form_state->set('token', $token);
    $when = $this->bookings->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value);
    $text = $this->t('Cancel booking @ref for @when? The place goes to someone else.', [
      '@ref' => $booking->label(),
      '@when' => $when,
    ]);
    $form['question'] = ['#markup' => '<p>' . $text . '</p>'];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Yes, cancel my booking'),
      '#button_type' => 'danger',
    ];
    $form['actions']['keep'] = [
      '#type' => 'link',
      '#title' => $this->t('Keep it'),
      '#url' => $back,
      '#attributes' => ['class' => ['button']],
    ];
    return BookingController::page($form);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $token = (string) $form_state->get('token');
    $booking = $this->bookings->loadByToken($token);
    if ($booking) {
      $this->bookings->cancel($booking);
      $this->messenger()->addStatus($this->t('Your booking is cancelled.'));
    }
    $form_state->setRedirect('ruby_booking.manage', ['token' => $token]);
  }

}
