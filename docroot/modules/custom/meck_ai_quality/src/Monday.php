<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\meck_ai_core\Gate;
use GuzzleHttp\ClientInterface;

/**
 * Monday.com tickets for A10 (v3.1: only the approved board and group,
 * a dedicated service token, deduplicated by issue key, never a claim of
 * success before Monday answers).
 *
 * Settings, in the environment's secrets file (never in git):
 *
 * @code
 * $settings['meck_ai_monday'] = [
 *   'token' => '...',        // Monday API token of the service account.
 *   'board_id' => '1234567890',
 *   'group_id' => 'topics',   // Optional.
 * ];
 * @endcode
 */
class Monday {

  private const API = 'https://api.monday.com/v2';

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly Gate $gate,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Whether a token and board are set.
   */
  public function configured(): bool {
    $s = Settings::get('meck_ai_monday', []);
    return !empty($s['token']) && !empty($s['board_id']);
  }

  /**
   * Creates an item, or adds an update to the existing one.
   *
   * @param string $existing
   *   The item ID already stored for this issue, or ''.
   *
   * @return array{ok: bool, item: string, note: string}
   */
  public function upsert(string $existing, string $name, string $body, array $context = [], string $agent = 'A10'): array {
    if (!$this->configured()) {
      return ['ok' => FALSE, 'item' => '', 'note' => 'not sent: no Monday.com token and board in the secrets file'];
    }
    [$ok, $reason] = $this->gate->check($agent, 'ticket.write', $context);
    if (!$ok) {
      return ['ok' => FALSE, 'item' => '', 'note' => "not sent: $reason"];
    }
    $s = Settings::get('meck_ai_monday', []);
    try {
      $item = $existing;
      if ($item === '' || !ctype_digit($item)) {
        $data = $this->call('mutation ($board: ID!, $group: String, $name: String!) { create_item (board_id: $board, group_id: $group, item_name: $name) { id } }', [
          'board' => (string) $s['board_id'],
          'group' => (string) ($s['group_id'] ?? '') ?: NULL,
          'name' => mb_strimwidth($name, 0, 250, '…'),
        ]);
        $item = (string) ($data['create_item']['id'] ?? '');
        if ($item === '') {
          throw new \RuntimeException('Monday did not return an item ID.');
        }
      }
      $this->call('mutation ($item: ID!, $body: String!) { create_update (item_id: $item, body: $body) { id } }', [
        'item' => $item,
        'body' => $body,
      ]);
      $this->gate->record($agent, 'ticket.write', $existing === '' ? 'ticket created' : 'ticket updated', $context + ['detail' => "Monday item $item"]);
      return ['ok' => TRUE, 'item' => $item, 'note' => ''];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('meck_ai_quality')->warning('Monday.com: @m', ['@m' => $e->getMessage()]);
      $this->gate->record($agent, 'ticket.write', 'failed', $context + ['detail' => $e->getMessage()]);
      return ['ok' => FALSE, 'item' => $existing, 'note' => 'not sent: ' . mb_strimwidth($e->getMessage(), 0, 150, '…')];
    }
  }

  /**
   * One GraphQL call; returns data or throws.
   */
  private function call(string $query, array $variables): array {
    $s = Settings::get('meck_ai_monday', []);
    $response = $this->httpClient->request('POST', self::API, [
      'headers' => [
        'Authorization' => (string) $s['token'],
        'Content-Type' => 'application/json',
        'API-Version' => '2024-10',
      ],
      'json' => ['query' => $query, 'variables' => $variables],
      'timeout' => 20,
      'http_errors' => FALSE,
    ]);
    $json = json_decode((string) $response->getBody(), TRUE);
    if ($response->getStatusCode() >= 400 || !empty($json['errors']) || !isset($json['data'])) {
      $message = $json['errors'][0]['message'] ?? $json['error_message'] ?? ('HTTP ' . $response->getStatusCode());
      throw new \RuntimeException((string) $message);
    }
    return $json['data'];
  }

}
