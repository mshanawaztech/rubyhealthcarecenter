<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\ruby_careers\Controller\CareersController;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The applicant reads the offer and accepts or declines by typing their name.
 */
final class OfferReplyForm extends FormBase {

  /**
   * The hiring manager.
   *
   * @var \Drupal\ruby_careers\HiringManager
   */
  protected $hiring;

  /**
   * Constructs the form.
   *
   * @param \Drupal\ruby_careers\HiringManager $hiring
   *   The hiring manager.
   */
  public function __construct(HiringManager $hiring) {
    $this->hiring = $hiring;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_careers.hiring'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ruby_careers_offer_reply';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $token = ''): array {
    $offer = $this->hiring->offerByToken($token);
    if (!$offer || $offer->status() === 'draft' || $offer->status() === 'withdrawn') {
      throw new NotFoundHttpException();
    }
    $form_state->set('token', $token);
    $form['#attributes']['class'][] = 'rc-page';
    $form['#attached']['html_head'][] = [
      ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
      'ruby_careers_noindex',
    ];
    $form['date'] = ['#markup' => '<p class="rc-meta">' . $this->hiring->format((int) $offer->get('sent_at')->value, 'j F Y') . '</p>'];
    $form['letter'] = ['#markup' => '<div class="rc-letter">' . nl2br(htmlspecialchars((string) $offer->get('letter')->value, ENT_QUOTES, 'UTF-8')) . '</div>'];
    $form['print'] = ['#markup' => '<p class="rc-meta">' . $this->t('To keep a copy, use your browser\'s Print and choose "Save as PDF".') . '</p>'];
    if ($offer->status() !== 'sent') {
      $form['done'] = ['#markup' => '<p><strong>' . $this->t('You @answer this offer on @date. Thank you.', [
        '@answer' => $offer->status() === 'accepted' ? $this->t('accepted') : $this->t('declined'),
        '@date' => $this->hiring->format((int) $offer->get('responded_at')->value, 'j F Y'),
      ]) . '</strong></p>'];
      return CareersController::page($form);
    }
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Type your full name to reply'),
      '#description' => $this->t('This records your reply with today\'s date.'),
      '#maxlength' => 120,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['accept'] = [
      '#type' => 'submit',
      '#value' => $this->t('Accept offer'),
      '#button_type' => 'primary',
      '#name' => 'accept',
    ];
    $form['actions']['decline'] = ['#type' => 'submit', '#value' => $this->t('Decline'), '#name' => 'decline'];
    return CareersController::page($form);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $offer = $this->hiring->offerByToken((string) $form_state->get('token'));
    $accept = ($form_state->getTriggeringElement()['#name'] ?? '') === 'accept';
    if (!$offer) {
      return;
    }
    try {
      $this->hiring->respond($offer, $accept, (string) $form_state->getValue('name'), (string) $this->getRequest()->getClientIp());
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      return;
    }
    $this->messenger()->addStatus($accept
      ? $this->t('Thank you, and welcome to Ruby Health Care Center. We will contact you about your first day.')
      : $this->t('Thank you for letting us know. We wish you all the best.'));
  }

}
