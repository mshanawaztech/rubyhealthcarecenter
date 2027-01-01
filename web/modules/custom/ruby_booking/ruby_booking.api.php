<?php

/**
 * @file
 * Hooks provided by Ruby Booking.
 */

declare(strict_types=1);

/**
 * Acts after a booking is checked in and has a queue visit.
 *
 * @param \Drupal\ruby_booking\Entity\Booking $booking
 *   The booking.
 * @param \Drupal\ruby_queue\Entity\Visit $visit
 *   The new visit in today's queue.
 */
function hook_ruby_booking_checked_in($booking, $visit): void {
}

/**
 * Acts after the patient cancels a booking.
 *
 * @param \Drupal\ruby_booking\Entity\Booking $booking
 *   The cancelled booking.
 */
function hook_ruby_booking_cancelled($booking): void {
}

/**
 * Adds render arrays to the patient's private booking page.
 *
 * @param \Drupal\ruby_booking\Entity\Booking $booking
 *   The booking.
 *
 * @return array
 *   Render arrays keyed by name.
 */
function hook_ruby_booking_page($booking): array {
  return [];
}

/**
 * Adds short notes to the booking's status in the reception list.
 *
 * @param \Drupal\ruby_booking\Entity\Booking $booking
 *   The booking.
 *
 * @return string[]
 *   Notes, such as "Paid online".
 */
function hook_ruby_booking_note($booking): array {
  return [];
}

/**
 * Adds lists of people to call to the reception phone booking page.
 *
 * @return array
 *   Render arrays keyed by name, such as follow-ups due.
 */
function hook_ruby_booking_phone_calls(): array {
  return [];
}
