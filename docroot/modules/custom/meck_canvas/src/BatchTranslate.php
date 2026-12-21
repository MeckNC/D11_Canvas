<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Site\Settings;
use Drupal\node\NodeInterface;

/**
 * Translates a whole site with Azure OpenAI batch jobs (0.36.0).
 *
 * Mike, Dec. 20, 2026: for the first translation of all 41 sites into the
 * approved languages, at batch prices (half the standard rate) and with data
 * processed in the United States (an Azure "Data Zone Batch" deployment in a
 * US region). The queue (AutoTranslate) stays the way pages are translated
 * day to day; batch runs are for big one-time jobs.
 *
 * One request per page per language, holding all of the page's text pieces,
 * so each page is translated as a whole and the County rules (Glossary) are
 * sent once per page instead of once per piece. Steps, one site at a time:
 *
 * 1. prepare: writes the requests (JSONL) for the chosen languages and
 *    estimates tokens and cost. Text a person reviewed is never sent: it is
 *    kept as reviewed.
 * 2. submit: uploads the files and starts the Azure batch jobs.
 * 3. status: reports the jobs (Azure aims to finish within 24 hours).
 * 4. apply: saves the results through AutoTranslate::saveTranslations(), the
 *    same path as the queue, so pages follow the English page, publish and
 *    queue their photo alt text the same way. A page that changed since it
 *    was prepared, an answer that is missing or malformed, or a translation
 *    that adds a link the English text does not have, is not saved: the page
 *    is queued for that language instead.
 *
 * Settings (never in the repository; the key goes in the environment's
 * secrets.settings.php):
 * @code
 * $settings['meck_canvas_azure_batch'] = [
 *   'endpoint' => 'https://RESOURCE.openai.azure.com',
 *   'deployment' => 'translate-batch',  // A Data Zone Batch deployment.
 *   'api_key' => '...',
 *   // Optional: US dollars per million tokens, for estimates.
 *   'input_rate' => 0.22,
 *   'output_rate' => 0.88,
 * ];
 * @endcode
 */
final class BatchTranslate {

  /**
   * Where jobs are kept: one folder per job.
   */
  public const DIR = 'meck-canvas-batch';

  /**
   * Azure limits: 100,000 requests and 200 MB per file. Kept well under.
   */
  public const MAX_LINES = 50000;
  public const MAX_BYTES = 150 * 1024 * 1024;

  /**
   * Default estimate rates, US dollars per million tokens (gpt-4.1-mini,
   * US Data Zone Batch, Dec. 2026). Check the Azure price list.
   */
  public const INPUT_RATE = 0.22;
  public const OUTPUT_RATE = 0.88;

  public function __construct(private readonly AutoTranslate $auto) {}

  // ---------------------------------------------------------------------
  // Pure helpers (unit tested).
  // ---------------------------------------------------------------------

  /**
   * The request ID of one page in one language.
   */
  public static function customId(int $nid, string $code, string $hash): string {
    return "n$nid:$code:" . substr($hash, 0, 12);
  }

  /**
   * Splits a request ID: [nid, code, hash prefix], or NULL.
   *
   * @return array{0: int, 1: string, 2: string}|null
   */
  public static function parseId(string $id): ?array {
    return preg_match('/^n(\d+):([a-z]{2,3}(?:-[a-z0-9]+)?):([0-9a-f]{12})$/i', $id, $m) ? [(int) $m[1], $m[2], $m[3]] : NULL;
  }

  /**
   * A fingerprint of a page's English text pieces.
   */
  public static function hash(array $pieces): string {
    $text = [];
    foreach ($pieces as $i => $piece) {
      foreach ((array) ($piece['_columns'] ?? []) as $column) {
        $text["$i.$column"] = (string) ($piece[$column] ?? '');
      }
    }
    return md5((string) json_encode($text, JSON_UNESCAPED_UNICODE));
  }

  /**
   * The texts to send: item ID ("piece.column") => English text.
   *
   * @param array<int, array> $pieces
   *   AI Translate text metadata items.
   * @param int[] $skip
   *   Pieces not to send (reviewed by a person).
   *
   * @return array<string, string>
   */
  public static function items(array $pieces, array $skip = []): array {
    $items = [];
    foreach ($pieces as $i => $piece) {
      if (in_array($i, $skip, TRUE)) {
        continue;
      }
      foreach ((array) ($piece['_columns'] ?? []) as $column) {
        $text = (string) ($piece[$column] ?? '');
        if (trim($text) !== '') {
          $items["$i.$column"] = $text;
        }
      }
    }
    return $items;
  }

  /**
   * The instructions sent with every page in one language.
   *
   * @param string[] $rules
   *   Glossary::rules($code).
   */
  public static function systemPrompt(string $language, array $rules): string {
    return implode("\n", [
      'You translate Mecklenburg County (North Carolina) government web pages for residents.',
      "Translate the text of each item from English to $language.",
      ...$rules,
      '7. Reply with JSON only, in this shape: {"items": [{"id": "the same id", "text": "the translation"}]}. One entry for every item, with the same ids. Nothing else.',
    ]);
  }

  /**
   * One line of a batch input file.
   *
   * @param array<string, string> $items
   *   Item ID => English text.
   */
  public static function request(string $id, string $deployment, string $system, array $items): array {
    $list = [];
    foreach ($items as $key => $text) {
      $list[] = ['id' => $key, 'text' => $text];
    }
    return [
      'custom_id' => $id,
      'method' => 'POST',
      'url' => '/v1/chat/completions',
      'body' => [
        'model' => $deployment,
        'response_format' => ['type' => 'json_object'],
        'messages' => [
          ['role' => 'system', 'content' => $system],
          ['role' => 'user', 'content' => (string) json_encode(['items' => $list], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ],
      ],
    ];
  }

  /**
   * Reads one line of a batch output file.
   *
   * @return array{id: string, items: array<string, string>, error: string}
   *   Translations by item ID; error is '' when the answer was usable.
   */
  public static function parseLine(string $line): array {
    $row = json_decode($line, TRUE);
    $id = is_array($row) ? (string) ($row['custom_id'] ?? '') : '';
    $out = ['id' => $id, 'items' => [], 'error' => ''];
    if (!is_array($row)) {
      $out['error'] = 'unreadable line';
      return $out;
    }
    if (!empty($row['error'])) {
      $out['error'] = is_array($row['error']) ? (string) ($row['error']['message'] ?? 'error') : (string) $row['error'];
      return $out;
    }
    $status = (int) ($row['response']['status_code'] ?? 0);
    $content = $row['response']['body']['choices'][0]['message']['content'] ?? NULL;
    if ($status !== 200 || !is_string($content)) {
      $out['error'] = "status $status";
      return $out;
    }
    $answer = json_decode($content, TRUE);
    if (!is_array($answer) || !is_array($answer['items'] ?? NULL)) {
      $out['error'] = 'the answer is not the JSON asked for';
      return $out;
    }
    foreach ($answer['items'] as $item) {
      if (is_array($item) && isset($item['id'], $item['text']) && is_string($item['text'])) {
        $out['items'][(string) $item['id']] = $item['text'];
      }
    }
    return $out;
  }

  /**
   * TRUE when a translation links only where the English text does.
   *
   * The queue gets this from the AI module's link filter; batch answers
   * skip that module, so they are checked here.
   */
  public static function linksSafe(string $english, string $translated): bool {
    $pattern = '/\b(?:href|src)\s*=\s*["\']([^"\']*)["\']/i';
    preg_match_all($pattern, $english, $a);
    preg_match_all($pattern, $translated, $b);
    $allowed = array_map(static fn(string $u): string => html_entity_decode(trim($u)), $a[1]);
    foreach ($b[1] as $url) {
      if (!in_array(html_entity_decode(trim($url)), $allowed, TRUE)) {
        return FALSE;
      }
    }
    // Plain links written out in text must come from the English too.
    preg_match_all('#\b(?:https?://|www\.)[^\s<>"\']+#i', strip_tags($translated), $c);
    foreach ($c[0] as $url) {
      if (!str_contains($english, rtrim($url, '.,;:)'))) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Builds translated pieces from an answer, as AI Translate would.
   *
   * @param array<int, array> $pieces
   *   The page's English pieces.
   * @param array<string, string> $answer
   *   Item ID => translation.
   * @param array<int, array> $reviewed
   *   Pieces a person reviewed (TranslationFixes::apply()), by index.
   *
   * @return array|null
   *   Pieces with 'translated', or NULL when an item is missing or unsafe.
   */
  public static function assemble(array $pieces, array $answer, array $reviewed): ?array {
    $done = [];
    foreach ($pieces as $i => $piece) {
      if (isset($reviewed[$i])) {
        $done[] = $reviewed[$i];
        continue;
      }
      $translated = [];
      foreach ((array) ($piece['_columns'] ?? []) as $column) {
        $english = (string) ($piece[$column] ?? '');
        if (trim($english) === '') {
          $translated[$column] = '';
          continue;
        }
        $text = $answer["$i.$column"] ?? NULL;
        if (!is_string($text) || trim($text) === '' || !self::linksSafe($english, $text)) {
          return NULL;
        }
        // As AI Translate does: plain-text columns are escaped at display.
        if (empty($piece['format'])) {
          $text = html_entity_decode($text);
        }
        elseif (str_contains($text, '&lt;') && !str_contains($text, '<')) {
          $text = html_entity_decode($text);
        }
        $translated[$column] = $text;
      }
      $piece['translated'] = $translated;
      $done[] = $piece;
    }
    return $done;
  }

  /**
   * Rough tokens for a text (about four characters per token).
   */
  public static function tokens(string $text): int {
    return (int) ceil(mb_strlen($text) / 4);
  }

  // ---------------------------------------------------------------------
  // Steps.
  // ---------------------------------------------------------------------

  /**
   * The Azure settings, or NULL when not set up.
   */
  public static function settings(): ?array {
    $s = Settings::get('meck_canvas_azure_batch');
    if (!is_array($s) || empty($s['endpoint']) || empty($s['deployment']) || empty($s['api_key'])) {
      return NULL;
    }
    $s['endpoint'] = rtrim((string) $s['endpoint'], '/');
    return $s;
  }

  /**
   * The folder jobs are kept in (private files when the site has them).
   */
  private function base(): string {
    $scheme = \Drupal::service('stream_wrapper_manager')->isValidScheme('private') ? 'private' : 'temporary';
    return $scheme . '://' . self::DIR;
  }

  /**
   * Writes a job's requests, or only counts them.
   *
   * @param string[] $codes
   *   Languages (active County languages).
   * @param int[] $nids
   *   Pages; empty for every translatable published page.
   *
   * @return array
   *   job, files, requests, pages, skipped, inputTokens, outputTokens, cost.
   */
  public function prepare(array $codes, array $nids, bool $write, ?callable $log = NULL): array {
    $log ??= static fn() => NULL;
    $settings = self::settings();
    $deployment = $settings['deployment'] ?? 'DEPLOYMENT';
    $orchestrator = \Drupal::service('ai_translate.translation_orchestrator');
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $languages = \Drupal::languageManager();
    $nids = $nids ?: $this->auto->translatablePages();
    $systems = [];
    foreach ($codes as $code) {
      $name = $languages->getLanguage($code)?->getName() ?? $code;
      $systems[$code] = self::systemPrompt($name, Glossary::rules($code));
    }
    $job = date('Ymd-His');
    $dir = $this->base() . '/' . $job;
    $fs = \Drupal::service('file_system');
    if ($write) {
      $fs->prepareDirectory($dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY | \Drupal\Core\File\FileSystemInterface::MODIFY_PERMISSIONS);
    }
    $report = ['job' => $write ? $job : '', 'files' => [], 'requests' => 0, 'pages' => 0, 'skipped' => 0, 'inputTokens' => 0, 'outputTokens' => 0];
    $handle = NULL;
    $lines = $bytes = 0;
    $open = function () use (&$handle, &$lines, &$bytes, &$report, $dir, $write): void {
      if ($handle) {
        fclose($handle);
      }
      $lines = $bytes = 0;
      if ($write) {
        $path = $dir . '/input-' . (count($report['files']) + 1) . '.jsonl';
        $handle = fopen($path, 'w');
        $report['files'][] = ['path' => $path, 'lines' => 0];
      }
    };
    $open();
    foreach (array_chunk($nids, 50) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        if (!$node instanceof NodeInterface || !$node->isPublished() || !$this->auto->translatable($node)) {
          $report['skipped']++;
          continue;
        }
        $source = $node->getUntranslated();
        $pieces = $orchestrator->extractTextMetadata($source);
        if (!$pieces) {
          continue;
        }
        $hash = self::hash($pieces);
        $sent = FALSE;
        foreach ($codes as $code) {
          $skip = [];
          foreach ($pieces as $i => $piece) {
            if (TranslationFixes::apply($piece, $code) !== NULL) {
              $skip[] = $i;
            }
          }
          $items = self::items($pieces, $skip);
          if (!$items) {
            continue;
          }
          $line = json_encode(self::request(self::customId((int) $node->id(), $code, $hash), $deployment, $systems[$code], $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
          if ($write && ($lines >= self::MAX_LINES || $bytes + strlen($line) > self::MAX_BYTES)) {
            $open();
          }
          if ($write) {
            fwrite($handle, $line);
            $report['files'][count($report['files']) - 1]['lines']++;
          }
          $lines++;
          $bytes += strlen($line);
          $report['requests']++;
          $content = self::tokens(implode("\n", $items));
          $report['inputTokens'] += self::tokens($systems[$code]) + $content + 30;
          // Translations run longer than English, much longer in some
          // scripts; 1.8 times is a middle estimate across the 21 languages.
          $report['outputTokens'] += (int) ceil($content * 1.8);
          $sent = TRUE;
        }
        if ($sent) {
          $report['pages']++;
        }
      }
      $storage->resetCache($chunk);
      $log(sprintf('%d pages read, %d requests so far.', $report['pages'], $report['requests']));
    }
    if ($handle) {
      fclose($handle);
    }
    $in = (float) ($settings['input_rate'] ?? self::INPUT_RATE);
    $outRate = (float) ($settings['output_rate'] ?? self::OUTPUT_RATE);
    $report['cost'] = round($report['inputTokens'] / 1e6 * $in + $report['outputTokens'] / 1e6 * $outRate, 2);
    if ($write) {
      $this->saveJob($job, ['created' => time(), 'codes' => $codes, 'files' => $report['files'], 'batches' => [], 'estimate' => $report]);
    }
    return $report;
  }

  /**
   * Uploads a job's files and starts its Azure batches.
   *
   * @return string[]
   *   Azure batch IDs.
   */
  public function submit(string $job): array {
    $settings = self::settings() ?? throw new \RuntimeException('Azure batch is not set up: add $settings[\'meck_canvas_azure_batch\'] to the secrets file.');
    $data = $this->loadJob($job);
    $client = \Drupal::httpClient();
    $headers = ['api-key' => $settings['api_key']];
    foreach ($data['files'] as $n => $file) {
      if (!empty($data['batches'][$n])) {
        continue;
      }
      $upload = json_decode((string) $client->post($settings['endpoint'] . '/openai/v1/files', [
        'headers' => $headers,
        'multipart' => [
          ['name' => 'purpose', 'contents' => 'batch'],
          ['name' => 'file', 'contents' => fopen(\Drupal::service('file_system')->realpath($file['path']), 'r'), 'filename' => basename($file['path'])],
        ],
        'timeout' => 600,
      ])->getBody(), TRUE);
      $batch = json_decode((string) $client->post($settings['endpoint'] . '/openai/v1/batches', [
        'headers' => $headers,
        'json' => ['input_file_id' => $upload['id'], 'endpoint' => '/chat/completions', 'completion_window' => '24h'],
        'timeout' => 120,
      ])->getBody(), TRUE);
      $data['batches'][$n] = ['id' => $batch['id'], 'file' => $upload['id'], 'status' => $batch['status'] ?? 'validating', 'applied' => FALSE];
      $this->saveJob($job, $data);
    }
    return array_column($data['batches'], 'id');
  }

  /**
   * Refreshes and returns a job's batch statuses.
   */
  public function status(string $job): array {
    $settings = self::settings() ?? throw new \RuntimeException('Azure batch is not set up.');
    $data = $this->loadJob($job);
    $client = \Drupal::httpClient();
    foreach ($data['batches'] as $n => $batch) {
      $info = json_decode((string) $client->get($settings['endpoint'] . '/openai/v1/batches/' . rawurlencode($batch['id']), [
        'headers' => ['api-key' => $settings['api_key']],
        'timeout' => 60,
      ])->getBody(), TRUE);
      $data['batches'][$n] = array_merge($batch, [
        'status' => $info['status'] ?? $batch['status'],
        'output' => $info['output_file_id'] ?? NULL,
        'errors' => $info['error_file_id'] ?? NULL,
        'counts' => $info['request_counts'] ?? [],
      ]);
    }
    $this->saveJob($job, $data);
    return $data['batches'];
  }

  /**
   * Saves the results of a job's finished batches.
   *
   * @return array{saved: int, queued: int, notes: string[]}
   */
  public function apply(string $job, ?callable $log = NULL): array {
    $log ??= static fn() => NULL;
    $settings = self::settings() ?? throw new \RuntimeException('Azure batch is not set up.');
    $data = $this->loadJob($job);
    $client = \Drupal::httpClient();
    $result = ['saved' => 0, 'queued' => 0, 'notes' => []];
    foreach ($data['batches'] as $n => $batch) {
      if (!empty($batch['applied']) || !in_array($batch['status'] ?? '', ['completed', 'cancelled', 'expired'], TRUE)) {
        continue;
      }
      $text = '';
      foreach (['output', 'errors'] as $key) {
        if (!empty($batch[$key])) {
          $text .= (string) $client->get($settings['endpoint'] . '/openai/v1/files/' . rawurlencode($batch[$key]) . '/content', [
            'headers' => ['api-key' => $settings['api_key']],
            'timeout' => 600,
          ])->getBody() . "\n";
        }
      }
      $one = $this->applyOutput($text, $this->requestIds($data['files'][$n]['path']));
      $result['saved'] += $one['saved'];
      $result['queued'] += $one['queued'];
      $result['notes'] = array_merge($result['notes'], $one['notes']);
      $data['batches'][$n]['applied'] = TRUE;
      $this->saveJob($job, $data);
      $log(sprintf('Batch %s: %d saved, %d queued.', $batch['id'], $result['saved'], $result['queued']));
    }
    return $result;
  }

  /**
   * Saves the answers in one batch's output (and error) text.
   *
   * @param string $text
   *   The output and error files' JSONL.
   * @param string[] $sent
   *   Every request ID the batch was sent: unanswered ones are queued.
   *
   * @return array{saved: int, queued: int, notes: string[]}
   */
  public function applyOutput(string $text, array $sent): array {
    $answers = [];
    foreach (preg_split('/\r?\n/', $text) as $line) {
      if (trim($line) !== '') {
        $row = self::parseLine($line);
        $answers[$row['id']] = $row;
      }
    }
    foreach ($sent as $id) {
      $answers[$id] ??= ['id' => $id, 'items' => [], 'error' => 'no answer'];
    }
    $result = ['saved' => 0, 'queued' => 0, 'notes' => []];
    foreach ($answers as $id => $row) {
      $r = $this->applyOne((string) $id, $row);
      $result[$r === TRUE ? 'saved' : 'queued']++;
      if ($r !== TRUE) {
        $result['notes'][] = "$id: $r";
      }
    }
    return $result;
  }

  /**
   * Saves one page in one language: TRUE, or why it was queued instead.
   */
  private function applyOne(string $id, array $row): bool|string {
    $parts = self::parseId($id);
    if (!$parts) {
      return 'unknown request ID';
    }
    [$nid, $code, $prefix] = $parts;
    $queue = function (string $why) use ($nid, $code): string {
      \Drupal::queue(AutoTranslate::QUEUE)->createItem(['nid' => $nid, 'languages' => [$code]]);
      return $why . '; queued';
    };
    if ($row['error'] !== '') {
      return $queue($row['error']);
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache([$nid]);
    $node = $storage->load($nid);
    if (!$node instanceof NodeInterface || !$node->isPublished()) {
      return 'page gone or unpublished; skipped';
    }
    $pieces = \Drupal::service('ai_translate.translation_orchestrator')->extractTextMetadata($node->getUntranslated());
    if (substr(self::hash($pieces), 0, 12) !== $prefix) {
      return $queue('English page changed since it was prepared');
    }
    $reviewed = [];
    foreach ($pieces as $i => $piece) {
      $fix = TranslationFixes::apply($piece, $code);
      if ($fix !== NULL) {
        $reviewed[$i] = $fix;
      }
    }
    $done = self::assemble($pieces, $row['items'], $reviewed);
    if ($done === NULL) {
      return $queue('an item was missing, empty or added a link');
    }
    $this->auto->saveTranslations($node, [$code => $done], 'Batch machine translation (AI)');
    return TRUE;
  }

  /**
   * The request IDs in an input file.
   *
   * @return string[]
   */
  private function requestIds(string $path): array {
    $ids = [];
    $h = @fopen($path, 'r');
    if (!$h) {
      return [];
    }
    while (($line = fgets($h)) !== FALSE) {
      if (preg_match('/"custom_id":"([^"]+)"/', $line, $m)) {
        $ids[] = $m[1];
      }
    }
    fclose($h);
    return $ids;
  }

  /**
   * Every job on this site, newest first.
   *
   * @return array<string, array>
   */
  public function jobs(): array {
    $jobs = \Drupal::state()->get('meck_canvas.batch_jobs', []);
    krsort($jobs);
    return $jobs;
  }

  private function loadJob(string $job): array {
    $jobs = \Drupal::state()->get('meck_canvas.batch_jobs', []);
    if (!isset($jobs[$job])) {
      throw new \RuntimeException("No batch job $job. Run drush meck-canvas:batch-prepare first.");
    }
    return $jobs[$job];
  }

  private function saveJob(string $job, array $data): void {
    $jobs = \Drupal::state()->get('meck_canvas.batch_jobs', []);
    $jobs[$job] = $data;
    \Drupal::state()->set('meck_canvas.batch_jobs', $jobs);
  }

}
