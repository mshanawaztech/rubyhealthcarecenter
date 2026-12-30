<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\FileInterface;
use Drupal\ruby_records\Entity\LabOrder;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The partner sends results back through the private order link.
 */
final class PartnerUploadForm extends FormBase {

  /**
   * The records manager.
   *
   * @var \Drupal\ruby_records\RecordsManager
   */
  protected $records;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_records\RecordsManager $records
   *   The records manager.
   */
  public function __construct(RecordsManager $records) {
    $this->records = $records;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_records.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_records_partner_upload';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?LabOrder $order = NULL, string $token = ''): array {
    $form_state->set('token', $token);
    $form['files'] = ReportUploadForm::fileElement((string) $this->t('Result files'), (string) $this->t('PDF, JPG or PNG, up to 10 MB each, up to 5 files.'));
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Report title'),
      '#default_value' => implode(', ', $order?->tests() ?? []),
      '#required' => TRUE,
      '#maxlength' => 160,
    ];
    $form['report_date'] = ['#type' => 'date', '#title' => $this->t('Report date'), '#required' => TRUE];
    $form['lab_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Your name'),
      '#required' => TRUE,
      '#maxlength' => 80,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Send results to the clinic')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $order = $this->records->orderByToken((string) $form_state->get('token'));
    $patient = $order?->patient();
    if (!$order || !$patient) {
      $this->messenger()->addError($this->t('This link no longer works. Please call the clinic.'));
      return;
    }
    $partner = (string) ($order->get('partner')->entity?->label() ?? 'Partner');
    $actor = mb_substr($partner . ': ' . trim((string) $form_state->getValue('lab_name')), 0, 120);
    $count = 0;
    foreach ($this->records->storage('file')->loadMultiple((array) $form_state->getValue('files')) as $file) {
      if ($file instanceof FileInterface) {
        $this->records->addReport($patient, $file, (string) $form_state->getValue('title'), (string) $form_state->getValue('report_date'), 'partner', $order, $actor);
        $count++;
      }
    }
    $this->messenger()->addStatus($this->formatPlural($count, 'Thank you. 1 file was sent to the clinic.', 'Thank you. @count files were sent to the clinic.'));
  }

}
