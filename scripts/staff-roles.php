<?php

/**
 * @file
 * Creates the clinic staff roles: Doctor, Receptionist, Nurse and Auditor.
 * Admin is Drupal's existing "Administrator" role.
 *
 * Run once, then export config:
 *   ddev drush php:script scripts/staff-roles.php
 *   ddev drush cex -y
 *
 * Safe to re-run: roles are created if missing and permissions re-applied.
 * Phase 2 (patient portal) adds clinical permissions to these same roles.
 */

use Drupal\user\Entity\Role;
use Drupal\webform\Entity\Webform;

// Everyone on the staff can open the admin area and see the content list.
$staff = [
  'access navigation',
  'view the administration theme',
  'access content overview',
];
// Editing clinic content (services and the health camp).
$editor = [
  'access contextual links',
  'view own unpublished content',
  'use text format basic_html',
  'create url aliases',
  'create service content',
  'edit any service content',
  'create event content',
  'edit any event content',
];

$roles = [
  'doctor' => [
    'label' => 'Doctor',
    'permissions' => array_merge($staff, $editor, [
      // Their own profile only; the admin creates it and sets the doctor as
      // its author. "Details verified" stays locked (admin only).
      'edit own doctor content',
      // v2.0: sees today's queue.
      'access reception desk',
      // v2.2: consultations, prescriptions and past records.
      'access doctor desk',
      'record consultations',
      'view clinical records',
    ]),
    'callbacks' => ['view_any'],
  ],
  'receptionist' => [
    'label' => 'Receptionist',
    'permissions' => array_merge($staff, $editor, [
      'edit ruby clinic details',
      // v2.0 reception desk.
      'access reception desk',
      'record vitals',
      'record desk payments',
      'view collection report',
    ]),
    'callbacks' => ['view_any', 'update_any'],
  ],
  'nurse' => [
    'label' => 'Nurse',
    // v2.2: nurses read past records (every view is logged) but never write.
    'permissions' => array_merge($staff, ['access reception desk', 'record vitals', 'view clinical records']),
    'callbacks' => ['view_any'],
  ],
  'auditor' => [
    'label' => 'Auditor',
    // Read-only: no create, edit or delete permissions at all.
    'permissions' => array_merge($staff, [
      'view all revisions',
      'access site reports',
      'view collection report',
      'view queue audit log',
    ]),
    'callbacks' => ['view_any'],
  ],
];

// The admin role gets the doctor-verification permission explicitly, so the
// rule is visible in config even though administrators bypass checks.
if ($admin = Role::load('administrator')) {
  $admin->grantPermission('verify doctor profiles')->save();
}

$known = array_keys(\Drupal::service('user.permissions')->getPermissions());
foreach ($roles as $id => $def) {
  $role = Role::load($id) ?: Role::create(['id' => $id, 'label' => $def['label']]);
  foreach ($def['permissions'] as $permission) {
    if (!in_array($permission, $known, TRUE)) {
      echo "  skipped unknown permission: $permission\n";
      continue;
    }
    $role->grantPermission($permission);
  }
  $role->save();
  echo "Role '{$def['label']}' ready\n";
}

// Remove the earlier draft role if it exists.
if ($old = Role::load('clinic_manager')) {
  $old->delete();
  echo "Removed draft role 'Clinic manager'\n";
}

// Call-back requests: who can read them and who can update them.
$webform = Webform::load('callback_request');
if ($webform) {
  $access = $webform->getAccessRules();
  foreach (['view_any', 'update_any'] as $op) {
    $access[$op]['roles'] = array_values(array_diff($access[$op]['roles'] ?? [], ['clinic_manager']));
  }
  foreach ($roles as $id => $def) {
    foreach ($def['callbacks'] as $op) {
      $access[$op]['roles'] = array_values(array_unique(array_merge($access[$op]['roles'] ?? [], [$id])));
    }
  }
  $webform->setAccessRules($access)->save();
  echo "Call-back requests: view = doctor, receptionist, nurse, auditor; update = receptionist\n";
}

echo "\nDone. Now run: ddev drush cex -y\n\n";
echo "Create a staff account, for example:\n";
echo "  ddev drush user:create reception1 --mail=reception1@example.com\n";
echo "  ddev drush user:role:add receptionist reception1\n";
echo "  ddev drush uli --name=reception1\n";
