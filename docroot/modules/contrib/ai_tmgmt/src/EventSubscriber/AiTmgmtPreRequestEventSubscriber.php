<?php

namespace Drupal\ai_tmgmt\EventSubscriber;

use Drupal\ai\Dto\HostnameFilterDto;
use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai\OperationType\Chat\ChatInput;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Preserves HTML structure and source URLs in AI translation output.
 *
 * The AI module's hostname filter runs every non-streamed ChatOutput through
 * a Masterminds HTML5 DOM parse/re-serialize cycle to detect and strip
 * disallowed external URLs. That round-trip has two side-effects for
 * translation workflows:
 *
 * 1. HTML structure corruption — even when no URL is blocked, the DOM
 *    serializer can normalize attribute quoting, reorder attributes, add
 *    namespace declarations, or "fix" slightly malformed AI output in ways
 *    that corrupt the markup relative to the original source.
 *
 * 2. URL stripping — external URLs embedded in the translated content (e.g.
 *    links inside the source body text) are removed if they are not in the
 *    global allowed_hosts allowlist.
 *
 * Setting fullTrust on the ChatInput skips all of the AI module's output
 * filtering for the duration of the request, not only the hostname checks.
 * The model's reply is stored as returned, so the text format used to display
 * the translation is the only filtering applied. The ProviderProxy restores
 * the original HostnameFilter state in a finally block, so the override never
 * leaks into unrelated AI requests.
 *
 * @see https://www.drupal.org/project/ai_tmgmt/issues/3569619
 * @see https://www.drupal.org/project/ai_tmgmt/issues/3569620
 */
class AiTmgmtPreRequestEventSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      PreGenerateResponseEvent::EVENT_NAME => ['onPreRequest'],
    ];
  }

  /**
   * Disables all AI output filtering for ai_tmgmt translation requests.
   *
   * @param \Drupal\ai\Event\PreGenerateResponseEvent $event
   *   The pre-request event.
   */
  public function onPreRequest(PreGenerateResponseEvent $event): void {
    $input = $event->getInput();
    if (!($input instanceof ChatInput)) {
      return;
    }
    if (!in_array('ai_tmgmt', $event->getTags(), TRUE)) {
      return;
    }
    if ($input->getHostnameFilter() !== NULL) {
      return;
    }
    $input->setHostnameFilter(new HostnameFilterDto(fullTrust: TRUE));
    $event->setInput($input);
  }

}
