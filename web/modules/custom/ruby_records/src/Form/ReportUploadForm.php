<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\FileInterface;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_records\Entity\LabOrder;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Staff add a report the patient brought in.
 */
final class ReportUploadForm extends FormBase {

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
    return 'ruby_records_report_upload';
  }

  /**
   * Upload rules shared with the partner page.
   */
  public static function fileElement(string $title, string $description): array {
    return [
      '#type' => 'managed_file',
      '#title' => $title,
      '#description' => $description,
      '#upload_location' => 'private://records',
      '#multiple' => TRUE,
      '#cardinality' => 5,
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'pdf jpg jpeg png'],
        'FileSizeLimit' => ['fileLimit' => 10 * 1024 * 1024],
      ],
      '#required' => TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $ruby_patient = NULL): array {
    $form_state->set('patient_id', $ruby_patient?->id());
    $orders = [];
    foreach ($this->records->ordersFor($ruby_patient) as $order) {
      if ($order->status() !== 'cancelled') {
        $orders[$order->id()] = $order->label() . ': ' . implode(', ', $order->tests());
      }
    }
    $form['who'] = ['#markup' => '<p>' . $this->t('Report for <strong>@name</strong>', ['@name' => $ruby_patient?->label()]) . '</p>'];
    $form['files'] = self::fileElement((string) $this->t('Report files'), (string) $this->t('PDF, JPG or PNG, up to 10 MB each, up to 5 files.'));
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Title'),
      '#placeholder' => $this->t('For example CBC report'),
      '#required' => TRUE,
      '#maxlength' => 160,
    ];
    $form['report_date'] = ['#type' => 'date', '#title' => $this->t('Report date')];
    $form['order'] = [
      '#type' => 'select',
      '#title' => $this->t('For order'),
      '#options' => $orders,
      '#empty_option' => $this->t('- Not for an order -'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Add report')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $patient = $this->records->storage('ruby_patient')->load($form_state->get('patient_id'));
    if (!$patient instanceof Patient) {
      return;
    }
    $order = $form_state->getValue('order') ? $this->records->storage('ruby_lab_order')->load($form_state->getValue('order')) : NULL;
    $order = $order instanceof LabOrder && (int) $order->get('patient')->target_id === (int) $patient->id() ? $order : NULL;
    $count = 0;
    foreach ($this->records->storage('file')->loadMultiple((array) $form_state->getValue('files')) as $file) {
      if ($file instanceof FileInterface) {
        $this->records->addReport($patient, $file, (string) $form_state->getValue('title'), (string) $form_state->getValue('report_date'), 'clinic', $order);
        $count++;
      }
    }
    $this->messenger()->addStatus($this->formatPlural($count, 'Report added. It waits in the results inbox for a doctor to review.', '@count reports added. They wait in the results inbox for a doctor to review.'));
    $form_state->setRedirect('ruby_records.patient', ['ruby_patient' => $patient->id()]);
  }

}
