<?php

declare(strict_types=1);

namespace Drupal\ruby_records\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\ruby_records\Form\PartnerUploadForm;
use Drupal\ruby_records\RecordsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * The partner's private order page: what to do, and where to send results.
 */
final class PartnerPageController extends ControllerBase {

  /**
   * Constructs the controller.
   */
  public function __construct(
    private readonly RecordsManager $records,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_records.manager'), $container->get('request_stack'));
  }

  /**
   * Shows the order to the partner and takes the results.
   */
  public function page(string $token): array {
    $order = $this->records->orderByToken($token);
    if (!$order) {
      throw new NotFoundHttpException();
    }
    if (!$this->records->linkAllowed($order, (string) $this->requestStack->getCurrentRequest()?->getClientIp())) {
      throw new TooManyRequestsHttpException(3600, 'Too many requests. Please try again later.');
    }
    $this->records->partnerOpened($order);
    $view = $this->records->partnerView($order);
    $facts = [
      $this->t('Order: @r', ['@r' => $view['ref']]),
      $this->t('Patient: @p', ['@p' => trim($view['patient'] . ($view['age'] ? ', ' . $view['age'] : '') . ($view['sex'] ? ', ' . $view['sex'] : ''))]),
      $this->t('Doctor: @d@q@r', [
        '@d' => $view['doctor'],
        '@q' => $view['qualifications'] !== '' ? ', ' . $view['qualifications'] : '',
        '@r' => $view['registration'] !== '' ? ' (Reg. no. ' . $view['registration'] . ')' : '',
      ]),
    ];
    $build = [
      '#attached' => [
        'library' => ['ruby_records/records'],
        'html_head' => [[
          ['#tag' => 'meta', '#attributes' => ['name' => 'robots', 'content' => 'noindex, nofollow']],
          'ruby_records_noindex',
        ]],
      ],
      '#cache' => ['max-age' => 0],
      'intro' => ['#markup' => '<p>' . $this->t('The patient chose you for these tests and agreed to share this order with you. Please keep this link private.') . '</p>'],
      'facts' => ['#theme' => 'item_list', '#items' => $facts, '#attributes' => ['class' => ['rr-facts']]],
      'tests' => ['#theme' => 'item_list', '#title' => $this->t('Tests'), '#items' => $view['tests']],
    ];
    if ($view['instructions'] !== '') {
      $build['instructions'] = ['#markup' => '<p><strong>' . $this->t('Instructions') . ':</strong> ' . nl2br(Html::escape($view['instructions'])) . '</p>'];
    }
    $sent = count($this->records->storage('ruby_report')->loadByProperties([
      'lab_order' => $order->id(),
      'source' => 'partner',
    ]));
    if ($sent) {
      $build['sent'] = ['#markup' => '<p class="messages messages--status">' . $this->formatPlural($sent, 'The clinic has received 1 file for this order.', 'The clinic has received @count files for this order.') . '</p>'];
    }
    $build['upload'] = $this->formBuilder()->getForm(PartnerUploadForm::class, $order, $token);
    return $build;
  }

}
