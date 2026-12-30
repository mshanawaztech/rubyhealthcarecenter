<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_records\Entity\LabOrder;
use Drupal\ruby_records\Entity\Partner;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Share an order with the partner the patient chose, withdraw it, or cancel.
 */
final class OrderManageForm extends FormBase {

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
    return 'ruby_records_order_manage';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?LabOrder $order = NULL): array {
    $form_state->set('order_id', $order?->id());
    $status = $order?->status() ?? '';
    $may_share = $this->currentUser()->hasPermission('share orders');
    if ($status === 'ordered' && $may_share) {
      $options = [];
      foreach ($this->records->partners((string) $order->get('kind')->value) as $partner) {
        $km = $partner->get('distance_km')->value;
        $options[$partner->id()] = $partner->label() . ($km !== NULL ? ' (' . $this->t('@km km', ['@km' => (float) $km]) . ')' : '');
      }
      $form['share'] = [
        '#type' => 'details',
        '#title' => $this->t('Share with a lab or X-ray centre'),
        '#open' => TRUE,
      ];
      if (!$options) {
        $form['share']['none'] = [
          '#markup' => '<p>' . $this->t('No partners are listed yet. The patient can take the printed order slip to any lab.') . '</p>',
        ];
      }
      else {
        $form['share']['partner'] = [
          '#type' => 'select',
          '#title' => $this->t('Where the patient wants the tests done'),
          '#description' => $this->t('Nearest first. Ask the patient; there is no recommended partner.'),
          '#options' => $options,
          '#empty_option' => $this->t('- Patient chooses -'),
        ];
        $form['share']['consent'] = [
          '#type' => 'checkbox',
          '#title' => $this->t('The patient agreed to share this order with this partner.'),
          '#description' => $this->t('The partner sees only the patient name and age, the tests, the instructions and the doctor\'s name and registration number.'),
        ];
        $form['share']['go'] = [
          '#type' => 'submit',
          '#value' => $this->t('Share the order'),
          '#name' => 'share',
        ];
      }
    }
    if ($status === 'shared' && $may_share) {
      $form['link'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Partner link (to copy if needed)'),
        '#default_value' => $this->records->partnerUrl($order)->toString(),
        '#attributes' => ['readonly' => 'readonly'],
      ];
      $form['revoke'] = [
        '#type' => 'submit',
        '#value' => $this->t('Withdraw the share'),
        '#name' => 'revoke',
        '#limit_validation_errors' => [],
        '#submit' => ['::submitForm'],
      ];
    }
    if (in_array($status, ['ordered', 'shared', 'opened'], TRUE) && $this->currentUser()->hasPermission('order tests')) {
      $form['cancel'] = [
        '#type' => 'submit',
        '#value' => $this->t('Cancel the order'),
        '#name' => 'cancel',
        '#limit_validation_errors' => [],
        '#submit' => ['::submitForm'],
        '#attributes' => ['class' => ['button--danger']],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (($form_state->getTriggeringElement()['#name'] ?? '') !== 'share') {
      return;
    }
    if (!$form_state->getValue('partner')) {
      $form_state->setErrorByName('partner', $this->t('Choose the partner the patient wants.'));
    }
    if (!$form_state->getValue('consent')) {
      $form_state->setErrorByName('consent', $this->t('Ask the patient first, then tick that they agreed.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $order = $this->records->storage('ruby_lab_order')->load($form_state->get('order_id'));
    if (!$order instanceof LabOrder) {
      return;
    }
    $action = $form_state->getTriggeringElement()['#name'] ?? '';
    try {
      if ($action === 'share') {
        $partner = $this->records->storage('ruby_partner')->load($form_state->getValue('partner'));
        if (!$partner instanceof Partner) {
          throw new \RuntimeException('That partner is no longer listed.');
        }
        $this->records->share($order, $partner, (bool) $form_state->getValue('consent'));
        $this->messenger()->addStatus($partner->get('email')->value
          ? $this->t('Shared with @p. They were emailed a private link.', ['@p' => $partner->label()])
          : $this->t('Shared with @p. They have no email on file: copy the link below and send it to them.', ['@p' => $partner->label()]));
      }
      elseif ($action === 'revoke' && $this->currentUser()->hasPermission('share orders')) {
        $this->records->revoke($order);
        $this->messenger()->addStatus($this->t('The share was withdrawn. The link no longer works.'));
      }
      elseif ($action === 'cancel' && $this->currentUser()->hasPermission('order tests')) {
        $this->records->cancel($order);
        $this->messenger()->addStatus($this->t('Order cancelled.'));
      }
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }
  }

}
