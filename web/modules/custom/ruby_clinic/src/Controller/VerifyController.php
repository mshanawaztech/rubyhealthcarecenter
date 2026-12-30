<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Confirms that a printed prescription was issued by the clinic.
 *
 * Shows who issued it and when, and the patient's initials. Never the
 * diagnosis, medicines or any other medical detail.
 */
final class VerifyController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly ClinicalRecords $records,
    private readonly DateFormatterInterface $dates,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_clinic.records'),
      $container->get('date.formatter'),
      $container->get('request_stack'),
    );
  }

  /**
   * The check page.
   */
  public function page(Consultation $ruby_consultation, string $token): array {
    $ip = (string) $this->requestStack->getCurrentRequest()?->getClientIp();
    if (!$this->records->verifyAllowed($ip)) {
      throw new TooManyRequestsHttpException(3600, 'Too many checks. Please try again later.');
    }
    $build = [
      '#cache' => ['max-age' => 0],
      '#attached' => [
        'html_head' => [[
          ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
          'ruby_clinic_verify_noindex',
        ]],
      ],
    ];
    if (!$this->records->isGenuine($ruby_consultation, $token)) {
      $this->getLogger('ruby_clinic')->notice('Prescription check failed for consultation @id.', ['@id' => $ruby_consultation->id()]);
      $build['result'] = [
        '#markup' => '<div class="messages messages--error"><p><strong>' . $this->t('This prescription could not be verified.') . '</strong></p><p>'
          . $this->t('The code does not match a prescription issued by Ruby Health Care Center. Please call the clinic to check.') . '</p></div>',
      ];
      return $build;
    }
    $doctor = $this->records->doctorDetails((int) $ruby_consultation->get('doctor')->target_id);
    $patient = $ruby_consultation->get('patient')->entity;
    $initials = '';
    if ($patient) {
      foreach (['first_name', 'last_name'] as $field) {
        $name = trim((string) $patient->get($field)->value);
        $initials .= $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) . '. ' : '';
      }
    }
    $issued = $this->dates->format((int) $ruby_consultation->get('finished')->value, 'custom', 'j F Y', QueueManager::TIMEZONE);
    $items = [
      $this->t('Issued on: @date', ['@date' => $issued]),
      $this->t('Doctor: @name', ['@name' => $doctor['name']]),
    ];
    if ($doctor['qualifications'] !== '') {
      $items[] = $this->t('Qualifications: @q', ['@q' => $doctor['qualifications']]);
    }
    if ($doctor['registration'] !== '') {
      $items[] = $this->t('Medical registration number: @r', ['@r' => $doctor['registration']]);
    }
    if (trim($initials) !== '') {
      $items[] = $this->t('Patient initials: @i', ['@i' => trim($initials)]);
    }
    if (trim((string) $ruby_consultation->get('corrections')->value) !== '') {
      $items[] = $this->t('The doctor added a dated correction after issuing it. Ask the patient for the latest printout.');
    }
    $this->getLogger('ruby_clinic')->info('Prescription @id checked and confirmed.', ['@id' => $ruby_consultation->id()]);
    $build['result'] = [
      '#markup' => '<div class="messages messages--status"><p><strong>' . $this->t('This prescription is genuine.') . '</strong></p><p>'
        . $this->t('It was issued by Ruby Health Care Center, Gachibowli, Hyderabad.') . '</p></div>',
    ];
    $build['details'] = ['#theme' => 'item_list', '#items' => $items];
    $build['note'] = [
      '#markup' => '<p>' . $this->t('This page confirms who issued the prescription and when. It never shows medical details. Compare the doctor and date with the printout.') . '</p>',
    ];
    return $build;
  }

}
