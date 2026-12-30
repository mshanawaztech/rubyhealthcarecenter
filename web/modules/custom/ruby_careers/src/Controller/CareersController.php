<?php

declare(strict_types=1);

namespace Drupal\ruby_careers\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_careers\Entity\JobPost;
use Drupal\ruby_careers\Form\ApplyForm;
use Drupal\ruby_careers\HiringManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Public careers page and job pages with the application form.
 */
final class CareersController extends ControllerBase {

  /**
   * The hiring manager.
   *
   * @var \Drupal\ruby_careers\HiringManager
   */
  protected $hiring;

  /**
   * Constructs the controller.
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
   * Open jobs.
   */
  public function list(): array {
    $build = self::page([]);
    $build['intro'] = ['#markup' => '<p>' . $this->t('Join a small, friendly OPD clinic in Gachibowli, Hyderabad. We care about patients, punctuality and kindness.') . '</p>'];
    $items = [];
    foreach ($this->hiring->openJobs() as $job) {
      $meta = array_filter([
        JobPost::EMPLOYMENT[$job->get('employment_type')->value] ?? '',
        (string) $job->get('shift')->value,
      ]);
      $url = Url::fromRoute('ruby_careers.job', ['ruby_job' => $job->id()])->toString();
      $title = htmlspecialchars($job->label(), ENT_QUOTES, 'UTF-8');
      $line = htmlspecialchars(implode(' · ', $meta), ENT_QUOTES, 'UTF-8');
      $items[] = ['#markup' => '<a href="' . $url . '"><strong>' . $title . '</strong></a><br><span class="rc-meta">' . $line . '</span>'];
    }
    $build['jobs'] = [
      '#theme' => 'item_list',
      '#items' => $items,
      '#empty' => $this->t('No openings right now. You are welcome to email your CV to the clinic.'),
      '#attributes' => ['class' => ['rc-jobs']],
    ];
    return $build;
  }

  /**
   * One job, with Google job markup and the application form.
   */
  public function job(JobPost $ruby_job): array {
    $build = self::page([]);
    $meta = array_filter([
      JobPost::EMPLOYMENT[$ruby_job->get('employment_type')->value] ?? '',
      (string) $ruby_job->get('shift')->value,
      (string) $ruby_job->get('salary_note')->value,
    ]);
    $build['meta'] = ['#markup' => '<p class="rc-meta">' . htmlspecialchars(implode(' · ', $meta), ENT_QUOTES, 'UTF-8') . '</p>'];
    foreach (['description' => $this->t('About the job'), 'requirements' => $this->t('What we need')] as $field => $heading) {
      $text = trim((string) $ruby_job->get($field)->value);
      if ($text !== '') {
        $build[$field] = ['#markup' => '<h2>' . $heading . '</h2><p>' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</p>'];
      }
    }
    if ($ruby_job->isOpen($this->hiring->today())) {
      $build['#attached']['html_head'][] = [
        [
          '#tag' => 'script',
          '#attributes' => ['type' => 'application/ld+json'],
          '#value' => Json::encode($this->schema($ruby_job)),
        ],
        'ruby_careers_job_posting',
      ];
      $build['apply_heading'] = ['#markup' => '<h2>' . $this->t('Apply') . '</h2>'];
      $build['apply'] = $this->formBuilder()->getForm(ApplyForm::class, $ruby_job);
    }
    else {
      $build['closed'] = ['#markup' => '<p>' . $this->t('This job is not taking applications.') . '</p>'];
    }
    return $build;
  }

  /**
   * The job title as the page title.
   */
  public function jobTitle(JobPost $ruby_job): string {
    return $ruby_job->label();
  }

  /**
   * Wraps a public careers page.
   */
  public static function page(array $build): array {
    $build['#attached']['library'][] = 'ruby_careers/careers';
    $build['#prefix'] = '<div class="rc-page">';
    $build['#suffix'] = '</div>';
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * Schema.org JobPosting for Google job search.
   */
  private function schema(JobPost $job): array {
    $site = $this->config('ruby_site.settings');
    $description = trim($job->get('description')->value . "\n\n" . $job->get('requirements')->value);
    $schema = [
      '@context' => 'https://schema.org',
      '@type' => 'JobPosting',
      'title' => $job->label(),
      'description' => nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')),
      'datePosted' => $this->hiring->format((int) $job->get('created')->value, 'Y-m-d'),
      'employmentType' => $job->get('employment_type')->value,
      'hiringOrganization' => [
        '@type' => 'Organization',
        'name' => 'Ruby Health Care Center',
        'sameAs' => Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(),
      ],
      'jobLocation' => [
        '@type' => 'Place',
        'address' => [
          '@type' => 'PostalAddress',
          'streetAddress' => (string) ($site->get('address') ?: '2-76/7/A, C. Anjaiah Nagar, Gachibowli'),
          'addressLocality' => 'Hyderabad',
          'addressRegion' => 'Telangana',
          'postalCode' => '500032',
          'addressCountry' => 'IN',
        ],
      ],
      'directApply' => TRUE,
    ];
    if ($job->get('closes')->value) {
      $schema['validThrough'] = $job->get('closes')->value . 'T23:59:59+05:30';
    }
    return $schema;
  }

}
