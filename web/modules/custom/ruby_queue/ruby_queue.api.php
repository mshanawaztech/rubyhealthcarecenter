<?php

/**
 * @file
 * Hooks provided by Ruby Queue.
 */

declare(strict_types=1);

/**
 * Adds buttons to a visit's row on the reception desk.
 *
 * @param \Drupal\ruby_queue\Entity\Visit $visit
 *   The visit.
 *
 * @return array
 *   Render arrays of links.
 */
function hook_ruby_queue_visit_links($visit): array {
  return [];
}
