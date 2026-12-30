<?php

declare(strict_types=1);

namespace Drupal\Tests\ruby_payments\Kernel;

use Drupal\ruby_payments\Entity\Payment;
use Drupal\ruby_payments\Gateway\GatewayInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * A stand-in gateway whose answers the test controls.
 */
final class FakeGateway implements GatewayInterface {

  /**
   * What check() answers.
   *
   * @var string
   */
  public string $answer = 'pending';

  /**
   * Refunds asked for, in paise.
   *
   * @var int[]
   */
  public array $refunds = [];

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'fake';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return 'Fake';
  }

  /**
   * {@inheritdoc}
   */
  public function secretFields(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function isConfigured(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): void {}

  /**
   * {@inheritdoc}
   */
  public function start(Payment $payment, string $return_url, string $notify_url): string {
    $payment->set('gateway_ref', 'link_' . $payment->label());
    return 'https://pay.example.com/' . $payment->label();
  }

  /**
   * {@inheritdoc}
   */
  public function check(Payment $payment): array {
    return ['status' => $this->answer, 'payment_id' => $this->answer === 'paid' ? 'pay_123' : ''];
  }

  /**
   * {@inheritdoc}
   */
  public function refund(Payment $payment, int $paise, string $refund_ref): string {
    $this->refunds[] = $paise;
    return 'rfnd_' . count($this->refunds);
  }

  /**
   * {@inheritdoc}
   */
  public function verifyWebhook(Request $request): bool {
    return $request->headers->get('X-Fake-Signature') === 'good';
  }

}
