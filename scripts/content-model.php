<?php

/**
 * @file
 * Builds the editable content model for the Ruby launch website.
 *
 * Run once, then export config:
 *   ddev drush php:script scripts/content-model.php
 *   ddev drush cex -y
 *
 * Safe to re-run: everything is created only if missing, and form and view
 * displays are re-applied to the same settings.
 */

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\pathauto\Entity\PathautoPattern;
use Drupal\views\Entity\View;

/**
 * Creates a node field (storage + instance) if it doesn't exist.
 */
function ruby_cm_field(string $bundle, string $name, string $type, string $label, array $opts = []): void {
  if (!FieldStorageConfig::loadByName('node', $name)) {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => $type,
      'cardinality' => 1,
      'settings' => $opts['storage'] ?? [],
    ])->save();
  }
  if (!FieldConfig::loadByName('node', $bundle, $name)) {
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $label,
      'required' => $opts['required'] ?? FALSE,
      'description' => $opts['description'] ?? '',
      'settings' => $opts['settings'] ?? [],
    ])->save();
  }
  echo "Field node.$bundle.$name ready\n";
}

/**
 * Applies an edit form layout: [field => [widget, weight, settings]].
 */
function ruby_cm_form(string $bundle, array $components, array $hide = []): void {
  $display = EntityFormDisplay::load("node.$bundle.default")
    ?: EntityFormDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => $bundle,
      'mode' => 'default',
      'status' => TRUE,
    ]);
  foreach ($components as $name => [$type, $weight, $settings]) {
    $display->setComponent($name, ['type' => $type, 'weight' => $weight, 'settings' => $settings]);
  }
  foreach ($hide as $name) {
    $display->removeComponent($name);
  }
  $display->save();
  echo "Form display node.$bundle.default ready\n";
}

/**
 * Applies a view display: [field => [formatter, weight, label, settings]].
 * Every component not listed is hidden.
 */
function ruby_cm_view(string $bundle, string $mode, array $components): void {
  $display = EntityViewDisplay::load("node.$bundle.$mode")
    ?: EntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => $bundle,
      'mode' => $mode,
      'status' => TRUE,
    ]);
  $display->setStatus(TRUE);
  foreach (array_keys($display->getComponents()) as $name) {
    if (!isset($components[$name])) {
      $display->removeComponent($name);
    }
  }
  foreach ($components as $name => [$type, $weight, $label, $settings]) {
    $display->setComponent($name, [
      'type' => $type,
      'weight' => $weight,
      'label' => $label,
      'settings' => $settings,
    ]);
  }
  $display->save();
  echo "View display node.$bundle.$mode ready\n";
}

/**
 * Creates a simple listing View of published nodes of one bundle.
 */
function ruby_cm_listing(string $id, string $label, string $bundle, array $sorts, array $extra_filters, int $limit, string $view_mode, string $empty): void {
  if (View::load($id)) {
    echo "View $id exists, left as is\n";
    return;
  }
  $filters = [
    'status' => [
      'id' => 'status', 'table' => 'node_field_data', 'field' => 'status',
      'entity_type' => 'node', 'entity_field' => 'status', 'plugin_id' => 'boolean',
      'operator' => '=', 'value' => '1', 'group' => 1, 'expose' => ['operator' => ''],
    ],
    'type' => [
      'id' => 'type', 'table' => 'node_field_data', 'field' => 'type',
      'entity_type' => 'node', 'entity_field' => 'type', 'plugin_id' => 'bundle',
      'operator' => 'in', 'value' => [$bundle => $bundle], 'group' => 1,
    ],
  ] + $extra_filters;

  $options = [
    'title' => $label,
    'access' => ['type' => 'perm', 'options' => ['perm' => 'access content']],
    'cache' => ['type' => 'tag', 'options' => []],
    'query' => ['type' => 'views_query', 'options' => []],
    'exposed_form' => ['type' => 'basic', 'options' => []],
    'pager' => $limit
      ? ['type' => 'some', 'options' => ['items_per_page' => $limit, 'offset' => 0]]
      : ['type' => 'none', 'options' => ['offset' => 0]],
    'style' => ['type' => 'default', 'options' => ['grouping' => [], 'row_class' => 'ruby-card', 'default_row_class' => TRUE, 'uses_fields' => FALSE]],
    'row' => ['type' => 'entity:node', 'options' => ['view_mode' => $view_mode, 'relationship' => 'none']],
    'filters' => $filters,
    'sorts' => $sorts,
    'empty' => [
      'area_text_custom' => [
        'id' => 'area_text_custom', 'table' => 'views', 'field' => 'area_text_custom',
        'plugin_id' => 'text_custom', 'empty' => TRUE, 'tokenize' => FALSE, 'content' => $empty,
      ],
    ],
  ];

  View::create([
    'id' => $id,
    'label' => $label,
    'description' => "Published $bundle content for the public website.",
    'base_table' => 'node_field_data',
    'base_field' => 'nid',
    'display' => [
      'default' => [
        'id' => 'default',
        'display_plugin' => 'default',
        'display_title' => 'Default',
        'position' => 0,
        'display_options' => $options,
      ],
    ],
  ])->save();
  echo "View $id created\n";
}

// ---------------------------------------------------------------------------
// 1. New fields.
// ---------------------------------------------------------------------------
ruby_cm_field('doctor', 'field_photo', 'image', 'Photo', [
  'description' => 'A clear, professional head-and-shoulders photo. JPG, PNG or WebP, up to 5 MB.',
  'settings' => [
    'file_directory' => 'doctors',
    'file_extensions' => 'png jpg jpeg webp',
    'max_filesize' => '5 MB',
    'alt_field' => TRUE,
    'alt_field_required' => TRUE,
  ],
]);
ruby_cm_field('doctor', 'field_specialty', 'string', 'Speciality', [
  'description' => 'Shown under the name, for example: General Medicine and Pediatrics.',
]);
ruby_cm_field('doctor', 'field_details_verified', 'boolean', 'Details verified', [
  'description' => "Tick only after the clinic has checked this doctor's qualifications and active medical council registration. Only verified doctors appear on the website.",
  'settings' => ['on_label' => 'Verified', 'off_label' => 'Not verified'],
]);
ruby_cm_field('service', 'field_display_order', 'integer', 'Display order', [
  'description' => 'Lower numbers appear first on the Services page.',
]);

// ---------------------------------------------------------------------------
// 2. Edit forms.
// ---------------------------------------------------------------------------
$meta = [
  'uid' => ['entity_reference_autocomplete', 90, ['match_operator' => 'CONTAINS', 'size' => 60, 'placeholder' => '']],
  'created' => ['datetime_timestamp', 91, []],
  'path' => ['path', 92, []],
  'status' => ['boolean_checkbox', 99, ['display_label' => TRUE]],
];
$hide = ['promote', 'sticky'];

ruby_cm_form('doctor', [
  'title' => ['string_textfield', 0, ['size' => 60, 'placeholder' => 'Dr. Full Name']],
  'field_specialty' => ['string_textfield', 1, ['size' => 60, 'placeholder' => '']],
  'field_photo' => ['image_image', 2, ['progress_indicator' => 'throbber', 'preview_image_style' => 'thumbnail']],
  'field_qualifications' => ['string_textfield', 3, ['size' => 60, 'placeholder' => '']],
  'field_registration_number' => ['string_textfield', 4, ['size' => 60, 'placeholder' => '']],
  'field_shift' => ['string_textfield', 5, ['size' => 60, 'placeholder' => '']],
  'body' => ['text_textarea_with_summary', 6, ['rows' => 9, 'summary_rows' => 3, 'placeholder' => '', 'show_summary' => FALSE]],
  'field_details_verified' => ['boolean_checkbox', 7, ['display_label' => TRUE]],
] + $meta, $hide);

ruby_cm_form('service', [
  'title' => ['string_textfield', 0, ['size' => 60, 'placeholder' => '']],
  'field_service_highlights' => ['string_textarea', 1, ['rows' => 3, 'placeholder' => '']],
  'body' => ['text_textarea_with_summary', 2, ['rows' => 9, 'summary_rows' => 3, 'placeholder' => '', 'show_summary' => FALSE]],
  'field_display_order' => ['number', 3, ['placeholder' => '']],
] + $meta, $hide);

ruby_cm_form('event', [
  'title' => ['string_textfield', 0, ['size' => 60, 'placeholder' => '']],
  'field_event_date' => ['datetime_default', 1, []],
  'field_camp_inclusions' => ['text_textarea', 2, ['rows' => 5, 'placeholder' => '']],
  'body' => ['text_textarea_with_summary', 3, ['rows' => 9, 'summary_rows' => 3, 'placeholder' => '', 'show_summary' => FALSE]],
] + $meta, $hide);

// ---------------------------------------------------------------------------
// 3. Display: full page ("default") and listing card ("card").
// ---------------------------------------------------------------------------
ruby_cm_view('doctor', 'default', [
  'field_photo' => ['image', 0, 'hidden', ['image_style' => 'large', 'image_link' => '', 'image_loading' => ['attribute' => 'eager']]],
  'field_specialty' => ['string', 1, 'hidden', ['link_to_entity' => FALSE]],
  'field_qualifications' => ['string', 2, 'inline', ['link_to_entity' => FALSE]],
  'field_registration_number' => ['string', 3, 'inline', ['link_to_entity' => FALSE]],
  'field_shift' => ['string', 4, 'inline', ['link_to_entity' => FALSE]],
  'body' => ['text_default', 5, 'hidden', []],
]);
ruby_cm_view('doctor', 'card', [
  'field_photo' => ['image', 0, 'hidden', ['image_style' => 'medium', 'image_link' => 'content', 'image_loading' => ['attribute' => 'lazy']]],
  'field_specialty' => ['string', 1, 'hidden', ['link_to_entity' => FALSE]],
  'field_qualifications' => ['string', 2, 'hidden', ['link_to_entity' => FALSE]],
  'field_shift' => ['string', 3, 'inline', ['link_to_entity' => FALSE]],
]);
ruby_cm_view('service', 'default', [
  'field_service_highlights' => ['basic_string', 0, 'hidden', []],
  'body' => ['text_default', 1, 'hidden', []],
]);
ruby_cm_view('service', 'card', [
  'field_service_highlights' => ['basic_string', 0, 'hidden', []],
]);
ruby_cm_view('event', 'default', [
  'field_event_date' => ['datetime_default', 0, 'inline', ['timezone_override' => '', 'format_type' => 'long']],
  'body' => ['text_default', 1, 'hidden', []],
  'field_camp_inclusions' => ['text_default', 2, 'above', []],
]);

// ---------------------------------------------------------------------------
// 4. Listings used by the public pages.
// ---------------------------------------------------------------------------
$by_title = [
  'title' => [
    'id' => 'title', 'table' => 'node_field_data', 'field' => 'title',
    'entity_type' => 'node', 'entity_field' => 'title', 'plugin_id' => 'standard',
    'order' => 'ASC', 'expose' => ['label' => ''], 'exposed' => FALSE,
  ],
];

ruby_cm_listing('ruby_doctors', 'Doctors', 'doctor', $by_title, [
  'field_details_verified_value' => [
    'id' => 'field_details_verified_value', 'table' => 'node__field_details_verified',
    'field' => 'field_details_verified_value', 'plugin_id' => 'boolean',
    'operator' => '=', 'value' => '1', 'group' => 1,
  ],
], 0, 'card', '<p>Doctor profiles, qualifications and medical council registration numbers will be published here once verified. Please call or WhatsApp the clinic for consultation timings.</p>');

ruby_cm_listing('ruby_services', 'Services', 'service', [
  'field_display_order_value' => [
    'id' => 'field_display_order_value', 'table' => 'node__field_display_order',
    'field' => 'field_display_order_value', 'plugin_id' => 'standard',
    'order' => 'ASC', 'expose' => ['label' => ''], 'exposed' => FALSE,
  ],
] + $by_title, [], 0, 'card', '<p>Our list of services is being updated. Please call the clinic to ask about a service.</p>');

ruby_cm_listing('ruby_health_camp', 'Health camp', 'event', [
  'field_event_date_value' => [
    'id' => 'field_event_date_value', 'table' => 'node__field_event_date',
    'field' => 'field_event_date_value', 'plugin_id' => 'datetime',
    'order' => 'DESC', 'granularity' => 'second', 'expose' => ['label' => ''], 'exposed' => FALSE,
  ],
  'created' => [
    'id' => 'created', 'table' => 'node_field_data', 'field' => 'created',
    'entity_type' => 'node', 'entity_field' => 'created', 'plugin_id' => 'date',
    'order' => 'DESC', 'granularity' => 'second', 'expose' => ['label' => ''], 'exposed' => FALSE,
  ],
], [], 1, 'default', '<p>Camp date, timings and details will be announced soon.</p>');

// ---------------------------------------------------------------------------
// 5. Clean URLs for profile and detail pages.
// ---------------------------------------------------------------------------
foreach (['doctor' => 'doctors/[node:title]', 'service' => 'services/[node:title]', 'event' => 'events/[node:title]'] as $bundle => $pattern) {
  $id = "ruby_$bundle";
  if (PathautoPattern::load($id)) {
    continue;
  }
  $p = PathautoPattern::create([
    'id' => $id,
    'label' => ucfirst($bundle) . ' pages',
    'type' => 'canonical_entities:node',
    'pattern' => $pattern,
    'weight' => 0,
  ]);
  $p->addSelectionCondition([
    'id' => 'entity_bundle:node',
    'bundles' => [$bundle => $bundle],
    'negate' => FALSE,
    'context_mapping' => ['node' => 'node'],
  ]);
  $p->save();
  echo "URL pattern $pattern ready\n";
}

echo "\nDone. Now run: ddev drush cex -y\n";
