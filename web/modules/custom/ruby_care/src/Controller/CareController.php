<?php

declare(strict_types=1);

namespace Drupal\ruby_care\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\ruby_care\Care;
use Drupal\ruby_care\Entity\Reading;
use Drupal\ruby_care\Form\CarePlanForm;
use Drupal\ruby_care\Form\ReadingForm;
use Drupal\ruby_care\Form\VaccinationForm;
use Drupal\ruby_care\Form\VaccineCardForm;
use Drupal\ruby_care\VaccineSchedule;
use Drupal\ruby_queue\Entity\Patient;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The BP and sugar chart and the vaccination card.
 */
final class CareController extends ControllerBase {

  /**
   * Permission needed to remove or restore each kind of entry.
   */
  private const TOGGLE_PERMISSIONS = [
    'reading' => 'record care readings',
    'vaccination' => 'record vaccinations',
    'package' => 'manage check-up packages',
  ];

  /**
   * Constructs the controller.
   */
  public function __construct(private readonly Care $care) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_care.care'));
  }

  /**
   * The BP and sugar chart, the readings and the check-up plan.
   */
  public function chart(Patient $ruby_patient): array {
    $patient = $ruby_patient;
    $build['#cache']['max-age'] = 0;
    $build['#title'] = $this->t('BP and sugar: @name', ['@name' => $patient->label()]);
    $build['back'] = $this->backLink($patient);
    if ($this->care->hba1cDue($patient)) {
      $build['due'] = [
        '#markup' => '<p class="messages messages--warning">' . $this->t('HbA1c is due: none recorded in the check-up interval.') . '</p>',
      ];
    }

    $bp = $this->care->bpSeries($patient);
    $build['bp_title'] = ['#markup' => '<h2>' . $this->t('Blood pressure (from vitals at each visit)') . '</h2>'];
    $build['bp_chart'] = $this->svg([
      'Systolic' => ['#b91c1c', array_map(fn($r) => [$r['date'], $r['systolic']], $bp)],
      'Diastolic' => ['#1d4ed8', array_map(fn($r) => [$r['date'], $r['diastolic']], $bp)],
    ], [[140, '140'], [90, '90']]);
    $build['bp_table'] = [
      '#type' => 'details',
      '#title' => $this->t('BP readings (@count)', ['@count' => count($bp)]),
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Visit date'), $this->t('BP (mmHg)')],
        '#rows' => array_map(fn($r) => [$r['date'], $r['systolic'] . '/' . $r['diastolic']], array_reverse($bp)),
        '#empty' => $this->t('No BP recorded at visits yet.'),
      ],
    ];

    $build['sugar_title'] = ['#markup' => '<h2>' . $this->t('Sugar and HbA1c') . '</h2>'];
    $series = [];
    $colours = ['fbs' => '#047857', 'ppbs' => '#b45309', 'rbs' => '#6d28d9'];
    foreach ($colours as $kind => $colour) {
      $points = array_map(fn($r) => [(string) $r->get('taken_on')->value, (float) $r->get('value')->value], $this->care->readings($patient, $kind));
      if ($points) {
        $series[Reading::KINDS[$kind]] = [$colour, $points];
      }
    }
    if ($series) {
      $build['sugar_chart'] = $this->svg($series, [[126, '126'], [200, '200']]);
    }
    $hba1c = array_map(fn($r) => [(string) $r->get('taken_on')->value, (float) $r->get('value')->value], $this->care->readings($patient, 'hba1c'));
    if ($hba1c) {
      $build['hba1c_chart'] = $this->svg([Reading::KINDS['hba1c'] => ['#be185d', $hba1c]], [[6.5, '6.5'], [8, '8']]);
    }
    $build['readings'] = $this->readingTable($this->care->readings($patient), 'remove');
    if ($this->currentUser()->hasPermission('record care readings')) {
      $build['add'] = $this->formBuilder()->getForm(ReadingForm::class, $patient);
    }
    $removed = $this->care->readings($patient, NULL, TRUE);
    if ($removed) {
      $build['removed'] = [
        '#type' => 'details',
        '#title' => $this->t('Removed readings (can be restored)'),
        'table' => $this->readingTable($removed, 'restore'),
      ];
    }

    $build['plan_title'] = ['#markup' => '<h2>' . $this->t('Regular check-up plan') . '</h2>'];
    if ($this->currentUser()->hasPermission('record consultations')) {
      $build['plan'] = $this->formBuilder()->getForm(CarePlanForm::class, $patient);
    }
    else {
      $plan = $this->care->plan($patient);
      $build['plan'] = [
        '#markup' => '<p>' . ($plan && $plan->get('active')->value
          ? $this->t('Next check-up: @date', ['@date' => $plan->get('next_check')->value])
          : $this->t('No plan. The doctor can set one.')) . '</p>',
      ];
    }
    $build['note'] = [
      '#markup' => '<p><small>' . $this->t('Guide lines on the charts are for orientation only; targets are set by the doctor for each patient.') . '</small></p>',
    ];
    return $build;
  }

  /**
   * The vaccination card.
   */
  public function vaccines(Patient $ruby_patient): array {
    $patient = $ruby_patient;
    $build['#cache']['max-age'] = 0;
    $build['#title'] = $this->t('Vaccination card: @name', ['@name' => $patient->label()]);
    $build['back'] = $this->backLink($patient);
    $can_record = $this->currentUser()->hasPermission('record vaccinations');
    $card = $this->care->card($patient);
    if (!$card) {
      $build['none'] = ['#markup' => '<p>' . $this->t('No vaccination card yet.') . '</p>'];
      if ($can_record) {
        $build['card'] = $this->formBuilder()->getForm(VaccineCardForm::class, $patient);
      }
      return $build;
    }
    $build['born'] = [
      '#markup' => '<p>' . $this->t('Born @date. Schedule: @source. The doctor decides each dose; brands, catch-up and high-risk doses can differ.', [
        '@date' => (new \DateTimeImmutable((string) $card->get('birth_date')->value))->format('j M Y'),
        '@source' => VaccineSchedule::SOURCE,
      ]) . '</p>',
    ];
    if ($can_record) {
      $build['record'] = $this->formBuilder()->getForm(VaccinationForm::class, $patient);
    }
    $labels = [
      'given' => $this->t('Given'),
      'overdue' => $this->t('Overdue'),
      'due' => $this->t('Due now'),
      'upcoming' => $this->t('Upcoming'),
    ];
    $rows = [];
    foreach ($this->care->schedule($patient) as $row) {
      $rows[] = [
        'data' => [
          $row['label'],
          (new \DateTimeImmutable($row['due']))->format('j M Y'),
          $labels[$row['status']],
          $row['given'] !== '' ? (new \DateTimeImmutable($row['given']))->format('j M Y') : '',
        ],
        'class' => ['rb-vaccine--' . $row['status']],
      ];
    }
    $build['schedule'] = [
      '#type' => 'table',
      '#header' => [$this->t('Dose'), $this->t('Due from'), $this->t('Status'), $this->t('Given on')],
      '#rows' => $rows,
      '#attached' => ['library' => ['ruby_care/care']],
    ];
    $build['doses'] = [
      '#type' => 'details',
      '#title' => $this->t('Doses recorded'),
      'table' => $this->doseTable($this->care->vaccinations($patient), 'remove'),
    ];
    $removed = $this->care->vaccinations($patient, TRUE);
    if ($removed) {
      $build['removed'] = [
        '#type' => 'details',
        '#title' => $this->t('Removed doses (can be restored)'),
        'table' => $this->doseTable($removed, 'restore'),
      ];
    }
    if ($can_record) {
      $build['card'] = [
        '#type' => 'details',
        '#title' => $this->t('Date of birth and reminders'),
        'form' => $this->formBuilder()->getForm(VaccineCardForm::class, $patient),
      ];
    }
    return $build;
  }

  /**
   * Removes or restores a reading, dose or package.
   */
  public function toggle(string $type, int $id, string $action): RedirectResponse {
    if (!$this->currentUser()->hasPermission(self::TOGGLE_PERMISSIONS[$type] ?? '')) {
      throw new AccessDeniedHttpException();
    }
    if ($this->care->toggle($type, $id, $action === 'remove')) {
      $this->messenger()->addStatus($action === 'remove'
        ? $this->t('Removed. You can restore it from the removed list.')
        : $this->t('Restored.'));
    }
    $destination = $this->getRedirectDestination()->get();
    return new RedirectResponse(Url::fromUserInput(str_starts_with($destination, '/') ? $destination : '/admin/clinic/packages')->toString());
  }

  /**
   * A link back to the patient page.
   */
  private function backLink(Patient $patient): array {
    return [
      '#type' => 'link',
      '#title' => $this->t('← Back to @name', ['@name' => $patient->label()]),
      '#url' => Url::fromRoute('ruby_records.patient', ['ruby_patient' => $patient->id()]),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];
  }

  /**
   * A remove or restore link that comes back to this page.
   */
  private function toggleLink(string $type, int $id, string $action): array {
    return [
      'data' => [
        '#type' => 'link',
        '#title' => $action === 'remove' ? $this->t('Remove') : $this->t('Restore'),
        '#url' => Url::fromRoute('ruby_care.toggle', ['type' => $type, 'id' => $id, 'action' => $action], [
          'query' => $this->getDestinationArray(),
        ]),
        '#access' => $this->currentUser()->hasPermission(self::TOGGLE_PERMISSIONS[$type]),
      ],
    ];
  }

  /**
   * A table of readings.
   *
   * @param \Drupal\ruby_care\Entity\Reading[] $readings
   *   The readings.
   * @param string $action
   *   The link to show: 'remove' or 'restore'.
   */
  private function readingTable(array $readings, string $action): array {
    $rows = [];
    foreach (array_reverse($readings) as $reading) {
      $rows[] = [
        $reading->get('taken_on')->value,
        Reading::KINDS[$reading->get('kind')->value] ?? '',
        rtrim(rtrim((string) $reading->get('value')->value, '0'), '.'),
        $reading->get('entered_by')->entity?->getDisplayName() ?? '',
        $this->toggleLink('reading', (int) $reading->id(), $action),
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Date'), $this->t('Reading'), $this->t('Value'), $this->t('Entered by'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('No sugar or HbA1c readings yet.'),
    ];
  }

  /**
   * A table of doses recorded.
   *
   * @param \Drupal\ruby_care\Entity\Vaccination[] $doses
   *   The doses.
   * @param string $action
   *   The link to show: 'remove' or 'restore'.
   */
  private function doseTable(array $doses, string $action): array {
    $rows = [];
    foreach ($doses as $dose) {
      $rows[] = [
        $dose->get('given_on')->value,
        VaccineSchedule::DOSES[$dose->get('dose')->value][0] ?? $dose->get('dose')->value,
        $dose->get('batch')->value,
        $dose->get('given_by')->entity?->getDisplayName() ?? '',
        $this->toggleLink('vaccination', (int) $dose->id(), $action),
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Given on'), $this->t('Dose'), $this->t('Brand and batch'), $this->t('Recorded by'), ''],
      '#rows' => $rows,
      '#empty' => $this->t('No doses recorded yet.'),
    ];
  }

  /**
   * A simple line chart drawn as SVG.
   *
   * @param array $series
   *   Colour and [date, value] points, by label.
   * @param array $guides
   *   Dashed guide lines: value and label.
   */
  private function svg(array $series, array $guides = []): array {
    $dates = [];
    $values = array_column($guides, 0);
    foreach ($series as [, $points]) {
      foreach ($points as [$date, $value]) {
        $dates[$date] = TRUE;
        $values[] = $value;
      }
    }
    if (!$dates) {
      return [];
    }
    ksort($dates);
    $dates = array_keys($dates);
    $width = 640;
    $height = 220;
    $left = 40;
    $bottom = 24;
    $min = floor(min($values) * 0.9);
    $max = ceil(max($values) * 1.05);
    $span = max(1, $max - $min);
    $x = fn(string $date) => $left + (count($dates) === 1 ? ($width - $left) / 2 : array_search($date, $dates, TRUE) * ($width - $left - 10) / (count($dates) - 1));
    $y = fn(float $value) => round(10 + ($height - $bottom - 10) * (1 - ($value - $min) / $span), 1);
    $svg = '<svg class="rb-care-chart" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" width="100%" style="max-width:640px">';
    foreach ($guides as [$value, $label]) {
      $svg .= '<line x1="' . $left . '" x2="' . $width . '" y1="' . $y((float) $value) . '" y2="' . $y((float) $value) . '" stroke="#9ca3af" stroke-dasharray="4 4"/>';
      $svg .= '<text x="2" y="' . ($y((float) $value) + 4) . '" font-size="11" fill="#6b7280">' . Html::escape($label) . '</text>';
    }
    $svg .= '<text x="' . $left . '" y="' . ($height - 6) . '" font-size="11" fill="#6b7280">' . Html::escape(reset($dates)) . '</text>';
    $svg .= '<text x="' . $width . '" y="' . ($height - 6) . '" font-size="11" fill="#6b7280" text-anchor="end">' . Html::escape(end($dates)) . '</text>';
    $legend = [];
    foreach ($series as $label => [$colour, $points]) {
      $coords = array_map(fn($p) => round($x($p[0]), 1) . ',' . $y((float) $p[1]), $points);
      $svg .= '<polyline fill="none" stroke="' . Html::escape($colour) . '" stroke-width="2" points="' . implode(' ', $coords) . '"/>';
      foreach ($points as [$date, $value]) {
        $svg .= '<circle cx="' . round($x($date), 1) . '" cy="' . $y((float) $value) . '" r="3" fill="' . Html::escape($colour) . '"><title>' . Html::escape($date . ': ' . $value) . '</title></circle>';
      }
      $legend[] = '<span style="color:' . Html::escape($colour) . '">● ' . Html::escape($label) . '</span>';
    }
    $svg .= '</svg>';
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="rb-care-chart-wrap">{{ svg }}<p>{{ legend }}</p></div>',
      '#context' => [
        'svg' => Markup::create($svg),
        'legend' => Markup::create(implode(' &nbsp; ', $legend)),
      ],
    ];
  }

}
