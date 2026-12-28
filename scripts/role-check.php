<?php

/**
 * @file
 * Prints which staff roles can open which clinic pages, against expectations.
 *
 * Run: drush php:script scripts/role-check.php
 * Read-only: builds in-memory accounts, creates and changes nothing.
 */

declare(strict_types=1);

use Drupal\Core\Session\UserSession;

// Pages for one visit need a real visit; a missing one reads as "no access".
$visit_ids = \Drupal::entityQuery('ruby_visit')->accessCheck(FALSE)->range(0, 1)->execute();
$visit = $visit_ids ? (int) reset($visit_ids) : NULL;
$patient_ids = \Drupal::entityQuery('ruby_patient')->accessCheck(FALSE)->range(0, 1)->execute();
$patient = $patient_ids ? (int) reset($patient_ids) : NULL;

$routes = [
  'ruby_queue.reception' => [],
  'ruby_queue.walkin' => [],
  'ruby_queue.vitals' => ['ruby_visit' => $visit],
  'ruby_queue.payment' => ['ruby_visit' => $visit],
  'ruby_queue.collection' => [],
  'ruby_queue.audit' => [],
  'ruby_queue.settings' => [],
  'ruby_site.clinic_details' => [],
  'user.admin_permissions' => [],
  // v2.2 clinical pages.
  'ruby_clinic.desk' => [],
  'ruby_clinic.consult' => ['ruby_visit' => $visit],
  'ruby_clinic.records' => ['ruby_patient' => $patient],
  'ruby_clinic.settings' => [],
];
// Y = must open, n = must be refused.
$expected = [
  'nurse' => 'YYYnnnnnn' . 'nnYn',
  'receptionist' => 'YYYYYnnYn' . 'nnnn',
  'doctor' => 'YYnnnnnnn' . 'YYYn',
  'auditor' => 'nnnnYYnnn' . 'nnnn',
  'content_editor' => 'nnnnnnnnn' . 'nnnn',
];

$access = \Drupal::service('access_manager');
$router = \Drupal::service('router.route_provider');
$failures = 0;
printf("%-15s", 'role');
foreach (array_keys($routes) as $i => $name) {
  printf('%-4s', $i + 1);
}
print "\n";
foreach ($expected as $role => $want) {
  $account = new UserSession(['uid' => 999999, 'roles' => ['authenticated', $role]]);
  printf('%-15s', $role);
  $i = 0;
  foreach ($routes as $name => $params) {
    try {
      if (in_array(NULL, $params, TRUE)) {
        throw new \RuntimeException('No visit or patient to test with.');
      }
      $router->getRouteByName($name);
      $ok = $access->checkNamedRoute($name, $params, $account);
    }
    catch (\Throwable $e) {
      $ok = NULL;
    }
    $should = $want[$i] === 'Y';
    $mark = $ok === NULL ? '?' : ($ok ? 'Y' : 'n');
    if ($ok !== NULL && $ok !== $should) {
      $mark .= '!';
      $failures++;
    }
    printf('%-4s', $mark);
    $i++;
  }
  print "\n";
}
print "\n";
foreach (array_keys($routes) as $i => $name) {
  printf("%d = %s\n", $i + 1, $name);
}
print $failures ? "\n$failures UNEXPECTED (marked !)\n" : "\nAll roles match what they should see.\n";
print $visit ? "Visit pages checked with visit $visit.\n" : "? = no visits or patients on this site yet, so pages for one visit or patient were not checked.\n";
