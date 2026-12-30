<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Gateway;

use Drupal\ruby_payments\Entity\Payment;
use Symfony\Component\HttpFoundation\Request;

/**
 * Razorpay, through Payment Links (a hosted page).
 *
 * Test and live mode use the same address; the key decides the mode.
 */
final class Razorpay extends GatewayBase {

  /**
   * The API address.
   */
  private const API = 'https://api.razorpay.com/v1';

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'razorpay';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Razorpay';
  }

  /**
   * {@inheritdoc}
   */
  public function secretFields(): array {
    return [
      'key_id' => 'Key ID',
      'key_secret' => 'Key secret',
      'webhook_secret' => 'Webhook secret',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): void {
    $this->call('GET', self::API . '/payment_links', $this->auth() + ['query' => ['count' => 1]]);
  }

  /**
   * {@inheritdoc}
   */
  public function start(Payment $payment, string $return_url, string $notify_url): string {
    $customer = array_filter([
      'name' => (string) $payment->get('payer_name')->value,
      'contact' => $payment->get('payer_mobile')->value ? '+91' . $payment->get('payer_mobile')->value : '',
      'email' => (string) $payment->get('payer_email')->value,
    ]);
    $data = $this->call('POST', self::API . '/payment_links', $this->auth() + [
      'json' => [
        'amount' => $payment->paise(),
        'currency' => 'INR',
        'accept_partial' => FALSE,
        'reference_id' => $payment->label(),
        'description' => mb_substr((string) $payment->get('purpose')->value, 0, 2048),
        'customer' => $customer ?: NULL,
        'notify' => ['sms' => FALSE, 'email' => FALSE],
        'reminder_enable' => FALSE,
        'callback_url' => $return_url,
        'callback_method' => 'get',
        'expire_by' => time() + 2 * 86400,
      ],
    ]);
    if (empty($data['id']) || empty($data['short_url'])) {
      throw new \RuntimeException('Razorpay did not return a payment page.');
    }
    $payment->set('gateway_ref', $data['id']);
    return (string) $data['short_url'];
  }

  /**
   * {@inheritdoc}
   */
  public function check(Payment $payment): array {
    $data = $this->call('GET', self::API . '/payment_links/' . rawurlencode((string) $payment->get('gateway_ref')->value), $this->auth());
    $status = (string) ($data['status'] ?? '');
    $payment_id = '';
    foreach ((array) ($data['payments'] ?? []) as $item) {
      if (($item['status'] ?? '') === 'captured' && !empty($item['payment_id'])) {
        $payment_id = (string) $item['payment_id'];
      }
    }
    return [
      'status' => $status === 'paid' ? 'paid' : (in_array($status, ['expired', 'cancelled'], TRUE) ? 'failed' : 'pending'),
      'payment_id' => $payment_id,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function refund(Payment $payment, int $paise, string $refund_ref): string {
    $data = $this->call('POST', self::API . '/payments/' . rawurlencode((string) $payment->get('gateway_payment')->value) . '/refund', $this->auth() + [
      'json' => ['amount' => $paise, 'receipt' => $refund_ref],
    ]);
    return (string) ($data['id'] ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function verifyWebhook(Request $request): bool {
    $secret = $this->secret('webhook_secret');
    $signature = (string) $request->headers->get('X-Razorpay-Signature', '');
    return $secret !== '' && $signature !== '' && hash_equals(self::signature($request->getContent(), $secret), $signature);
  }

  /**
   * HMAC-SHA256 as Razorpay signs webhooks and callbacks.
   */
  public static function signature(string $payload, string $secret): string {
    return hash_hmac('sha256', $payload, $secret);
  }

  /**
   * Basic authentication with the key id and secret.
   */
  private function auth(): array {
    return ['auth' => [$this->secret('key_id'), $this->secret('key_secret')]];
  }

}
