<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_records\Entity\Report;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * A doctor marks a report reviewed, with an optional note.
 */
final class ReviewForm extends FormBase {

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
    return 'ruby_records_review';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Report $ruby_report = NULL): array {
    $form_state->set('report_id', $ruby_report?->id());
    if ($ruby_report?->get('reviewed')->value) {
      $form['done'] = ['#markup' => '<p>' . $this->t('Reviewed.') . '</p>'];
      return $form;
    }
    $form['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Review note (optional)'),
      '#rows' => 2,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Mark reviewed')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $report = $this->records->storage('ruby_report')->load($form_state->get('report_id'));
    if ($report instanceof Report) {
      $this->records->review($report, (string) $form_state->getValue('note'));
      $this->messenger()->addStatus($this->t('Marked reviewed.'));
      $form_state->setRedirect('ruby_records.results');
    }
  }

}
