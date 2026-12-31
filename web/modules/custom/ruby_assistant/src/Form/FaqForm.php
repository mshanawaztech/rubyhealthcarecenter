<?php

declare(strict_types=1);

namespace Drupal\ruby_assistant\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_assistant\Assistant;
use Drupal\ruby_assistant\Entity\Faq;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Add or edit an approved answer. Answers are hidden, never deleted.
 */
final class FaqForm extends FormBase {

  /**
   * The assistant.
   *
   * @var \Drupal\ruby_assistant\Assistant
   */
  protected $assistant;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_assistant\Assistant $assistant
   *   The assistant.
   */
  public function __construct(Assistant $assistant) {
    $this->assistant = $assistant;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_assistant.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_assistant_faq';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Faq $ruby_faq = NULL): array {
    $form_state->set('faq_id', $ruby_faq?->id());
    $prefill = (string) $this->getRequest()->query->get('question', '');
    $form['question'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Question'),
      '#description' => $this->t('As a patient would ask it. Shown as a button on the Ask Ruby page.'),
      '#required' => TRUE,
      '#maxlength' => 200,
      '#default_value' => $ruby_faq ? $ruby_faq->get('question')->value : mb_substr($prefill, 0, 200),
    ];
    $form['keywords'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Words people might use'),
      '#description' => $this->t('Comma-separated, for example: timing, hours, open, close. Each one found in a question counts strongly.'),
      '#maxlength' => 500,
      '#default_value' => $ruby_faq?->get('keywords')->value,
    ];
    $form['answer'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Approved answer'),
      '#description' => $this->t('Plain text. You can use [address], [phone], [whatsapp], [email], [hours], [fee] and [book]; they fill in from Clinic details and Ask Ruby settings, and the answer stays hidden until they are filled in. Never give medical advice, doses or diagnoses here.'),
      '#required' => TRUE,
      '#rows' => 5,
      '#default_value' => $ruby_faq?->get('answer')->value,
    ];
    $form['weight'] = [
      '#type' => 'number',
      '#title' => $this->t('Order'),
      '#description' => $this->t('Lower numbers show first among the common questions.'),
      '#default_value' => $ruby_faq ? (int) $ruby_faq->get('weight')->value : 50,
    ];
    $form['published'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Approved and shown'),
      '#description' => $this->t('Untick to hide this answer. It is kept and can be shown again.'),
      '#default_value' => $ruby_faq ? (bool) $ruby_faq->get('published')->value : TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->assistant->storage('ruby_faq');
    $faq = $form_state->get('faq_id') ? $storage->load($form_state->get('faq_id')) : $storage->create();
    foreach (['question', 'keywords', 'answer', 'weight', 'published'] as $field) {
      $faq->set($field, $form_state->getValue($field));
    }
    $faq->save();
    $this->messenger()->addStatus($this->t('Saved.'));
    $form_state->setRedirect('ruby_assistant.faqs');
  }

}
