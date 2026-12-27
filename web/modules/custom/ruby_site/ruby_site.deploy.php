<?php

/**
 * @file
 * Deploy hooks for Ruby Site.
 *
 * Each runs once per environment, during `drush deploy` (staging and
 * production) or `drush deploy:hook` (local).
 */

use Drupal\node\Entity\Node;

/**
 * Creates the starting list of clinic services.
 */
function ruby_site_deploy_10001_initial_services() {
  $existing = \Drupal::entityQuery('node')
    ->accessCheck(FALSE)
    ->condition('type', 'service')
    ->count()
    ->execute();
  if ($existing) {
    return 'Services already exist; nothing created.';
  }

  $services = [
    ['General OPD Consultation', 'Evaluation and treatment for common medical concerns.'],
    ['Pediatric OPD', 'General medical care for infants, children and adolescents.'],
    ['Diabetes Care', 'Blood sugar review, lifestyle guidance and follow-up care.'],
    ['Blood Pressure Care', 'BP monitoring and ongoing chronic-care support.'],
    ['Health Check-ups', 'Preventive health screening and basic clinic assessments.'],
    ['Minor Procedures', 'Minor clinic procedures subject to doctor assessment.'],
    ['Follow-up Visits', 'Planned reviews for ongoing care and treatment progress.'],
  ];
  foreach ($services as $i => [$title, $summary]) {
    Node::create([
      'type' => 'service',
      'title' => $title,
      'field_service_highlights' => $summary,
      'field_display_order' => ($i + 1) * 10,
      'status' => 1,
      'uid' => 1,
    ])->save();
  }
  return count($services) . ' services created.';
}

/**
 * Creates the opening-day health camp page (date to be filled in by staff).
 */
function ruby_site_deploy_10002_opening_day_camp() {
  $existing = \Drupal::entityQuery('node')
    ->accessCheck(FALSE)
    ->condition('type', 'event')
    ->count()
    ->execute();
  if ($existing) {
    return 'An event already exists; nothing created.';
  }

  Node::create([
    'type' => 'event',
    'title' => 'Opening-day free health check-up camp',
    'body' => [
      'value' => '<p>Free sugar, blood pressure and basic health checks for the community on the day Ruby Health Care Center opens. Date and timings will be announced soon.</p>',
      'format' => 'basic_html',
    ],
    'field_camp_inclusions' => [
      'value' => '<ul><li>Blood sugar screening</li><li>Blood pressure check</li><li>Basic health assessment</li></ul>',
      'format' => 'basic_html',
    ],
    'status' => 1,
    'uid' => 1,
  ])->save();
  return 'Opening-day camp page created.';
}
