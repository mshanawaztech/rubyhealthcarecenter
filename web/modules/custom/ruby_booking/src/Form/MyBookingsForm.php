<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\Controller\BookingController;
use Drupal\ruby_booking\Entity\Booking;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Find my bookings: email address, then a 6-digit code sent to it.
 *
 * A confirmed address is remembered in the session for 30 minutes.
 */
final class MyBookingsForm extends FormBase {

  /**
   * Session key for the confirmed email.
   */
  private const SESSION_KEY = 'ruby_booking_email';

  /**
   * How long a confirmed email is remembered, in seconds.
   */
  private const SESSION_LIFETIME = 1800;

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(BookingManager $bookings, TimeInterface $time) {
    $this->bookings = $bookings;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_booking.manager'), $container->get('datetime.time'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_booking_mine';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $email = $this->confirmedEmail();
    if ($email !== '') {
      return BookingController::page($this->listing($form, $email));
    }
    if ($form_state->get('step') === 'code') {
      $form['sent'] = [
        '#markup' => '<p>' . $this->t('If there are bookings for @email, we have emailed a 6-digit code. It works for 15 minutes. Check your spam folder too.', [
          '@email' => $form_state->get('email'),
        ]) . '</p>',
      ];
      $form['code'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Code'),
        '#maxlength' => 7,
        '#size' => 8,
        '#required' => TRUE,
        '#attributes' => ['autocomplete' => 'one-time-code', 'inputmode' => 'numeric'],
      ];
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = [
        '#type' => 'submit',
        '#value' => $this->t('Show my bookings'),
        '#button_type' => 'primary',
      ];
      $form['actions']['restart'] = [
        '#type' => 'submit',
        '#value' => $this->t('Use another email'),
        '#submit' => ['::restart'],
        '#limit_validation_errors' => [],
      ];
      return BookingController::page($form);
    }
    $form['intro'] = ['#markup' => '<p>' . $this->t('Enter the email you gave when booking. We will send you a code to see your bookings.') . '</p>'];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'email'],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send me a code'),
      '#button_type' => 'primary',
    ];
    $help = $this->t('Booked without an email? Use the link on your booking confirmation page, or call the clinic.');
    $form['help'] = ['#markup' => '<p class="rb-small">' . $help . '</p>'];
    return BookingController::page($form);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $ip = (string) $this->getRequest()->getClientIp();
    if ($form_state->get('step') !== 'code') {
      $email = strtolower(trim((string) $form_state->getValue('email')));
      try {
        $this->bookings->sendCode($email, $ip);
      }
      catch (\RuntimeException $e) {
        $this->messenger()->addError($this->bookings->problemText($e));
        $form_state->setRebuild();
        return;
      }
      $form_state->set('step', 'code')->set('email', $email)->setRebuild();
      return;
    }
    $email = (string) $form_state->get('email');
    if ($this->bookings->verifyCode($email, (string) $form_state->getValue('code'), $ip)) {
      $this->getRequest()->getSession()->set(self::SESSION_KEY, [
        'email' => $email,
        'until' => $this->time->getRequestTime() + self::SESSION_LIFETIME,
      ]);
      $form_state->setRedirect('ruby_booking.mine');
      return;
    }
    $this->messenger()->addError($this->bookings->codeAttemptsLeft($email, $ip)
      ? $this->t('That code is not right, or it has expired.')
      : $this->t('Too many wrong codes. Please wait 15 minutes and ask for a new code.'));
    $form_state->setRebuild();
  }

  /**
   * Starts again with another email.
   */
  public function restart(array &$form, FormStateInterface $form_state): void {
    $form_state->set('step', NULL)->set('email', NULL)->setRebuild();
  }

  /**
   * Forgets the confirmed email.
   */
  public function signOut(array &$form, FormStateInterface $form_state): void {
    $this->getRequest()->getSession()->remove(self::SESSION_KEY);
    $form_state->setRedirect('ruby_booking.mine');
  }

  /**
   * The email confirmed in this session, or ''.
   */
  private function confirmedEmail(): string {
    $session = $this->getRequest()->hasSession() ? $this->getRequest()->getSession() : NULL;
    $value = $session ? $session->get(self::SESSION_KEY) : NULL;
    if (!is_array($value) || ($value['until'] ?? 0) < $this->time->getRequestTime()) {
      return '';
    }
    return (string) ($value['email'] ?? '');
  }

  /**
   * The bookings for a confirmed email.
   */
  private function listing(array $form, string $email): array {
    $rows = [];
    foreach ($this->bookings->forEmail($email) as $booking) {
      $when = $this->bookings->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value);
      $rows[] = [
        $booking->label(),
        $when,
        Booking::statusLabels()[$booking->status()] ?? $booking->status(),
        [
          'data' => [
            '#type' => 'link',
            '#title' => $booking->isOpen() ? $this->t('View, change or cancel') : $this->t('View'),
            '#url' => $this->bookings->manageUrl($booking),
          ],
        ],
      ];
    }
    $form['who'] = ['#markup' => '<p>' . $this->t('Bookings made with @email.', ['@email' => $email]) . '</p>'];
    $form['list'] = [
      '#type' => 'table',
      '#header' => [$this->t('Reference'), $this->t('When'), $this->t('Status'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('No bookings with this email.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['out'] = [
      '#type' => 'submit',
      '#value' => $this->t('Done'),
      '#submit' => ['::signOut'],
      '#limit_validation_errors' => [],
    ];
    return $form;
  }

}
