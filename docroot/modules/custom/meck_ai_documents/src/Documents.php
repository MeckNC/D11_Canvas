<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\document_list\DocumentListMedia;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_ai_quality\LinkChecker;
use Drupal\meck_ai_quality\PageFetcher;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/**
 * Finds a site's PDFs, checks them and keeps the list (A16).
 */
class Documents {

  public const AGENT = 'A16';

  /**
   * Not checked yet, or it could not be opened.
   */
  public const NEW = 'new';
  public const UNKNOWN = 'unknown';

  /**
   * Biggest file that is opened.
   */
  public const MAX_BYTES = 40 * 1024 * 1024;

  /**
   * How long before a page or an outside file is looked at again.
   */
  private const AGAIN = 30 * 86400;

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly FileUrlGeneratorInterface $urls,
    private readonly ClientInterface $http,
    private readonly TimeInterface $time,
    private readonly Gate $gate,
    private readonly PageFetcher $pages,
    private readonly LinkChecker $links,
  ) {}

  // ---------------------------------------------------------------------
  // Finding.
  // ---------------------------------------------------------------------

  /**
   * Adds the PDFs in the site's own files and in its document media.
   *
   * @return int
   *   How many are new.
   */
  public function find(): int {
    $this->gate->require(self::AGENT, 'documents.read');
    \Drupal::state()->set('meck_ai_documents.found', $this->time->getCurrentTime());
    $new = 0;
    $titles = [];
    if ($this->entityTypeManager->hasDefinition('media') && class_exists(DocumentListMedia::class) && $this->moduleHandler->moduleExists('document_list')) {
      $types = [];
      foreach ($this->entityTypeManager->getStorage('media_type')->loadMultiple() as $id => $type) {
        if (DocumentListMedia::isDocumentType($type)) {
          $types[] = $id;
        }
      }
      $storage = $this->entityTypeManager->getStorage('media');
      $ids = $types ? $storage->getQuery()->accessCheck(FALSE)->condition('bundle', $types, 'IN')->condition('status', 1)->sort('mid')->execute() : [];
      foreach (array_chunk($ids, 50) as $some) {
        foreach ($storage->loadMultiple($some) as $media) {
          $file = DocumentListMedia::localFile($media);
          if ($file) {
            $titles[$file->id()] = DocumentListMedia::suggestedTitle($media);
            continue;
          }
          $d = DocumentListMedia::document($media->uuid(), new CacheableMetadata());
          if ($d && $d['source'] === 'dam' && $d['type'] === 'PDF') {
            $new += $this->add($d['url'], DocumentListMedia::suggestedTitle($media), $d['date'] . ':' . $d['bytes']);
          }
        }
        $storage->resetCache($some);
      }
    }
    if ($this->entityTypeManager->hasDefinition('file')) {
      $seen = [];
      $storage = $this->entityTypeManager->getStorage('file');
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition('filemime', 'application/pdf')->condition('status', 1)->sort('fid')->execute();
      foreach (array_chunk($ids, 100) as $some) {
        foreach ($storage->loadMultiple($some) as $file) {
          // Private files are not for the public.
          if (str_starts_with($file->getFileUri(), 'public://')) {
            $seen[self::hash($this->path($file->getFileUri()))] = TRUE;
            $new += $this->add($this->path($file->getFileUri()), $titles[$file->id()] ?? self::name($file->getFilename()), $file->getChangedTime() . ':' . $file->getSize());
          }
        }
        $storage->resetCache($some);
      }
      $this->forget($seen);
    }
    return $new;
  }

  /**
   * Drops this site's own files that were deleted. One that a page still
   * links to stays, to be listed as missing.
   */
  private function forget(array $seen): void {
    $rows = $this->database->select('meck_ai_document', 'd')->fields('d', ['id', 'url_hash', 'nid'])->condition('url', '/%', 'LIKE')->condition('signature', 'link', '<>')->execute()->fetchAll(\PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
      if (isset($seen[$row['url_hash']])) {
        continue;
      }
      if ($this->webPage($row) || $this->database->select('meck_ai_document_link', 'l')->condition('url_hash', $row['url_hash'])->countQuery()->execute()->fetchField()) {
        $this->update((int) $row['id'], ['signature' => 'link', 'checked' => 0]);
      }
      else {
        $this->database->delete('meck_ai_document')->condition('id', $row['id'])->execute();
      }
    }
  }

  /**
   * Reads published pages for links to PDFs, longest unread first.
   *
   * @return int
   *   Pages read.
   */
  public function readPages(int $limit, int $seconds = 0): int {
    $this->gate->require(self::AGENT, 'documents.read');
    $start = $this->time->getCurrentTime();
    $query = $this->database->select('node_field_data', 'n');
    $query->leftJoin('meck_ai_document_page', 'p', 'p.nid = n.nid');
    $query->fields('n', ['nid']);
    $query->condition('n.status', 1)->condition('n.default_langcode', 1);
    $query->condition($query->orConditionGroup()->isNull('p.nid')->where('p.read_at < n.changed')->condition('p.read_at', $start - self::AGAIN, '<'));
    $nids = $query->orderBy('p.read_at')->orderBy('n.changed', 'DESC')->range(0, $limit)->execute()->fetchCol();
    $done = 0;
    foreach ($nids as $nid) {
      if ($seconds && $this->time->getCurrentTime() - $start > $seconds) {
        break;
      }
      $node = $this->entityTypeManager->getStorage('node')->load($nid);
      if ($node) {
        try {
          $found = $this->linksIn($this->pages->node($node), (int) $nid);
          $this->database->delete('meck_ai_document_link')->condition('nid', $nid)->execute();
          foreach ($found as $hash) {
            $this->database->insert('meck_ai_document_link')->fields(['url_hash' => $hash, 'nid' => $nid])->execute();
          }
        }
        catch (\Throwable $e) {
          \Drupal::logger('meck_ai_documents')->warning('Page @nid could not be read for PDFs: @m', ['@nid' => $nid, '@m' => $e->getMessage()]);
        }
      }
      $this->database->merge('meck_ai_document_page')->key('nid', $nid)->fields(['read_at' => $this->time->getCurrentTime()])->execute();
      $done++;
    }
    // Pages that are gone or no longer published link to nothing.
    $gone = $this->database->select('meck_ai_document_link', 'l');
    $gone->leftJoin('node_field_data', 'n', 'n.nid = l.nid AND n.status = 1');
    $gone = $gone->fields('l', ['nid'])->isNull('n.nid')->distinct()->execute()->fetchCol();
    if ($gone) {
      $this->database->delete('meck_ai_document_link')->condition('nid', $gone, 'IN')->execute();
      $this->database->delete('meck_ai_document_page')->condition('nid', $gone, 'IN')->execute();
    }
    return $done;
  }

  /**
   * Pages still waiting to be read for the first time.
   */
  public function unread(): int {
    $query = $this->database->select('node_field_data', 'n');
    $query->leftJoin('meck_ai_document_page', 'p', 'p.nid = n.nid');
    return (int) $query->condition('n.status', 1)->condition('n.default_langcode', 1)->isNull('p.nid')->countQuery()->execute()->fetchField();
  }

  /**
   * The PDFs a page links to in its own text (not the menus or footer).
   *
   * @return string[]
   *   URL hashes.
   */
  private function linksIn(array $page, int $nid): array {
    $dom = PageFetcher::dom($page['html']);
    $xpath = new \DOMXPath($dom);
    $links = $xpath->query('//main//a[@href]');
    $out = [];
    foreach ($links->length ? $links : $xpath->query('//a[@href]') as $a) {
      $href = trim(explode('#', $a->getAttribute('href'))[0]);
      if ($href === '' || preg_match('/^(?!https?:)[a-z][a-z0-9+.-]*:/i', $href)) {
        continue;
      }
      $url = $this->local($this->links->absolute($href, $page['path']));
      $hash = self::hash($url);
      if (!$this->database->select('meck_ai_document', 'd')->condition('url_hash', $hash)->countQuery()->execute()->fetchField()) {
        if (!preg_match('/\.pdf$/i', (string) parse_url($url, PHP_URL_PATH)) || !$this->allowed($url)) {
          continue;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $a->textContent));
        $this->add($url, mb_strlen($text) > 8 && !preg_match('/^(?:download|click|view|read|pdf|open|here|learn)\b/i', $text) ? $text : self::name(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)))), 'link');
      }
      $out[$hash] = $hash;
    }
    return array_values($out);
  }

  /**
   * Adds a document, or marks it for a new check when the file changed.
   */
  private function add(string $url, string $title, string $signature): int {
    $url = $this->local($url);
    $hash = self::hash($url);
    $row = $this->database->select('meck_ai_document', 'd')->fields('d', ['id', 'signature', 'nid'])->condition('url_hash', $hash)->execute()->fetchAssoc();
    if ($row) {
      if ($row['signature'] !== $signature) {
        // A changed file is checked again.
        $this->update((int) $row['id'], ['signature' => $signature, 'checked' => 0] + ($row['nid'] && $row['signature'] !== 'link' ? ['changed' => 1] : []));
      }
      return 0;
    }
    $this->database->insert('meck_ai_document')->fields(['url_hash' => $hash, 'url' => $url, 'title' => mb_substr($title, 0, 255), 'signature' => $signature, 'state' => self::NEW])->execute();
    return 1;
  }

  private static function hash(string $url): string {
    return hash('sha256', $url);
  }

  /**
   * A path for an address on this site, so it is listed once.
   */
  private function local(string $url): string {
    $url = str_replace(' ', '%20', $url);
    if (preg_match('#^https?://#i', $url) && $this->links->isInternal($url)) {
      return (string) parse_url($url, PHP_URL_PATH);
    }
    return $url;
  }

  /**
   * The path of a public file. After a page is read, Drupal can answer with a
   * host name in front.
   */
  private function path(string $uri): string {
    return (string) parse_url($this->urls->generateString($uri), PHP_URL_PATH);
  }

  private static function name(string $file): string {
    $name = trim((string) preg_replace(['/\.pdf$/i', '/[\s_-]+/u'], ['', ' '], $file));
    return $name === '' ? $file : $name;
  }

  /**
   * Whether a file may be fetched: this site, County sites and the DAM.
   */
  private function allowed(string $url): bool {
    if (str_starts_with($url, '/')) {
      return TRUE;
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return preg_match('/(?:^|\.)(?:mecknc\.gov|mecklenburgcountync\.gov|widen\.net|widencdn\.net|acquia\.com)$/', $host) === 1;
  }

  // ---------------------------------------------------------------------
  // Checking.
  // ---------------------------------------------------------------------

  /**
   * Checks documents that are new, changed or due, linked ones first.
   *
   * @return int[]
   *   The IDs of the checked documents.
   */
  public function checkDue(int $limit, int $seconds = 0): array {
    $this->gate->require(self::AGENT, 'findings.write');
    $start = $this->time->getCurrentTime();
    $query = $this->database->select('meck_ai_document', 'd')->fields('d', ['id']);
    // The site's own files say when they change. Others are opened again
    // each month, and a file that could not be opened each week.
    $query->condition($query->orConditionGroup()
      ->condition('d.checked', 0)
      ->condition($query->andConditionGroup()->condition('d.signature', 'link')->condition('d.checked', $start - self::AGAIN, '<'))
      ->condition($query->andConditionGroup()->condition('d.state', self::UNKNOWN)->condition('d.checked', $start - 7 * 86400, '<')));
    $query->addExpression('(SELECT COUNT(*) FROM {meck_ai_document_link} l WHERE l.url_hash = d.url_hash)', 'uses');
    $done = [];
    foreach ($query->orderBy('uses', 'DESC')->orderBy('d.id')->range(0, $limit)->execute()->fetchCol() as $id) {
      if ($seconds && $this->time->getCurrentTime() - $start > $seconds) {
        break;
      }
      $this->check((int) $id);
      $done[] = (int) $id;
    }
    return $done;
  }

  /**
   * Checks one document and saves what was found.
   */
  public function check(int $id): void {
    $row = $this->load($id);
    // Counted first, so a file that breaks PHP is not tried on every run.
    $this->update($id, ['checked' => $this->time->getCurrentTime()]);
    try {
      $data = $this->data($row);
      $facts = (new Pdf($data))->facts();
      $result = DocumentRules::check($facts);
      $title = $facts['title'] !== '' && $result['problems'] !== [] && in_array('It has no real title.', $result['problems'], TRUE) ? '' : $facts['title'];
      $this->update($id, [
        'state' => $result['state'],
        'problems' => json_encode($result['problems'], JSON_UNESCAPED_UNICODE),
        'pages' => $facts['pages'],
        'bytes' => strlen($data),
        'facts' => json_encode(['title' => $title, 'pictures' => max($facts['pictures'], $facts['figures']), 'scans' => $facts['pages_no_text'], 'date' => $facts['created'], 'fields' => $facts['fields']], JSON_UNESCAPED_UNICODE),
      ]);
    }
    catch (\Throwable $e) {
      $why = $e instanceof \RuntimeException && !$e instanceof \GuzzleHttp\Exception\GuzzleException ? $e->getMessage() : 'The file could not be opened.';
      $this->update($id, ['state' => self::UNKNOWN, 'problems' => json_encode([$why], JSON_UNESCAPED_UNICODE)]);
      if (!$e instanceof \RuntimeException) {
        \Drupal::logger('meck_ai_documents')->warning('@url: @m', ['@url' => $row['url'], '@m' => $e->getMessage()]);
      }
    }
  }

  /**
   * The file itself.
   *
   * @throws \RuntimeException
   *   In plain words.
   */
  public function data(array $row): string {
    $url = $row['url'];
    if (str_starts_with($url, '/')) {
      $base = $this->path('public://');
      $path = rawurldecode($url);
      if (str_starts_with($path, rtrim($base, '/') . '/') && !str_contains($path, '..')) {
        $uri = 'public://' . substr($path, strlen(rtrim($base, '/')) + 1);
        if (is_file($uri)) {
          if (filesize($uri) > self::MAX_BYTES) {
            throw new \RuntimeException('The file is bigger than 40 MB, so it was not opened.');
          }
          return (string) file_get_contents($uri);
        }
      }
      throw new \RuntimeException('The file is missing from this site.');
    }
    if (!$this->allowed($url)) {
      throw new \RuntimeException('The file is on a website that is not the County’s, so it was not opened.');
    }
    $response = $this->http->request('GET', $url, [
      RequestOptions::TIMEOUT => 40,
      RequestOptions::CONNECT_TIMEOUT => 10,
      RequestOptions::HTTP_ERRORS => FALSE,
      RequestOptions::HEADERS => ['User-Agent' => 'MecklenburgCounty-QA/1.0'],
      RequestOptions::ALLOW_REDIRECTS => [
        'max' => 5,
        'protocols' => ['https', 'http'],
        'on_redirect' => function ($request, ResponseInterface $response, UriInterface $uri): void {
          if (!$this->allowed((string) $uri)) {
            throw new \RuntimeException('The link leads to a website that is not the County’s, so the file was not opened.');
          }
        },
      ],
      RequestOptions::ON_HEADERS => static function (ResponseInterface $response): void {
        if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
          throw new \RuntimeException('The file is bigger than 40 MB, so it was not opened.');
        }
      },
    ]);
    if ($response->getStatusCode() !== 200) {
      throw new \RuntimeException(in_array($response->getStatusCode(), [404, 410], TRUE) ? 'The link is broken. There is no file at this address.' : 'The file could not be opened (error ' . $response->getStatusCode() . ').');
    }
    return (string) $response->getBody();
  }

  // ---------------------------------------------------------------------
  // The list.
  // ---------------------------------------------------------------------

  /**
   * One document.
   */
  public function load(int $id): ?array {
    $row = $this->database->select('meck_ai_document', 'd')->fields('d')->condition('id', $id)->execute()->fetchAssoc();
    return $row ? self::unpack($row) : NULL;
  }

  private static function unpack(array $row): array {
    foreach (['problems', 'facts', 'notes'] as $key) {
      $row[$key] = json_decode((string) $row[$key], TRUE) ?: [];
    }
    return $row;
  }

  public function update(int $id, array $fields): void {
    $this->database->update('meck_ai_document')->fields($fields)->condition('id', $id)->execute();
  }

  /**
   * Documents, those on the most pages first.
   *
   * @param bool $linked
   *   Only documents that a page links to.
   */
  public function rows(string $state = '', bool $linked = FALSE, int $page = 0, int $size = 50): array {
    $query = $this->database->select('meck_ai_document', 'd')->fields('d');
    $query->addExpression('(SELECT COUNT(*) FROM {meck_ai_document_link} l WHERE l.url_hash = d.url_hash)', 'uses');
    $this->filter($query, $state, $linked);
    $query->orderBy('uses', 'DESC')->orderBy('d.title')->orderBy('d.id');
    if ($size) {
      $query->range($page * $size, $size);
    }
    return array_map([self::class, 'unpack'], $query->execute()->fetchAll(\PDO::FETCH_ASSOC));
  }

  private function filter($query, string $state, bool $linked): void {
    if ($state !== '') {
      $query->condition('d.state', $state);
    }
    if ($linked) {
      $query->where('EXISTS (SELECT 1 FROM {meck_ai_document_link} k WHERE k.url_hash = d.url_hash)');
    }
  }

  /**
   * State => how many.
   */
  public function counts(bool $linked = FALSE): array {
    $query = $this->database->select('meck_ai_document', 'd')->fields('d', ['state']);
    $query->addExpression('COUNT(*)', 'n');
    $this->filter($query, '', $linked);
    return array_map('intval', $query->groupBy('d.state')->execute()->fetchAllKeyed());
  }

  /**
   * The published pages that link to a document.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function usedOn(array $row): array {
    $nids = $this->database->select('meck_ai_document_link', 'l')->fields('l', ['nid'])->condition('url_hash', $row['url_hash'])->execute()->fetchCol();
    return $nids ? $this->entityTypeManager->getStorage('node')->loadMultiple($nids) : [];
  }

  /**
   * The web page made from a document, or NULL when there is none (any more).
   */
  public function webPage(array $row): ?\Drupal\node\NodeInterface {
    return $row['nid'] ? $this->entityTypeManager->getStorage('node')->load($row['nid']) : NULL;
  }

}
