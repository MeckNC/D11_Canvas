<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;

/**
 * Bounded model calls for Meck agents, through the gate.
 *
 * Uses the site's default chat provider from the Drupal AI module, so the
 * County can move from the OpenAI proof of concept to Azure OpenAI without
 * changing agents. Each call is tagged "meck_ai:<agent>"; AiCallSubscriber
 * records its tokens and cost.
 */
class Model {

  public function __construct(
    private readonly Gate $gate,
  ) {}

  /**
   * Whether the AI module and a default chat provider are set up.
   */
  public function available(): bool {
    if (!\Drupal::hasService('ai.provider')) {
      return FALSE;
    }
    return (bool) \Drupal::service('ai.provider')->getDefaultProviderForOperationType('chat');
  }

  /**
   * One chat call; returns the reply text.
   *
   * @param array $context
   *   Audit context (entity_type, entity_id, revision_id).
   *
   * @throws \Drupal\meck_ai_core\GateDeniedException
   *   When the gate refuses.
   * @throws \RuntimeException
   *   When no chat provider is set up.
   */
  public function chat(string $agent, string $system, string $user, array $context = []): string {
    $this->gate->require($agent, 'model.chat', $context);
    if (!$this->available()) {
      throw new \RuntimeException('No AI chat provider is set up (Administration > Configuration > AI).');
    }
    $manager = \Drupal::service('ai.provider');
    $default = $manager->getDefaultProviderForOperationType('chat');
    $provider = $manager->createInstance($default['provider_id']);
    if (method_exists($provider, 'setChatSystemRole')) {
      $provider->setChatSystemRole($system);
    }
    $input = new ChatInput([new ChatMessage('user', $user)]);
    if (method_exists($input, 'setSystemPrompt')) {
      $input->setSystemPrompt($system);
    }
    $output = $provider->chat($input, $default['model_id'], ['meck_ai', 'meck_ai:' . $agent]);
    return trim((string) $output->getNormalized()->getText());
  }

  /**
   * A chat call whose reply must be one JSON object; returns it decoded.
   *
   * @throws \UnexpectedValueException
   *   When the reply is not a JSON object.
   */
  public function json(string $agent, string $system, string $user, array $context = []): array {
    $text = $this->chat($agent, $system . "\n\nReply with one JSON object only, no other text.", $user, $context);
    $text = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text));
    $data = json_decode((string) $text, TRUE);
    if (!is_array($data)) {
      throw new \UnexpectedValueException('The model did not return the expected JSON.');
    }
    return $data;
  }

}
