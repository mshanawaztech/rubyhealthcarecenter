<?php

/**
 * @file
 * Hooks provided by Ruby Payments.
 */

declare(strict_types=1);

/**
 * Changes what a patient pays online for a booking.
 *
 * @param float $amount
 *   The amount in rupees, starting from the online price.
 * @param \Drupal\ruby_booking\Entity\Booking $booking
 *   The booking being paid for.
 */
function hook_ruby_payments_booking_amount_alter(float &$amount, $booking): void {
}
