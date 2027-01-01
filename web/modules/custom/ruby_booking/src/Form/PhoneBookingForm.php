<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_queue\Entity\Patient;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reception books a caller into a shift, from the same places as online.
 *
 * Below the form, other modules list people to call (follow-ups due).
 */
final class PhoneBookingForm extends FormBase {

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler, for notes and people to call.
   */
  public function __construct(BookingManager $bookings, EntityTypeManagerInterface $entity_type_manager, ModuleHandlerInterface $module_handler) {
    $this->bookings = $bookings;
    $this->entityTypeManager = $entity_type_manager;
    $this->moduleHandler = $module_handler;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_booking.manager'),
      $container->get('entity_type.manager'),
      $container->get('module_handler'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_booking_phone';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'ruby_booking/booking';
    $form['#attributes']['class'][] = 'rb-form';
    $form['#cache']['max-age'] = 0;
    $query = $this->getRequest()->query;

    $done = $this->entityTypeManager->getStorage('ruby_booking')->load((int) $query->get('done'));
    if ($done instanceof Booking && $done->isPhone()) {
      $form['done'] = $this->confirmation($done) + ['#weight' => -100];
    }
    $form['today'] = ['#markup' => '<p>' . $this->todayLine() . '</p>'];

    $options = $this->bookings->slotOptions();
    if (!$options) {
      $form['full'] = [
        '#markup' => '<p>' . $this->t('No places left for the coming days. The caller can still walk in during OPD hours.') . '</p>',
      ];
      $form['calls'] = $this->calls();
      return $form;
    }

    $patient = $this->entityTypeManager->getStorage('ruby_patient')->load((int) $query->get('patient'));
    $prefill = $patient instanceof Patient ? [
      'first_name' => (string) $patient->get('first_name')->value,
      'last_name' => (string) $patient->get('last_name')->value,
      'mobile' => (string) $patient->get('mobile')->value,
      'visit_type' => 'follow_up',
    ] : [];
    $form['when'] = [
      '#type' => 'radios',
      '#title' => $this->t('Day and shift'),
      '#options' => $options,
      '#required' => TRUE,
      '#description' => $this->t('Tell the caller: they get a token number when they arrive, and patients are seen in token order.'),
    ];
    $form['visit_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Type of visit'),
      '#options' => Booking::VISIT_TYPES,
      '#default_value' => $prefill['visit_type'] ?? 'general',
      '#required' => TRUE,
    ];
    $form['first_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t("Patient's first name"),
      '#maxlength' => 60,
      '#required' => TRUE,
      '#default_value' => $prefill['first_name'] ?? '',
    ];
    $form['last_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Surname'),
      '#maxlength' => 60,
      '#default_value' => $prefill['last_name'] ?? '',
    ];
    $form['mobile'] = [
      '#type' => 'tel',
      '#title' => $this->t('Mobile number'),
      '#maxlength' => 16,
      '#required' => TRUE,
      '#default_value' => $prefill['mobile'] ?? '',
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email (optional)'),
      '#description' => $this->t('If the caller gives one, they get the confirmation with their private link.'),
    ];
    $form['consent'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('I told the caller: "We keep your name and number for this booking and your care, as in our privacy notice." They agreed.'),
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Book'),
      '#button_type' => 'primary',
    ];
    $form['calls'] = $this->calls();
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $mobile = Patient::normaliseMobile((string) $form_state->getValue('mobile'));
    if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
      $form_state->setErrorByName('mobile', $this->t('Enter a 10-digit Indian mobile number.'));
    }
    $when = explode('|', (string) $form_state->getValue('when'));
    if (count($when) !== 2 || !$this->bookings->isBookable($when[0], $when[1])) {
      $form_state->setErrorByName('when', $this->t('Please choose one of the times shown.'));
    }
    if (!array_key_exists((string) $form_state->getValue('visit_type'), Booking::VISIT_TYPES)) {
      $form_state->setErrorByName('visit_type', $this->t('Please choose a type of visit.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    [$date, $shift] = explode('|', (string) $form_state->getValue('when'));
    try {
      $booking = $this->bookings->book([
        'first_name' => $form_state->getValue('first_name'),
        'last_name' => $form_state->getValue('last_name'),
        'mobile' => $form_state->getValue('mobile'),
        'email' => $form_state->getValue('email'),
        'visit_type' => $form_state->getValue('visit_type'),
        'date' => $date,
        'shift' => $shift,
      ], '', 'phone');
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      $form_state->setRebuild();
      return;
    }
    // Other modules (offers) act on the new booking in their submit handlers.
    $form_state->set('booking', $booking);
    $this->messenger()->addStatus($this->t('Booked @ref for @name.', [
      '@ref' => $booking->label(),
      '@name' => $booking->fullName(),
    ]));
    $form_state->setRedirect('ruby_booking.phone', [], ['query' => ['done' => $booking->id()]]);
  }

  /**
   * What to tell the caller, with their private link to share.
   */
  private function confirmation(Booking $booking): array {
    $link = $this->bookings->manageUrl($booking)->toString();
    $when = $this->bookings->slotLabel((string) $booking->get('booking_date')->value, (string) $booking->get('shift')->value);
    $message = sprintf(
      'Ruby Health Care Center: your booking %s is confirmed for %s. Give this reference at reception. To change or cancel: %s',
      $booking->label(),
      $when,
      $link,
    );
    $extra = $this->moduleHandler->invokeAll('ruby_booking_note', [$booking]);
    $lines = [
      $this->t('Reference: <strong>@ref</strong>', ['@ref' => $booking->label()]),
      $this->t('When: @when', ['@when' => $when]),
    ];
    foreach ($extra as $note) {
      $lines[] = Html::escape($note);
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['rb-confirm']],
      'lines' => ['#markup' => '<p>' . implode('<br>', array_map('strval', $lines)) . '</p>'],
      'whatsapp' => [
        '#type' => 'link',
        '#title' => $this->t('Send the details on WhatsApp'),
        '#url' => Url::fromUri('https://wa.me/91' . $booking->get('mobile')->value, ['query' => ['text' => $message]]),
        '#attributes' => ['class' => ['button', 'button--primary'], 'target' => '_blank', 'rel' => 'noopener'],
      ],
      'text' => [
        '#type' => 'textarea',
        '#title' => $this->t('Or copy this message'),
        '#value' => $message,
        '#rows' => 3,
        '#attributes' => ['readonly' => 'readonly'],
      ],
    ];
  }

  /**
   * Today's bookings, online and by phone.
   */
  private function todayLine(): string {
    $online = 0;
    $phone = 0;
    foreach ($this->bookings->forDate($this->bookings->today()) as $booking) {
      if (in_array($booking->status(), BookingManager::HOLDING, TRUE)) {
        $booking->isPhone() ? $phone++ : $online++;
      }
    }
    return (string) $this->t('Booked for today: @online online, @phone by phone.', [
      '@online' => $online,
      '@phone' => $phone,
    ]);
  }

  /**
   * People to call back, from other modules (follow-ups due).
   */
  private function calls(): array {
    // Below the Book button.
    $build = ['#weight' => 200];
    foreach ($this->moduleHandler->invokeAll('ruby_booking_phone_calls') as $key => $section) {
      $build[$key] = $section;
    }
    return $build;
  }

}
