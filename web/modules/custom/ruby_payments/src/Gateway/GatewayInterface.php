<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Gateway;

use Drupal\ruby_payments\Entity\Payment;
use Symfony\Component\HttpFoundation\Request;

/**
 * A payment gateway with a hosted payment page.
 */
interface GatewayInterface {

  /**
   * The machine name: razorpay, cashfree or phonepe.
   */
  public function id(): string;

  /**
   * The name shown to patients.
   */
  public function label(): string;

  /**
   * The keys an administrator enters, as name => label.
   *
   * @return string[]
   *   Secret names and labels.
   */
  public function secretFields(): array;

  /**
   * Whether every key is saved.
   */
  public function isConfigured(): bool;

  /**
   * Checks the keys with the gateway.
   *
   * @throws \RuntimeException
   *   If the gateway refuses them.
   */
  public function testConnection(): void;

  /**
   * Creates the hosted payment and returns its page address.
   *
   * Sets gateway_ref on the payment (not saved).
   *
   * @throws \RuntimeException
   *   If the gateway refuses.
   */
  public function start(Payment $payment, string $return_url, string $notify_url): string;

  /**
   * Asks the gateway how the payment stands.
   *
   * @return array
   *   status (paid, pending or failed) and payment_id (the gateway's id for
   *   the successful payment, or '').
   */
  public function check(Payment $payment): array;

  /**
   * Refunds part or all of a paid payment.
   *
   * @return string
   *   The gateway's refund id.
   *
   * @throws \RuntimeException
   *   If the gateway refuses.
   */
  public function refund(Payment $payment, int $paise, string $refund_ref): string;

  /**
   * Whether a webhook request really comes from the gateway.
   */
  public function verifyWebhook(Request $request): bool;

}
