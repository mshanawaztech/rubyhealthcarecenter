<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Gateway;

use Drupal\ruby_payments\Entity\Payment;
use Symfony\Component\HttpFoundation\Request;

/**
 * PhonePe PG, through Standard Checkout v2 (a hosted page).
 */
final class PhonePe extends GatewayBase {

  /**
   * The access token for this request, once fetched.
   */
  private string $token = '';

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'phonepe';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'PhonePe';
  }

  /**
   * {@inheritdoc}
   */
  public function secretFields(): array {
    return [
      'client_id' => 'Client ID',
      'client_secret' => 'Client secret',
      'client_version' => 'Client version',
      'webhook_username' => 'Webhook username',
      'webhook_password' => 'Webhook password',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): void {
    $this->token = '';
    $this->accessToken();
  }

  /**
   * {@inheritdoc}
   */
  public function start(Payment $payment, string $return_url, string $notify_url): string {
    $data = $this->call('POST', $this->base() . '/checkout/v2/pay', $this->bearer() + [
      'json' => [
        'merchantOrderId' => $payment->label(),
        'amount' => $payment->paise(),
        'expireAfter' => 1800,
        'metaInfo' => ['udf1' => mb_substr((string) $payment->get('purpose')->value, 0, 200)],
        'paymentFlow' => [
          'type' => 'PG_CHECKOUT',
          'message' => mb_substr((string) $payment->get('purpose')->value, 0, 200),
          'merchantUrls' => ['redirectUrl' => $return_url],
        ],
      ],
    ]);
    if (empty($data['redirectUrl'])) {
      throw new \RuntimeException('PhonePe did not return a payment page.');
    }
    $payment->set('gateway_ref', $payment->label());
    return (string) $data['redirectUrl'];
  }

  /**
   * {@inheritdoc}
   */
  public function check(Payment $payment): array {
    $order = rawurlencode((string) $payment->get('gateway_ref')->value);
    $data = $this->call('GET', $this->base() . '/checkout/v2/order/' . $order . '/status', $this->bearer());
    $state = (string) ($data['state'] ?? '');
    $payment_id = '';
    foreach ((array) ($data['paymentDetails'] ?? []) as $detail) {
      if (($detail['state'] ?? '') === 'COMPLETED' && !empty($detail['transactionId'])) {
        $payment_id = (string) $detail['transactionId'];
      }
    }
    return [
      'status' => $state === 'COMPLETED' ? 'paid' : ($state === 'FAILED' ? 'failed' : 'pending'),
      'payment_id' => $payment_id,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function refund(Payment $payment, int $paise, string $refund_ref): string {
    $data = $this->call('POST', $this->base() . '/payments/v2/refund', $this->bearer() + [
      'json' => [
        'merchantRefundId' => $refund_ref,
        'originalMerchantOrderId' => (string) $payment->get('gateway_ref')->value,
        'amount' => $paise,
      ],
    ]);
    return (string) ($data['refundId'] ?? $refund_ref);
  }

  /**
   * {@inheritdoc}
   */
  public function verifyWebhook(Request $request): bool {
    $user = $this->secret('webhook_username');
    $pass = $this->secret('webhook_password');
    $given = strtolower(trim((string) $request->headers->get('Authorization', '')));
    return $user !== '' && $pass !== '' && $given !== '' && hash_equals(self::signature($user, $pass), $given);
  }

  /**
   * SHA-256 of "username:password", as PhonePe sends with webhooks.
   */
  public static function signature(string $username, string $password): string {
    return hash('sha256', $username . ':' . $password);
  }

  /**
   * The API base for the mode.
   */
  private function base(): string {
    return $this->live ? 'https://api.phonepe.com/apis/pg' : 'https://api-preprod.phonepe.com/apis/pg-sandbox';
  }

  /**
   * The O-Bearer authorization header.
   */
  private function bearer(): array {
    return ['headers' => ['Authorization' => 'O-Bearer ' . $this->accessToken(), 'Accept' => 'application/json']];
  }

  /**
   * Fetches an access token with the client credentials.
   */
  private function accessToken(): string {
    if ($this->token !== '') {
      return $this->token;
    }
    $url = $this->live
      ? 'https://api.phonepe.com/apis/identity-manager/v1/oauth/token'
      : 'https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token';
    $data = $this->call('POST', $url, [
      'form_params' => [
        'client_id' => $this->secret('client_id'),
        'client_version' => $this->secret('client_version'),
        'client_secret' => $this->secret('client_secret'),
        'grant_type' => 'client_credentials',
      ],
    ]);
    if (empty($data['access_token'])) {
      throw new \RuntimeException('PhonePe did not accept the client keys.');
    }
    $this->token = (string) $data['access_token'];
    return $this->token;
  }

}
