<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ruby_payments\PaymentManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives gateway webhooks.
 */
final class WebhookController extends ControllerBase {

  /**
   * The payment manager.
   *
   * @var \Drupal\ruby_payments\PaymentManager
   */
  protected $payments;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_payments\PaymentManager $payments
   *   The payment manager.
   */
  public function __construct(PaymentManager $payments) {
    $this->payments = $payments;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_payments.manager'));
  }

  /**
   * Verifies the webhook, then re-checks the payments it mentions.
   */
  public function receive(string $gateway, Request $request): Response {
    $ok = $this->payments->handleWebhook($gateway, $request);
    return new Response($ok ? 'OK' : 'Invalid signature', $ok ? 200 : 401, ['Cache-Control' => 'no-store']);
  }

}
