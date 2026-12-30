<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\ruby_careers\Entity\Application;
use Drupal\ruby_careers\Entity\JobPost;
use Drupal\ruby_careers\Entity\Offer;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Hiring screens for managers: pipeline, job posts, CVs and offer printing.
 */
final class HiringController extends ControllerBase {

  /**
   * The hiring manager.
   *
   * @var \Drupal\ruby_careers\HiringManager
   */
  protected $hiring;

  /**
   * The request stack, for the pipeline filters.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_careers\HiringManager $hiring
   *   The hiring manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(HiringManager $hiring, RequestStack $requestStack) {
    $this->hiring = $hiring;
    $this->requestStack = $requestStack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_careers.hiring'), $container->get('request_stack'));
  }

  /**
   * Applications by stage, filterable by job and stage.
   */
  public function pipeline(): array {
    $query = $this->requestStack->getCurrentRequest()->query;
    $stage = (string) $query->get('stage', 'active');
    $job_id = (int) $query->get('job', 0);
    $storage = $this->entityTypeManager()->getStorage('ruby_job_application');

    $counts = [];
    foreach (array_keys(Application::STAGES) as $key) {
      $q = $storage->getQuery()->accessCheck(FALSE)->condition('stage', $key)->count();
      if ($job_id) {
        $q->condition('job', $job_id);
      }
      $counts[$key] = (int) $q->execute();
    }
    $filters = [];
    $active = array_sum(array_intersect_key($counts, array_flip(['new', 'shortlisted', 'interview', 'offered'])));
    $filters[] = $this->filterLink($this->t('In progress (@n)', ['@n' => $active]), 'active', $job_id, $stage);
    foreach (Application::STAGES as $key => $label) {
      $filters[] = $this->filterLink($this->t('@label (@n)', ['@label' => $label, '@n' => $counts[$key]]), $key, $job_id, $stage);
    }
    $build['#attached']['library'][] = 'ruby_careers/careers';
    $build['#cache']['max-age'] = 0;
    $build['top'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rc-top']],
      'jobs' => [
        '#type' => 'link',
        '#title' => $this->t('Job posts'),
        '#url' => Url::fromRoute('ruby_careers.jobs'),
        '#attributes' => ['class' => ['button']],
      ],
      'add' => [
        '#type' => 'link',
        '#title' => $this->t('+ New job post'),
        '#url' => Url::fromRoute('ruby_careers.job_add'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
    ];
    $build['filters'] = ['#theme' => 'item_list', '#items' => $filters, '#attributes' => ['class' => ['rc-filters']]];

    $q = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 200);
    if ($stage === 'active') {
      $q->condition('stage', ['new', 'shortlisted', 'interview', 'offered'], 'IN');
    }
    elseif (isset(Application::STAGES[$stage])) {
      $q->condition('stage', $stage);
    }
    if ($job_id) {
      $q->condition('job', $job_id);
    }
    $rows = [];
    foreach ($storage->loadMultiple($q->execute()) as $application) {
      $rows[] = [
        [
          'data' => [
            '#type' => 'link',
            '#title' => $application->label(),
            '#url' => Url::fromRoute('ruby_careers.application', ['ruby_job_application' => $application->id()]),
          ],
        ],
        $application->job()?->label() ?? '',
        (string) $application->get('qualifications')->value,
        Application::STAGES[$application->stage()] ?? $application->stage(),
        $application->get('registration_checked')->value ? $this->t('Checked') : '',
        $this->hiring->format((int) $application->get('created')->value, 'j M Y'),
      ];
    }
    $build['list'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Applicant'),
        $this->t('Job'),
        $this->t('Qualifications'),
        $this->t('Stage'),
        $this->t('Registration'),
        $this->t('Applied'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No applications here.'),
    ];
    return $build;
  }

  /**
   * Job posts with status and application counts.
   */
  public function jobs(): array {
    $storage = $this->entityTypeManager()->getStorage('ruby_job');
    $apps = $this->entityTypeManager()->getStorage('ruby_job_application');
    $rows = [];
    foreach ($storage->loadMultiple($storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->execute()) as $job) {
      $count = (int) $apps->getQuery()->accessCheck(FALSE)->condition('job', $job->id())->count()->execute();
      $links = [
        'edit' => [
          'title' => $this->t('Edit'),
          'url' => Url::fromRoute('ruby_careers.job_edit', ['ruby_job' => $job->id()]),
        ],
        'apps' => [
          'title' => $this->t('Applications'),
          'url' => Url::fromRoute('ruby_careers.pipeline', [], ['query' => ['job' => $job->id(), 'stage' => 'all']]),
        ],
      ];
      if ($job->get('status')->value === 'open') {
        $links['view'] = [
          'title' => $this->t('View on website'),
          'url' => Url::fromRoute('ruby_careers.job', ['ruby_job' => $job->id()]),
        ];
      }
      $rows[] = [
        $job->label(),
        JobPost::ROLES[$job->get('role_type')->value] ?? '',
        JobPost::STATUSES[$job->get('status')->value] ?? '',
        (string) ($job->get('closes')->value ?: '—'),
        $count,
        ['data' => ['#type' => 'operations', '#links' => $links]],
      ];
    }
    $build['add'] = [
      '#type' => 'link',
      '#title' => $this->t('+ New job post'),
      '#url' => Url::fromRoute('ruby_careers.job_add'),
      '#attributes' => ['class' => ['button', 'button--primary']],
    ];
    $build['list'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Job'),
        $this->t('Role'),
        $this->t('Status'),
        $this->t('Closes'),
        $this->t('Applications'),
        $this->t('Operations'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No job posts yet.'),
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * Downloads an applicant's CV.
   */
  public function cv(Application $ruby_job_application): BinaryFileResponse {
    $file = $ruby_job_application->get('cv')->entity;
    if (!$file instanceof FileInterface || !file_exists($file->getFileUri())) {
      throw new NotFoundHttpException();
    }
    $response = new BinaryFileResponse($file->getFileUri(), 200, [
      'Content-Type' => 'application/octet-stream',
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'private, no-store',
    ]);
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $ruby_job_application->label() . '-CV.' . pathinfo($file->getFilename(), PATHINFO_EXTENSION)) ?? 'CV';
    $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name);
    return $response;
  }

  /**
   * The offer letter on the clinic letterhead, ready to print.
   */
  public function printOffer(Offer $ruby_job_offer): Response {
    $application = $ruby_job_offer->application();
    $letter = $ruby_job_offer->status() === 'draft' && $application
      ? $this->hiring->letterText($ruby_job_offer, $application)
      : (string) $ruby_job_offer->get('letter')->value;
    $date = (int) ($ruby_job_offer->get('sent_at')->value ?: $ruby_job_offer->get('created')->value);
    $html = self::letterhead(
      $this->config('ruby_site.settings')->get('address') ?? '',
      implode(' · ', array_filter([
        (string) $this->config('ruby_site.settings')->get('phone'),
        (string) $this->config('ruby_site.settings')->get('email'),
      ])),
      $this->hiring->format($date, 'j F Y'),
      $letter,
      $this->replyLine($ruby_job_offer),
      Url::fromRoute('ruby_careers.application', ['ruby_job_application' => $application?->id() ?? 0])->toString(),
    );
    return new Response($html, 200, [
      'Content-Type' => 'text/html; charset=utf-8',
      'Cache-Control' => 'no-store, private',
      'X-Robots-Tag' => 'noindex, nofollow',
    ]);
  }

  /**
   * A full letter page on the clinic letterhead.
   */
  public static function letterhead(string $address, string $contact, string $date, string $letter, string $footer, string $back = ''): string {
    $body = '';
    foreach (preg_split("/\n{2,}/", trim($letter)) ?: [] as $paragraph) {
      $body .= '<p>' . nl2br(Html::escape($paragraph)) . '</p>';
    }
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">'
      . '<title>Offer letter · Ruby Health Care Center</title><style>'
      . '@page { size: A4; margin: 18mm; } body { font: 11pt/1.55 Georgia, serif; color: #1d1f24; max-width: 720px; margin: 2rem auto; padding: 0 1rem; }'
      . 'header { border-bottom: 2px solid #0b6f72; padding-bottom: 0.6rem; margin-bottom: 1.4rem; } header h1 { margin: 0; color: #9b1c31; font-size: 20pt; }'
      . 'header p { margin: 0.1rem 0; font-size: 9.5pt; color: #555; } .date { text-align: right; } footer { margin-top: 2rem; font-size: 9.5pt; color: #555; border-top: 1px solid #ddd; padding-top: 0.5rem; }'
      . 'nav { margin-bottom: 1rem; font-family: sans-serif; } @media print { nav { display: none; } body { margin: 0; } }'
      . '</style></head><body>'
      . '<nav><button type="button" onclick="window.print()">Print or save as PDF</button>' . ($back !== '' ? ' <a href="' . Html::escape($back) . '">Back</a>' : '') . '</nav>'
      . '<header><h1>Ruby Health Care Center</h1><p>' . Html::escape($address) . '</p>' . ($contact !== '' ? '<p>' . Html::escape($contact) . '</p>' : '') . '</header>'
      . '<p class="date">' . Html::escape($date) . '</p>' . $body
      . ($footer !== '' ? '<footer>' . Html::escape($footer) . '</footer>' : '')
      . '</body></html>';
  }

  /**
   * The reply line under a letter.
   */
  private function replyLine(Offer $offer): string {
    return match ($offer->status()) {
      'accepted', 'declined' => sprintf(
        '%s online by "%s" on %s.',
        $offer->status() === 'accepted' ? 'Accepted' : 'Declined',
        $offer->get('response_name')->value,
        $this->hiring->format((int) $offer->get('responded_at')->value, 'j F Y, g:i A'),
      ),
      'draft' => 'Draft: not sent yet.',
      'withdrawn' => 'Withdrawn.',
      default => '',
    };
  }

  /**
   * A stage filter link.
   */
  private function filterLink($label, string $stage, int $job_id, string $current): array {
    $query = ['stage' => $stage] + ($job_id ? ['job' => $job_id] : []);
    return [
      '#type' => 'link',
      '#title' => $label,
      '#url' => Url::fromRoute('ruby_careers.pipeline', [], ['query' => $query]),
      '#attributes' => ['class' => $stage === $current ? ['is-active'] : []],
    ];
  }

}
