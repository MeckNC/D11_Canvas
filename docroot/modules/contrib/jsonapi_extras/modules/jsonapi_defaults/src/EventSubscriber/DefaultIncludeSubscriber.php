<?php

namespace Drupal\jsonapi_defaults\EventSubscriber;

use Drupal\jsonapi_defaults\JsonapiDefaultsInterface;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applies the configured default includes to the request.
 *
 * The default includes are otherwise only applied in
 * \Drupal\jsonapi_defaults\Controller\EntityResource::getIncludes(), which is
 * not executed on a Dynamic Page Cache hit. Modules that post-process the
 * response based on the request's "include" query argument (for example
 * jsonapi_include) would then receive no includes on a cached request and strip
 * the default include data from the response, so the first (uncached) request
 * returns the full resource while every consecutive request returns the
 * resource in its default state.
 *
 * Setting the "include" argument on the request as early as possible — right
 * after routing, so the JSON:API resource type is available — keeps it present
 * for the whole request, on both cache misses and hits.
 */
class DefaultIncludeSubscriber implements EventSubscriberInterface {

  /**
   * The jsonapi defaults service.
   *
   * @var \Drupal\jsonapi_defaults\JsonapiDefaultsInterface
   */
  protected JsonapiDefaultsInterface $jsonapiDefaults;

  /**
   * Constructs a new DefaultIncludeSubscriber object.
   *
   * @param \Drupal\jsonapi_defaults\JsonapiDefaultsInterface $jsonapi_defaults
   *   The jsonapi defaults service.
   */
  public function __construct(JsonapiDefaultsInterface $jsonapi_defaults) {
    $this->jsonapiDefaults = $jsonapi_defaults;
  }

  /**
   * Applies the default includes to the request query.
   *
   * @param \Symfony\Component\HttpKernel\Event\RequestEvent $event
   *   The request event.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }

    $request = $event->getRequest();

    // Leave relationship requests and explicit includes untouched, mirroring
    // \Drupal\jsonapi_defaults\Controller\EntityResource::getIncludes().
    if ($request->attributes->get('_on_relationship') || $request->query->get('include') !== NULL) {
      return;
    }

    try {
      $resource_config = $this->jsonapiDefaults->getResourceConfigFromRequest($request);
    }
    catch (\LengthException $e) {
      return;
    }

    if (!$resource_config instanceof JsonapiResourceConfig) {
      return;
    }

    $default_includes = array_unique(array_filter(
      $resource_config->getThirdPartySetting('jsonapi_defaults', 'default_include', [])
    ));

    if (!empty($default_includes)) {
      $request->query->set('include', implode(',', $default_includes));
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run after the router (priority 32) so the JSON:API resource type is
    // resolved, but before Dynamic Page Cache (priority 27) so the cache key
    // already reflects the default includes.
    return [KernelEvents::REQUEST => [['onRequest', 31]]];
  }

}
