<?php

/**
 * @file
 * Hooks provided by Ruby Records.
 */

declare(strict_types=1);

/**
 * Adds render arrays to a patient's profile page for staff.
 *
 * @param \Drupal\ruby_queue\Entity\Patient $patient
 *   The patient.
 *
 * @return array
 *   Render arrays keyed by name.
 */
function hook_ruby_records_patient_page($patient): array {
  return [];
}
