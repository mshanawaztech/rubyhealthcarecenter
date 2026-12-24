<?php

/**
 * @file
 * SEO configuration for the Ruby launch website.
 *
 * Run once, then export config:
 *   ddev drush php:script scripts/seo.php
 *   ddev drush cex -y
 *
 * Safe to re-run.
 */

use Drupal\metatag\Entity\MetatagDefaults;
use Drupal\simple_sitemap\Queue\QueueWorker;

$site_description = 'Ruby Health Care Center is an OPD clinic in Gachibowli, Hyderabad, offering general medicine, pediatric OPD, diabetes and blood pressure care, and health check-ups.';

// 1. Open Graph tags, so links shared on WhatsApp and Facebook show a proper title and text.
\Drupal::service('module_installer')->install(['metatag_open_graph']);
echo "Open Graph tags enabled\n";

// 2. Meta tag defaults.
$defaults = [
  'global' => [
    'title' => '[current-page:title] | [site:name]',
    'description' => $site_description,
    'canonical_url' => '[current-page:url]',
    'og_site_name' => '[site:name]',
    'og_type' => 'website',
    'og_url' => '[current-page:url]',
    'og_title' => '[current-page:title]',
    'og_description' => $site_description,
    'og_locale' => 'en_IN',
  ],
  'front' => [
    'title' => 'Ruby Health Care Center | OPD Clinic in Gachibowli, Hyderabad',
    'canonical_url' => '[site:url]',
    'shortlink' => '[site:url]',
    'og_url' => '[site:url]',
    'og_title' => 'Ruby Health Care Center, Gachibowli',
  ],
  'node' => [
    'title' => '[node:title] | [site:name]',
    'description' => '[node:summary]',
    'canonical_url' => '[node:url]',
    'og_url' => '[node:url]',
    'og_title' => '[node:title]',
    'og_description' => '[node:summary]',
  ],
  'node__doctor' => [
    'description' => '[node:title], [node:field_specialty] at Ruby Health Care Center, Gachibowli, Hyderabad. [node:field_qualifications].',
    'og_description' => '[node:title], [node:field_specialty] at Ruby Health Care Center, Gachibowli.',
    'og_type' => 'profile',
    'og_image' => '[node:field_photo:entity:url]',
  ],
  'node__service' => [
    'title' => '[node:title] in Gachibowli | [site:name]',
    'description' => '[node:field_service_highlights] [node:title] at Ruby Health Care Center, Gachibowli, Hyderabad.',
    'og_description' => '[node:field_service_highlights]',
  ],
  'node__event' => [
    'description' => '[node:summary]',
    'og_type' => 'article',
  ],
];
foreach ($defaults as $id => $tags) {
  $entity = MetatagDefaults::load($id)
    ?: MetatagDefaults::create(['id' => $id, 'label' => ucwords(str_replace(['node__', '_'], ['Content: ', ' '], $id))]);
  $entity->set('tags', $tags + ($entity->get('tags') ?: []));
  $entity->save();
  echo "Meta tag defaults '$id' ready\n";
}

// 3. XML sitemap: doctors, services and events, plus the custom pages.
$generator = \Drupal::service('simple_sitemap.generator');
$entities = $generator->entityManager();
$entities->enableEntityType('node');
$entities->setBundleSettings('node', 'doctor', ['index' => TRUE, 'priority' => '0.7', 'changefreq' => 'monthly', 'include_images' => TRUE]);
$entities->setBundleSettings('node', 'service', ['index' => TRUE, 'priority' => '0.7', 'changefreq' => 'monthly', 'include_images' => FALSE]);
$entities->setBundleSettings('node', 'event', ['index' => TRUE, 'priority' => '0.6', 'changefreq' => 'weekly', 'include_images' => FALSE]);
echo "Sitemap: doctor, service and event pages included\n";

$links = $generator->customLinkManager();
$links->remove();
$pages = [
  '/' => ['1.0', 'weekly'],
  '/services' => ['0.9', 'monthly'],
  '/doctors' => ['0.9', 'monthly'],
  '/opening-day-health-camp' => ['0.8', 'weekly'],
  '/contact' => ['0.8', 'monthly'],
  '/privacy-policy' => ['0.2', 'yearly'],
  '/terms-of-use' => ['0.2', 'yearly'],
  '/medical-disclaimer' => ['0.2', 'yearly'],
];
foreach ($pages as $path => [$priority, $changefreq]) {
  $links->add($path, ['priority' => $priority, 'changefreq' => $changefreq]);
}
echo "Sitemap: " . count($pages) . " custom pages included\n";

$generator->rebuildQueue()->generate(QueueWorker::GENERATE_TYPE_BACKEND);
echo "Sitemap generated\n\nDone. Now run: ddev drush cex -y\n";
