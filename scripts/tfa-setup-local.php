<?php

/**
 * @file
 * One-time local setup of two-step login (TFA), before exporting config.
 *
 * Run locally only: ddev drush php:script scripts/tfa-setup-local.php
 * then ddev drush cex -y. Servers get the result through config import.
 *
 * Creates the key "tfa" (a file; the path comes from settings.php), the
 * encryption profile "tfa" (Real AES), the two-step settings and the
 * permissions. Safe to run again.
 */

declare(strict_types=1);

use Drupal\encrypt\Entity\EncryptionProfile;
use Drupal\key\Entity\Key;
use Drupal\user\Entity\Role;

$key = Key::load('tfa') ?? Key::create(['id' => 'tfa']);
$key->set('label', 'Two-step login key');
$key->set('description', 'Encrypts the two-step login secrets. The file sits outside the website and git; settings.php sets its path.');
$key->set('key_type', 'encryption');
$key->set('key_type_settings', ['key_size' => 256]);
$key->set('key_provider', 'file');
$key->set('key_provider_settings', [
  // The real path comes from settings.php for each site.
  'file_location' => '',
  'base64_encoded' => TRUE,
  'strip_line_breaks' => TRUE,
]);
$key->set('key_input', 'none');
$key->save();

$value = Key::load('tfa')->getKeyValue();
if (strlen((string) $value) !== 32) {
  throw new \RuntimeException('The key file is missing or not 32 bytes. Create keys/tfa.key first (see the technical runbook).');
}

$profile = EncryptionProfile::load('tfa') ?? EncryptionProfile::create(['id' => 'tfa']);
$profile->set('label', 'Two-step login');
$profile->set('encryption_method', 'real_aes');
$profile->set('encryption_method_configuration', []);
$profile->set('encryption_key', 'tfa');
$profile->save();

\Drupal::configFactory()->getEditable('tfa.settings')
  ->set('enabled', TRUE)
  // Must set up two-step login; others may.
  ->set('required_roles', ['administrator' => 'administrator', 'doctor' => 'doctor', 'auditor' => 'auditor'])
  ->set('allowed_validation_plugins', ['tfa_totp' => 'tfa_totp', 'tfa_recovery_code' => 'tfa_recovery_code'])
  ->set('default_validation_plugin', 'tfa_totp')
  ->set('validation_plugin_settings', [
    'tfa_totp' => [
      'time_skew' => 2,
      'site_name_prefix' => 0,
      'name_prefix' => 'Ruby',
      'issuer' => 'Ruby Health Care Center',
    ],
    'tfa_recovery_code' => ['recovery_codes_amount' => 10],
  ])
  ->set('login_plugins', ['tfa_trusted_browser' => 'tfa_trusted_browser'])
  ->set('login_plugin_settings', [
    'tfa_trusted_browser' => [
      'cookie_allow_subdomains' => FALSE,
      'cookie_expiration' => 30,
      'cookie_name' => 'tfa-trusted-browser',
    ],
  ])
  // Grace: someone in a required role can sign in 5 times before setting up.
  ->set('validation_skip', 5)
  ->set('users_without_tfa_redirect', TRUE)
  ->set('reset_pass_skip_enabled', FALSE)
  ->set('encryption', 'tfa')
  ->set('help_text', 'Lost your phone or your backup codes? Ask an administrator to reset your two-step login.')
  ->save();

foreach (['authenticated' => ['setup own tfa']] as $rid => $permissions) {
  $role = Role::load($rid);
  foreach ($permissions as $permission) {
    $role->grantPermission($permission);
  }
  $role->save();
}

echo "Two-step login set up. Now: ddev drush cex -y\n";
