<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\ruby_queue\QueueManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The waiting-room screen and the public wait line.
 *
 * Neither ever includes a name, phone number or anything else about a
 * patient: only token numbers and counts.
 */
final class MonitorController extends ControllerBase {

  /**
   * The queue service.
   *
   * @var \Drupal\ruby_queue\QueueManager
   */
  protected $queue;

  /**
   * The module list, for the module's path.
   *
   * @var \Drupal\Core\Extension\ModuleExtensionList
   */
  protected $moduleList;

  /**
   * Constructs the controller.
   *
   * @param \Drupal\ruby_queue\QueueManager $queue
   *   The queue service.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module list.
   */
  public function __construct(QueueManager $queue, ModuleExtensionList $moduleList) {
    $this->queue = $queue;
    $this->moduleList = $moduleList;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('ruby_queue.manager'), $container->get('extension.list.module'));
  }

  /**
   * Allows the screen only with the current secret key.
   */
  public function access(string $key): AccessResultInterface {
    $current = $this->queue->monitorKey();
    return AccessResult::allowedIf($current !== '' && hash_equals($current, $key))
      ->setCacheMaxAge(0);
  }

  /**
   * The full-screen page; the script fills it in from stateJson().
   */
  public function page(string $key): Response {
    $base = base_path() . $this->moduleList->getPath('ruby_queue');
    $state = base_path() . 'monitor/' . rawurlencode($key) . '/state.json';
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
      . '<meta name="viewport" content="width=device-width, initial-scale=1">'
      . '<meta name="robots" content="noindex, nofollow">'
      . '<title>Ruby Health Care Center · Queue</title>'
      . '<link rel="stylesheet" href="' . Html::escape($base) . '/css/monitor.css">'
      . '</head><body>'
      . '<main class="m" data-state="' . Html::escape($state) . '">'
      . '<header class="m-head"><div class="m-brand">Ruby Health Care Center</div>'
      . '<div class="m-shift" data-shift></div><div class="m-clock" data-clock></div></header>'
      . '<section class="m-now"><h1>Now serving</h1><div class="m-serving" data-serving aria-live="assertive"></div></section>'
      . '<section class="m-next"><h2>Next</h2><ol class="m-list" data-next></ol></section>'
      . '<footer class="m-foot"><span data-waiting></span><span data-wait></span>'
      . '<button type="button" class="m-sound" data-sound>Turn on sound</button></footer>'
      . '<div class="m-offline" data-offline hidden>Reconnecting…</div>'
      . '</main><script src="' . Html::escape($base) . '/js/monitor.js"></script></body></html>';
    return new Response($html, 200, $this->privateHeaders('text/html; charset=utf-8'));
  }

  /**
   * Live data for the screen.
   */
  public function stateJson(string $key): JsonResponse {
    return new JsonResponse($this->queue->monitorState(), 200, $this->privateHeaders());
  }

  /**
   * The public wait line for the website: counts only.
   */
  public function publicStatus(): JsonResponse {
    return new JsonResponse($this->queue->publicStatus(), 200, [
      'Cache-Control' => 'no-store',
      'X-Robots-Tag' => 'noindex',
    ]);
  }

  /**
   * Headers that keep the secret link private.
   *
   * Not cached, not indexed and never sent on to other sites as a referrer.
   */
  private function privateHeaders(string $type = 'application/json'): array {
    return [
      'Content-Type' => $type,
      'Cache-Control' => 'no-store, private',
      'X-Robots-Tag' => 'noindex, nofollow',
      'Referrer-Policy' => 'no-referrer',
    ];
  }

}
