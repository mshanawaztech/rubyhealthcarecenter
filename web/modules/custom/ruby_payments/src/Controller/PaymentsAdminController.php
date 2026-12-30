<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_payments\Entity\Payment;
use Drupal\ruby_payments\PaymentManager;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Online payments by day, with totals per gateway for reconciliation.
 */
final class PaymentsAdminController extends ControllerBase {

  /**
   * The payment manager.
   *
   * @var \Drupal\ruby_payments\PaymentManager
   */
  protected $payments;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_payments\PaymentManager $payments
   *   The payment manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(PaymentManager $payments, RequestStack $requestStack) {
    $this->payments = $payments;
    $this->requestStack = $requestStack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_payments.manager'), $container->get('request_stack'));
  }

  /**
   * Payments for one day (paid, pending and failed), with totals.
   */
  public function list(): array {
    $tz = new \DateTimeZone(QueueManager::TIMEZONE);
    $day = (string) $this->requestStack->getCurrentRequest()->query->get('date', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
      $day = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
    }
    $start = (new \DateTimeImmutable($day, $tz))->getTimestamp();
    $ids = $this->payments->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('created', [$start, $start + 86399], 'BETWEEN')
      ->sort('created', 'DESC')
      ->execute();
    $rows = [];
    $totals = [];
    foreach ($this->payments->storage()->loadMultiple($ids) as $payment) {
      /** @var \Drupal\ruby_payments\Entity\Payment $payment */
      $gateway = PaymentManager::GATEWAYS[$payment->get('gateway')->value] ?? (string) $payment->get('gateway')->value;
      if ($payment->wasPaid()) {
        $totals[$gateway] = ($totals[$gateway] ?? 0) + $payment->amount() - (float) $payment->get('refunded')->value;
      }
      $rows[] = [
        (new \DateTimeImmutable('@' . (int) $payment->get('created')->value))->setTimezone($tz)->format('H:i'),
        [
          'data' => [
            '#type' => 'link',
            '#title' => $payment->label(),
            '#url' => Url::fromRoute('ruby_payments.payment', ['ruby_payment' => $payment->id()]),
          ],
        ],
        (string) $payment->get('payer_name')->value,
        '₹' . number_format($payment->amount(), 2),
        $gateway . ($payment->get('mode')->value === 'test' ? ' (test)' : ''),
        Payment::STATUSES[$payment->status()] ?? $payment->status(),
        (string) $payment->get('receipt')->value,
      ];
    }
    $summary = [];
    foreach ($totals as $gateway => $amount) {
      $summary[] = $this->t('@gateway: ₹@amount', ['@gateway' => $gateway, '@amount' => number_format($amount, 2)]);
    }
    $prev = (new \DateTimeImmutable($day, $tz))->modify('-1 day')->format('Y-m-d');
    $next = (new \DateTimeImmutable($day, $tz))->modify('+1 day')->format('Y-m-d');
    $build['nav'] = [
      '#markup' => '<p><a href="' . Url::fromRoute('ruby_payments.list', [], ['query' => ['date' => $prev]])->toString() . '">← ' . $prev . '</a> · <strong>'
        . $day . '</strong> · <a href="' . Url::fromRoute('ruby_payments.list', [], ['query' => ['date' => $next]])->toString() . '">' . $next . ' →</a></p>',
    ];
    $build['totals'] = [
      '#markup' => '<p><strong>' . $this->t('Received online, net of refunds:') . '</strong> '
        . ($summary ? implode(' · ', array_map('strval', $summary)) : $this->t('nothing')) . '</p>'
        . '<p class="description">' . $this->t('Payments reach the daily collection report when the patient is checked in. Compare these totals with the gateway settlement report.') . '</p>',
    ];
    $build['list'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Time'),
        $this->t('Reference'),
        $this->t('Payer'),
        $this->t('Amount'),
        $this->t('Gateway'),
        $this->t('Status'),
        $this->t('Receipt'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No online payments started this day.'),
    ];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

}
