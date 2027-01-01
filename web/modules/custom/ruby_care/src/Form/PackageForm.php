<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_care\Entity\Package;

/**
 * Adds or changes a check-up package.
 */
final class PackageForm extends CareFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_care_package';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Package $ruby_package = NULL): array {
    $form_state->set('package', $ruby_package?->id());
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#default_value' => $ruby_package?->label(),
      '#maxlength' => 80,
      '#required' => TRUE,
    ];
    $form['summary'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Who it is for'),
      '#default_value' => $ruby_package?->get('summary')->value,
      '#maxlength' => 200,
      '#description' => $this->t('For example: Adults over 40 who want a yearly check.'),
    ];
    $form['includes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('What is included'),
      '#default_value' => $ruby_package?->get('includes')->value,
      '#description' => $this->t('One item per line, for example: Doctor consultation, Fasting blood sugar, HbA1c, Lipid profile. Ask the doctor to check the list.'),
      '#required' => TRUE,
    ];
    $form['price'] = [
      '#type' => 'number',
      '#title' => $this->t('Price (₹)'),
      '#min' => 1,
      '#step' => 1,
      '#default_value' => $ruby_package ? (int) $ruby_package->get('price')->value : NULL,
      '#required' => TRUE,
    ];
    $form['weight'] = [
      '#type' => 'number',
      '#title' => $this->t('Order on the page'),
      '#default_value' => (int) ($ruby_package?->get('weight')->value ?? 0),
      '#description' => $this->t('Smaller numbers show first.'),
    ];
    $form['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show on the website and booking form'),
      '#default_value' => $ruby_package ? (bool) $ruby_package->get('active')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save'), '#button_type' => 'primary'];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = $form_state->get('package');
    $package = $id ? $this->entityTypeManager->getStorage('ruby_package')->load($id) : Package::create();
    foreach (['label', 'summary', 'includes', 'price', 'weight', 'active'] as $key) {
      $package->set($key, $form_state->getValue($key));
    }
    $package->save();
    $this->messenger()->addStatus($this->t('Package saved. Prices already booked stay as they were.'));
    $form_state->setRedirect('ruby_care.package_admin');
  }

}
