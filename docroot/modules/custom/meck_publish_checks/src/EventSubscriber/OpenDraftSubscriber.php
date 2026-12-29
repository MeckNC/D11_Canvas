<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\EventSubscriber;

use Drupal\meck_publish_checks\PublishGate;
use Drupal\meck_publish_checks\Runner;
use Drupal\node\NodeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Canvas opens the newest draft of a page, not the live version.
 */
final class OpenDraftSubscriber implements EventSubscriberInterface {

  private const ROUTES = ['canvas.boot.entity', 'canvas.api.layout.get'];

  public function __construct(
    private readonly Runner $runner,
    private readonly PublishGate $gate,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After the router, which has also checked access.
    return [KernelEvents::REQUEST => ['open', 20]];
  }

  public function open(RequestEvent $event): void {
    $attributes = $event->getRequest()->attributes;
    $node = $attributes->get('entity');
    if ($node instanceof NodeInterface && in_array($attributes->get('_route'), self::ROUTES, TRUE) && $this->gate->applies($node)) {
      $this->runner->openDraft((int) $node->id());
    }
  }

}
