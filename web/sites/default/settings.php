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
