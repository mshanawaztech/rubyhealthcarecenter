<?php

/**
 * Default Drupal settings for Ruby Health Care Center.
 * Environment secrets belong in settings.local.php, which is not committed.
 */

$settings['config_sync_directory'] = '../config/sync';
$settings['file_public_path'] = 'sites/default/files';

// Keep browser (HTML5) form validation on; Drupal 12 changes the default.
$settings['enable_html5_validation'] = TRUE;

if (file_exists(__DIR__ . '/settings.local.php')) {
  include __DIR__ . '/settings.local.php';
}

// Automatically generated include for settings managed by ddev.
$ddev_settings = __DIR__ . '/settings.ddev.php';
if (getenv('IS_DDEV_PROJECT') == 'true' && is_readable($ddev_settings)) {
  require $ddev_settings;
}

// The config folder is given relative to the web folder. Production serves the
// site from public_html, so a relative path points at the wrong place there;
// make it absolute (this also covers settings.local.php).
if (!str_starts_with($settings['config_sync_directory'], '/')) {
  $settings['config_sync_directory'] = $app_root . '/' . $settings['config_sync_directory'];
}

// Two-step login (TFA): its encryption key is a file outside the website and
// outside git, next to the private files folder: ~/rhc-prod/keys/tfa.key on
// production, keys/tfa.key in the repo folder locally. See the technical
// runbook. The key config in config/sync names no path of its own.
if (!empty($settings['file_private_path'])) {
  $tfa_private = $settings['file_private_path'];
  if (!str_starts_with($tfa_private, '/')) {
    $tfa_private = $app_root . '/' . $tfa_private;
  }
  $config['key.key.tfa']['key_provider_settings']['file_location'] = dirname($tfa_private) . '/keys/tfa.key';
}
