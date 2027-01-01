<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The doctor's consultation: notes, diagnosis, prescription and follow-up.
 */
final class ConsultationForm extends FormBase {

  /**
   * Days ahead the follow-up date is filled in for a new consultation.
   */
  public const FOLLOW_UP_DAYS = 10;

  /**
   * When to take a medicine: offered as suggestions, free text allowed.
   */
  private const WHEN = ['After food', 'Before food', 'With food', 'At bedtime', 'Empty stomach', 'When needed'];

  /**
   * The clinical records service.
   *
   * @var \Drupal\ruby_clinic\ClinicalRecords
   */
  protected $records;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_clinic\ClinicalRecords $records
   *   The clinical records service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(ClinicalRecords $records, EntityTypeManagerInterface $entityTypeManager) {
    $this->records = $records;
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_clinic.records'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_clinic_consultation';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Visit $visit = NULL): array {
    if (!$visit) {
      return $form;
    }
    $form_state->set('visit_id', $visit->id());
    $consultation = $this->records->forVisit($visit, TRUE);
    $patient = $visit->patient();
    $form['#attached']['library'][] = 'ruby_clinic/doctor';
    $form['#attributes']['class'][] = 'rc-consult';

    $age = $patient?->get('birth_year')->value ? ((int) date('Y') - (int) $patient->get('birth_year')->value) . ' y' : '';
    $form['who'] = [
      '#markup' => '<div class="rc-who"><span class="rc-token">' . Html::escape((string) $visit->get('token')->value) . '</span> '
        . '<strong>' . Html::escape($patient?->label() ?? '?') . '</strong> · ' . Html::escape(trim($age . ' ' . strtoupper((string) $patient?->get('sex')->value)))
        . '<br><small>' . Html::escape(ClinicalRecords::vitalsLine($visit) ?: (string) $this->t('No vitals recorded today')) . '</small></div>',
    ];

    if ($patient) {
      $history = $this->records->history($patient, $visit, 5);
      if ($history) {
        $form['history'] = [
          '#type' => 'details',
          '#title' => $this->t('Previous visits (@n)', ['@n' => count($history)]),
          '#description' => $this->t('Shown here is recorded in the audit log.'),
        ];
        foreach ($history as $past) {
          $form['history']['c' . $past->id()] = $this->records->summary($past, 'doctor desk, ' . $visit->get('token')->value);
        }
      }
    }

    if ($consultation->isFinal()) {
      return $this->buildFinished($form, $consultation);
    }

    $notes = [
      'complaint' => $this->t('Complaint'),
      'findings' => $this->t('Examination findings'),
      'diagnosis' => $this->t('Diagnosis'),
    ];
    foreach ($notes as $name => $title) {
      $form[$name] = [
        '#type' => 'textarea',
        '#title' => $title,
        '#rows' => 2,
        '#default_value' => $consultation->get($name)->value,
      ];
    }

    $saved = $consultation->medicines();
    $count = $form_state->get('rows') ?? max(5, count($saved) + 2);
    $form_state->set('rows', $count);
    $form['medicines'] = [
      '#type' => 'table',
      '#caption' => $this->t('Prescription'),
      '#header' => [
        $this->t('Medicine'),
        $this->t('Dose (e.g. 1-0-1)'),
        $this->t('When'),
        $this->t('Days'),
        $this->t('Note'),
      ],
      '#tree' => TRUE,
      '#attributes' => ['class' => ['rc-rx']],
    ];
    for ($i = 0; $i < $count; $i++) {
      $row = $saved[$i] ?? [];
      $form['medicines'][$i]['name'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Medicine @n', ['@n' => $i + 1]),
        '#title_display' => 'invisible',
        '#maxlength' => 120,
        '#size' => 28,
        '#default_value' => $row['name'] ?? '',
        '#attributes' => ['list' => 'rc-medicine-list', 'class' => ['rc-med-name'], 'autocomplete' => 'off'],
      ];
      $form['medicines'][$i]['dose'] = $this->small($this->t('Dose'), $row['dose'] ?? '', 10, 'rc-med-dose');
      $form['medicines'][$i]['when'] = $this->small($this->t('When'), $row['when'] ?? '', 14, 'rc-med-when');
      $form['medicines'][$i]['when']['#attributes']['list'] = 'rc-when-list';
      $form['medicines'][$i]['days'] = $this->small($this->t('Days'), $row['days'] ?? '', 4, 'rc-med-days');
      $form['medicines'][$i]['note'] = $this->small($this->t('Note'), $row['note'] ?? '', 18, 'rc-med-note');
    }
    $list = $this->records->medicineList();
    $options = '';
    foreach ($list as $item) {
      $options .= '<option value="' . Html::escape($item['name']) . '"></option>';
    }
    $when = '';
    foreach (self::WHEN as $item) {
      $when .= '<option value="' . Html::escape($item) . '"></option>';
    }
    $form['lists'] = [
      '#markup' => '<datalist id="rc-medicine-list">' . $options . '</datalist>'
        . '<datalist id="rc-when-list">' . $when . '</datalist>',
      '#allowed_tags' => ['datalist', 'option'],
    ];
    $form['#attached']['drupalSettings']['rubyClinic']['medicines'] = $list;
    $form['more'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add more rows'),
      '#submit' => ['::addRows'],
      '#limit_validation_errors' => [],
      '#attributes' => ['class' => ['button--small']],
    ];

    $form['advice'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Advice'),
      '#rows' => 2,
      '#default_value' => $consultation->get('advice')->value,
    ];
    $follow_up = $consultation->get('follow_up')->value;
    if ($consultation->isNew() && !$follow_up) {
      $clinic_today = new \DateTimeImmutable('now', new \DateTimeZone(QueueManager::TIMEZONE));
      $follow_up = $clinic_today->modify('+' . self::FOLLOW_UP_DAYS . ' day')->format('Y-m-d');
    }
    $form['follow_up'] = [
      '#type' => 'date',
      '#title' => $this->t('Follow-up date'),
      '#description' => $this->t('Filled in @days days ahead. Change it, or clear it if no follow-up is needed. Reception calls patients whose follow-up is due.', [
        '@days' => self::FOLLOW_UP_DAYS,
      ]),
      '#default_value' => $follow_up,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['finish'] = [
      '#type' => 'submit',
      '#value' => $this->t('Finish and print'),
      '#button_type' => 'primary',
      '#name' => 'finish',
    ];
    $form['actions']['draft'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save draft'),
      '#name' => 'draft',
    ];
    $form['actions']['slip'] = [
      '#type' => 'link',
      '#title' => $this->t('Blank slip to write by hand'),
      '#url' => Url::fromRoute('ruby_clinic.slip', ['ruby_visit' => $visit->id()]),
      '#attributes' => ['class' => ['button'], 'target' => '_blank'],
    ];
    $form['actions']['back'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to the desk'),
      '#url' => Url::fromRoute('ruby_clinic.desk'),
    ];
    $form['note'] = [
      '#markup' => '<p><small>' . $this->t('Finishing locks the consultation. Later changes can only be added as dated correction notes.') . '</small></p>',
    ];
    return $form;
  }

  /**
   * The read-only view of a finished consultation, with corrections.
   */
  private function buildFinished(array $form, Consultation $consultation): array {
    $form['record'] = $this->records->summary($consultation, 'doctor desk, finished consultation');
    $form['record']['#open'] = TRUE;
    $form['record']['#title'] = $this->t('This consultation (finished)');
    $form['link'] = $this->linkSection($consultation);
    $form['correction'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Add a correction note'),
      '#description' => $this->t("Added with today's date and your name. The original stays as printed."),
      '#rows' => 2,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['correct'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add correction'),
      '#name' => 'correct',
    ];
    $form['actions']['print'] = [
      '#type' => 'link',
      '#title' => $this->t('Print again'),
      '#url' => Url::fromRoute('ruby_clinic.print', ['ruby_consultation' => $consultation->id()]),
      '#attributes' => ['class' => ['button']],
    ];
    $form['actions']['back'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to the desk'),
      '#url' => Url::fromRoute('ruby_clinic.desk'),
    ];
    return $form;
  }

  /**
   * The patient's online copy: link, code, and sending it by email.
   */
  private function linkSection(Consultation $consultation): array {
    $section = [
      '#type' => 'details',
      '#title' => $this->t("Patient's online copy"),
      '#open' => TRUE,
    ];
    $url = $this->records->linkUrl($consultation);
    if ($url === '') {
      $section['create'] = [
        '#type' => 'submit',
        '#value' => $this->t('Create a patient link'),
        '#name' => 'create_link',
        '#limit_validation_errors' => [],
        '#submit' => ['::submitForm'],
      ];
      return $section;
    }
    $section['url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link (copy it into WhatsApp or SMS from the clinic phone)'),
      '#value' => $url,
      '#attributes' => ['readonly' => 'readonly'],
      '#size' => 70,
    ];
    $section['code'] = [
      '#markup' => '<p>' . $this->t('Code: <strong>@code</strong> (printed on the slip). Works until @date.', [
        '@code' => (string) $consultation->get('link_code')->value,
        '@date' => date('j M Y', (int) $consultation->get('link_until')->value),
      ]) . '</p>',
    ];
    $section['email'] = [
      '#type' => 'email',
      '#title' => $this->t("Patient's email"),
      '#default_value' => (string) $consultation->patient()?->get('email')->value,
      '#description' => $this->t('The email has the link only, never the code or medical details. A new address is saved on the patient record.'),
    ];
    $section['send'] = [
      '#type' => 'submit',
      '#value' => $this->t('Email the link'),
      '#name' => 'email_link',
      '#limit_validation_errors' => [['email']],
      '#submit' => ['::submitForm'],
    ];
    return $section;
  }

  /**
   * A short text field for the prescription table.
   */
  private function small($title, string $value, int $size, string $class): array {
    return [
      '#type' => 'textfield',
      '#title' => $title,
      '#title_display' => 'invisible',
      '#size' => $size,
      '#maxlength' => 120,
      '#default_value' => $value,
      '#attributes' => ['class' => [$class], 'autocomplete' => 'off'],
    ];
  }

  /**
   * Adds three empty prescription rows.
   */
  public function addRows(array &$form, FormStateInterface $form_state): void {
    $form_state->set('rows', (int) $form_state->get('rows') + 3);
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $button = $form_state->getTriggeringElement()['#name'] ?? '';
    if ($button === 'finish') {
      $has_content = FALSE;
      foreach (['complaint', 'findings', 'diagnosis', 'advice'] as $name) {
        $has_content = $has_content || trim((string) $form_state->getValue($name)) !== '';
      }
      foreach ($form_state->getValue('medicines') ?? [] as $row) {
        $has_content = $has_content || trim((string) ($row['name'] ?? '')) !== '';
      }
      if (!$has_content) {
        $form_state->setErrorByName('diagnosis', $this->t('Write at least a diagnosis, advice or one medicine before finishing.'));
      }
    }
    if ($button === 'correct' && trim((string) $form_state->getValue('correction')) === '') {
      $form_state->setErrorByName('correction', $this->t('Write the correction first.'));
    }
    if ($button === 'email_link' && trim((string) $form_state->getValue('email')) === '') {
      $form_state->setErrorByName('email', $this->t("Enter the patient's email first."));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $visit = $this->entityTypeManager->getStorage('ruby_visit')->load($form_state->get('visit_id'));
    if (!$visit instanceof Visit) {
      return;
    }
    $consultation = $this->records->forVisit($visit, TRUE);
    $button = $form_state->getTriggeringElement()['#name'] ?? '';
    if ($button === 'correct') {
      $this->records->addCorrection($consultation, (string) $form_state->getValue('correction'));
      $this->messenger()->addStatus($this->t('Correction added.'));
      return;
    }
    if ($button === 'create_link' && $consultation->isFinal()) {
      $this->records->prepareLink($consultation);
      $consultation->save();
      $this->messenger()->addStatus($this->t('Patient link created. Print again to give the patient the code.'));
      return;
    }
    if ($button === 'email_link' && $consultation->isFinal()) {
      $email = trim((string) $form_state->getValue('email'));
      $patient = $consultation->patient();
      if ($patient && $patient->get('email')->value !== $email) {
        $patient->set('email', $email)->save();
      }
      if ($this->records->sendLink($consultation, $email)) {
        $this->messenger()->addStatus($this->t('Link emailed to @email.', ['@email' => $email]));
      }
      else {
        $this->messenger()->addError($this->t('The email could not be sent. Copy the link and send it by WhatsApp instead.'));
      }
      return;
    }
    if ($consultation->isFinal()) {
      $this->messenger()->addError($this->t('This consultation was already finished, so nothing was changed.'));
      return;
    }
    $finish = $button === 'finish';
    $this->records->save($consultation, [
      'complaint' => $form_state->getValue('complaint'),
      'findings' => $form_state->getValue('findings'),
      'diagnosis' => $form_state->getValue('diagnosis'),
      'advice' => $form_state->getValue('advice'),
      'follow_up' => $form_state->getValue('follow_up'),
      'medicines' => $form_state->getValue('medicines') ?? [],
    ], $finish);
    if ($finish) {
      $form_state->setRedirect('ruby_clinic.print', ['ruby_consultation' => $consultation->id()]);
      return;
    }
    $this->messenger()->addStatus($this->t('Draft saved.'));
  }

}
