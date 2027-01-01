<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_queue\Entity\Patient;
use Drupal\ruby_queue\QueueManager;
use Drupal\ruby_records\Entity\DataRequest;
use Drupal\ruby_records\Entity\FamilyLink;
use Drupal\ruby_records\Entity\LabOrder;
use Drupal\ruby_records\Entity\Partner;
use Drupal\ruby_records\Entity\Report;
use Drupal\ruby_records\Form\DataRequestHandleForm;
use Drupal\ruby_records\Form\OrderManageForm;
use Drupal\ruby_records\Form\ReviewForm;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Staff screens: patients, orders, results inbox, reports, partners, log.
 */
final class RecordsController extends ControllerBase {

  /**
   * Sex labels, as the patient record stores them.
   */
  private const SEXES = ['f' => 'Female', 'm' => 'Male', 'o' => 'Other'];

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly RecordsManager $records,
    private readonly QueueManager $queue,
    private readonly ClinicalRecords $clinical,
    private readonly DateFormatterInterface $dates,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ruby_records.manager'),
      $container->get('ruby_queue.manager'),
      $container->get('ruby_clinic.records'),
      $container->get('date.formatter'),
      $container->get('request_stack'),
    );
  }

  /**
   * Finds a patient by mobile number or name.
   */
  public function patients(): array {
    $query = trim((string) $this->requestStack->getCurrentRequest()?->query->get('q', ''));
    $build = [
      '#attached' => ['library' => ['ruby_records/records']],
      '#cache' => ['max-age' => 0],
    ];
    $build['search'] = [
      '#type' => 'html_tag',
      '#tag' => 'form',
      '#attributes' => ['method' => 'get', 'class' => ['rr-search']],
      'q' => [
        '#type' => 'html_tag',
        '#tag' => 'input',
        '#attributes' => [
          'type' => 'search',
          'name' => 'q',
          'value' => $query,
          'placeholder' => (string) $this->t('Mobile number or name'),
          'aria-label' => (string) $this->t('Mobile number or name'),
          'autofocus' => 'autofocus',
        ],
      ],
      'go' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $this->t('Find'),
        '#attributes' => ['type' => 'submit', 'class' => ['button']],
      ],
    ];
    if ($query === '') {
      return $build;
    }
    $rows = [];
    foreach ($this->queue->findPatients($query) as $patient) {
      $year = (int) $patient->get('birth_year')->value;
      $rows[] = [
        Link::createFromRoute($patient->label(), 'ruby_records.patient', ['ruby_patient' => $patient->id()]),
        $patient->get('mobile')->value,
        $year ? ((int) date('Y') - $year) : '',
        $patient->get('sex')->value ? strtoupper((string) $patient->get('sex')->value) : '',
      ];
    }
    $build['results'] = [
      '#type' => 'table',
      '#header' => [$this->t('Name'), $this->t('Mobile'), $this->t('Age'), $this->t('Sex')],
      '#rows' => $rows,
      '#empty' => $this->t('No patient found.'),
    ];
    return $build;
  }

  /**
   * The patient's profile: details and visits; clinical parts for clinicians.
   */
  public function patient(Patient $ruby_patient): array {
    $clinical = $this->currentUser()->hasPermission('view clinical records');
    $this->records->log($ruby_patient, 'viewed profile', $clinical ? 'with clinical parts' : 'details and visits');
    $year = (int) $ruby_patient->get('birth_year')->value;
    $build = [
      '#attached' => ['library' => ['ruby_records/records']],
      '#cache' => ['max-age' => 0],
    ];
    $build['details'] = [
      '#theme' => 'item_list',
      '#attributes' => ['class' => ['rr-facts']],
      '#items' => array_values(array_filter([
        (string) $ruby_patient->get('mobile')->value !== '' ? $this->t('Mobile: @m', ['@m' => (string) $ruby_patient->get('mobile')->value]) : NULL,
        $year ? $this->t('Age: @a (born @y)', ['@a' => (int) date('Y') - $year, '@y' => $year]) : NULL,
        $ruby_patient->get('sex')->value ? $this->t('Sex: @s', ['@s' => self::SEXES[(string) $ruby_patient->get('sex')->value] ?? '']) : NULL,
        $ruby_patient->get('email')->value ? $this->t('Email: @e', ['@e' => $ruby_patient->get('email')->value]) : NULL,
        $this->t('Registered: @d', ['@d' => $this->date((int) $ruby_patient->get('created')->value)]),
      ])),
    ];
    $links = [];
    if ($clinical) {
      $links[] = Link::createFromRoute($this->t('Consultation records'), 'ruby_clinic.records', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    }
    if ($this->currentUser()->hasPermission('order tests')) {
      $links[] = Link::createFromRoute($this->t('Order tests or X-ray'), 'ruby_records.order_add', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    }
    if ($this->currentUser()->hasPermission('upload reports')) {
      $links[] = Link::createFromRoute($this->t('Add a report the patient brought'), 'ruby_records.report_add', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    }
    $links[] = Link::createFromRoute($this->t('Family members'), 'ruby_records.family', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    if ($this->currentUser()->hasPermission('record data requests')) {
      $links[] = Link::createFromRoute($this->t('Record a data request'), 'ruby_records.request_add', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    }
    if ($this->currentUser()->hasPermission('edit patient details')) {
      $links[] = Link::createFromRoute($this->t('Edit patient details'), 'ruby_records.patient_edit', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    }
    if ($clinical) {
      $links[] = Link::createFromRoute($this->t('Print data summary for the patient'), 'ruby_records.summary', ['ruby_patient' => $ruby_patient->id()])->toRenderable();
    }
    if ($links) {
      $build['actions'] = ['#theme' => 'item_list', '#items' => $links, '#attributes' => ['class' => ['rr-actions']]];
    }

    $rows = [];
    foreach ($this->records->visitsFor($ruby_patient) as $visit) {
      $rows[] = [
        $visit->get('visit_date')->value,
        $visit->get('shift')->value,
        $visit->get('token_number')->value,
        $visit->get('status')->value,
        $visit->get('paid_at')->value ? $this->t('Paid') : '',
      ];
    }
    $build['visits'] = [
      '#type' => 'details',
      '#title' => $this->t('Visits (@n)', ['@n' => count($rows)]),
      '#open' => !$clinical,
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Date'), $this->t('Shift'), $this->t('Token'), $this->t('Status'), $this->t('Fee')],
        '#rows' => $rows,
        '#empty' => $this->t('No visits yet.'),
      ],
    ];
    $family = [];
    foreach ($this->records->familyFor($ruby_patient) as $member) {
      $family[] = Link::createFromRoute(
        $this->t('@name, their @relation', [
          '@name' => $member['patient']->label(),
          '@relation' => mb_strtolower(FamilyLink::RELATIONS[$member['relation']] ?? 'family'),
        ]),
        'ruby_records.patient',
        ['ruby_patient' => $member['patient']->id()],
      )->toRenderable();
    }
    if ($family) {
      $build['family'] = ['#theme' => 'item_list', '#title' => $this->t('Family'), '#items' => $family];
    }
    if ($this->currentUser()->hasPermission('record data requests') || $this->currentUser()->hasPermission('handle data requests')) {
      $requests = $this->records->storage('ruby_data_request')->loadByProperties(['patient' => $ruby_patient->id()]);
      if ($requests) {
        $build['requests'] = $this->requestsTable($requests, FALSE);
        $build['requests']['#caption'] = $this->t('Data requests');
      }
    }
    // Other modules add to the profile, such as emails from this patient.
    foreach ($this->moduleHandler()->invokeAll('ruby_records_patient_page', [$ruby_patient]) as $key => $extra) {
      $build['extra_' . $key] = $extra;
    }
    if (!$clinical) {
      return $build;
    }
    $build['orders'] = [
      '#type' => 'details',
      '#title' => $this->t('Lab and X-ray orders'),
      '#open' => TRUE,
      'table' => $this->ordersTable($this->records->ordersFor($ruby_patient)),
    ];
    $build['reports'] = [
      '#type' => 'details',
      '#title' => $this->t('Reports'),
      '#open' => TRUE,
      'table' => $this->reportsTable($this->records->reportsFor($ruby_patient), FALSE),
    ];
    return $build;
  }

  /**
   * Title for the patient profile.
   */
  public function patientTitle(Patient $ruby_patient): string {
    return $ruby_patient->label();
  }

  /**
   * One order: details, sharing, reports.
   */
  public function order(LabOrder $ruby_lab_order): array {
    $patient = $ruby_lab_order->patient();
    $this->records->log($patient, 'viewed order', $ruby_lab_order->label());
    $doctor = $this->clinical->doctorDetails((int) $ruby_lab_order->get('doctor')->target_id);
    $partner = $ruby_lab_order->get('partner')->entity;
    $facts = [
      $this->t('Patient: @p', ['@p' => $patient?->label() ?? '']),
      $this->t('Status: @s', ['@s' => LabOrder::STATUSES[$ruby_lab_order->status()] ?? $ruby_lab_order->status()]),
      $this->t('Ordered by @d on @t', [
        '@d' => $doctor['name'],
        '@t' => $this->date((int) $ruby_lab_order->get('created')->value, 'j M Y, g:i a'),
      ]),
    ];
    if ($partner) {
      $consent_by = $ruby_lab_order->get('consent_by')->entity;
      $facts[] = $this->t('Shared with @p. Patient agreed on @t (recorded by @u).', [
        '@p' => $partner->label(),
        '@t' => $this->date((int) $ruby_lab_order->get('consent_at')->value, 'j M Y, g:i a'),
        '@u' => $consent_by?->getDisplayName() ?? '',
      ]);
      $facts[] = $ruby_lab_order->get('opened_at')->value
        ? $this->t('Partner opened it on @t.', ['@t' => $this->date((int) $ruby_lab_order->get('opened_at')->value, 'j M Y, g:i a')])
        : $this->t('Not opened yet. The link works until @t.', ['@t' => $this->date((int) $ruby_lab_order->get('link_until')->value)]);
    }
    $build = [
      '#attached' => ['library' => ['ruby_records/records']],
      '#cache' => ['max-age' => 0],
      'facts' => ['#theme' => 'item_list', '#items' => $facts, '#attributes' => ['class' => ['rr-facts']]],
      'tests' => [
        '#theme' => 'item_list',
        '#title' => LabOrder::KINDS[(string) $ruby_lab_order->get('kind')->value] ?? '',
        '#items' => $ruby_lab_order->tests(),
      ],
    ];
    if ($ruby_lab_order->get('instructions')->value) {
      $build['instructions'] = ['#markup' => '<p><strong>' . $this->t('Instructions:') . '</strong> ' . Html::escape((string) $ruby_lab_order->get('instructions')->value) . '</p>'];
    }
    $build['links'] = [
      '#theme' => 'item_list',
      '#attributes' => ['class' => ['rr-actions']],
      '#items' => array_filter([
        Link::createFromRoute($this->t('Print order slip for the patient'), 'ruby_records.slip', ['ruby_lab_order' => $ruby_lab_order->id()])->toRenderable(),
        $patient ? Link::createFromRoute($this->t('Back to @p', ['@p' => $patient->label()]), 'ruby_records.patient', ['ruby_patient' => $patient->id()])->toRenderable() : NULL,
      ]),
    ];
    $build['manage'] = $this->formBuilder()->getForm(OrderManageForm::class, $ruby_lab_order);
    $reports = $this->records->storage('ruby_report')->loadByProperties(['lab_order' => $ruby_lab_order->id()]);
    if ($reports) {
      $build['reports'] = $this->reportsTable($reports, FALSE);
    }
    return $build;
  }

  /**
   * Title for an order.
   */
  public function orderTitle(LabOrder $ruby_lab_order): string {
    return (string) $this->t('Order @ref', ['@ref' => $ruby_lab_order->label()]);
  }

  /**
   * The printable order slip the patient can take to any lab.
   */
  public function slip(LabOrder $ruby_lab_order): Response {
    $this->records->log($ruby_lab_order->patient(), 'printed order slip', $ruby_lab_order->label());
    $view = $this->records->partnerView($ruby_lab_order);
    $site = $this->config('ruby_site.settings');
    $tests = '';
    foreach ($view['tests'] as $test) {
      $tests .= '<li>' . Html::escape($test) . '</li>';
    }
    $body = '<h2>' . Html::escape(LabOrder::KINDS[(string) $ruby_lab_order->get('kind')->value] ?? 'Order') . ' · ' . Html::escape($view['ref']) . '</h2>'
      . '<p><strong>Patient:</strong> ' . Html::escape(trim($view['patient'] . ($view['age'] ? ', ' . $view['age'] : '') . ($view['sex'] ? ', ' . $view['sex'] : ''))) . '</p>'
      . '<ul>' . $tests . '</ul>'
      . ($view['instructions'] !== '' ? '<p><strong>Instructions:</strong> ' . nl2br(Html::escape($view['instructions'])) . '</p>' : '')
      . '<p class="sign"><strong>' . Html::escape($view['doctor']) . '</strong>'
      . ($view['qualifications'] !== '' ? '<br>' . Html::escape($view['qualifications']) : '')
      . ($view['registration'] !== '' ? '<br>Reg. no. ' . Html::escape($view['registration']) : '') . '</p>'
      . '<p class="note">You can have these tests done at any lab you choose.</p>';
    return $this->printPage(
      'Order slip',
      (string) ($site->get('address') ?? ''),
      implode(' · ', array_filter([(string) $site->get('phone'), (string) $site->get('email')])),
      $this->date($view['ordered']),
      $body,
      Url::fromRoute('ruby_records.order', ['ruby_lab_order' => $ruby_lab_order->id()])->toString(),
    );
  }

  /**
   * Reports waiting for a doctor's review.
   */
  public function results(): array {
    return [
      '#attached' => ['library' => ['ruby_records/records']],
      '#cache' => ['max-age' => 0],
      'intro' => ['#markup' => '<p>' . $this->t('Reports from partners and reports patients brought in, oldest first. Open one, then mark it reviewed.') . '</p>'],
      'table' => $this->reportsTable($this->records->unreviewed(), TRUE),
    ];
  }

  /**
   * One report, with the review form.
   */
  public function report(Report $ruby_report): array {
    $patient = $ruby_report->get('patient')->entity;
    $this->records->log($patient instanceof Patient ? $patient : NULL, 'viewed report', $ruby_report->label());
    $reviewer = $ruby_report->get('reviewed_by')->entity;
    $facts = array_filter([
      $patient ? Link::createFromRoute($patient->label(), 'ruby_records.patient', ['ruby_patient' => $patient->id()])->toRenderable() : NULL,
      $this->t('Report date: @d', ['@d' => $ruby_report->get('report_date')->value ?: '-']),
      $this->t('Source: @s', ['@s' => Report::SOURCES[(string) $ruby_report->get('source')->value] ?? '']),
      $ruby_report->get('lab_order')->entity ? $this->t('Order: @o', ['@o' => $ruby_report->get('lab_order')->entity->label()]) : NULL,
      $ruby_report->get('reviewed')->value ? $this->t('Reviewed by @u on @t', [
        '@u' => $reviewer?->getDisplayName() ?? '',
        '@t' => $this->date((int) $ruby_report->get('reviewed')->value, 'j M Y, g:i a'),
      ]) : NULL,
      $ruby_report->get('review_note')->value ? $this->t('Note: @n', ['@n' => $ruby_report->get('review_note')->value]) : NULL,
      Link::createFromRoute($this->t('Download the file'), 'ruby_records.download', ['ruby_report' => $ruby_report->id()])->toRenderable(),
    ]);
    $build = [
      '#cache' => ['max-age' => 0],
      'facts' => ['#theme' => 'item_list', '#items' => $facts, '#attributes' => ['class' => ['rr-facts']]],
    ];
    if ($this->currentUser()->hasPermission('review results')) {
      $build['review'] = $this->formBuilder()->getForm(ReviewForm::class, $ruby_report);
    }
    return $build;
  }

  /**
   * Title for a report.
   */
  public function reportTitle(Report $ruby_report): string {
    return $ruby_report->label();
  }

  /**
   * Downloads a report file, logged.
   */
  public function download(Report $ruby_report): BinaryFileResponse {
    $file = $ruby_report->get('file')->entity;
    if (!$file instanceof FileInterface || !file_exists($file->getFileUri())) {
      throw new NotFoundHttpException();
    }
    $patient = $ruby_report->get('patient')->entity;
    $this->records->log($patient instanceof Patient ? $patient : NULL, 'downloaded report', $ruby_report->label());
    $response = new BinaryFileResponse($file->getFileUri(), 200, [
      'Content-Type' => 'application/octet-stream',
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'private, no-store',
    ]);
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $ruby_report->label() . '.' . strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION))) ?? 'report';
    $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name);
    return $response;
  }

  /**
   * The partner directory.
   */
  public function partners(): array {
    $rows = [];
    $storage = $this->records->storage('ruby_partner');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('kind')->sort('distance_km')->sort('name')->execute();
    foreach ($storage->loadMultiple($ids) as $partner) {
      $rows[] = [
        Link::createFromRoute($partner->label(), 'ruby_records.partner_edit', ['ruby_partner' => $partner->id()]),
        Partner::KINDS[(string) $partner->get('kind')->value] ?? '',
        $partner->get('distance_km')->value !== NULL ? $this->t('@km km', ['@km' => (float) $partner->get('distance_km')->value]) : '',
        $partner->get('phone')->value,
        $partner->get('email')->value,
        $partner->get('active')->value ? $this->t('Yes') : $this->t('No'),
      ];
    }
    return [
      'intro' => ['#markup' => '<p>' . $this->t('Patients choose where to have tests done. The list is sorted by distance only; there is no recommended partner.') . '</p>'],
      'add' => Link::createFromRoute($this->t('Add a partner'), 'ruby_records.partner_add', [], ['attributes' => ['class' => [
        'button',
        'button--primary',
      ]]])->toRenderable(),
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Name'),
          $this->t('Kind'),
          $this->t('Distance'),
          $this->t('Phone'),
          $this->t('Email'),
          $this->t('Active'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No partners yet.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * The records access log, newest first.
   */
  public function accessLog(): array {
    $storage = $this->records->storage('ruby_records_log');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('id', 'DESC')->pager(100)->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $entry) {
      $patient = $entry->get('patient')->entity;
      $rows[] = [
        $this->date((int) $entry->get('created')->value, 'j M Y, g:i a'),
        $entry->get('actor')->value ?: ($entry->get('uid')->entity?->getDisplayName() ?? ''),
        $patient ? Link::createFromRoute($patient->label(), 'ruby_records.patient', ['ruby_patient' => $patient->id()]) : '',
        $entry->get('action')->value,
        $entry->get('details')->value,
      ];
    }
    return [
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('When'), $this->t('Who'), $this->t('Patient'), $this->t('Action'), $this->t('Details')],
        '#rows' => $rows,
        '#empty' => $this->t('Nothing logged yet.'),
      ],
      'pager' => ['#type' => 'pager'],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * A printable summary of the data the clinic holds about a patient.
   */
  public function summary(Patient $ruby_patient): Response {
    $this->records->log($ruby_patient, 'printed data summary');
    $site = $this->config('ruby_site.settings');
    $e = fn($value) => Html::escape((string) $value);
    $year = (int) $ruby_patient->get('birth_year')->value;
    $body = '<h2>Data we hold about you</h2>'
      . '<p>This is a copy of the information Ruby Health Care Center keeps about you. To correct or remove anything, speak to the reception desk.</p>'
      . '<h3>Your details</h3><ul>'
      . '<li>Name: ' . $e($ruby_patient->label()) . '</li>'
      . '<li>Mobile: ' . $e($ruby_patient->get('mobile')->value) . '</li>'
      . ($year ? '<li>Year of birth: ' . $year . '</li>' : '')
      . ($ruby_patient->get('email')->value ? '<li>Email: ' . $e($ruby_patient->get('email')->value) . '</li>' : '')
      . '<li>Registered: ' . $e($this->date((int) $ruby_patient->get('created')->value)) . '</li>'
      . '<li>Privacy notice accepted: ' . ($ruby_patient->get('privacy_consent')->value ? 'Yes' : 'No') . '</li></ul>';
    $body .= '<h3>Visits</h3><ul>';
    foreach ($this->records->visitsFor($ruby_patient) as $visit) {
      $body .= '<li>' . $e($visit->get('visit_date')->value) . ' (' . $e($visit->get('shift')->value) . ')</li>';
    }
    $body .= '</ul><h3>Consultations</h3><ul>';
    foreach ($this->clinical->history($ruby_patient, NULL, 100) as $consultation) {
      $doctor = $this->clinical->doctorDetails((int) $consultation->get('doctor')->target_id);
      $body .= '<li>' . $e($this->date((int) $consultation->get('finished')->value)) . ', ' . $e($doctor['name'])
        . ($consultation->get('diagnosis')->value ? ': ' . $e($consultation->get('diagnosis')->value) : '') . '</li>';
    }
    $body .= '</ul><h3>Tests ordered</h3><ul>';
    foreach ($this->records->ordersFor($ruby_patient) as $order) {
      $partner = $order->get('partner')->entity;
      $body .= '<li>' . $e($this->date((int) $order->get('created')->value)) . ': ' . $e(implode(', ', $order->tests()))
        . ($partner ? ' (shared with ' . $e($partner->label()) . ' with your agreement on ' . $e($this->date((int) $order->get('consent_at')->value)) . ')' : '') . '</li>';
    }
    $body .= '</ul><h3>Reports on file</h3><ul>';
    foreach ($this->records->reportsFor($ruby_patient) as $report) {
      $body .= '<li>' . $e($report->label()) . ($report->get('report_date')->value ? ', ' . $e($report->get('report_date')->value) : '') . '</li>';
    }
    $body .= '</ul>';
    return $this->printPage(
      'Data summary',
      (string) ($site->get('address') ?? ''),
      implode(' · ', array_filter([(string) $site->get('phone'), (string) $site->get('email')])),
      $this->date(time()),
      $body,
      Url::fromRoute('ruby_records.patient', ['ruby_patient' => $ruby_patient->id()])->toString(),
    );
  }

  /**
   * Open data requests first, then the last 50 closed ones.
   */
  public function requests(): array {
    $storage = $this->records->storage('ruby_data_request');
    $closed = $storage->loadMultiple($storage->getQuery()->accessCheck(FALSE)->condition('status', 'open', '<>')->sort('closed', 'DESC')->range(0, 50)->execute());
    return [
      'intro' => [
        '#markup' => '<p>' . $this->t('Requests from patients to see, correct or delete their data. Reply by the due date: @days days from the request.', ['@days' => $this->records->requestDays()]) . '</p>',
      ],
      'open' => $this->requestsTable($this->records->openRequests(), TRUE) + ['#caption' => $this->t('Open')],
      'closed' => $this->requestsTable($closed, TRUE) + ['#caption' => $this->t('Recently closed')],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * One data request, with what can be done about it.
   */
  public function request(DataRequest $ruby_data_request): array {
    $patient = $ruby_data_request->get('patient')->entity;
    $facts = array_filter([
      $patient ? Link::createFromRoute($patient->label(), 'ruby_records.patient', ['ruby_patient' => $patient->id()])->toRenderable() : NULL,
      $this->t('Request: @k', ['@k' => DataRequest::KINDS[(string) $ruby_data_request->get('kind')->value] ?? '']),
      $this->t('What they asked: @d', ['@d' => (string) $ruby_data_request->get('details')->value]),
      $this->t('Received: @t, recorded by @u', [
        '@t' => $this->date((int) $ruby_data_request->get('created')->value, 'j M Y, g:i a'),
        '@u' => $ruby_data_request->get('recorded_by')->entity?->getDisplayName() ?? '',
      ]),
      $this->t('Reply due by: @t', ['@t' => $this->date((int) $ruby_data_request->get('due')->value)]),
      $this->t('Status: @s', ['@s' => DataRequest::STATUSES[(string) $ruby_data_request->get('status')->value] ?? '']),
      $ruby_data_request->get('outcome')->value ? $this->t('What was done: @o', ['@o' => (string) $ruby_data_request->get('outcome')->value]) : NULL,
      $ruby_data_request->get('erased')->value ? ($this->records->canUndoErasure($ruby_data_request)
        ? $this->t('Personal details erased on @e. Can be undone until @u.', [
          '@e' => $this->date((int) $ruby_data_request->get('erased')->value),
          '@u' => $this->date((int) $ruby_data_request->get('final_after')->value),
        ])
        : ($ruby_data_request->get('restored')->value
          ? $this->t('The erasure was undone on @r.', ['@r' => $this->date((int) $ruby_data_request->get('restored')->value)])
          : $this->t('Personal details erased on @e. The erasure is final.', ['@e' => $this->date((int) $ruby_data_request->get('erased')->value)]))) : NULL,
      $ruby_data_request->get('closed')->value ? $this->t('Closed @t by @u', [
        '@t' => $this->date((int) $ruby_data_request->get('closed')->value, 'j M Y, g:i a'),
        '@u' => $ruby_data_request->get('handled_by')->entity?->getDisplayName() ?? '',
      ]) : NULL,
    ]);
    return [
      'facts' => ['#theme' => 'item_list', '#items' => $facts, '#attributes' => ['class' => ['rr-facts']]],
      'handle' => $this->formBuilder()->getForm(DataRequestHandleForm::class, $ruby_data_request),
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * A table of data requests.
   *
   * @param \Drupal\ruby_records\Entity\DataRequest[] $requests
   *   The requests.
   * @param bool $with_patient
   *   Whether to show the patient column.
   */
  private function requestsTable(array $requests, bool $with_patient): array {
    $now = time();
    $rows = [];
    foreach ($requests as $request) {
      $open = $request->get('status')->value === 'open';
      $due = (int) $request->get('due')->value;
      $row = [];
      if ($with_patient) {
        $patient = $request->get('patient')->entity;
        $row[] = $patient ? $patient->label() : '';
      }
      $row[] = DataRequest::KINDS[(string) $request->get('kind')->value] ?? '';
      $row[] = $this->date((int) $request->get('created')->value);
      $row[] = $open ? ($due < $now ? $this->t('@d (overdue)', ['@d' => $this->date($due)]) : $this->date($due)) : '';
      $row[] = DataRequest::STATUSES[(string) $request->get('status')->value] ?? '';
      $row[] = $this->currentUser()->hasPermission('handle data requests')
        ? Link::createFromRoute($open ? $this->t('Handle') : $this->t('View'), 'ruby_records.request', ['ruby_data_request' => $request->id()])
        : '';
      $rows[] = $row;
    }
    $header = [$this->t('Request'), $this->t('Received'), $this->t('Reply due'), $this->t('Status'), ''];
    if ($with_patient) {
      array_unshift($header, $this->t('Patient'));
    }
    return [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('None.'),
    ];
  }

  /**
   * A table of orders.
   *
   * @param \Drupal\ruby_records\Entity\LabOrder[] $orders
   *   The orders.
   */
  private function ordersTable(array $orders): array {
    $rows = [];
    foreach ($orders as $order) {
      $rows[] = [
        $this->date((int) $order->get('created')->value),
        Link::createFromRoute($order->label(), 'ruby_records.order', ['ruby_lab_order' => $order->id()]),
        implode(', ', $order->tests()),
        LabOrder::STATUSES[$order->status()] ?? $order->status(),
        $order->get('partner')->entity?->label() ?? '',
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Date'), $this->t('Order'), $this->t('Tests'), $this->t('Status'), $this->t('Shared with')],
      '#rows' => $rows,
      '#empty' => $this->t('No orders.'),
    ];
  }

  /**
   * A table of reports.
   *
   * @param \Drupal\ruby_records\Entity\Report[] $reports
   *   The reports.
   * @param bool $with_patient
   *   Whether to show the patient column.
   */
  private function reportsTable(array $reports, bool $with_patient): array {
    $rows = [];
    foreach ($reports as $report) {
      $row = [];
      if ($with_patient) {
        $patient = $report->get('patient')->entity;
        $row[] = $patient ? Link::createFromRoute($patient->label(), 'ruby_records.patient', ['ruby_patient' => $patient->id()]) : '';
      }
      $row[] = Link::createFromRoute($report->label(), 'ruby_records.report', ['ruby_report' => $report->id()]);
      $row[] = $report->get('report_date')->value;
      $row[] = Report::SOURCES[(string) $report->get('source')->value] ?? '';
      $row[] = $this->date((int) $report->get('created')->value, 'j M Y, g:i a');
      $row[] = $report->get('reviewed')->value ? $this->t('Reviewed') : $this->t('Waiting for review');
      $rows[] = $row;
    }
    $header = [
      $this->t('Report'),
      $this->t('Report date'),
      $this->t('Source'),
      $this->t('Received'),
      $this->t('Review'),
    ];
    if ($with_patient) {
      array_unshift($header, $this->t('Patient'));
    }
    return [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $with_patient ? $this->t('Nothing waiting for review.') : $this->t('No reports.'),
    ];
  }

  /**
   * A date in the clinic's time zone.
   */
  private function date(int $timestamp, string $format = 'j M Y'): string {
    return $timestamp ? $this->dates->format($timestamp, 'custom', $format, QueueManager::TIMEZONE) : '';
  }

  /**
   * A plain printable page on the clinic letterhead.
   */
  private function printPage(string $title, string $address, string $contact, string $date, string $body, string $back): Response {
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">'
      . '<title>' . Html::escape($title) . ' · Ruby Health Care Center</title><style>'
      . '@page { size: A4; margin: 16mm; } body { font: 11pt/1.5 Georgia, serif; color: #1d1f24; max-width: 720px; margin: 2rem auto; padding: 0 1rem; }'
      . 'header { border-bottom: 2px solid #0b6f72; padding-bottom: 0.6rem; margin-bottom: 1.2rem; } header h1 { margin: 0; color: #9b1c31; font-size: 20pt; }'
      . 'header p { margin: 0.1rem 0; font-size: 9.5pt; color: #555; } .date { text-align: right; } h2 { font-size: 14pt; } h3 { font-size: 12pt; margin-top: 1.2rem; }'
      . '.sign { margin-top: 2rem; } .note { font-size: 9.5pt; color: #555; } nav { margin-bottom: 1rem; font-family: sans-serif; }'
      . '@media print { nav { display: none; } body { margin: 0; } }'
      . '</style></head><body>'
      . '<nav><button type="button" onclick="window.print()">Print or save as PDF</button> <a href="' . Html::escape($back) . '">Back</a></nav>'
      . '<header><h1>Ruby Health Care Center</h1><p>' . Html::escape($address) . '</p>' . ($contact !== '' ? '<p>' . Html::escape($contact) . '</p>' : '') . '</header>'
      . '<p class="date">' . Html::escape($date) . '</p>' . $body
      . '</body></html>';
    return new Response($html, 200, [
      'Content-Type' => 'text/html; charset=utf-8',
      'Cache-Control' => 'no-store, private',
      'X-Robots-Tag' => 'noindex, nofollow',
    ]);
  }

}
