<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_records\Entity\DataRequest;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * An administrator closes a data request, or erases a patient's details.
 */
final class DataRequestHandleForm extends FormBase {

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
    return 'ruby_records_data_request_handle';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?DataRequest $ruby_data_request = NULL): array {
    $form_state->set('request_id', $ruby_data_request?->id());
    if ($ruby_data_request && $this->records->canUndoErasure($ruby_data_request)) {
      $form['undo'] = [
        '#type' => 'details',
        '#title' => $this->t('Undo the erasure'),
        '#open' => TRUE,
      ];
      $form['undo']['what'] = [
        '#markup' => '<p>' . $this->t('Erased by mistake? This puts back the name, contact details, bookings, payments and family links. Possible until @date; after that the erasure is final.', [
          '@date' => date('j M Y', (int) $ruby_data_request->get('final_after')->value),
        ]) . '</p>',
      ];
      $form['undo']['reason'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Why the erasure is being undone'),
        '#rows' => 2,
      ];
      $form['undo']['go'] = [
        '#type' => 'submit',
        '#value' => $this->t('Undo the erasure'),
        '#name' => 'undo',
      ];
      return $form;
    }
    if (!$ruby_data_request || $ruby_data_request->get('status')->value !== 'open') {
      return $form;
    }
    $form['outcome'] = [
      '#type' => 'textarea',
      '#title' => $this->t('What was done'),
      '#description' => $this->t('For example "printed data summary handed over" or "surname corrected". Kept with the request.'),
      '#rows' => 3,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['done'] = ['#type' => 'submit', '#value' => $this->t('Mark done'), '#name' => 'done'];
    $form['actions']['refuse'] = ['#type' => 'submit', '#value' => $this->t('Refuse'), '#name' => 'refused'];
    if ($ruby_data_request->get('kind')->value === 'deletion') {
      $form['erase'] = [
        '#type' => 'details',
        '#title' => $this->t('Erase personal details'),
        '#open' => TRUE,
      ];
      $form['erase']['what'] = [
        '#markup' => '<p>' . $this->t("This removes the patient's name, mobile, email, year of birth and sex, and the names and contact details on their bookings and online payments. Family links are removed. Consultations, prescriptions and reports are kept, as the law requires, but no longer show who they belong to. For @days days it can be undone; after that it is final.", ['@days' => $this->records->eraseGraceDays()]) . '</p>',
      ];
      $form['erase']['confirm'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('I understand the patient asked for this and it becomes final after @days days.', ['@days' => $this->records->eraseGraceDays()]),
      ];
      $form['erase']['go'] = [
        '#type' => 'submit',
        '#value' => $this->t('Erase personal details now'),
        '#name' => 'erase',
        '#attributes' => ['class' => ['button--danger']],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $action = $form_state->getTriggeringElement()['#name'] ?? '';
    if ($action === 'erase' && !$form_state->getValue('confirm')) {
      $form_state->setErrorByName('confirm', $this->t('Tick that you understand what erasing does.'));
    }
    if ($action === 'undo' && trim((string) $form_state->getValue('reason')) === '') {
      $form_state->setErrorByName('reason', $this->t('Write why the erasure is being undone.'));
    }
    if ($action === 'refused' && trim((string) $form_state->getValue('outcome')) === '') {
      $form_state->setErrorByName('outcome', $this->t('Write why the request is refused.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $request = $this->records->storage('ruby_data_request')->load($form_state->get('request_id'));
    if (!$request instanceof DataRequest) {
      return;
    }
    $action = $form_state->getTriggeringElement()['#name'] ?? '';
    try {
      if ($action === 'undo') {
        $this->records->undoErasure($request, (string) $form_state->getValue('reason'));
        $this->messenger()->addStatus($this->t("The erasure was undone. The patient's details are back."));
      }
      elseif ($action === 'erase') {
        $counts = $this->records->erasePatient($request);
        $this->messenger()->addStatus($this->t('Personal details erased. Bookings cleared: @b, payments cleared: @p, family links removed: @f. It can be undone from this request for @days days.', [
          '@days' => $this->records->eraseGraceDays(),
          '@b' => $counts['bookings'],
          '@p' => $counts['payments'],
          '@f' => $counts['family'],
        ]));
      }
      elseif (in_array($action, ['done', 'refused'], TRUE)) {
        $this->records->closeRequest($request, $action, (string) $form_state->getValue('outcome'));
        $this->messenger()->addStatus($action === 'done' ? $this->t('Request marked done.') : $this->t('Request refused.'));
      }
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }
    $form_state->setRedirect('ruby_records.requests');
  }

}
