<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_payments\Unit;

use Drupal\ruby_payments\Gateway\Cashfree;
use Drupal\ruby_payments\Gateway\PhonePe;
use Drupal\ruby_payments\Gateway\Razorpay;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Webhook signatures match each gateway's documented algorithm.
 */
#[Group('ruby_payments')]
final class SignatureTest extends UnitTestCase {

  /**
   * Razorpay: hex HMAC-SHA256 of the raw body with the webhook secret.
   */
  public function testRazorpay(): void {
    $this->assertSame(hash_hmac('sha256', '{"a":1}', 'whsec'), Razorpay::signature('{"a":1}', 'whsec'));
  }

  /**
   * Cashfree: base64 HMAC-SHA256 of timestamp followed by the raw body.
   */
  public function testCashfree(): void {
    $expected = base64_encode(hash_hmac('sha256', '1617695238078{"a":1}', 'secret', TRUE));
    $this->assertSame($expected, Cashfree::signature('1617695238078', '{"a":1}', 'secret'));
    $this->assertNotSame($expected, Cashfree::signature('1617695238079', '{"a":1}', 'secret'));
  }

  /**
   * PhonePe: SHA-256 of "username:password".
   */
  public function testPhonePe(): void {
    $this->assertSame(hash('sha256', 'user:pass'), PhonePe::signature('user', 'pass'));
  }

}
