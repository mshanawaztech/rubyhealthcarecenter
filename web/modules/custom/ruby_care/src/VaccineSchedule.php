<?php

declare(strict_types=1);

namespace Drupal\ruby_care;

/**
 * The routine childhood vaccination schedule.
 *
 * From the Indian Academy of Pediatrics ACVIP recommended immunization
 * schedule 2023 (Indian Pediatrics 2024;61:113). The doctor decides what each
 * child gets; this list drives reminders and the card, it is not advice.
 */
final class VaccineSchedule {

  /**
   * Where the schedule comes from, shown on the card.
   */
  public const SOURCE = 'IAP ACVIP recommended immunization schedule 2023';

  /**
   * Doses: key => [label, due from (days after birth), overdue after (days)].
   */
  public const DOSES = [
    'bcg' => ['BCG', 0, 365],
    'opv_0' => ['OPV (birth dose)', 0, 15],
    'hepb_1' => ['Hepatitis B 1', 0, 1],
    'dtp_1' => ['DTwP/DTaP 1', 42, 90],
    'ipv_1' => ['IPV 1', 42, 90],
    'hib_1' => ['Hib 1', 42, 90],
    'hepb_2' => ['Hepatitis B 2', 42, 90],
    'rota_1' => ['Rotavirus 1', 42, 105],
    'pcv_1' => ['PCV 1', 42, 90],
    'dtp_2' => ['DTwP/DTaP 2', 70, 120],
    'ipv_2' => ['IPV 2', 70, 120],
    'hib_2' => ['Hib 2', 70, 120],
    'hepb_3' => ['Hepatitis B 3', 70, 120],
    'rota_2' => ['Rotavirus 2', 70, 240],
    'pcv_2' => ['PCV 2', 70, 120],
    'dtp_3' => ['DTwP/DTaP 3', 98, 150],
    'ipv_3' => ['IPV 3', 98, 150],
    'hib_3' => ['Hib 3', 98, 150],
    'hepb_4' => ['Hepatitis B 4', 98, 150],
    'rota_3' => ['Rotavirus 3 (not for 2-dose brands)', 98, 240],
    'pcv_3' => ['PCV 3', 98, 150],
    'flu_1' => ['Influenza 1', 182, 240],
    'flu_2' => ['Influenza 2 (4 weeks after dose 1)', 212, 270],
    'tcv' => ['Typhoid conjugate', 182, 274],
    'mmr_1' => ['MMR 1', 274, 365],
    'hepa_1' => ['Hepatitis A 1', 365, 456],
    'mmr_2' => ['MMR 2', 456, 540],
    'var_1' => ['Varicella 1', 456, 540],
    'pcv_b' => ['PCV booster', 456, 540],
    'dtp_b1' => ['DTwP/DTaP booster 1', 487, 570],
    'hib_b1' => ['Hib booster 1', 487, 570],
    'ipv_b1' => ['IPV booster 1', 487, 570],
    'hepa_2' => ['Hepatitis A 2 (inactivated vaccine only)', 548, 600],
    'var_2' => ['Varicella 2', 548, 600],
    'dtp_b2' => ['DTwP/DTaP booster 2', 1461, 2557],
    'ipv_b2' => ['IPV booster 2', 1461, 2557],
    'mmr_3' => ['MMR 3', 1461, 2557],
    'hpv_1' => ['HPV 1 (9 to 14 years)', 3287, 5479],
    'hpv_2' => ['HPV 2 (6 months after dose 1)', 3470, 5479],
    'tdap' => ['Tdap (10 to 12 years)', 3652, 4748],
    'td' => ['Td (16 to 18 years)', 5844, 6940],
  ];

  /**
   * Age in days after which the card is no longer shown by default.
   */
  public const UP_TO_DAYS = 6940;

  /**
   * The schedule for one child, with status per dose.
   *
   * @param string $birth_date
   *   Y-m-d.
   * @param string $today
   *   Y-m-d.
   * @param array $given
   *   Dates given, by dose key.
   *
   * @return array
   *   Rows in schedule order. Status: given, overdue, due (within 14 days),
   *   upcoming.
   */
  public static function forChild(string $birth_date, string $today, array $given): array {
    $birth = new \DateTimeImmutable($birth_date);
    $rows = [];
    foreach (self::DOSES as $key => [$label, $from, $until]) {
      $due = $birth->modify("+$from day")->format('Y-m-d');
      $late = $birth->modify("+$until day")->format('Y-m-d');
      $soon = (new \DateTimeImmutable($today))->modify('+14 day')->format('Y-m-d');
      $status = match (TRUE) {
        isset($given[$key]) => 'given',
        $today > $late => 'overdue',
        $due <= $soon => 'due',
        default => 'upcoming',
      };
      $rows[] = ['key' => $key, 'label' => $label, 'due' => $due, 'status' => $status, 'given' => $given[$key] ?? ''];
    }
    return $rows;
  }

}
