<?php

declare(strict_types=1);

namespace Drupal\ruby_site\EventSubscriber;

use Drupal\Core\Routing\AdminContext;
use Drupal\ruby_site\Seo;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds security headers to every response and hides version details.
 *
 * Public pages get a strict Content-Security-Policy: the theme loads only its
 * own CSS, fonts and images, and no third-party scripts. Admin pages keep
 * Drupal's defaults, because editors and Webform's admin tools need more.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a SecurityHeadersSubscriber.
   *
   * @param \Drupal\Core\Routing\AdminContext $adminContext
   *   Tells admin routes apart from public pages.
   */
  public function __construct(private readonly AdminContext $adminContext) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After core's FinishResponseSubscriber (priority 0), so X-Generator can be
    // removed once core has added it.
    return [KernelEvents::RESPONSE => ['onResponse', -100]];
  }

  /**
   * Adds the headers to the main response.
   *
   * @param \Symfony\Component\HttpKernel\Event\ResponseEvent $event
   *   The response event.
   */
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $request = $event->getRequest();
    $headers = $event->getResponse()->headers;

    // Pages for one patient or applicant (a private link or My bookings):
    // never in search results, and the link is never sent on to other sites.
    $route = $request->attributes->get('_route');
    $raw = $request->attributes->get('_raw_variables');
    if (Seo::isPrivate(is_string($route) ? $route : NULL, $raw && $raw->has('token'))) {
      $headers->set('X-Robots-Tag', 'noindex, nofollow');
      $headers->set('Referrer-Policy', 'no-referrer');
    }

    $headers->remove('X-Generator');
    if (!headers_sent()) {
      header_remove('X-Powered-By');
    }

    $headers->set('X-Content-Type-Options', 'nosniff');
    // A page may ask for a stricter policy (the waiting-room screen's secret
    // link sends none at all); otherwise send only the origin to other sites.
    if (!$headers->has('Referrer-Policy')) {
      $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
    $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    if ($request->isSecure()) {
      $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    if ($this->adminContext->isAdminRoute()) {
      $headers->set('Content-Security-Policy', "frame-ancestors 'self'; object-src 'none'; base-uri 'self'");
      return;
    }
    $headers->set('Content-Security-Policy', implode('; ', [
      "default-src 'self'",
      "script-src 'self'",
      "style-src 'self' 'unsafe-inline'",
      "img-src 'self' data:",
      "font-src 'self'",
      "connect-src 'self'",
      "frame-src 'none'",
      "object-src 'none'",
      "base-uri 'self'",
      "form-action 'self'",
      "frame-ancestors 'self'",
      'upgrade-insecure-requests',
    ]));
  }

}
