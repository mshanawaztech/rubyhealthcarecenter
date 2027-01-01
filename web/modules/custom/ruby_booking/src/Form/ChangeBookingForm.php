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
 * Lets the patient move their booking to another day or shift.
 */
final class ChangeBookingForm extends FormBase {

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
    return 'ruby_booking_change';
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
    $options = $this->bookings->slotOptions();
    if (!$booking->isOpen() || !$this->bookings->isEnabled() || !$options) {
      $text = $this->t('This booking cannot be moved online just now. <a href=":url">Back to your booking</a>.', [
        ':url' => $back->toString(),
      ]);
      $form['none'] = ['#markup' => '<p>' . $text . '</p>'];
      return BookingController::page($form);
    }
    $form_state->set('token', $token);
    $current = $booking->get('booking_date')->value . '|' . $booking->get('shift')->value;
    $form['current'] = [
      '#markup' => '<p>' . $this->t('Now booked for @when.', [
        '@when' => $this->bookings->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value),
      ]) . '</p>',
    ];
    unset($options[$current]);
    $form['when'] = [
      '#type' => 'radios',
      '#title' => $this->t('Move to'),
      '#options' => $options,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Move my booking'),
      '#button_type' => 'primary',
    ];
    $form['actions']['back'] = [
      '#type' => 'link',
      '#title' => $this->t('Keep it as it is'),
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
    [$date, $shift] = explode('|', (string) $form_state->getValue('when')) + ['', ''];
    if (!$booking || !$this->bookings->isBookable($date, $shift)) {
      $this->messenger()->addError($this->t('Please choose one of the times shown.'));
      $form_state->setRebuild();
      return;
    }
    try {
      $this->bookings->change($booking, $date, $shift);
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($this->bookings->problemText($e));
      $form_state->setRebuild();
      return;
    }
    $this->messenger()->addStatus($this->t('Your booking is moved.'));
    $form_state->setRedirect('ruby_booking.manage', ['token' => $token]);
  }

}
