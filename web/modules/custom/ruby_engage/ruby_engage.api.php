<?php

/**
 * @file
 * Hooks provided by Ruby Engage.
 */

declare(strict_types=1);

/**
 * Adds lines to the after-visit email, such as a referral code.
 *
 * @param \Drupal\ruby_queue\Entity\Visit $visit
 *   The visit seen today.
 *
 * @return string[]
 *   Plain text lines.
 */
function hook_ruby_engage_after_visit($visit): array {
  return [];
}
