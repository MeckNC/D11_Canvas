<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\EventSubscriber;

use Drupal\meck_ai_quality\LinkFixer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * No "a draft was created" email when LinkFixer saves an existing draft again.
 */
final class QuietDraftSubscriber implements EventSubscriberInterface {

  public static function getSubscribedEvents(): array {
    // Before workbench_email.
    return ['content_moderation.state_changed' => ['onStateChanged', 1000]];
  }

  public function onStateChanged(object $event): void {
    if (LinkFixer::$quiet && method_exists($event, 'stopPropagation')) {
      $event->stopPropagation();
    }
  }

}
