<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Form;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shift times and capacity, wait estimates, the screen link and idle sign-out.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * The queue service.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * State, which holds the screen link's secret key.
   *
   * @var \Drupal\Core\State\StateInterface
   */
  protected $state;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->queue = $container->get('ruby_queue.manager');
    $form->state = $container->get('state');
    $form->entityTypeManager = $container->get('entity_type.manager');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_queue_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ruby_queue.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    foreach (['morning' => $this->t('Morning OPD'), 'evening' => $this->t('Evening OPD')] as $shift => $title) {
      $form[$shift] = ['#type' => 'fieldset', '#title' => $title];
      foreach (['start' => $this->t('Starts'), 'end' => $this->t('Ends')] as $edge => $label) {
        $form[$shift][$shift . '_' . $edge] = [
          '#type' => 'textfield',
          '#title' => $label,
          '#size' => 6,
          '#maxlength' => 5,
          '#attributes' => ['type' => 'time'],
          '#config_target' => "ruby_queue.settings:shifts.$shift.$edge",
        ];
      }
      $form[$shift][$shift . '_doctors'] = [
        '#type' => 'number',
        '#title' => $this->t('Doctors on duty when weekly roster is off'),
        '#min' => 0,
        '#max' => 10,
        '#config_target' => "ruby_queue.settings:shifts.$shift.doctors",
      ];
    }
    $doctor_ids = $this->entityTypeManager->getStorage('user')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->condition('roles', 'doctor')
      ->sort('name')
      ->execute();
    $doctor_options = [];
    foreach ($this->entityTypeManager->getStorage('user')->loadMultiple($doctor_ids) as $doctor) {
      $doctor_options[$doctor->id()] = $doctor->getDisplayName();
    }
    $form['use_weekly_roster'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use the weekly doctor roster for shift capacity'),
      '#description' => $this->t('When enabled, a shift with no rostered doctor has zero capacity. Approved leave is excluded automatically.'),
      '#config_target' => 'ruby_queue.settings:use_weekly_roster',
    ];
    $form['weekly_roster'] = [
      '#type' => 'details',
      '#title' => $this->t('Weekly doctor roster'),
      '#description' => $doctor_options
        ? $this->t('Select which doctor accounts cover each shift. User accounts need the Doctor role.')
        : $this->t('No active user accounts with the Doctor role were found. Add doctor accounts before enabling this roster.'),
      '#open' => TRUE,
    ];
    $weekdays = [
      1 => $this->t('Monday'),
      2 => $this->t('Tuesday'),
      3 => $this->t('Wednesday'),
      4 => $this->t('Thursday'),
      5 => $this->t('Friday'),
      6 => $this->t('Saturday'),
      7 => $this->t('Sunday'),
    ];
    foreach ($weekdays as $weekday => $day_label) {
      $form['weekly_roster'][$weekday] = [
        '#type' => 'details',
        '#title' => $day_label,
        '#open' => FALSE,
      ];
      foreach (['morning' => $this->t('Morning OPD'), 'evening' => $this->t('Evening OPD')] as $shift => $shift_label) {
        $form['weekly_roster'][$weekday][$shift] = [
          '#type' => 'checkboxes',
          '#title' => $shift_label,
          '#options' => $doctor_options,
          '#config_target' => "ruby_queue.settings:weekly_roster.$weekday.$shift",
        ];
      }
    }
    $form['patients_per_doctor_hour'] = [
      '#type' => 'number',
      '#title' => $this->t('Patients per doctor per hour'),
      '#description' => $this->t('Each shift takes this × its hours × doctors on duty. After that, new patients are added as squeeze-ins.'),
      '#min' => 1,
      '#max' => 30,
      '#config_target' => 'ruby_queue.settings:patients_per_doctor_hour',
    ];
    $form['average_consult_minutes'] = [
      '#type' => 'number',
      '#title' => $this->t('Typical consultation (minutes)'),
      '#description' => $this->t('Used for wait estimates until 20 real consultations have been timed (from "With doctor" to "Done"); after that the real figure is used. Now using: @n min.', ['@n' => $this->queue->averageConsultMinutes()]),
      '#min' => 1,
      '#max' => 60,
      '#config_target' => 'ruby_queue.settings:average_consult_minutes',
    ];
    $form['show_public_wait'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the live wait on the website'),
      '#description' => $this->t('Home and contact pages show "About 20 min wait now" during OPD hours. Only counts are shown, never names. Leave off until the desk is used for every patient, or the estimate will be wrong.'),
      '#config_target' => 'ruby_queue.settings:show_public_wait',
    ];
    $form['idle_logout_minutes'] = [
      '#type' => 'number',
      '#title' => $this->t('Sign staff out after this many minutes without activity'),
      '#description' => $this->t('0 turns it off. 15 is a sensible limit for a shared reception computer.'),
      '#min' => 0,
      '#max' => 240,
      '#config_target' => 'ruby_queue.settings:idle_logout_minutes',
    ];

    $key = $this->queue->monitorKey();
    $form['monitor'] = [
      '#type' => 'details',
      '#title' => $this->t('Waiting-room screen'),
      '#open' => TRUE,
      '#description' => $this->t('Open this link on the waiting-room TV or laptop. It needs no login and shows only token numbers. Anyone with the link can see the queue numbers, so keep it on the clinic screen only; make a new link if it is shared by mistake.'),
    ];
    if ($key !== '') {
      $form['monitor']['link'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Screen link'),
        '#value' => Url::fromRoute('ruby_queue.monitor', ['key' => $key], ['absolute' => TRUE])->toString(),
        '#attributes' => ['readonly' => 'readonly'],
        '#size' => 80,
      ];
    }
    $form['monitor']['new_link'] = [
      '#type' => 'submit',
      '#value' => $key === '' ? $this->t('Create screen link') : $this->t('Make a new link (the old one stops working)'),
      '#submit' => ['::newMonitorLink'],
      '#limit_validation_errors' => [],
    ];
    if ($key !== '') {
      $form['monitor']['turn_off'] = [
        '#type' => 'submit',
        '#value' => $this->t('Turn the screen off'),
        '#submit' => ['::removeMonitorLink'],
        '#limit_validation_errors' => [],
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $times = [];
    foreach (['morning', 'evening'] as $shift) {
      foreach (['start', 'end'] as $edge) {
        $name = $shift . '_' . $edge;
        $value = trim((string) $form_state->getValue($name));
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
          $form_state->setErrorByName($name, $this->t('Enter a time such as 09:00 or 17:30.'));
          continue;
        }
        $form_state->setValue($name, $value);
        $times[$name] = QueueManager::minutes($value);
      }
    }
    if (count($times) === 4) {
      if ($times['morning_end'] <= $times['morning_start']) {
        $form_state->setErrorByName('morning_end', $this->t('The morning OPD must end after it starts.'));
      }
      if ($times['evening_end'] <= $times['evening_start']) {
        $form_state->setErrorByName('evening_end', $this->t('The evening OPD must end after it starts.'));
      }
      if ($times['evening_start'] < $times['morning_end']) {
        $form_state->setErrorByName('evening_start', $this->t('The evening OPD must start after the morning OPD ends.'));
      }
    }
    parent::validateForm($form, $form_state);
  }

  /**
   * Creates or replaces the screen's secret link.
   */
  public function newMonitorLink(array &$form, FormStateInterface $form_state): void {
    $this->state->set(QueueManager::MONITOR_KEY, Crypt::randomBytesBase64(24));
    $this->messenger()->addStatus($this->t('New screen link created. Any screen using the old link will stop within a few seconds.'));
  }

  /**
   * Switches the screen off by removing the key.
   */
  public function removeMonitorLink(array &$form, FormStateInterface $form_state): void {
    $this->state->delete(QueueManager::MONITOR_KEY);
    $this->messenger()->addStatus($this->t('The screen link is off.'));
  }

}
