<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\meck_ai_core\Model;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_component_base\ApDate;

/**
 * A12, the daily health checks: is the site, and what it depends on, working.
 *
 * Reads only. Each problem is one finding in the County AI Center until it is
 * gone. A check that cannot run here is "not checked", never a problem, and
 * leaves its earlier findings as they are. No AI is called: code finds the
 * problems and says what to try. Messages never quote an error from another
 * service, because those can hold part of a key.
 */
class Health {

  public const AGENT = Speed::AGENT;
  public const STATE = 'meck_ai_quality.health';

  public const OK = 'ok';
  public const PROBLEM = 'problem';
  public const SKIPPED = 'skipped';

  private const DAY = 86400;

  /**
   * The daily run starts at or after this hour, site time.
   */
  private const HOUR = 5;

  /**
   * Queues that are filled for days ahead on purpose: a week, not a day.
   */
  private const SLOW_QUEUES = ['meck_ai_quality_speed', 'meck_canvas_page_health'];

  /**
   * Seconds before a connection that did not answer is tried again.
   */
  protected int $pause = 5;

  public function __construct(
    protected readonly Connection $database,
    protected readonly StateInterface $state,
    protected readonly TimeInterface $time,
    protected readonly ModuleHandlerInterface $modules,
    protected readonly Gate $gate,
    protected readonly Findings $findings,
    protected readonly Speed $speed,
  ) {}

  /**
   * The checks and their names.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  public static function names(): array {
    return [
      'ai' => t('AI service'),
      'search' => t('Search'),
      'dam' => t('Acquia DAM'),
      'parent' => t('Shared settings from the parent site'),
      'cron' => t('Scheduled tasks'),
      'queue' => t('Waiting work'),
      'errors' => t('Errors in the log'),
      'missing' => t('Missing pages'),
      'updates' => t('Security updates'),
      'certificate' => t('Security certificate'),
      'speed' => t('Slow pages'),
    ];
  }

  /**
   * The last run.
   *
   * @return array{ran: int, checks: array<string, array{status: string, note: string, problems: array}>}
   */
  public function last(): array {
    $saved = (array) $this->state->get(self::STATE, []);
    return ['ran' => (int) ($saved['ran'] ?? 0), 'checks' => (array) ($saved['checks'] ?? [])];
  }

  /**
   * Whether today's run is due (each morning).
   */
  public function due(): bool {
    $now = $this->time->getCurrentTime();
    return (int) date('G', $now) >= self::HOUR && date('Y-m-d', $now) !== date('Y-m-d', $this->last()['ran']);
  }

  /**
   * Runs every check and saves the findings.
   *
   * @return array
   *   The same as last().
   *
   * @throws \RuntimeException
   *   When the gate refuses.
   */
  public function run(): array {
    foreach (['health.read', 'findings.write'] as $tool) {
      [$ok, $reason] = $this->gate->check(self::AGENT, $tool);
      if (!$ok) {
        throw new \RuntimeException($reason);
      }
    }
    $saved = (array) $this->state->get(self::STATE, []);
    $history = (array) ($saved['history'] ?? []);
    $checks = [];
    foreach (array_keys(self::names()) as $id) {
      try {
        $checks[$id] = match ($id) {
          'ai' => $this->connection(fn() => $this->ai()),
          'search' => $this->connection(fn() => $this->search()),
          'dam' => $this->connection(fn() => $this->dam()),
          'parent' => $this->connection(fn() => $this->parentSite()),
          'cron' => $this->cron(),
          'queue' => $this->queue(),
          'errors' => $this->errors($history),
          'missing' => $this->missing(),
          'updates' => $this->updates(),
          'certificate' => $this->certificateCheck(),
          'speed' => $this->slowPages(),
        };
      }
      catch (\Throwable $e) {
        // The check itself failed, which says nothing about the site.
        $checks[$id] = self::skipped('This check could not run (' . (new \ReflectionClass($e))->getShortName() . ').');
      }
      $this->save($id, $checks[$id]);
    }
    $result = ['ran' => $this->time->getCurrentTime(), 'checks' => $checks];
    $this->state->set(self::STATE, $result + ['history' => $history]);
    $this->gate->record(self::AGENT, 'health.read', 'checked', ['detail' => count(array_filter($checks, static fn($c) => $c['status'] === self::PROBLEM)) . ' check(s) with a problem']);
    return $result;
  }

  /**
   * Saves a check's problems as findings and resolves the ones that are gone.
   */
  private function save(string $id, array &$check): void {
    if ($check['status'] === self::SKIPPED) {
      return;
    }
    $now = $this->time->getCurrentTime();
    $seen = [];
    foreach ($check['problems'] as &$p) {
      $key = Findings::key(self::AGENT, "health-$id", '', $p['key']);
      $before = $this->findings->get($key);
      $row = $this->findings->upsert([
        'issue_key' => $key, 'agent' => self::AGENT, 'rule' => "health-$id", 'severity' => $p['severity'],
        'page_url' => $p['url'], 'nid' => 0, 'target' => $p['problem'],
        'evidence' => ['try' => $p['try'], 'checked' => date('c', $now)],
      ]);
      if ($before && $before['status'] === 'resolved') {
        // It went away and came back: count from today.
        $this->findings->set($key, ['first_seen' => $now]);
        $row['first_seen'] = $now;
      }
      $p['since'] = (int) $row['first_seen'];
      $seen[] = $key;
    }
    unset($p);
    $query = $this->database->select('meck_ai_finding', 'f')->fields('f', ['issue_key'])
      ->condition('agent', self::AGENT)->condition('rule', "health-$id")->condition('status', 'open');
    if ($seen) {
      $query->condition('issue_key', $seen, 'NOT IN');
    }
    foreach ($query->execute()->fetchCol() as $key) {
      $this->findings->set($key, ['status' => 'resolved', 'last_seen' => $now]);
    }
  }

  private static function ok(string $note = ''): array {
    return ['status' => self::OK, 'note' => $note, 'problems' => []];
  }

  private static function skipped(string $note): array {
    return ['status' => self::SKIPPED, 'note' => $note, 'problems' => []];
  }

  private static function problems(array $problems): array {
    return ['status' => self::PROBLEM, 'note' => '', 'problems' => $problems];
  }

  private static function problem(string $key, string $problem, string $try, string $url, string $severity = 'high'): array {
    return ['key' => $key, 'problem' => $problem, 'try' => $try, 'url' => $url, 'severity' => $severity];
  }

  /**
   * Runs a connection check, and a second time when the first fails.
   */
  private function connection(callable $check): array {
    $result = $check();
    if ($result['status'] === self::PROBLEM) {
      sleep($this->pause);
      $result = $check();
    }
    return $result;
  }

  /**
   * The AI service: the key can be read, and OpenAI accepts it. Free.
   */
  protected function ai(): array {
    if (!\Drupal::hasService('ai.provider')) {
      return self::skipped('The AI module is not turned on.');
    }
    $manager = \Drupal::service('ai.provider');
    $default = $manager->getDefaultProviderForOperationType('chat');
    if (!$default) {
      return self::skipped('No AI service is set up.');
    }
    $try = 'Check the AI key: it may be missing, expired or turned off.';
    $url = '/admin/config/ai';
    $provider = $manager->createInstance($default['provider_id']);
    if (!$provider->isUsable('chat')) {
      return self::problems([self::problem('ai', 'The site cannot read its AI key, so translations and AI suggestions do not work.', $try, $url)]);
    }
    // The free test below passes with an empty account.
    if (\Drupal::state()->get(Model::EMPTY)) {
      return self::problems([self::problem('ai', 'The AI account has no credits left, so translations and AI suggestions do not work.', 'Add credits with the AI provider. This goes away at the next AI answer.', $url)]);
    }
    if ($default['provider_id'] !== 'openai') {
      return self::ok('The key is set. This service has no free test, so it was not called.');
    }
    try {
      $provider->getClient()->models()->list();
    }
    catch (\Throwable $e) {
      $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 0;
      if ($status === 429) {
        return self::ok('It answered, but it is busy.');
      }
      return self::problems([in_array($status, [401, 403], TRUE)
        ? self::problem('ai', 'The AI service does not accept the site’s key, so translations and AI suggestions do not work.', $try, $url)
        : self::problem('ai', 'The AI service did not answer twice in a row, so translations and AI suggestions may not work.', 'Check again later. If it still does not answer, check the AI service’s status page and the site’s AI settings.', $url)]);
    }
    return self::ok();
  }

  /**
   * Every search server that is turned on answers.
   */
  protected function search(): array {
    if (!$this->modules->moduleExists('search_api')) {
      return self::skipped('Search API is not turned on.');
    }
    $servers = \Drupal::entityTypeManager()->getStorage('search_api_server')->loadByProperties(['status' => TRUE]);
    if (!$servers) {
      return self::skipped('No search server is turned on.');
    }
    $problems = [];
    foreach ($servers as $server) {
      if (!$server->isAvailable()) {
        $problems[] = self::problem('search:' . $server->id(), 'The search server "' . $server->label() . '" did not answer twice in a row, so site search and lists that use it may be empty.', 'Open the server’s page to see its status, then check SearchStax and its token.', '/admin/config/search/search-api/server/' . $server->id());
      }
    }
    return $problems ? self::problems($problems) : self::ok();
  }

  /**
   * The Acquia DAM answers a one-result search.
   */
  protected function dam(): array {
    if (!$this->modules->moduleExists('acquia_dam') || !\Drupal::config('acquia_dam.settings')->get('domain')) {
      return self::skipped('The DAM is not set up on this site.');
    }
    try {
      \Drupal::service('acquia_dam.client.factory')->getSiteClient()->search('', '-created_date', 1);
    }
    catch (\Throwable) {
      return self::problems([self::problem('dam', 'The Acquia DAM did not answer twice in a row, so editors may not be able to pick photos.', 'Check that the site is still signed in to the DAM.', '/admin/config/acquia-dam')]);
    }
    return self::ok();
  }

  /**
   * A child site can read the parent's shared settings.
   */
  protected function parentSite(): array {
    if (!class_exists('\Drupal\meck_canvas\GlossarySync') || !$this->modules->moduleExists('meck_canvas')) {
      return self::skipped('This site reads no shared settings.');
    }
    if (\Drupal\meck_canvas\GlossarySync::isParent()) {
      return self::skipped('This is the parent site.');
    }
    $base = \Drupal\meck_canvas\GlossarySync::parentUrl();
    $status = 0;
    if ($base !== '') {
      try {
        $status = \Drupal::httpClient()->get($base . \Drupal\meck_canvas\GlossarySync::FEED_PATH, ['timeout' => 15, 'http_errors' => FALSE])->getStatusCode();
      }
      catch (\Throwable) {
      }
    }
    return $status === 200 ? self::ok() : self::problems([self::problem('parent', 'This site could not read the parent site’s shared settings twice in a row. It keeps using its last copy.', 'Check that the parent site is up and has the same version of Meck Canvas.', '/admin/config/mecknc/translation-glossary')]);
  }

  /**
   * Scheduled tasks (cron) ran in the last three hours.
   */
  protected function cron(): array {
    // While cron runs, this is still the time of the run before.
    $last = (int) $this->state->get('system.cron_last', 0);
    if ($last && $this->time->getCurrentTime() - $last <= 3 * 3600) {
      return self::ok('Last run: ' . ApDate::dateTime($last) . '.');
    }
    return self::problems([self::problem('cron', $last ? 'Scheduled tasks had not run since ' . ApDate::dateTime($last) . '. Translations, daily checks and scheduled publishing wait for them.' : 'Scheduled tasks have never run on this site.', 'Check the scheduled jobs in Acquia Cloud. On a Cloud IDE, they run only when someone runs "drush cron".', '/admin/config/system/cron')]);
  }

  /**
   * Nothing has waited in a queue for more than a day.
   */
  protected function queue(): array {
    if (!$this->database->schema()->tableExists('queue')) {
      return self::ok('Nothing is waiting.');
    }
    $now = $this->time->getCurrentTime();
    $titles = \Drupal::service('plugin.manager.queue_worker')->getDefinitions();
    $problems = [];
    $waiting = 0;
    foreach ($this->database->query('SELECT name, COUNT(*) AS items, MIN(created) AS oldest FROM {queue} GROUP BY name') as $row) {
      // Only work that something runs by itself.
      if (!isset($titles[$row->name]['cron'])) {
        continue;
      }
      $waiting += (int) $row->items;
      $limit = in_array($row->name, self::SLOW_QUEUES, TRUE) ? 7 * self::DAY : self::DAY;
      if ($now - (int) $row->oldest <= $limit) {
        continue;
      }
      $problems[] = self::problem('queue:' . $row->name, sprintf('"%s" has %s waiting, the oldest since %s.', $titles[$row->name]['title'] ?? $row->name, $row->items == 1 ? 'one item' : number_format((int) $row->items) . ' items', ApDate::dateTime((int) $row->oldest)), 'If scheduled tasks are running, look in the log for errors from this work.', '/admin/reports/dblog');
    }
    return $problems ? self::problems($problems) : self::ok($waiting ? number_format($waiting) . ' waiting, none for too long.' : 'Nothing is waiting.');
  }

  /**
   * Errors in the last day, against what is usual for this site.
   *
   * @param array $history
   *   Counts by date, updated here (the log itself keeps too few rows).
   */
  protected function errors(array &$history): array {
    if (!$this->database->schema()->tableExists('watchdog')) {
      return self::skipped('The Drupal log is not turned on.');
    }
    $now = $this->time->getCurrentTime();
    $base = fn() => $this->database->select('watchdog', 'w')->condition('severity', 3, '<=')->condition('timestamp', $now - self::DAY, '>');
    $count = (int) $base()->countQuery()->execute()->fetchField();
    // A busy log holds less than a day: work out the rate for a full day.
    $oldest = (int) $this->database->query('SELECT MIN(timestamp) FROM {watchdog}')->fetchField();
    $total = (int) $this->database->query('SELECT COUNT(*) FROM {watchdog}')->fetchField();
    $limit = (int) \Drupal::config('dblog.settings')->get('row_limit');
    $covered = $now - $oldest;
    if ($count && $limit && $total >= $limit && $covered < self::DAY) {
      $count = (int) round($count * self::DAY / max($covered, 3600));
    }
    $today = date('Y-m-d', $now);
    $days = array_diff_key((array) ($history['errors'] ?? []), [$today => 0]);
    ksort($days);
    $history['errors'] = array_slice($days, -56, NULL, TRUE) + [$today => $count];
    $same = array_filter($days, static fn($d) => date('w', strtotime($d)) === date('w', $now), ARRAY_FILTER_USE_KEY);
    return self::unusual($count, array_values(count($same) >= 3 ? $same : $days), count($days), function () use ($base, $count): array {
      $query = $base();
      $query->addField('w', 'type');
      $query->addExpression('COUNT(*)', 'n');
      $types = $query->groupBy('type')->orderBy('n', 'DESC')->range(0, 3)->execute()->fetchAllKeyed();
      return self::problem('errors', 'The log has about ' . number_format($count) . ' errors in the last day, more than twice the usual number. Most come from: ' . implode(', ', array_keys($types)) . '.', 'Open the log, filter it to errors and read the newest ones.', '/admin/reports/dblog');
    });
  }

  /**
   * Missing pages in the last day (Broken links report, or the Drupal log).
   */
  protected function missing(): array {
    $schema = $this->database->schema();
    $now = $this->time->getCurrentTime();
    if (!$schema->tableExists('meck_404_hit')) {
      return self::skipped('The Broken links report is not turned on.');
    }
    $first = (int) $this->database->query('SELECT MIN(created) FROM {meck_404_hit}')->fetchField();
    $count = fn(int $from, int $to): int => (int) $this->database->query('SELECT COUNT(*) FROM {meck_404_hit} WHERE created > :a AND created <= :b', [':a' => $from, ':b' => $to])->fetchField();
    $usual = [];
    for ($i = 1; $first && $i <= 28 && $now - ($i + 1) * self::DAY >= $first; $i++) {
      $usual[] = $count($now - ($i + 1) * self::DAY, $now - $i * self::DAY);
    }
    $today = $count($now - self::DAY, $now);
    $result = self::unusual($today, $usual, count($usual), static fn(): array => self::problem('missing', 'People reached a missing page ' . number_format($today) . ' times in the last day, more than twice the usual number.', 'Open the Broken links report and add redirects for the busiest addresses.', '/admin/reports/broken-links'));
    $busy = $this->database->query('SELECT path, COUNT(*) AS n FROM {meck_404_hit} WHERE created > :a GROUP BY path HAVING COUNT(*) >= 50 ORDER BY n DESC', [':a' => $now - self::DAY])->fetchAllKeyed();
    foreach (array_slice($busy, 0, 5, TRUE) as $path => $n) {
      $result['problems'][] = self::problem('missing:' . $path, 'People reached the missing page ' . mb_strimwidth((string) $path, 0, 200, '…') . ' ' . number_format((int) $n) . ' times in the last day.', 'Add a redirect to the page that replaced it, or fix the link that points to it.', '/admin/reports/broken-links');
    }
    return $result['problems'] ? self::problems($result['problems']) : $result;
  }

  /**
   * More than twice the usual number (the median), once a week is known.
   */
  private static function unusual(int $count, array $usual, int $days, callable $problem): array {
    $note = number_format($count) . ' in the last day';
    if ($days < 7) {
      return self::ok($note . '. Still learning what is usual (' . $days . ' of 7 days).');
    }
    sort($usual);
    $median = $usual[intdiv(count($usual), 2)];
    // Small numbers double by chance.
    return $count >= 20 && $count > 2 * $median ? self::problems([$problem()]) : self::ok($note . ' (usual: ' . number_format($median) . ').');
  }

  /**
   * Installed code with a known security problem (what Drupal last fetched).
   */
  protected function updates(): array {
    if (!$this->modules->moduleExists('update')) {
      return self::skipped('Update Status is not turned on.');
    }
    $manager = \Drupal::service('update.manager');
    $available = array_filter($manager->getAvailable(), static fn($p) => !empty($p['releases']));
    if (!$available) {
      return self::skipped('Drupal has not downloaded the list of updates yet. It does when scheduled tasks run.');
    }
    $names = [];
    foreach ($manager->calculateProjectData($available) as $name => $project) {
      if (in_array($project['status'] ?? 0, [$manager::NOT_SECURE, $manager::REVOKED], TRUE)) {
        $names[] = ($project['title'] ?? $name) . ' ' . ($project['existing_version'] ?? '');
      }
    }
    sort($names);
    return $names ? self::problems([self::problem('updates', 'A security update is not installed for ' . (count($names) === 1 ? 'one project' : count($names) . ' projects') . ': ' . implode(', ', array_map('trim', $names)) . '.', 'Ask the development team to update it. Nothing is installed automatically.', '/admin/reports/updates', 'critical')]) : self::ok();
  }

  /**
   * The live site's certificate is good for 30 more days.
   */
  protected function certificateCheck(): array {
    $host = $this->speed->host();
    if ($host === '') {
      return self::skipped('This site has no live address.');
    }
    $expires = $this->certificate($host);
    if ($expires === NULL) {
      return self::skipped("The certificate of $host could not be read from here.");
    }
    $days = (int) floor(($expires - $this->time->getCurrentTime()) / self::DAY);
    if ($days >= 30) {
      return self::ok("$host: good until " . ApDate::date($expires) . '.');
    }
    return self::problems([self::problem('certificate', $days < 0 ? "The security certificate of $host expired on " . ApDate::date($expires) . '. Browsers warn visitors away.' : "The security certificate of $host expires on " . ApDate::date($expires) . '.', 'Renew it in Acquia Cloud, or ask whoever manages the County’s certificates.', '/admin/reports/status', 'critical')]);
  }

  /**
   * When a host's certificate expires, or NULL when it cannot be read.
   */
  protected function certificate(string $host): ?int {
    // Reads the certificate only and sends nothing, so an expired one has to
    // be readable too.
    $context = stream_context_create(['ssl' => ['capture_peer_cert' => TRUE, 'verify_peer' => FALSE, 'verify_peer_name' => FALSE, 'peer_name' => $host, 'SNI_enabled' => TRUE]]);
    $socket = @stream_socket_client("ssl://$host:443", $code, $message, 10, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
      return NULL;
    }
    $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? NULL;
    fclose($socket);
    $data = $certificate ? openssl_x509_parse($certificate) : NULL;
    return isset($data['validTo_time_t']) ? (int) $data['validTo_time_t'] : NULL;
  }

  /**
   * Slow pages, one finding for each cause rather than one for each page.
   */
  protected function slowPages(): array {
    if (!$this->database->schema()->tableExists(Speed::TABLE)) {
      return self::skipped('Page speed is not set up.');
    }
    $tested = (int) $this->database->query('SELECT COUNT(*) FROM {' . Speed::TABLE . '} WHERE level > 0')->fetchField();
    if (!$tested) {
      return self::skipped('No page speed results yet.');
    }
    $causes = [];
    foreach ($this->database->query('SELECT data FROM {' . Speed::TABLE . '} WHERE level = :slow', [':slow' => Speed::SLOW])->fetchCol() as $data) {
      $cause = (string) ((json_decode((string) $data, TRUE)['causes'] ?? [])[0] ?? '');
      $causes[$cause] = ($causes[$cause] ?? 0) + 1;
    }
    if (!$causes) {
      return self::ok(number_format($tested) . ' pages tested, none slow.');
    }
    arsort($causes);
    $problems = [];
    foreach (array_slice($causes, 0, 5, TRUE) as $cause => $n) {
      $pages = $n === 1 ? 'One page is' : number_format($n) . ' pages are';
      $problems[] = self::problem('speed:' . $cause, "$pages slow on phones. " . ($cause === '' ? 'Google names no single cause.' : "Biggest cause, according to Google: $cause."), 'Sort the Content page by Speed and open a slow page’s Review tab for details.', '/admin/content', 'moderate');
    }
    return self::problems($problems);
  }

}
