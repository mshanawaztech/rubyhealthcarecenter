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
 * One application: details, CV, notes, stage, and the next steps.
 */
final class ApplicationForm extends FormBase {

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
    return 'ruby_careers_application';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Application $ruby_job_application = NULL): array {
    $app = $ruby_job_application;
    $form_state->set('application_id', $app->id());
    $form['#title'] = $this->t('@name: @job', ['@name' => $app->label(), '@job' => $app->job()?->label() ?? '']);
    $form['#attached']['library'][] = 'ruby_careers/careers';

    $details = [
      [$this->t('Stage'), Application::STAGES[$app->stage()] ?? $app->stage()],
      [$this->t('Mobile'), $app->get('mobile')->value],
      [$this->t('Email'), $app->get('email')->value],
      [$this->t('Qualifications'), $app->get('qualifications')->value],
      [
        $this->t('Council and registration'),
        trim($app->get('council')->value . ' ' . $app->get('registration_number')->value),
      ],
      [$this->t('Experience'), $this->t('@n years', ['@n' => (int) $app->get('experience_years')->value])],
      [$this->t('Applied'), $this->hiring->format((int) $app->get('created')->value, 'j M Y, g:i A')],
    ];
    if ($app->get('interview_at')->value) {
      $details[] = [
        $this->t('Interview'),
        $this->hiring->format((int) $app->get('interview_at')->value, 'D j M Y, g:i A') . ', ' . $app->get('interview_place')->value,
      ];
    }
    $checked = $app->get('registration_checked')->value;
    $details[] = [
      $this->t('Registration check'),
      $checked ? $this->t('Done @date by @who', [
        '@date' => $this->hiring->format((int) $checked, 'j M Y'),
        '@who' => $app->get('registration_checked_by')->entity?->getDisplayName() ?? '',
      ]) : $this->t('Not done yet'),
    ];
    $items = [];
    foreach ($details as [$label, $value]) {
      $items[] = ['#markup' => '<strong>' . $label . ':</strong> ' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8')];
    }
    $form['details'] = ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['rc-details']]];

    $form['cv'] = $app->get('cv')->target_id
      ? [
        '#type' => 'link',
        '#title' => $this->t('Download CV'),
        '#url' => Url::fromRoute('ruby_careers.cv', ['ruby_job_application' => $app->id()]),
        '#attributes' => ['class' => ['button']],
      ]
      : ['#markup' => '<p>' . $this->t('No CV on file (deleted after the keep period, or not given).') . '</p>'];

    if (trim((string) $app->get('cover_note')->value) !== '') {
      $form['cover'] = [
        '#type' => 'details',
        '#title' => $this->t('Note from the applicant'),
        '#open' => TRUE,
        'text' => ['#markup' => '<p>' . nl2br(htmlspecialchars((string) $app->get('cover_note')->value, ENT_QUOTES, 'UTF-8')) . '</p>'],
      ];
    }

    $form['next'] = ['#type' => 'container', '#attributes' => ['class' => ['rc-actions']]];
    $form['next']['interview'] = [
      '#type' => 'link',
      '#title' => $this->t('Invite to interview'),
      '#url' => Url::fromRoute('ruby_careers.interview', ['ruby_job_application' => $app->id()]),
      '#attributes' => ['class' => ['button']],
    ];
    $offer = $this->hiring->latestOffer($app);
    $form['next']['offer'] = [
      '#type' => 'link',
      '#title' => $offer ? $this->t('Offer letter (@status)', ['@status' => Offer::STATUSES[$offer->status()]]) : $this->t('Make an offer'),
      '#url' => Url::fromRoute('ruby_careers.offer', ['ruby_job_application' => $app->id()]),
      '#attributes' => ['class' => ['button']],
    ];
    if ($app->stage() === 'hired' && !$app->get('staff_account')->target_id && $this->currentUser()->hasPermission('administer users')) {
      $form['next']['login'] = [
        '#type' => 'link',
        '#title' => $this->t('Create staff login'),
        '#url' => Url::fromRoute('ruby_careers.login', ['ruby_job_application' => $app->id()]),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ];
    }
    elseif ($account = $app->get('staff_account')->entity) {
      $form['next']['login'] = ['#markup' => '<span>' . $this->t('Staff login: @name', ['@name' => $account->getAccountName()]) . '</span>'];
    }

    $form['update'] = ['#type' => 'details', '#title' => $this->t('Update'), '#open' => TRUE];
    $form['update']['stage'] = [
      '#type' => 'select',
      '#title' => $this->t('Stage'),
      '#options' => Application::STAGES,
      '#default_value' => $app->stage(),
    ];
    $form['update']['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Add a note'),
      '#rows' => 3,
      '#description' => $this->t('Kept with the application, dated and signed. Never shown to the applicant.'),
    ];
    if (!$checked) {
      $form['update']['registration'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Council registration checked (optional)'),
        '#description' => $this->t('If you have checked the registration on the council website, say how, for example "TSMC online register, active till 2029". Saving records who checked and when.'),
        '#maxlength' => 255,
      ];
    }
    $form['update']['actions'] = ['#type' => 'actions'];
    $form['update']['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];

    $form['notes'] = [
      '#type' => 'details',
      '#title' => $this->t('Notes and history'),
      '#open' => TRUE,
      'text' => [
        '#markup' => trim((string) $app->get('notes')->value) !== ''
          ? '<pre class="rc-notes">' . htmlspecialchars((string) $app->get('notes')->value, ENT_QUOTES, 'UTF-8') . '</pre>'
          : '<p>' . $this->t('No notes yet.') . '</p>',
      ],
    ];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $app = $this->hiring->storage('ruby_job_application')->load($form_state->get('application_id'));
    if (!$app instanceof Application) {
      return;
    }
    $registration = trim((string) $form_state->getValue('registration'));
    if ($registration !== '') {
      $this->hiring->markRegistrationChecked($app, $registration);
    }
    $this->hiring->setStage($app, (string) $form_state->getValue('stage'), (string) $form_state->getValue('note'));
    $this->messenger()->addStatus($this->t('Saved.'));
  }

}
