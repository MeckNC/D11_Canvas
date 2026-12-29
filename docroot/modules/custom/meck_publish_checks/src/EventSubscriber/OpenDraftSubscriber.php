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

  private bool $opened = FALSE;

  private const ROUTES = ['canvas.boot.entity', 'canvas.api.layout.get'];

  public function __construct(
    private readonly Runner $runner,
    private readonly PublishGate $gate,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After the router (32), which has also checked access, and before the
    // page cache for signed-in users (27), which would answer first.
    return [KernelEvents::REQUEST => ['open', 28], KernelEvents::TERMINATE => 'refresh'];
  }

  public function open(RequestEvent $event): void {
    $attributes = $event->getRequest()->attributes;
    $node = $attributes->get('entity');
    if ($node instanceof NodeInterface && in_array($attributes->get('_route'), self::ROUTES, TRUE) && $this->gate->applies($node)) {
      $this->opened = $this->runner->openDraft((int) $node->id()) || $this->opened;
    }
  }

  /**
   * Once more when all is sent.
   *
   * Canvas asks for its list of changes at the same time, and an answer from
   * just before must not stay in the cache.
   */
  public function refresh(): void {
    if ($this->opened) {
      $this->runner->refreshList();
    }
  }

}
