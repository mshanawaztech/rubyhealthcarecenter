<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ruby_careers\Entity\Application;
use Drupal\ruby_careers\Entity\Offer;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Offer terms, a preview of the letter, then send or withdraw.
 */
final class OfferForm extends FormBase {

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
    return 'ruby_careers_offer';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Application $ruby_job_application = NULL): array {
    $app = $ruby_job_application;
    $form_state->set('application_id', $app->id());
    $offer = $this->hiring->latestOffer($app);
    $form['#title'] = $this->t('Offer letter for @name', ['@name' => $app->label()]);
    $form['#attached']['library'][] = 'ruby_careers/careers';
    $form['#cache']['max-age'] = 0;

    if ($offer && $offer->status() !== 'draft' && $offer->status() !== 'withdrawn') {
      return $this->sentView($form, $offer);
    }
    $form_state->set('offer_id', $offer?->id());
    $value = fn(string $field, string $default = '') => $offer ? (string) $offer->get($field)->value : $default;
    $form['help'] = ['#markup' => '<p>' . $this->t('Fill in the terms and save to preview the letter. The letter text comes from the template in <a href=":url">Careers settings</a>; have it reviewed by your lawyer before the first offer.', [
      ':url' => Url::fromRoute('ruby_careers.settings')->toString(),
    ]) . '</p>'];
    $form['position'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Position'),
      '#default_value' => $value('position', $app->job()?->label() ?? ''),
      '#maxlength' => 120,
      '#required' => TRUE,
    ];
    $form['start_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Start date'),
      '#default_value' => $value('start_date'),
      '#required' => TRUE,
    ];
    $form['pay'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Pay'),
      '#default_value' => $value('pay'),
      '#placeholder' => $this->t('For example: ₹80,000 per month, fixed, paid by the 7th of the next month'),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['hours'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Working hours'),
      '#default_value' => $value('hours', (string) ($app->job()?->get('shift')->value ?? '')),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    $form['probation'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Probation'),
      '#default_value' => $value('probation', '3 months'),
      '#maxlength' => 120,
    ];
    $form['notice'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Notice period'),
      '#default_value' => $value('notice', '30 days from either side'),
      '#maxlength' => 120,
    ];
    $form['respond_by'] = [
      '#type' => 'date',
      '#title' => $this->t('Reply by'),
      '#default_value' => $value('respond_by'),
      '#required' => TRUE,
    ];
    $form['extra_terms'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Other terms (optional)'),
      '#default_value' => $value('extra_terms'),
      '#rows' => 4,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save and preview'),
      '#button_type' => 'primary',
    ];

    if ($offer) {
      $form['preview'] = [
        '#type' => 'details',
        '#title' => $this->t('Preview'),
        '#open' => TRUE,
        '#weight' => 50,
        'text' => ['#markup' => '<div class="rc-letter">' . nl2br(htmlspecialchars($this->hiring->letterText($offer, $app), ENT_QUOTES, 'UTF-8')) . '</div>'],
        'print' => [
          '#type' => 'link',
          '#title' => $this->t('Open on letterhead'),
          '#url' => Url::fromRoute('ruby_careers.offer_print', ['ruby_job_offer' => $offer->id()]),
          '#attributes' => ['class' => ['button'], 'target' => '_blank'],
        ],
      ];
      $form['actions']['send'] = [
        '#type' => 'submit',
        '#value' => $this->t('Send offer to @email', ['@email' => $app->get('email')->value]),
        '#submit' => ['::send'],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('respond_by') && $form_state->getValue('respond_by') < $this->hiring->today()) {
      $form_state->setErrorByName('respond_by', $this->t('Choose a reply date from today on.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $app = $this->application($form_state);
    $offer = $form_state->get('offer_id') ? $this->hiring->storage('ruby_job_offer')->load($form_state->get('offer_id')) : NULL;
    $this->hiring->saveDraft($app, $form_state->getValues(), $offer instanceof Offer ? $offer : NULL);
    $this->messenger()->addStatus($this->t('Draft saved. Check the preview, then send.'));
  }

  /**
   * Saves the latest terms and sends the offer.
   */
  public function send(array &$form, FormStateInterface $form_state): void {
    $app = $this->application($form_state);
    $offer = $this->hiring->storage('ruby_job_offer')->load($form_state->get('offer_id'));
    $offer = $this->hiring->saveDraft($app, $form_state->getValues(), $offer instanceof Offer ? $offer : NULL);
    $this->hiring->sendOffer($offer);
    $this->messenger()->addStatus($this->t('Offer sent to @email.', ['@email' => $app->get('email')->value]));
    $form_state->setRedirect('ruby_careers.application', ['ruby_job_application' => $app->id()]);
  }

  /**
   * A sent, accepted or declined offer: read-only, with print and withdraw.
   */
  private function sentView(array $form, Offer $offer): array {
    $status = '<strong>' . $this->t('Status: @status', ['@status' => Offer::STATUSES[$offer->status()]]) . '</strong>';
    if ($offer->get('sent_at')->value) {
      $sent = $this->hiring->format((int) $offer->get('sent_at')->value, 'j M Y');
      $status .= ' · ' . $this->t('sent @date', ['@date' => $sent]);
    }
    if ($offer->get('responded_at')->value) {
      $status .= ' · ' . $this->t('reply "@name" on @date', [
        '@name' => $offer->get('response_name')->value,
        '@date' => $this->hiring->format((int) $offer->get('responded_at')->value, 'j M Y, g:i A'),
      ]);
    }
    $form['status'] = ['#markup' => '<p>' . $status . '</p>'];
    $form['text'] = ['#markup' => '<div class="rc-letter">' . nl2br(htmlspecialchars((string) $offer->get('letter')->value, ENT_QUOTES, 'UTF-8')) . '</div>'];
    $form['print'] = [
      '#type' => 'link',
      '#title' => $this->t('Open on letterhead'),
      '#url' => Url::fromRoute('ruby_careers.offer_print', ['ruby_job_offer' => $offer->id()]),
      '#attributes' => ['class' => ['button'], 'target' => '_blank'],
    ];
    if ($offer->status() === 'sent') {
      $form['offer_id'] = ['#type' => 'value', '#value' => $offer->id()];
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['withdraw'] = [
        '#type' => 'submit',
        '#value' => $this->t('Withdraw offer'),
        '#submit' => ['::withdrawSent'],
        '#button_type' => 'danger',
      ];
    }
    return $form;
  }

  /**
   * Withdraws from the read-only view.
   */
  public function withdrawSent(array &$form, FormStateInterface $form_state): void {
    $offer = $this->hiring->storage('ruby_job_offer')->load($form_state->getValue('offer_id'));
    if ($offer instanceof Offer) {
      $this->hiring->withdrawOffer($offer);
      $this->messenger()->addStatus($this->t('Offer withdrawn. Its link no longer works. You can prepare a new one.'));
    }
  }

  /**
   * The application from form state.
   */
  private function application(FormStateInterface $form_state): Application {
    return $this->hiring->storage('ruby_job_application')->load($form_state->get('application_id'));
  }

}
