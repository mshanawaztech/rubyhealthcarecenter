<?php

declare(strict_types=1);

namespace Drupal\ruby_queue\EventSubscriber;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\user\LogoutFinalizer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Signs staff out after a period without activity.
 *
 * A reception screen left open on a shared computer must not keep showing
 * patient names. The desk's background check (queue.json) does not count as
 * activity, so an unattended desk still signs out.
 */
final class IdleLogoutSubscriber implements EventSubscriberInterface {

  /**
   * Session key holding the time of the last real request.
   */
  private const KEY = 'ruby_queue_last_activity';

  /**
   * Path of the desk's background check.
   */
  private const POLL_PATH = '/reception/queue.json';

  /**
   * Constructs the subscriber.
   *
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\user\LogoutFinalizer $logoutFinalizer
   *   Core's logout service.
   */
  public function __construct(
    private readonly AccountProxyInterface $currentUser,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TimeInterface $time,
    private readonly LogoutFinalizer $logoutFinalizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After authentication (300), before routing (32).
    return [KernelEvents::REQUEST => ['onRequest', 100]];
  }

  /**
   * Signs out an idle session, or records this request as activity.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest() || $this->currentUser->isAnonymous()) {
      return;
    }
    $minutes = (int) ($this->configFactory->get('ruby_queue.settings')->get('idle_logout_minutes') ?? 15);
    $request = $event->getRequest();
    if ($minutes <= 0 || !$request->hasSession()) {
      return;
    }
    $session = $request->getSession();
    $now = $this->time->getRequestTime();
    $last = (int) $session->get(self::KEY, 0);
    $poll = $request->getPathInfo() === self::POLL_PATH;

    if ($last > 0 && $now - $last > $minutes * 60) {
      $this->logoutFinalizer->finalizeLogout();
      $query = ['idle' => 1];
      if ($request->isMethod('GET') && !$poll) {
        $query['destination'] = $request->getPathInfo();
      }
      elseif ($poll) {
        $query['destination'] = '/reception';
      }
      $login = Url::fromRoute('user.login', [], ['query' => $query])->toString();
      $event->setResponse($poll
        ? new JsonResponse(['loggedOut' => TRUE, 'login' => $login], 401, ['Cache-Control' => 'no-store, private'])
        : new RedirectResponse($login));
      return;
    }
    // Write at most once a minute; the background check never counts.
    if (!$poll && $now - $last >= 60) {
      $session->set(self::KEY, $now);
    }
  }

}
