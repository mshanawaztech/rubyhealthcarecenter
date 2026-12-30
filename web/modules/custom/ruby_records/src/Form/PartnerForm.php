<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_records\Entity\Partner;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Add or edit a lab, X-ray centre or pharmacy.
 */
final class PartnerForm extends FormBase {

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
    return 'ruby_records_partner';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Partner $ruby_partner = NULL): array {
    $form_state->set('partner_id', $ruby_partner?->id());
    $value = fn(string $field) => $ruby_partner?->get($field)->value;
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#required' => TRUE,
      '#maxlength' => 120,
      '#default_value' => $value('name'),
    ];
    $form['kind'] = [
      '#type' => 'select',
      '#title' => $this->t('Kind'),
      '#options' => Partner::KINDS,
      '#required' => TRUE,
      '#default_value' => $value('kind'),
    ];
    $form['address'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Address'),
      '#maxlength' => 255,
      '#default_value' => $value('address'),
    ];
    $form['phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Phone'),
      '#maxlength' => 20,
      '#default_value' => $value('phone'),
    ];
    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email for order links'),
      '#description' => $this->t('Order links go here. Without one, staff copy the link and send it.'),
      '#default_value' => $value('email'),
    ];
    $form['distance_km'] = [
      '#type' => 'number',
      '#title' => $this->t('Distance from the clinic (km)'),
      '#min' => 0,
      '#max' => 999,
      '#step' => 0.1,
      '#default_value' => $value('distance_km'),
    ];
    $form['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Active'),
      '#default_value' => $ruby_partner ? (bool) $value('active') : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->records->storage('ruby_partner');
    $partner = $form_state->get('partner_id') ? $storage->load($form_state->get('partner_id')) : $storage->create();
    foreach (['name', 'kind', 'address', 'phone', 'email', 'active'] as $field) {
      $partner->set($field, $form_state->getValue($field));
    }
    $km = $form_state->getValue('distance_km');
    $partner->set('distance_km', $km === '' || $km === NULL ? NULL : $km);
    $partner->save();
    $this->records->log(NULL, 'partner saved', (string) $partner->label());
    $this->messenger()->addStatus($this->t('Saved @name.', ['@name' => $partner->label()]));
    $form_state->setRedirect('ruby_records.partners');
  }

}
