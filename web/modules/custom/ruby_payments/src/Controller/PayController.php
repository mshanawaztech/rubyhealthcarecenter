<?php

declare(strict_types=1);

namespace Drupal\ruby_payments\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\ruby_booking\Controller\BookingController;
use Drupal\ruby_payments\PaymentManager;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page after the gateway, and the printable receipt.
 */
final class PayController extends ControllerBase {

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
   * Checks with the gateway and shows how the payment stands.
   */
  public function result(string $token): array {
    $payment = $this->payments->byToken($token);
    if (!$payment) {
      throw new NotFoundHttpException();
    }
    if ($this->payments->mayRecheck($payment)) {
      $payment = $this->payments->refresh($payment);
    }
    $booking = $payment->get('booking')->entity;
    $back = $booking ? Url::fromRoute('ruby_booking.manage', ['token' => $booking->get('token')->value])->toString() : '';
    $build = [];
    switch ($payment->status()) {
      case 'paid':
      case 'refunded':
      case 'partially_refunded':
        $build['done'] = [
          '#markup' => '<p><strong>' . $this->t('Thank you. ₹@amount received, receipt @receipt.', [
            '@amount' => number_format($payment->amount(), 2),
            '@receipt' => $payment->get('receipt')->value,
          ]) . '</strong></p><p><a class="button" href="' . $this->payments->receiptUrl($payment)->toString() . '">' . $this->t('View receipt') . '</a> '
            . ($back !== '' ? '<a class="button" href="' . $back . '">' . $this->t('Back to my booking') . '</a>' : '') . '</p>',
        ];
        break;

      case 'failed':
        $build['failed'] = [
          '#markup' => '<p>' . $this->t('The payment did not go through, and no money was taken. You can try again, or pay at the clinic.') . '</p>'
            . ($back !== '' ? '<p><a class="button" href="' . $back . '">' . $this->t('Back to my booking') . '</a></p>' : ''),
        ];
        break;

      default:
        $build['wait'] = [
          '#markup' => '<p>' . $this->t('We are confirming your payment with the payment company. This usually takes a few seconds.') . '</p>'
            . '<p><a class="button" href="' . Url::fromRoute('ruby_payments.return', ['token' => $token])->toString() . '">' . $this->t('Check again') . '</a></p>'
            . '<p class="rb-small">' . $this->t('If money left your account but this page does not confirm it within an hour, call the clinic with booking reference @ref.', [
              '@ref' => $booking?->label() ?? '',
            ]) . '</p>',
        ];
    }
    return BookingController::page($build);
  }

  /**
   * A printable receipt.
   */
  public function receipt(string $token): Response {
    $payment = $this->payments->byToken($token);
    if (!$payment || !$payment->wasPaid()) {
      throw new NotFoundHttpException();
    }
    $site = $this->config('ruby_site.settings');
    $paid = (new \DateTimeImmutable('@' . (int) $payment->get('paid_at')->value))
      ->setTimezone(new \DateTimeZone(QueueManager::TIMEZONE))->format('j F Y, g:i A');
    $rows = [
      'Receipt number' => (string) $payment->get('receipt')->value,
      'Date' => $paid,
      'Received from' => (string) $payment->get('payer_name')->value,
      'For' => (string) $payment->get('purpose')->value,
      'Amount' => '₹' . number_format($payment->amount(), 2),
      'Paid through' => PaymentManager::GATEWAYS[$payment->get('gateway')->value] ?? (string) $payment->get('gateway')->value,
      'Payment reference' => (string) $payment->get('gateway_payment')->value,
    ];
    if ((float) $payment->get('refunded')->value > 0) {
      $rows['Refunded'] = '₹' . number_format((float) $payment->get('refunded')->value, 2);
    }
    $table = '';
    foreach ($rows as $label => $value) {
      $table .= '<tr><th>' . Html::escape($label) . '</th><td>' . Html::escape($value) . '</td></tr>';
    }
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow">'
      . '<title>Receipt ' . Html::escape((string) $payment->get('receipt')->value) . '</title><style>'
      . 'body{font:11pt/1.5 Georgia,serif;color:#1d1f24;max-width:640px;margin:2rem auto;padding:0 1rem}'
      . 'header{border-bottom:2px solid #0b6f72;margin-bottom:1rem}header h1{margin:0;color:#9b1c31}header p{margin:.1rem 0;font-size:9.5pt;color:#555}'
      . 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:.45rem;border-bottom:1px solid #ddd}th{width:40%;color:#444}'
      . 'nav{font-family:sans-serif;margin-bottom:1rem}@media print{nav{display:none}}footer{margin-top:1.5rem;font-size:9pt;color:#666}'
      . '</style></head><body><nav><button type="button" onclick="window.print()">Print or save as PDF</button></nav>'
      . '<header><h1>Ruby Health Care Center</h1><p>' . Html::escape((string) $site->get('address')) . '</p></header>'
      . '<h2>Payment receipt</h2><table>' . $table . '</table>'
      . '<footer>This is a computer-generated receipt and needs no signature.</footer></body></html>';
    return new Response($html, 200, [
      'Content-Type' => 'text/html; charset=utf-8',
      'Cache-Control' => 'no-store, private',
      'X-Robots-Tag' => 'noindex, nofollow',
    ]);
  }

}
