<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\EventSubscriber;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\meck_ai_core\AllSites;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Follows the parent's switch after the page is sent, so nobody waits for it.
 */
final class AllSitesSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly AllSites $allSites,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  public static function getSubscribedEvents(): array {
    return [KernelEvents::TERMINATE => ['follow', 50]];
  }

  public function follow(TerminateEvent $event): void {
    if ($this->currentUser->isAuthenticated()) {
      $this->allSites->refresh();
    }
  }

}
