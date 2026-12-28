<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

use Drupal\ai\Dto\HostnameFilterDto;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\GenericType\ImageFile;
use Psr\Http\Message\ResponseInterface;

/**
 * Bounded model calls for Meck agents, through the gate.
 *
 * Uses the site's default chat provider from the Drupal AI module, so the
 * County can move from the OpenAI proof of concept to Azure OpenAI without
 * changing agents. Each call is tagged "meck_ai:<agent>"; AiCallSubscriber
 * records its tokens and cost.
 */
class Model {

  /**
   * State: when the AI account was last found empty; gone once it answers.
   */
  public const EMPTY = 'meck_ai_core.no_credits';

  /**
   * Tag of a call to the larger model, and how much more its tokens cost.
   *
   * GPT-5.4 costs 3.3 times as much as GPT-5.4 mini (December 2026).
   */
  public const CAREFUL = 'meck_ai_careful';
  public const CAREFUL_RATE = 3.5;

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
   *   Audit context (entity_type, entity_id, revision_id). With "careful" =>
   *   TRUE the larger model of the same family answers, when there is one.
   *
   * @throws \Drupal\meck_ai_core\GateDeniedException
   *   When the gate refuses.
   * @throws \RuntimeException
   *   When no chat provider is set up.
   *
   * With $json, links in the reply are not filtered yet: use json().
   */
  public function chat(string $agent, string $system, string $user, array $context = [], bool $json = FALSE, array $schema = []): string {
    $careful = !empty($context['careful']);
    unset($context['careful']);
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
    if ($json) {
      // OpenAI and Azure OpenAI then return valid JSON, also when a value
      // holds HTML with quotation marks.
      $provider->setConfiguration(['response_format' => ['type' => 'json_object']]);
      if ($schema && method_exists($input, 'setChatStructuredJsonSchema')) {
        $input->setChatStructuredJsonSchema(['name' => 'reply', 'strict' => TRUE, 'schema' => $schema]);
      }
      // On a page request the AI module reads the reply as a stream and runs
      // its link filter on pieces of it as HTML, which breaks JSON that holds
      // links. The reply comes through as sent, and json() runs the same
      // filter on each finished value.
      $input->setHostnameFilter(new HostnameFilterDto(fullTrust: TRUE));
    }
    try {
      $output = $this->careful($careful, $provider, $input, $default['model_id'], ['meck_ai', 'meck_ai:' . $agent]) ?? $provider->chat($input, $default['model_id'], ['meck_ai', 'meck_ai:' . $agent]);
    }
    catch (\Exception $e) {
      if (!$json || !str_contains($e->getMessage(), 'response_format')) {
        throw self::plain($e, $provider, $default['model_id']);
      }
      // A model without JSON mode: the prompt alone asks for JSON.
      $provider->setConfiguration([]);
      if ($schema) {
        $input->setChatStructuredJsonSchema([]);
      }
      $output = $provider->chat($input, $default['model_id'], ['meck_ai', 'meck_ai:' . $agent]);
    }
    if (\Drupal::state()->get(self::EMPTY)) {
      \Drupal::state()->delete(self::EMPTY);
    }
    return trim((string) $output->getNormalized()->getText());
  }

  /**
   * One chat call with an image; returns the reply text (A06 alt text).
   *
   * The site's default chat model must accept images.
   *
   * @throws \Drupal\meck_ai_core\GateDeniedException
   *   When the gate refuses.
   * @throws \RuntimeException
   *   When no chat provider is set up.
   */
  public function vision(string $agent, string $system, string $user, string $binary, string $mime, string $filename, array $context = []): string {
    $careful = !empty($context['careful']);
    unset($context['careful']);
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
    $image = new ImageFile();
    $image->setBinary($binary);
    $image->setMimeType($mime);
    $image->setFilename($filename);
    $input = new ChatInput([new ChatMessage('user', $user, [$image])]);
    if (method_exists($input, 'setSystemPrompt')) {
      $input->setSystemPrompt($system);
    }
    try {
      $tags = ['meck_ai', 'meck_ai:' . $agent, 'ai_image_alt_text'];
      $output = $this->careful($careful, $provider, $input, $default['model_id'], $tags) ?? $provider->chat($input, $default['model_id'], $tags);
    }
    catch (\Exception $e) {
      throw self::plain($e, $provider, $default['model_id']);
    }
    if (\Drupal::state()->get(self::EMPTY)) {
      \Drupal::state()->delete(self::EMPTY);
    }
    return trim((string) $output->getNormalized()->getText());
  }

  /**
   * The larger model of the same family, for work where every letter counts.
   *
   * A small model corrects what it copies: it read "polices" as "policies" and
   * "A1171" as "A117.1" in an adopted ordinance, also when told not to.
   */
  public static function larger(string $model): string {
    return preg_match('/^(gpt-\d+(?:\.\d+)?)-(?:mini|nano)(?:-\d{4}-\d\d-\d\d)?$/', $model, $m) ? $m[1] : '';
  }

  /**
   * Asks the larger model, or NULL when there is none for this site.
   */
  private function careful(bool $careful, object $provider, ChatInput $input, string $model, array $tags): ?object {
    if (!$careful || ($larger = self::larger($model)) === '') {
      return NULL;
    }
    try {
      return $provider->chat($input, $larger, [...$tags, self::CAREFUL]);
    }
    catch (GateDeniedException $e) {
      throw $e;
    }
    catch (\Exception $e) {
      // An account without that model uses its default one.
      if (preg_match('/model.{0,80}(?:not (?:exist|found)|does not|access)|DeploymentNotFound/is', $e->getMessage())) {
        return NULL;
      }
      throw $e;
    }
  }

  /**
   * Tells an empty account from a limit for each minute.
   *
   * OpenAI answers 429 to both and the client library calls both a rate limit,
   * so an agent would wait for something that never ends. One tiny question
   * gets the real reason. An empty account answers it for free.
   */
  private static function plain(\Exception $e, object $provider, string $model): \Exception {
    if (!str_contains(strtolower($e->getMessage()), 'rate limit') || !is_callable([$provider, 'getClient'])) {
      return $e;
    }
    try {
      $provider->getClient()->chat()->create(['model' => $model, 'messages' => [['role' => 'user', 'content' => 'Say ok']]]);
    }
    catch (\Throwable $why) {
      $body = isset($why->response) && $why->response instanceof ResponseInterface ? (string) $why->response->getBody() : $why->getMessage();
      if (self::isEmptyAccount($body)) {
        // Site health reads this. A denial, so that agents say why and none
        // of them tries again.
        \Drupal::state()->set(self::EMPTY, \Drupal::time()->getCurrentTime());
        return new GateDeniedException('the AI account has no credits left. Someone has to add credits with the AI provider', 0, $e);
      }
    }
    return $e;
  }

  /**
   * Whether the AI service's answer says that the account has no money left.
   */
  public static function isEmptyAccount(string $answer): bool {
    return (bool) preg_match('/insufficient_quota|credit_balance_exhausted|billing_hard_limit|no credits remaining|exceeded your current quota/i', $answer);
  }

  /**
   * A chat call whose reply must be one JSON object; returns it decoded.
   *
   * With a JSON schema (every property required, no others allowed), models
   * that support it can only answer in that shape. The prompt must describe
   * the shape too, for models that do not.
   *
   * @throws \UnexpectedValueException
   *   When the reply is not a JSON object.
   */
  public function json(string $agent, string $system, string $user, array $context = [], array $schema = []): array {
    $text = $this->chat($agent, $system . "\n\nReply with one JSON object only, no other text.", $user, $context, TRUE, $schema);
    $text = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text));
    $data = json_decode((string) $text, TRUE);
    if (!is_array($data) && preg_match('/\{.*\}/s', (string) $text, $m)) {
      // Words before or after the object.
      $data = json_decode($m[0], TRUE);
    }
    if (!is_array($data)) {
      throw new \UnexpectedValueException(sprintf('The model did not return the expected JSON (%d characters, %s).', strlen((string) $text), json_last_error_msg()));
    }
    // The AI module's link filter, value by value (see chat()).
    $safe = json_decode(\Drupal::service('ai.hostname_filter_service')->filterText((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)), TRUE);
    if (!is_array($safe)) {
      throw new \UnexpectedValueException('The model reply did not pass the link filter.');
    }
    return $safe;
  }

}
