<?php

declare(strict_types=1);

namespace Drupal\ruby_booking\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_booking\BookingManager;
use Drupal\ruby_booking\ContactCheck;
use Drupal\ruby_booking\Entity\Booking;
use Drupal\ruby_queue\Entity\Patient;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Public booking: pick a day and shift, then name and mobile. No account.
 */
final class BookingForm extends FormBase {

  /**
   * The booking manager.
   *
   * @var \Drupal\ruby_booking\BookingManager
   */
  protected $bookings;

  /**
   * Honeypot, when the module is on.
   *
   * @var object|null
   */
  protected $honeypot;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_booking\BookingManager $bookings
   *   The booking manager.
   * @param object|null $honeypot
   *   The honeypot service, if available.
   * @param \Drupal\ruby_booking\ContactCheck|null $contactCheck
   *   Checks the name, mobile and email given.
   */
  public function __construct(BookingManager $bookings, ?object $honeypot, protected ?ContactCheck $contactCheck = NULL) {
    $this->bookings = $bookings;
    $this->honeypot = $honeypot;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_booking.manager'),
      $container->has('honeypot') ? $container->get('honeypot') : NULL,
      $container->get('ruby_booking.contact_check'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_booking_book';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'ruby_booking/booking';
    $form['#attributes']['class'][] = 'rb-form';
    $form['#attributes']['class'][] = 'rb-page';
    $form['#cache']['max-age'] = 0;
    $form['emergency'] = [
      '#markup' => '<p class="rb-emergency">' . $this->t('Not for emergencies. In an emergency call <a href="tel:108">108</a> or <a href="tel:112">112</a>, or go to the nearest hospital.') . '</p>',
    ];
    if (!$this->bookings->isEnabled()) {
      $form['closed'] = [
        '#markup' => '<p>' . $this->t('Online booking opens soon. Until then, <a href=":contact">ask us to call you back</a> or walk in during OPD hours.', [
          ':contact' => Url::fromRoute('ruby_site.contact')->toString(),
        ]) . '</p>',
      ];
      return $form;
    }
    $options = $this->bookings->slotOptions();
    if (!$options) {
      $form['full'] = [
        '#markup' => '<p>' . $this->t('All online places are taken for the coming days. You are welcome to walk in during OPD hours, or <a href=":contact">ask us to call you back</a>.', [
          ':contact' => Url::fromRoute('ruby_site.contact')->toString(),
        ]) . '</p>',
      ];
      return $form;
    }

    $form['when'] = [
      '#type' => 'radios',
      '#title' => $this->t('When would you like to come?'),
      '#options' => $options,
      '#required' => TRUE,
      '#description' => $this->t('You get your token number when you arrive. Patients are seen in token order, so please come at the start of the shift or a little later, not before.'),
    ];
    $form['visit_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Type of visit'),
      '#options' => Booking::visitTypeLabels(),
      '#default_value' => 'general',
      '#required' => TRUE,
    ];
    $form['first_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t("Patient's first name"),
      '#maxlength' => 60,
      '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'given-name'],
    ];
    $form['last_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Surname'),
      '#maxlength' => 60,
      '#attributes' => ['autocomplete' => 'family-name'],
    ];
    $form['mobile'] = [
      '#type' => 'tel',
      '#title' => $this->t('Mobile number'),
      '#description' => $this->t('10-digit Indian mobile. Reception uses it to find your booking.'),
      '#maxlength' => 16,
      '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'tel-national', 'inputmode' => 'numeric'],
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#description' => $this->t('We email your confirmation and a code to check the address. We never email medical details.'),
      '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'email'],
    ];
    // The code proves the address is the patient's before anything is booked.
    $verified = $form_state->get('verified_email');
    $form['email_code'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rb-email-code']],
    ];
    if ($verified && $verified === strtolower(trim((string) $form_state->getValue('email')))) {
      $form['email_code']['checked'] = [
        '#markup' => '<p class="rb-small">' . $this->t('Email checked.') . '</p>',
      ];
    }
    else {
      $form['email_code']['send_code'] = [
        '#type' => 'submit',
        '#value' => $this->t('Email me a code'),
        '#name' => 'send_code',
        '#submit' => ['::sendCode'],
        '#validate' => ['::validateEmail'],
        '#limit_validation_errors' => [['email']],
      ];
      $form['email_code']['code'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Code from your email'),
        '#description' => $this->t('Press "Email me a code", then type the 6-digit code here. It works for 15 minutes.'),
        '#maxlength' => 6,
        '#size' => 8,
        '#attributes' => ['autocomplete' => 'one-time-code', 'inputmode' => 'numeric'],
      ];
    }
    $form['consent'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('I have read the privacy notice and agree to these details being kept for this booking and my care.'),
      '#description' => $this->t('<a href=":url" target="_blank">Read the privacy notice</a> (opens in a new tab).', [
        ':url' => Url::fromUserInput('/privacy-policy')->toString(),
      ]),
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Book'),
      '#button_type' => 'primary',
    ];
    $form['find'] = [
      '#markup' => '<p class="rb-small">' . $this->t('Already booked? <a href=":url">Find my bookings</a>.', [
        ':url' => Url::fromRoute('ruby_booking.mine')->toString(),
      ]) . '</p>',
    ];
    if ($this->honeypot) {
      $this->honeypot->addFormProtection($form, $form_state, ['honeypot']);
    }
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
    elseif (!ContactCheck::mobileOk($mobile)) {
      $form_state->setErrorByName('mobile', $this->t('That does not look like a real mobile number. Please check it.'));
    }
    foreach (['first_name', 'last_name'] as $field) {
      $name = trim((string) $form_state->getValue($field));
      if (($field === 'first_name' || $name !== '') && !ContactCheck::nameOk($name)) {
        $form_state->setErrorByName($field, $this->t('Please write the name in letters only.'));
      }
    }
    $this->validateEmail($form, $form_state);
    $when = explode('|', (string) $form_state->getValue('when'));
    if (count($when) !== 2 || !$this->bookings->isBookable($when[0], $when[1])) {
      $form_state->setErrorByName('when', $this->t('Please choose one of the times shown.'));
    }
    if (!array_key_exists((string) $form_state->getValue('visit_type'), Booking::VISIT_TYPES)) {
      $form_state->setErrorByName('visit_type', $this->t('Please choose a type of visit.'));
    }
    // The code is checked last: it works once, so it isn't spent while other
    // fields still need fixing.
    if ($form_state->getErrors()) {
      return;
    }
    $email = strtolower(trim((string) $form_state->getValue('email')));
    if ($form_state->get('verified_email') === $email) {
      return;
    }
    $code = trim((string) $form_state->getValue('code'));
    $ip = (string) $this->getRequest()->getClientIp();
    if ($code === '') {
      $form_state->setErrorByName('code', $this->t('Press "Email me a code" first, then type the code from your email.'));
    }
    elseif ($this->bookings->verifyBookingCode($email, $code, $ip)) {
      $form_state->set('verified_email', $email);
    }
    elseif (!$this->bookings->codeAttemptsLeft($email, $ip)) {
      $form_state->setErrorByName('code', $this->t('Too many wrong codes. Please wait 15 minutes or call the clinic.'));
    }
    else {
      $form_state->setErrorByName('code', $this->t('That code is wrong or has expired. Press "Email me a code" for a new one.'));
    }
  }

  /**
   * Checks the email address: its format, a real provider, not a throwaway.
   */
  public function validateEmail(array &$form, FormStateInterface $form_state): void {
    $email = (string) $form_state->getValue('email');
    if ($email === '' || !$this->contactCheck) {
      return;
    }
    $problem = $this->contactCheck->emailProblem($email);
    if ($problem === 'format') {
      $form_state->setErrorByName('email', $this->t('Enter a valid email address, for example name@gmail.com.'));
    }
    elseif ($problem === 'disposable') {
      $form_state->setErrorByName('email', $this->t('Temporary email addresses cannot be used. Please use your own email.'));
    }
    elseif ($problem === 'domain') {
      $form_state->setErrorByName('email', $this->t('We could not find that email provider. Please check the address.'));
    }
  }

  /**
   * Emails the code for the address in the form.
   */
  public function sendCode(array &$form, FormStateInterface $form_state): void {
    $email = strtolower(trim((string) $form_state->getValue('email')));
    try {
      $this->bookings->sendBookingCode($email, (string) $this->getRequest()->getClientIp());
      $this->messenger()->addStatus($this->t('We sent a 6-digit code to @email. It works for @minutes minutes. If you do not see it, check your spam folder.', [
        '@email' => $email,
        '@minutes' => (int) (BookingManager::CODE_LIFETIME / 60),
      ]));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($this->bookings->problemText($e));
    }
    $form_state->setRebuild();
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
      ], (string) $this->getRequest()->getClientIp());
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($this->bookings->problemText($e));
      $form_state->setRebuild();
      return;
    }
    // Other modules (offers) act on the new booking in their submit handlers.
    $form_state->set('booking', $booking);
    $this->messenger()->addStatus($this->t('Booked. Your reference is @ref. Bookmark this page: it is your private link to change or cancel.', [
      '@ref' => $booking->label(),
    ]));
    $form_state->setRedirectUrl($this->bookings->manageUrl($booking));
  }

}
