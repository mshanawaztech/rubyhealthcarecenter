<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\QueueManager;
use Drupal\ruby_records\Entity\FamilyLink;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Link a patient's family members, or remove a link.
 */
final class FamilyLinkForm extends FormBase {

  /**
   * The records manager.
   *
   * @var \Drupal\ruby_records\RecordsManager
   */
  protected $records;

  /**
   * The queue manager, for patient search.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_records\RecordsManager $records
   *   The records manager.
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue manager.
   */
  public function __construct(RecordsManager $records, QueueManager $queue) {
    $this->records = $records;
    $this->queue = $queue;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_records.manager'), $container->get('ruby_queue.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_records_family';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Patient $ruby_patient = NULL): array {
    $form_state->set('patient_id', $ruby_patient?->id());
    $family = $ruby_patient ? $this->records->familyFor($ruby_patient) : [];
    $form['current'] = [
      '#type' => 'details',
      '#title' => $this->t('Family of @name', ['@name' => $ruby_patient?->label()]),
      '#open' => TRUE,
    ];
    if (!$family) {
      $form['current']['none'] = ['#markup' => '<p>' . $this->t('No family members linked yet.') . '</p>'];
    }
    foreach ($family as $id => $member) {
      $form['current']['m' . $id] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rr-family-row']],
        'who' => [
          '#markup' => '<span>' . $this->t('@name, their @relation', [
            '@name' => $member['patient']->label(),
            '@relation' => mb_strtolower(FamilyLink::RELATIONS[$member['relation']] ?? 'family'),
          ]) . '</span> ',
        ],
        'remove' => [
          '#type' => 'submit',
          '#value' => $this->t('Remove link'),
          '#name' => 'remove_' . $id,
          '#limit_validation_errors' => [],
          '#submit' => ['::removeLink'],
          '#attributes' => ['class' => ['button--small']],
        ],
      ];
    }

    $removed = $ruby_patient ? $this->records->removedFamilyLinks($ruby_patient) : [];
    if ($removed) {
      $form['removed'] = [
        '#type' => 'details',
        '#title' => $this->t('Removed links (can be restored)'),
        '#open' => FALSE,
      ];
      foreach ($removed as $id => $link) {
        $first = $link->get('patient')->entity;
        $second = $link->get('relative')->entity;
        $form['removed']['r' . $id] = [
          '#type' => 'container',
          '#attributes' => ['class' => ['rr-family-row']],
          'who' => [
            '#markup' => '<span>' . $this->t('@a and @b, removed @date', [
              '@a' => $first?->label() ?? '',
              '@b' => $second?->label() ?? '',
              '@date' => date('j M Y', (int) $link->get('removed')->value),
            ]) . '</span> ',
          ],
          'restore' => [
            '#type' => 'submit',
            '#value' => $this->t('Restore'),
            '#name' => 'restore_' . $id,
            '#limit_validation_errors' => [],
            '#submit' => ['::restoreLink'],
            '#attributes' => ['class' => ['button--small']],
          ],
        ];
      }
    }

    $form['add'] = [
      '#type' => 'details',
      '#title' => $this->t('Link a family member'),
      '#open' => TRUE,
    ];
    $form['add']['query'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Find them by mobile number or name'),
      '#description' => $this->t("They must be registered as a patient first. A child is often registered with a parent's mobile number."),
    ];
    $form['add']['find'] = [
      '#type' => 'submit',
      '#value' => $this->t('Find'),
      '#name' => 'find',
      '#limit_validation_errors' => [['query']],
      '#submit' => ['::find'],
    ];
    $options = (array) $form_state->get('matches');
    if ($options) {
      $form['add']['relative'] = [
        '#type' => 'radios',
        '#title' => $this->t('Family member'),
        '#options' => $options,
        '#required' => TRUE,
      ];
      $form['add']['relation'] = [
        '#type' => 'select',
        '#title' => $this->t("They are @name's", ['@name' => $ruby_patient?->label()]),
        '#options' => FamilyLink::RELATIONS,
        '#required' => TRUE,
      ];
      $form['add']['link'] = ['#type' => 'submit', '#value' => $this->t('Link'), '#name' => 'link'];
    }
    elseif ($form_state->get('searched')) {
      $form['add']['nobody'] = ['#markup' => '<p>' . $this->t('No other patient found. Register them first with Add walk-in, then link them here.') . '</p>'];
    }
    return $form;
  }

  /**
   * Finds patients to link.
   */
  public function find(array &$form, FormStateInterface $form_state): void {
    $options = [];
    foreach ($this->queue->findPatients((string) $form_state->getValue('query')) as $patient) {
      if ((int) $patient->id() !== (int) $form_state->get('patient_id')) {
        $year = (int) $patient->get('birth_year')->value;
        $options[$patient->id()] = $patient->label() . ' · ' . $patient->maskedMobile() . ($year ? ' · ' . ((int) date('Y') - $year) . ' y' : '');
      }
    }
    $form_state->set('matches', $options)->set('searched', TRUE)->setRebuild();
  }

  /**
   * Removes one link.
   */
  public function removeLink(array &$form, FormStateInterface $form_state): void {
    $id = (int) substr((string) ($form_state->getTriggeringElement()['#name'] ?? ''), 7);
    $link = $this->records->storage('ruby_family_link')->load($id);
    if ($link instanceof FamilyLink) {
      $this->records->unlinkFamily($link);
      $this->messenger()->addStatus($this->t('Link removed. You can restore it under Removed links.'));
    }
  }

  /**
   * Restores one removed link.
   */
  public function restoreLink(array &$form, FormStateInterface $form_state): void {
    $id = (int) substr((string) ($form_state->getTriggeringElement()['#name'] ?? ''), 8);
    $link = $this->records->storage('ruby_family_link')->load($id);
    if ($link instanceof FamilyLink) {
      try {
        $this->records->restoreFamily($link);
        $this->messenger()->addStatus($this->t('Link restored.'));
      }
      catch (\RuntimeException $e) {
        $this->messenger()->addError($e->getMessage());
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->records->storage('ruby_patient');
    $patient = $storage->load($form_state->get('patient_id'));
    $relative = $storage->load($form_state->getValue('relative'));
    if (!$patient instanceof Patient || !$relative instanceof Patient) {
      return;
    }
    try {
      $this->records->linkFamily($patient, $relative, (string) $form_state->getValue('relation'));
      $this->messenger()->addStatus($this->t('Linked @name.', ['@name' => $relative->label()]));
      $form_state->set('matches', [])->set('searched', FALSE);
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }
  }

}
