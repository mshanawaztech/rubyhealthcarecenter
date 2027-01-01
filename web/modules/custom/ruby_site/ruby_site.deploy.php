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

/**
 * Adds Telugu, Hindi and Urdu versions of the starting services and camp.
 *
 * A service or camp page whose English text staff have since changed is left
 * alone and named in the result, so a translation never says something
 * different from the English.
 */
function ruby_site_deploy_10003_translate_services() {
  $manager = \Drupal::languageManager();
  if (!\Drupal::moduleHandler()->moduleExists('content_translation') || !$manager->getLanguage('te')) {
    return 'Languages are not set up; nothing translated.';
  }
  $services = [
    'General OPD Consultation' => [
      'en' => 'Evaluation and treatment for common medical concerns.',
      'te' => [
        'జనరల్ OPD కన్సల్టేషన్',
        'సాధారణ ఆరోగ్య సమస్యలకు పరీక్ష మరియు చికిత్స.',
      ],
      'hi' => [
        'जनरल OPD परामर्श',
        'आम स्वास्थ्य समस्याओं की जाँच और इलाज।',
      ],
      'ur' => [
        'جنرل OPD معائنہ',
        'عام طبی مسائل کی جانچ اور علاج۔',
      ],
    ],
    'Pediatric OPD' => [
      'en' => 'General medical care for infants, children and adolescents.',
      'te' => [
        'పిల్లల OPD',
        'శిశువులు, పిల్లలు మరియు కౌమారదశ వారికి సాధారణ వైద్య సంరక్షణ.',
      ],
      'hi' => [
        'बच्चों की OPD',
        'नवजात शिशुओं, बच्चों और किशोरों के लिए सामान्य चिकित्सा देखभाल।',
      ],
      'ur' => [
        'بچوں کی OPD',
        'نومولود، بچوں اور نوعمروں کے لیے عام طبی دیکھ بھال۔',
      ],
    ],
    'Diabetes Care' => [
      'en' => 'Blood sugar review, lifestyle guidance and follow-up care.',
      'te' => [
        'మధుమేహం (షుగర్) సంరక్షణ',
        'రక్తంలో షుగర్ సమీక్ష, జీవనశైలి సలహాలు మరియు ఫాలో-అప్ సంరక్షణ.',
      ],
      'hi' => [
        'डायबिटीज़ की देखभाल',
        'ब्लड शुगर की समीक्षा, जीवनशैली की सलाह और फ़ॉलो-अप देखभाल।',
      ],
      'ur' => [
        'ذیابیطس (شوگر) کی دیکھ بھال',
        'بلڈ شوگر کا جائزہ، طرزِ زندگی کی رہنمائی اور فالو اپ دیکھ بھال۔',
      ],
    ],
    'Blood Pressure Care' => [
      'en' => 'BP monitoring and ongoing chronic-care support.',
      'te' => [
        'రక్తపోటు (బీపీ) సంరక్షణ',
        'బీపీ పర్యవేక్షణ మరియు దీర్ఘకాలిక సంరక్షణ సహాయం.',
      ],
      'hi' => [
        'ब्लड प्रेशर की देखभाल',
        'बीपी की निगरानी और लंबे समय तक देखभाल में मदद।',
      ],
      'ur' => [
        'بلڈ پریشر کی دیکھ بھال',
        'بی پی کی نگرانی اور مسلسل دیکھ بھال میں مدد۔',
      ],
    ],
    'Health Check-ups' => [
      'en' => 'Preventive health screening and basic clinic assessments.',
      'te' => [
        'ఆరోగ్య పరీక్షలు',
        'ముందస్తు ఆరోగ్య స్క్రీనింగ్ మరియు ప్రాథమిక క్లినిక్ పరీక్షలు.',
      ],
      'hi' => [
        'स्वास्थ्य जाँच',
        'बचाव के लिए स्वास्थ्य जाँच और बुनियादी क्लिनिक जाँच।',
      ],
      'ur' => [
        'ہیلتھ چیک اپ',
        'احتیاطی صحت کی جانچ اور بنیادی کلینک معائنہ۔',
      ],
    ],
    'Minor Procedures' => [
      'en' => 'Minor clinic procedures subject to doctor assessment.',
      'te' => [
        'చిన్న ప్రక్రియలు',
        'డాక్టర్ పరిశీలన తర్వాత క్లినిక్‌లో చేసే చిన్న ప్రక్రియలు.',
      ],
      'hi' => [
        'छोटी प्रक्रियाएँ',
        'डॉक्टर की जाँच के बाद क्लिनिक में होने वाली छोटी प्रक्रियाएँ।',
      ],
      'ur' => [
        'چھوٹے طبی عمل',
        'ڈاکٹر کے معائنے کے بعد کلینک میں کیے جانے والے چھوٹے طبی عمل۔',
      ],
    ],
    'Follow-up Visits' => [
      'en' => 'Planned reviews for ongoing care and treatment progress.',
      'te' => [
        'ఫాలో-అప్ సందర్శనలు',
        'కొనసాగుతున్న చికిత్స మరియు దాని పురోగతి కోసం ముందుగా నిర్ణయించిన సమీక్షలు.',
      ],
      'hi' => [
        'फ़ॉलो-अप विज़िट',
        'चल रहे इलाज और उसकी प्रगति की तय समीक्षा।',
      ],
      'ur' => [
        'فالو اپ کے لیے آمد',
        'جاری علاج اور اس کی پیش رفت کا طے شدہ جائزہ۔',
      ],
    ],
  ];
  $camp = [
    'title' => 'Opening-day free health check-up camp',
    'body' => '<p>Free sugar, blood pressure and basic health checks for the community on the day Ruby Health Care Center opens. Date and timings will be announced soon.</p>',
    'inclusions' => '<ul><li>Blood sugar screening</li><li>Blood pressure check</li><li>Basic health assessment</li></ul>',
    'te' => [
      'ప్రారంభ రోజు ఉచిత ఆరోగ్య పరీక్షల శిబిరం',
      '<p>Ruby Health Care Center ప్రారంభమయ్యే రోజున ప్రజల కోసం ఉచిత షుగర్, రక్తపోటు (బీపీ) మరియు ప్రాథమిక ఆరోగ్య పరీక్షలు. తేదీ మరియు సమయాలు త్వరలో ప్రకటిస్తాము.</p>',
      '<ul><li>రక్తంలో షుగర్ పరీక్ష</li><li>రక్తపోటు (బీపీ) పరీక్ష</li><li>ప్రాథమిక ఆరోగ్య పరీక్ష</li></ul>',
    ],
    'hi' => [
      'उद्घाटन दिवस मुफ़्त स्वास्थ्य जाँच शिविर',
      '<p>Ruby Health Care Center के खुलने के दिन सबके लिए मुफ़्त शुगर, ब्लड प्रेशर (बीपी) और बुनियादी स्वास्थ्य जाँच। तारीख़ और समय जल्द बताया जाएगा।</p>',
      '<ul><li>ब्लड शुगर जाँच</li><li>ब्लड प्रेशर (बीपी) जाँच</li><li>बुनियादी स्वास्थ्य जाँच</li></ul>',
    ],
    'ur' => [
      'افتتاحی دن کا مفت ہیلتھ چیک اپ کیمپ',
      '<p>Ruby Health Care Center کے افتتاح کے دن سب کے لیے مفت شوگر، بلڈ پریشر اور بنیادی صحت کی جانچ۔ تاریخ اور اوقات جلد بتائے جائیں گے۔</p>',
      '<ul><li>بلڈ شوگر کی جانچ</li><li>بلڈ پریشر کی جانچ</li><li>بنیادی صحت کی جانچ</li></ul>',
    ],
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $added = 0;
  $skipped = [];
  foreach ($storage->loadByProperties(['type' => 'service']) as $node) {
    $item = $services[$node->label()] ?? NULL;
    if (!$item || trim((string) $node->get('field_service_highlights')->value) !== $item['en']) {
      $skipped[] = $node->label();
      continue;
    }
    foreach (['te', 'hi', 'ur'] as $langcode) {
      if (!$node->hasTranslation($langcode)) {
        $node->addTranslation($langcode, [
          'title' => $item[$langcode][0],
          'field_service_highlights' => $item[$langcode][1],
        ]);
        $added++;
      }
    }
    $node->save();
  }
  foreach ($storage->loadByProperties(['type' => 'event']) as $node) {
    $same = $node->label() === $camp['title']
      && trim((string) $node->get('body')->value) === $camp['body']
      && trim((string) $node->get('field_camp_inclusions')->value) === $camp['inclusions'];
    if (!$same) {
      $skipped[] = $node->label();
      continue;
    }
    foreach (['te', 'hi', 'ur'] as $langcode) {
      if (!$node->hasTranslation($langcode)) {
        $node->addTranslation($langcode, [
          'title' => $camp[$langcode][0],
          'body' => ['value' => $camp[$langcode][1], 'format' => $node->get('body')->format],
          'field_camp_inclusions' => [
            'value' => $camp[$langcode][2],
            'format' => $node->get('field_camp_inclusions')->format,
          ],
        ]);
        $added++;
      }
    }
    $node->save();
  }
  return $added . ' translations added.' . ($skipped ? ' Changed since launch, so left in English: ' . implode(', ', $skipped) . '.' : '');
}

/**
 * Fills the Telugu, Hindi and Urdu opening hours from the English ones.
 *
 * Only the shift names are translated ("Morning OPD", "Evening OPD" and a few
 * day words); times stay as typed. A box staff already filled in is kept.
 */
function ruby_site_deploy_10004_translated_hours() {
  $words = [
    'te' => [
      'Morning OPD' => 'ఉదయం OPD',
      'Evening OPD' => 'సాయంత్రం OPD',
      'Sunday closed' => 'ఆదివారం సెలవు',
      'Closed' => 'సెలవు',
    ],
    'hi' => [
      'Morning OPD' => 'सुबह की OPD',
      'Evening OPD' => 'शाम की OPD',
      'Sunday closed' => 'रविवार बंद',
      'Closed' => 'बंद',
    ],
    'ur' => [
      'Morning OPD' => 'صبح کی OPD',
      'Evening OPD' => 'شام کی OPD',
      'Sunday closed' => 'اتوار بند',
      'Closed' => 'بند',
    ],
  ];
  $clinic = \Drupal::configFactory()->getEditable('ruby_site.settings');
  $english = (string) $clinic->get('opening_hours');
  $filled = [];
  foreach ($words as $langcode => $map) {
    $key = 'opening_hours_' . $langcode;
    if (trim((string) $clinic->get($key)) !== '') {
      continue;
    }
    $clinic->set($key, $english === '' ? '' : strtr($english, $map));
    if ($english !== '') {
      $filled[] = $langcode;
    }
  }
  $clinic->save();
  return $filled ? 'Opening hours filled for: ' . implode(', ', $filled) . '.' : 'Nothing to fill.';
}
