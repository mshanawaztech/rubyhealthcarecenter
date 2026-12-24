<?php

/**
 * @file
 * Creates the "Request a call back" webform for the Contact page.
 *
 * Run once, then export config:
 *   ddev drush php:script scripts/callback-form.php
 *   ddev drush cex -y
 *
 * Safe to re-run: the form is created only if it doesn't exist.
 */

use Drupal\webform\Entity\Webform;

$id = 'callback_request';
if (Webform::load($id)) {
  echo "Webform $id already exists, left as is.\n";
  return;
}

$elements = <<<'YAML'
intro:
  '#type': processed_text
  '#text': '<p>Leave your number and we will call you back during clinic hours to answer questions or book a consultation.</p>'
  '#format': basic_html
name:
  '#type': textfield
  '#title': 'Your name'
  '#required': true
  '#maxlength': 100
  '#autocomplete': name
phone:
  '#type': tel
  '#title': 'Mobile number'
  '#description': '10-digit Indian mobile number, for example 98765 43210.'
  '#required': true
  '#pattern': '^(\+?91[ \-]?)?[6-9][0-9]{4}[ \-]?[0-9]{5}$'
  '#pattern_error': 'Please enter a valid 10-digit Indian mobile number.'
  '#autocomplete': tel
email:
  '#type': email
  '#title': 'Email (optional)'
  '#autocomplete': email
preferred_time:
  '#type': select
  '#title': 'Best time to call'
  '#required': true
  '#options':
    morning: Morning
    afternoon: Afternoon
    evening: Evening
    any: 'Any time'
  '#default_value': any
reason:
  '#type': select
  '#title': 'What is it about?'
  '#required': true
  '#options':
    consultation: 'General consultation'
    pediatric: "Child's consultation (pediatric)"
    chronic: 'Diabetes or blood pressure follow-up'
    checkup: 'Health check-up'
    camp: 'Opening-day health camp'
    other: Other
message:
  '#type': textarea
  '#title': 'Anything else we should know? (optional)'
  '#description': 'Please do not share detailed medical information here. The doctor will discuss it with you in person.'
  '#rows': 3
  '#maxlength': 500
  '#counter_type': character
  '#counter_maximum': 500
consent:
  '#type': checkbox
  '#title': 'I agree that Ruby Health Care Center may call or message me on this number about my request, as described in the <a href="/privacy-policy">privacy policy</a>.'
  '#required': true
  '#required_error': 'Please agree so that we can contact you.'
actions:
  '#type': webform_actions
  '#title': 'Submit'
  '#submit__label': 'Request a call back'
YAML;

$webform = Webform::create([
  'id' => $id,
  'title' => 'Request a call back',
  'description' => 'Call-back requests from the Contact page. Emailed to info@ and kept for 90 days.',
  'category' => 'Ruby Health Care Center',
  'status' => 'open',
  'elements' => $elements,
]);

$webform->setSettings([
  // Show a message on the same page instead of redirecting.
  'confirmation_type' => 'inline',
  'confirmation_title' => '',
  'confirmation_message' => '<p><strong>Thank you, [webform_submission:values:name].</strong> We have received your request and will call you on [webform_submission:values:phone] during clinic hours.</p><p>For anything urgent, please call the clinic or visit us directly. In a medical emergency, call 108 or 112.</p>',
  'confirmation_back' => TRUE,
  'confirmation_back_label' => 'Send another request',
  // The form lives on /contact, not on its own page.
  'page' => FALSE,
  'form_prepopulate' => FALSE,
  // Data minimisation (DPDP Act): no IP address, delete requests after 90 days.
  'form_disable_remote_addr' => TRUE,
  'purge' => 'all',
  'purge_days' => 90,
  // Stop repeat submissions in quick succession.
  'limit_total' => NULL,
  'entity_limit_total' => NULL,
  'limit_user' => 5,
  'limit_user_interval' => 3600,
  'limit_user_message' => 'You have already sent several requests in the last hour. We will call you back soon.',
] + $webform->getSettings());

// Honeypot spam protection for this form.
$webform->setThirdPartySetting('honeypot', 'honeypot', TRUE);
$webform->setThirdPartySetting('honeypot', 'time_restriction', TRUE);

// Email each request to the clinic inbox.
/** @var \Drupal\webform\Plugin\WebformHandlerManagerInterface $handlers */
$handlers = \Drupal::service('plugin.manager.webform.handler');
$email = $handlers->createInstance('email', [
  'id' => 'email',
  'handler_id' => 'email_clinic',
  'label' => 'Email the clinic',
  'status' => TRUE,
  'weight' => 0,
  'settings' => [
    'states' => ['completed'],
    'to_mail' => 'info@rubyhealthcarecenter.com',
    'from_mail' => '[site:mail]',
    'from_name' => '[site:name]',
    'reply_to' => '[webform_submission:values:email:raw]',
    'subject' => 'Call-back request: [webform_submission:values:name] ([webform_submission:values:reason])',
    'body' => '_default',
    'html' => TRUE,
    'exclude_empty' => TRUE,
  ],
]);
$webform->addWebformHandler($email);
$webform->save();

echo "Webform $id created.\nNow run: ddev drush cex -y\n";
