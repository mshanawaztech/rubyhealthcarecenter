<?php

declare(strict_types=1);

namespace Drupal\ruby_engage\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_engage\Engagement;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A patient rates their visit privately; one answer per visit.
 */
final class FeedbackForm extends FormBase {

  /**
   * The engagement service.
   *
   * @var \Drupal\ruby_engage\Engagement
   */
  protected $engagement;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_engage\Engagement $engagement
   *   The engagement service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(Engagement $engagement, EntityTypeManagerInterface $entity_type_manager) {
    $this->engagement = $engagement;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_engage.engagement'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_engage_feedback';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $token = ''): array {
    $visit = $this->engagement->visitFor('feedback', $token);
    if (!$visit) {
      throw new NotFoundHttpException();
    }
    $form_state->set('visit_id', $visit->id());
    $form['#cache']['max-age'] = 0;
    $review = (string) $this->engagement->settings()->get('google_review_url');
    $given = $this->entityTypeManager->getStorage('ruby_feedback')->loadByProperties(['visit' => $visit->id()]);
    if ($given || $form_state->get('done')) {
      $form['thanks'] = ['#markup' => '<p>' . $this->t('Thank you. Your feedback goes only to the clinic owners.') . '</p>'];
      if ($review !== '') {
        $form['review'] = [
          '#type' => 'link',
          '#title' => $this->t('Leave a review on Google'),
          '#url' => Url::fromUri($review),
          '#attributes' => ['class' => ['button'], 'target' => '_blank', 'rel' => 'noopener'],
        ];
      }
      return $form;
    }
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('This goes only to the clinic owners, not to the doctor or reception, and is never published. Please do not write medical details here; for anything about your health, contact the clinic.') . '</p>',
    ];
    $form['rating'] = [
      '#type' => 'radios',
      '#title' => $this->t('How was your visit?'),
      '#options' => [
        5 => $this->t('5 · Excellent'),
        4 => $this->t('4 · Good'),
        3 => $this->t('3 · Okay'),
        2 => $this->t('2 · Poor'),
        1 => $this->t('1 · Very poor'),
      ],
      '#required' => TRUE,
    ];
    $form['comment'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Anything we should know? (optional)'),
      '#rows' => 3,
      '#maxlength' => 1000,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send'),
      '#button_type' => 'primary',
    ];
    if ($review !== '') {
      $form['review'] = [
        '#markup' => '<p>' . $this->t('You can also <a href=":url" target="_blank" rel="noopener">leave a review on Google</a>.', [':url' => $review]) . '</p>',
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!in_array((int) $form_state->getValue('rating'), [1, 2, 3, 4, 5], TRUE)) {
      $form_state->setErrorByName('rating', $this->t('Please choose a rating.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->entityTypeManager->getStorage('ruby_feedback');
    $visit_id = $form_state->get('visit_id');
    if (!$storage->loadByProperties(['visit' => $visit_id])) {
      $storage->create([
        'visit' => $visit_id,
        'rating' => (int) $form_state->getValue('rating'),
        'comment' => trim(mb_substr((string) $form_state->getValue('comment'), 0, 1000)),
      ])->save();
    }
    $form_state->set('done', TRUE);
    $form_state->setRebuild();
  }

}
