<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_records\Entity\DataRequest;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Staff record a patient's request about their data, made at the desk.
 */
final class DataRequestForm extends FormBase {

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
    return 'ruby_records_data_request';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $ruby_patient = NULL): array {
    $form_state->set('patient_id', $ruby_patient?->id());
    $form['who'] = [
      '#markup' => '<p>' . $this->t('Request from <strong>@name</strong>. Check it is really them first: name, mobile number, and a photo ID for a deletion.', ['@name' => $ruby_patient?->label()]) . '</p>',
    ];
    $form['kind'] = [
      '#type' => 'radios',
      '#title' => $this->t('The patient asks for'),
      '#options' => DataRequest::KINDS,
      '#required' => TRUE,
    ];
    $form['details'] = [
      '#type' => 'textarea',
      '#title' => $this->t('What exactly they asked for'),
      '#description' => $this->t('For example "wrong surname on file" or "delete everything". No medical details.'),
      '#rows' => 3,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Record the request')];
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
    $this->records->recordRequest($patient, (string) $form_state->getValue('kind'), (string) $form_state->getValue('details'));
    $this->messenger()->addStatus($this->t('Request recorded. Ruby or Malan will handle it; the clinic should reply within @days days.', ['@days' => $this->records->requestDays()]));
    $form_state->setRedirect('ruby_records.patient', ['ruby_patient' => $patient->id()]);
  }

}
