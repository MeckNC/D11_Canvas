<?php

namespace Drupal\jsonapi_defaults_include_test\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Exposes the request "include" query argument in a response header.
 *
 * This emulates how modules that rewrite the JSON:API response based on the
 * request's "include" argument (such as jsonapi_include) read that argument on
 * the RESPONSE event — including on a Dynamic Page Cache hit, where the
 * controller never runs. It lets the test assert that jsonapi_defaults makes
 * the default includes available on the request for both cached and uncached
 * responses, without depending on any contributed module.
 */
class IncludeHeaderSubscriber implements EventSubscriberInterface {

  /**
   * The response header that carries the request include argument.
   */
  public const HEADER = 'X-Jsonapi-Defaults-Include';

  /**
   * Records the request include argument on the response.
   *
   * @param \Symfony\Component\HttpKernel\Event\ResponseEvent $event
   *   The response event.
   */
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $include = $event->getRequest()->query->get('include');
    $event->getResponse()->headers->set(self::HEADER, $include ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Mirror response-rewriting modules, which act on the RESPONSE event.
    return [KernelEvents::RESPONSE => [['onResponse', 0]]];
  }

}
