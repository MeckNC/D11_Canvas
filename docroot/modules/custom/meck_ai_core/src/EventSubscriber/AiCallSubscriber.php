<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\EventSubscriber;

use Drupal\ai\Event\PostGenerateResponseEvent;
use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\meck_ai_core\Agents;
use Drupal\meck_ai_core\AllSites;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_ai_core\Model;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Puts every Drupal AI module call through the gate and the audit log.
 *
 * Contributed modules (AI CKEditor, AI Image Alt Text, AI Translate, Canvas
 * AI) call the model directly. Their request tags tie each call to an
 * agent; the gate then checks that agent is on, AI is not stopped and the
 * budget is not used up, and refuses the call otherwise. The response is
 * logged with its token count.
 */
final class AiCallSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly Gate $gate,
    private readonly AllSites $allSites,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    if (!class_exists(PreGenerateResponseEvent::class)) {
      return [];
    }
    return [
      PreGenerateResponseEvent::EVENT_NAME => ['before', 100],
      PostGenerateResponseEvent::EVENT_NAME => ['after', -100],
    ];
  }

  /**
   * Refuses calls the gate does not allow.
   */
  public function before(PreGenerateResponseEvent $event): void {
    $agent = $this->agent($event);
    $tool = $event->getOperationType() === 'translate_text' ? 'model.translate' : 'model.chat';
    if ($agent === NULL) {
      $this->allSites->refresh();
      if ($this->gate->stopped()) {
        $this->gate->record('none', $tool, 'denied', ['detail' => 'all AI is stopped', 'provider' => $event->getProviderId(), 'model' => $event->getModelId()]);
        throw new GateDeniedException('All AI is stopped on this site (County AI Center).');
      }
      if ($this->gate->unassignedPolicy() === 'deny') {
        $this->gate->record('none', $tool, 'denied', ['detail' => 'no agent for tags: ' . implode(', ', $this->tagNames($event->getTags())), 'provider' => $event->getProviderId()]);
        throw new GateDeniedException('This AI call belongs to no County agent, so it is refused (County AI Center).');
      }
      return;
    }
    if ($tool === 'model.translate' && !isset(Agents::CATALOG[$agent]['tools']['model.translate'])) {
      $tool = 'model.chat';
    }
    [$ok, $reason] = $this->gate->check($agent, $tool, ['provider' => $event->getProviderId(), 'model' => $event->getModelId()]);
    if (!$ok) {
      throw new GateDeniedException("AI refused: $reason (County AI Center).");
    }
  }

  /**
   * Logs the call with its tokens.
   */
  public function after(PostGenerateResponseEvent $event): void {
    $agent = $this->agent($event) ?? 'none';
    $tokens = 0;
    $output = $event->getOutput();
    if (method_exists($output, 'getTokenUsage')) {
      try {
        $usage = $output->getTokenUsage();
        $tokens = (int) ($usage->total ?? ((int) $usage->input + (int) $usage->output));
      }
      catch (\Throwable) {
      }
    }
    $this->gate->record($agent, $event->getOperationType() === 'translate_text' ? 'model.translate' : 'model.chat', 'called', [
      'provider' => $event->getProviderId(),
      'model' => $event->getModelId(),
      'tokens' => $tokens,
      'rate' => in_array(Model::CAREFUL, $this->tagNames($event->getTags()), TRUE) ? Model::CAREFUL_RATE : 1,
      'detail' => ['tags' => $this->tagNames($event->getTags())],
    ]);
  }

  /**
   * The agent of a call: by its tags, else by its provider (AI Translate's
   * chat_translation provider is A02's outer call).
   */
  private function agent($event): ?string {
    return Agents::fromTags($event->getTags())
      ?? (['chat_translation' => 'A02'][$event->getProviderId()] ?? NULL);
  }

  /**
   * Tag names (tags come as a list or as tag => value).
   */
  private function tagNames(array $tags): array {
    $out = [];
    foreach ($tags as $key => $value) {
      $out[] = is_string($key) ? $key : (string) $value;
    }
    return array_values(array_unique($out));
  }

}
