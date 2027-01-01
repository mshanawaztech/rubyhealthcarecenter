<?php

/**
 * @file
 * One-time local setup of the Telugu, Hindi and Urdu website.
 *
 * Run locally only, after enabling language, locale, content_translation and
 * config_translation: ddev drush php:script scripts/languages-setup-local.php
 * then ddev drush cex -y. Servers get the result through config import; the
 * page text comes from web/modules/custom/ruby_site/translations/*.po, which
 * deploy-remote.sh imports on every deploy. Safe to run again.
 */

declare(strict_types=1);

use Drupal\block\Entity\Block;
use Drupal\Component\Gettext\PoStreamReader;
use Drupal\Component\Serialization\Yaml;
use Drupal\field\Entity\FieldConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\views\Entity\View;

// Never download translations from localize.drupal.org: ours are in git.
\Drupal::configFactory()->getEditable('locale.settings')
  ->set('translation.import_enabled', FALSE)
  ->set('translation.use_source', 'local')
  ->save();

// English stays the default, with no prefix. Names show in the switcher, so
// each language is named in its own script.
$english = ConfigurableLanguage::load('en');
$english->set('label', 'English')->set('weight', 0)->save();
$languages = [
  'te' => ['తెలుగు', ConfigurableLanguage::DIRECTION_LTR, 1],
  'hi' => ['हिन्दी', ConfigurableLanguage::DIRECTION_LTR, 2],
  'ur' => ['اردو', ConfigurableLanguage::DIRECTION_RTL, 3],
];
foreach ($languages as $id => [$label, $direction, $weight]) {
  $language = ConfigurableLanguage::load($id) ?? ConfigurableLanguage::createFromLangcode($id);
  $language->set('label', $label)->set('direction', $direction)->set('weight', $weight)->save();
}

// The language comes from the address: /te/…, /hi/…, /ur/…; English has none.
\Drupal::configFactory()->getEditable('language.negotiation')
  ->set('url.source', 'path_prefix')
  ->set('url.prefixes', ['en' => '', 'te' => 'te', 'hi' => 'hi', 'ur' => 'ur'])
  ->save();
\Drupal::configFactory()->getEditable('language.types')
  ->set('negotiation.language_interface.enabled', ['language-url' => -8, 'language-selected' => 12])
  ->set('negotiation.language_interface.method_weights', ['language-url' => -8, 'language-selected' => 12])
  ->save();

// Switcher in the header, beside the menu.
$block = Block::load('ruby_language_switcher') ?? Block::create([
  'id' => 'ruby_language_switcher',
  'theme' => 'ruby',
  'plugin' => 'language_block:language_interface',
]);
$block->set('region', 'header');
$block->set('weight', 20);
$block->set('settings', [
  'id' => 'language_block:language_interface',
  'label' => 'Language',
  'label_display' => '0',
  'provider' => 'language',
]);
$block->save();

// Services and the health camp can be translated; doctors stay as entered.
$translation = \Drupal::service('content_translation.manager');
$fields = [
  'service' => ['body', 'field_service_highlights'],
  'event' => ['body', 'field_camp_inclusions'],
];
foreach ($fields as $bundle => $names) {
  $settings = ContentLanguageSettings::loadByEntityTypeBundle('node', $bundle);
  $settings->setDefaultLangcode('en')->setLanguageAlterable(FALSE)->save();
  $translation->setEnabled('node', $bundle, TRUE);
  foreach ($names as $name) {
    $field = FieldConfig::loadByName('node', $bundle, $name);
    if ($field) {
      $field->setTranslatable(TRUE)->save();
    }
  }
}
\Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
\Drupal::service('router.builder')->setRebuildNeeded();

// Listings: one row per service (the original), shown in the page's language
// when a translation exists, otherwise in English.
foreach (['ruby_services', 'ruby_health_camp', 'ruby_doctors'] as $id) {
  $view = View::load($id);
  if (!$view) {
    continue;
  }
  $display = &$view->getDisplay('default');
  $display['display_options']['rendering_language'] = '***LANGUAGE_language_content***';
  $display['display_options']['filters']['default_langcode'] = [
    'id' => 'default_langcode',
    'table' => 'node_field_data',
    'field' => 'default_langcode',
    'relationship' => 'none',
    'group_type' => 'group',
    'admin_label' => '',
    'entity_type' => 'node',
    'entity_field' => 'default_langcode',
    'plugin_id' => 'boolean',
    'operator' => '=',
    'value' => '1',
    'group' => 1,
    'exposed' => FALSE,
    'expose' => ['operator_id' => '', 'label' => '', 'description' => '', 'use_operator' => FALSE, 'operator' => '', 'operator_limit_selection' => FALSE, 'operator_list' => [], 'identifier' => '', 'required' => FALSE, 'remember' => FALSE, 'multiple' => FALSE, 'remember_roles' => ['authenticated' => 'authenticated']],
    'is_grouped' => FALSE,
  ];
  unset($display);
  $view->save();
}

// The call-back form and the footer heading are config: their translations
// are config too, taken from the same .po files as the page text. Run this
// script again after changing those strings in a .po file.
$translatable = ['#title', '#description', '#pattern_error', '#required_error', '#text', '#submit__label'];
$webform = \Drupal::config('webform.webform.callback_request');
$elements = Yaml::decode((string) $webform->get('elements'));
$confirmation = (string) $webform->get('settings.confirmation_message');
$heading = (string) \Drupal::config('block.block.ruby_clinic_contact')->get('settings.heading');
foreach (array_keys($languages) as $langcode) {
  $map = [];
  $reader = new PoStreamReader();
  $reader->setURI(DRUPAL_ROOT . '/modules/custom/ruby_site/translations/' . $langcode . '.po');
  $reader->open();
  while ($item = $reader->readItem()) {
    if (!$item->isPlural() && !$item->getContext()) {
      $map[$item->getSource()] = $item->getTranslation();
    }
  }
  $translated = [];
  foreach ($elements as $key => $element) {
    foreach ($translatable as $property) {
      if (isset($element[$property], $map[$element[$property]])) {
        $translated[$key][$property] = $map[$element[$property]];
      }
    }
    foreach ($element['#options'] ?? [] as $value => $label) {
      if (isset($map[$label])) {
        $translated[$key]['#options'][$value] = $map[$label];
      }
    }
  }
  $overrides = \Drupal::languageManager();
  $overrides->getLanguageConfigOverride($langcode, 'webform.webform.callback_request')
    ->set('elements', Yaml::encode($translated))
    ->set('settings.confirmation_message', $map[$confirmation] ?? $confirmation)
    ->save();
  $overrides->getLanguageConfigOverride($langcode, 'block.block.ruby_clinic_contact')
    ->set('settings.heading', $map[$heading] ?? $heading)
    ->save();
}

echo "Languages set up. Now: ddev drush cex -y\n";
