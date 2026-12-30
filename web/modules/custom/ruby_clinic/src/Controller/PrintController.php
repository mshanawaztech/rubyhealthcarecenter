<?php

declare(strict_types=1);

namespace Drupal\ruby_clinic\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Url;
use Drupal\ruby_clinic\ClinicalRecords;
use Drupal\ruby_clinic\Entity\Consultation;
use Drupal\ruby_queue\Entity\Visit;
use Drupal\ruby_queue\QueueManager;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable prescriptions and blank prescription slips.
 *
 * Plain pages without the site theme, sized for A5 or A4 paper.
 */
final class PrintController extends ControllerBase {

  /**
   * The clinical records service.
   *
   * @var \Drupal\ruby_clinic\ClinicalRecords
   */
  protected $records;

  /**
   * The date formatter.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $dateFormatter;

  /**
   * The module list, for the module's path.
   *
   * @var \Drupal\Core\Extension\ModuleExtensionList
   */
  protected $moduleList;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_clinic\ClinicalRecords $records
   *   The clinical records service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module list.
   */
  public function __construct(ClinicalRecords $records, DateFormatterInterface $dateFormatter, ModuleExtensionList $moduleList) {
    $this->records = $records;
    $this->dateFormatter = $dateFormatter;
    $this->moduleList = $moduleList;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_clinic.records'), $container->get('date.formatter'), $container->get('extension.list.module'));
  }

  /**
   * A finished prescription, ready to print.
   */
  public function prescription(Consultation $ruby_consultation): Response {
    $visit = $ruby_consultation->visit();
    if (!$visit || !$ruby_consultation->isFinal()) {
      return new Response('This consultation is not finished yet.', 404, ['Cache-Control' => 'no-store, private']);
    }
    $this->records->logView($ruby_consultation, 'printed');
    $body = $this->records->prescriptionBody($ruby_consultation);
    $link = $this->records->linkUrl($ruby_consultation);
    if ($link !== '') {
      $body .= '<p class="link">View online: <b>' . Html::escape($link) . '</b><br>Code: <b>' . Html::escape((string) $ruby_consultation->get('link_code')->value) . '</b> (keep this slip; the link needs the code)</p>';
    }
    $body .= $this->verifyBlock($ruby_consultation);
    $when = (int) ($ruby_consultation->get('finished')->value ?: $ruby_consultation->get('created')->value);
    return $this->page($visit, (int) $ruby_consultation->get('doctor')->target_id, $when, $body, 'Prescription');
  }

  /**
   * The QR code anyone can scan to confirm the prescription is genuine.
   */
  private function verifyBlock(Consultation $consultation): string {
    $url = $this->records->verifyUrl($consultation);
    $qr = new QrCode(
      data: $url,
      encoding: new Encoding('UTF-8'),
      errorCorrectionLevel: ErrorCorrectionLevel::Medium,
      size: 200,
      margin: 0,
      roundBlockSizeMode: RoundBlockSizeMode::Margin,
      foregroundColor: new Color(0, 0, 0),
      backgroundColor: new Color(255, 255, 255),
    );
    $svg = (new SvgWriter())->write($qr, NULL, NULL, [
      SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => TRUE,
      SvgWriter::WRITER_OPTION_EXCLUDE_SVG_WIDTH_AND_HEIGHT => TRUE,
    ])->getString();
    return '<div class="verify">' . $svg . '<p>Scan to check this prescription is genuine.<br>No medical details are shown.</p></div>';
  }

  /**
   * A blank prescription slip with the patient's details, to write by hand.
   */
  public function slip(Visit $ruby_visit): Response {
    $lines = str_repeat('<div class="line"></div>', 14);
    $body = '<h2>℞</h2><div class="blank">' . $lines . '</div><p class="hand">Follow-up: ____________________</p>';
    return $this->page($ruby_visit, (int) $this->currentUser()->id(), (int) $ruby_visit->get('created')->value, $body, 'Prescription slip');
  }

  /**
   * Wraps the body in the clinic letterhead.
   */
  private function page(Visit $visit, int $doctor_uid, int $timestamp, string $body, string $title): Response {
    $clinic = $this->config('ruby_site.settings');
    $settings = $this->config('ruby_clinic.settings');
    $size = $settings->get('paper_size') === 'A4' ? 'A4' : 'A5';
    $doctor = $this->records->doctorDetails($doctor_uid);
    $patient = $visit->patient();
    $age = $patient?->get('birth_year')->value ? ((int) date('Y') - (int) $patient->get('birth_year')->value) . ' y' : '';
    $sex = ['f' => 'Female', 'm' => 'Male', 'o' => 'Other'][(string) $patient?->get('sex')->value] ?? '';
    $contact = implode(' · ', array_filter([(string) $clinic->get('phone'), (string) $clinic->get('email')]));
    $base = base_path() . $this->moduleList->getPath('ruby_clinic');
    $vitals = ClinicalRecords::vitalsLine($visit);
    $back = Url::fromRoute('ruby_clinic.desk')->toString();

    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
      . '<meta name="robots" content="noindex, nofollow"><title>' . Html::escape($title . ' · ' . $visit->get('token')->value) . '</title>'
      . '<link rel="stylesheet" href="' . Html::escape($base) . '/css/print.css">'
      . '<style>@page { size: ' . $size . '; margin: 12mm; }</style></head><body class="size-' . strtolower($size) . '">'
      . '<nav class="no-print"><button type="button" data-print>Print</button> <a href="' . Html::escape($back) . '">Back to the doctor desk</a></nav>'
      . '<header><div class="clinic"><h1>Ruby Health Care Center</h1><p>' . Html::escape((string) $clinic->get('address')) . '</p>'
      . ($contact !== '' ? '<p>' . Html::escape($contact) . '</p>' : '') . '</div>'
      . '<div class="doctor"><b>' . Html::escape($doctor['name']) . '</b>'
      . ($doctor['qualifications'] !== '' ? '<br>' . Html::escape($doctor['qualifications']) : '')
      . ($doctor['registration'] !== '' ? '<br>Reg. No. ' . Html::escape($doctor['registration']) : '') . '</div></header>'
      . '<section class="patient"><div><b>' . Html::escape($patient?->label() ?? '') . '</b> · ' . Html::escape(trim($age . ' ' . $sex)) . '</div>'
      . '<div>' . Html::escape($this->dateFormatter->format($timestamp, 'custom', 'j M Y', QueueManager::TIMEZONE)) . ' · Token ' . Html::escape((string) $visit->get('token')->value) . '</div>'
      . ($vitals !== '' ? '<div class="vitals">' . Html::escape($vitals) . '</div>' : '') . '</section>'
      . '<main>' . $body . '</main>'
      . '<footer><div class="sign">Doctor\'s signature</div><p>' . Html::escape((string) $settings->get('footer')) . '</p></footer>'
      . '<script src="' . Html::escape($base) . '/js/print.js"></script></body></html>';
    return new Response($html, 200, [
      'Content-Type' => 'text/html; charset=utf-8',
      'Cache-Control' => 'no-store, private',
      'X-Robots-Tag' => 'noindex, nofollow',
    ]);
  }

}
