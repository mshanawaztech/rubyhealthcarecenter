<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Gateway;

use Drupal\ruby_payments\Entity\Payment;
use Symfony\Component\HttpFoundation\Request;

/**
 * Cashfree, through Payment Links (a hosted page).
 */
final class Cashfree extends GatewayBase {

  /**
   * The API version this adapter was written for.
   */
  private const VERSION = '2023-08-01';

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'cashfree';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Cashfree';
  }

  /**
   * {@inheritdoc}
   */
  public function secretFields(): array {
    return [
      'client_id' => 'App ID (x-client-id)',
      'client_secret' => 'Secret key (x-client-secret)',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): void {
    try {
      $this->call('GET', $this->base() . '/links/ruby-connection-test', $this->headers());
    }
    catch (\RuntimeException $e) {
      // A missing link means the keys were accepted; a key problem is 401.
      if (!str_contains($e->getMessage(), 'HTTP 404')) {
        throw $e;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function start(Payment $payment, string $return_url, string $notify_url): string {
    $data = $this->call('POST', $this->base() . '/links', $this->headers() + [
      'json' => [
        'link_id' => $payment->label(),
        'link_amount' => round($payment->amount(), 2),
        'link_currency' => 'INR',
        'link_purpose' => mb_substr((string) $payment->get('purpose')->value, 0, 500),
        'customer_details' => array_filter([
          'customer_phone' => (string) ($payment->get('payer_mobile')->value ?: '9999999999'),
          'customer_email' => (string) $payment->get('payer_email')->value,
          'customer_name' => (string) $payment->get('payer_name')->value,
        ]),
        'link_notify' => ['send_sms' => FALSE, 'send_email' => FALSE],
        'link_meta' => ['return_url' => $return_url, 'notify_url' => $notify_url],
        'link_expiry_time' => gmdate('Y-m-d\TH:i:s\Z', time() + 2 * 86400),
      ],
    ]);
    if (empty($data['link_url'])) {
      throw new \RuntimeException('Cashfree did not return a payment page.');
    }
    $payment->set('gateway_ref', (string) ($data['link_id'] ?? $payment->label()));
    return (string) $data['link_url'];
  }

  /**
   * {@inheritdoc}
   */
  public function check(Payment $payment): array {
    $link = rawurlencode((string) $payment->get('gateway_ref')->value);
    $data = $this->call('GET', $this->base() . '/links/' . $link, $this->headers());
    $status = (string) ($data['link_status'] ?? '');
    $payment_id = '';
    if ($status === 'PAID') {
      $orders = $this->call('GET', $this->base() . '/links/' . $link . '/orders', $this->headers());
      foreach ($orders as $order) {
        if (($order['order_status'] ?? '') === 'PAID') {
          $payment_id = (string) ($order['order_id'] ?? '');
        }
      }
    }
    return [
      'status' => $status === 'PAID' ? 'paid' : (in_array($status, ['EXPIRED', 'CANCELLED'], TRUE) ? 'failed' : 'pending'),
      'payment_id' => $payment_id,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function refund(Payment $payment, int $paise, string $refund_ref): string {
    $order = rawurlencode((string) $payment->get('gateway_payment')->value);
    $data = $this->call('POST', $this->base() . '/orders/' . $order . '/refunds', $this->headers() + [
      'json' => ['refund_amount' => round($paise / 100, 2), 'refund_id' => $refund_ref],
    ]);
    return (string) ($data['cf_refund_id'] ?? $data['refund_id'] ?? $refund_ref);
  }

  /**
   * {@inheritdoc}
   */
  public function verifyWebhook(Request $request): bool {
    $secret = $this->secret('client_secret');
    $signature = (string) $request->headers->get('x-webhook-signature', '');
    $timestamp = (string) $request->headers->get('x-webhook-timestamp', '');
    return $secret !== '' && $signature !== '' && $timestamp !== ''
      && hash_equals(self::signature($timestamp, $request->getContent(), $secret), $signature);
  }

  /**
   * Base64 HMAC-SHA256 of timestamp + raw body, as Cashfree signs webhooks.
   */
  public static function signature(string $timestamp, string $body, string $secret): string {
    return base64_encode(hash_hmac('sha256', $timestamp . $body, $secret, TRUE));
  }

  /**
   * The API base for the mode.
   */
  private function base(): string {
    return $this->live ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
  }

  /**
   * Authentication and version headers.
   */
  private function headers(): array {
    return [
      'headers' => [
        'x-client-id' => $this->secret('client_id'),
        'x-client-secret' => $this->secret('client_secret'),
        'x-api-version' => self::VERSION,
        'Accept' => 'application/json',
      ],
    ];
  }

}
