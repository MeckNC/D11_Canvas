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
use Drupal\node\NodeInterface;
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
   * A DAM link that leads to something else than a PDF. Kept, so it is not
   * opened for each page, and never listed.
   */
  public const OTHER = 'other';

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
        $this->readPage($node);
      }
      else {
        $this->database->merge('meck_ai_document_page')->key('nid', $nid)->fields(['read_at' => $this->time->getCurrentTime()])->execute();
      }
      $done++;
    }
    $this->tidy();
    return $done;
  }

  /**
   * Reads one published page for links to PDFs.
   */
  public function readPage(NodeInterface $node): void {
    $nid = (int) $node->id();
    try {
      $found = $this->linksIn($this->pages->node($node), $nid);
      $this->database->delete('meck_ai_document_link')->condition('nid', $nid)->execute();
      foreach ($found as $hash) {
        $this->database->insert('meck_ai_document_link')->fields(['url_hash' => $hash, 'nid' => $nid])->execute();
      }
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_ai_documents')->warning('Page @nid could not be read for PDFs: @m', ['@nid' => $nid, '@m' => $e->getMessage()]);
    }
    $this->database->merge('meck_ai_document_page')->key('nid', $nid)->fields(['read_at' => $this->time->getCurrentTime()])->execute();
  }

  /**
   * Gives the row of the right link what is known from the wrong one: its
   * title, its web page and its review. Checks the new row.
   */
  public function move(array $old): void {
    $id = (int) $this->database->select('meck_ai_document', 'd')->fields('d', ['id'])->condition('url_hash', self::hash($old['fix']))->execute()->fetchField();
    if (!$id || $this->usedOn($old)) {
      return;
    }
    $new = $this->load($id);
    if (!$new['checked']) {
      $this->check($id);
      $new = $this->load($id);
    }
    $fields = ['title' => $old['title']];
    if ($old['nid'] && (!$new['nid'] || $new['nid'] === $old['nid'])) {
      $fields += ['nid' => $old['nid'], 'notes' => $old['notes'] ? json_encode($old['notes'], JSON_UNESCAPED_UNICODE) : NULL];
      $this->update((int) $old['id'], ['nid' => NULL]);
    }
    if ($old['reviewed'] && !$new['reviewed'] && ($old['facts']['hash'] ?? '') !== '' && $old['facts']['hash'] === ($new['facts']['hash'] ?? '')) {
      $fields += ['reviewed' => $old['reviewed'], 'reviewer' => $old['reviewer']];
    }
    $this->update($id, $fields);
  }

  /**
   * Drops links that are not on a published page any more.
   */
  public function tidy(): void {
    // Pages that are gone or no longer published link to nothing.
    $gone = $this->database->select('meck_ai_document_link', 'l');
    $gone->leftJoin('node_field_data', 'n', 'n.nid = l.nid AND n.status = 1');
    $gone = $gone->fields('l', ['nid'])->isNull('n.nid')->distinct()->execute()->fetchCol();
    if ($gone) {
      $this->database->delete('meck_ai_document_link')->condition('nid', $gone, 'IN')->execute();
      $this->database->delete('meck_ai_document_page')->condition('nid', $gone, 'IN')->execute();
    }
    // Links that no page has any more, such as a share link that was replaced.
    $query = $this->database->select('meck_ai_document', 'd')->fields('d', ['id'])->condition('signature', 'link')->isNull('nid');
    $query->where('NOT EXISTS (SELECT 1 FROM {meck_ai_document_link} l WHERE l.url_hash = d.url_hash)');
    if ($old = $query->execute()->fetchCol()) {
      $this->database->delete('meck_ai_document')->condition('id', $old, 'IN')->execute();
    }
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
        // Share links from the DAM do not say that they lead to a PDF.
        if ((!preg_match('/\.pdf$/i', (string) parse_url($url, PHP_URL_PATH)) && !Dam::maybe($url)) || !$this->allowed($url)) {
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
      $found = $this->open($row);
      $link = array_intersect_key($found, array_flip(['link', 'fix', 'asset']));
      if ($found['data'] === '') {
        $this->update($id, ['state' => self::OTHER, 'grade' => '', 'problems' => '[]'] + $link);
        return;
      }
      $data = $found['data'];
      $facts = (new Pdf($data))->facts();
      $result = DocumentRules::check($facts);
      $title = $facts['title'] !== '' && $result['problems'] !== [] && in_array('It has no real title.', $result['problems'], TRUE) ? '' : $facts['title'];
      $this->update($id, [
        'state' => $result['state'],
        'grade' => $result['grade'],
        'problems' => json_encode($result['problems'], JSON_UNESCAPED_UNICODE),
        'pages' => $facts['pages'],
        'bytes' => strlen($data),
        'facts' => json_encode(['title' => $title, 'pictures' => max($facts['pictures'], $facts['figures']), 'scans' => $facts['pages_no_text'], 'date' => $facts['created'], 'fields' => $facts['fields'], 'hash' => md5($data)], JSON_UNESCAPED_UNICODE),
      ] + $link + $this->betterTitle($row, $link['fix']) + (($row['facts']['hash'] ?? '') !== md5($data) ? ['reviewed' => 0, 'reviewer' => 0] : []) + $this->sameFile($row, $link['asset']));
    }
    catch (\Throwable $e) {
      $why = $e instanceof \RuntimeException && !$e instanceof \GuzzleHttp\Exception\GuzzleException ? $e->getMessage() : 'The file could not be opened.';
      $this->update($id, ['state' => self::UNKNOWN, 'grade' => '', 'problems' => json_encode([$why], JSON_UNESCAPED_UNICODE)]);
      if (!$e instanceof \RuntimeException) {
        \Drupal::logger('meck_ai_documents')->warning('@url: @m', ['@url' => $row['url'], '@m' => $e->getMessage()]);
      }
    }
  }

  /**
   * The file name instead of link text from the middle of a sentence, such as
   * "residents take extra precautions".
   */
  private function betterTitle(array $row, string $fix): array {
    return $fix !== '' && preg_match('/^\p{Ll}/u', $row['title']) ? ['title' => mb_substr(self::name(Dam::content($fix)['name']), 0, 255)] : [];
  }

  /**
   * The web page that was made from the same DAM file under another link.
   */
  private function sameFile(array $row, string $asset): array {
    if ($asset === '' || $row['nid']) {
      return [];
    }
    $query = $this->database->select('meck_ai_document', 'd')->fields('d', ['nid', 'notes'])->condition('asset', $asset)->isNotNull('nid')->condition('id', $row['id'], '<>');
    return $query->range(0, 1)->execute()->fetchAssoc() ?: [];
  }

  /**
   * The PDF behind a link, and the right link when the page has a wrong one.
   *
   * @return array{data: string, link: string, fix: string, asset: string}
   *   'data' is '' when the link does not lead to a PDF.
   */
  private function open(array $row): array {
    $url = $row['url'];
    $out = ['data' => '', 'link' => '', 'fix' => '', 'asset' => ''];
    if (!Dam::is($url)) {
      return ['data' => $this->fetch($url)[0]] + $out;
    }
    $content = Dam::content($url);
    if ($content && $content['format'] === 'original') {
      [$data] = $this->fetch($url);
      $pdf = str_starts_with(ltrim(substr($data, 0, 1024)), '%PDF') || preg_match('/\.pdf$/i', $content['name']);
      return ['data' => $pdf ? $data : '', 'asset' => $content['id']] + $out;
    }
    [$data, $header] = $this->fetch($url);
    if (str_starts_with(ltrim(substr($data, 0, 1024)), '%PDF')) {
      $out['link'] = Dam::COPY;
      $out['data'] = $data;
      $fix = $content ? Dam::original($url, $content['id'], $content['name']) : Dam::find($url, Dam::filename($header));
    }
    else {
      $fix = Dam::inViewer($url, $data);
      if ($fix === '') {
        // A picture, a video, a Word file or a page about one.
        if (preg_match('#/view/pdf/|\.pdf$#i', (string) parse_url($url, PHP_URL_PATH))) {
          throw new \RuntimeException('The link opens a DAM page with no PDF in it.');
        }
        return $out;
      }
      $out['link'] = Dam::VIEWER;
    }
    if ($fix !== '') {
      try {
        [$original] = $this->fetch($fix);
        // The same file name could belong to another file.
        if (str_starts_with(ltrim(substr($original, 0, 1024)), '%PDF') && ($out['data'] === '' || $content || self::samePages($out['data'], $original))) {
          return ['data' => $original, 'fix' => $fix, 'asset' => Dam::content($fix)['id']] + $out;
        }
      }
      catch (\RuntimeException) {
      }
    }
    if ($out['data'] === '') {
      throw new \RuntimeException('The link opens a DAM viewer page, and the PDF behind it could not be opened.');
    }
    return $out;
  }

  private static function samePages(string $a, string $b): bool {
    try {
      return (new Pdf($a))->pageCount() === (new Pdf($b))->pageCount();
    }
    catch (\RuntimeException) {
      return FALSE;
    }
  }

  /**
   * The file itself: the original when the link gives something else.
   *
   * @throws \RuntimeException
   *   In plain words.
   */
  public function data(array $row): string {
    return $this->fetch(($row['fix'] ?? '') ?: $row['url'])[0];
  }

  /**
   * What is at an address.
   *
   * @return array{0: string, 1: string}
   *   The body and its Content-Disposition header.
   */
  private function fetch(string $url): array {
    if (str_starts_with($url, '/')) {
      $base = $this->path('public://');
      $path = rawurldecode($url);
      if (str_starts_with($path, rtrim($base, '/') . '/') && !str_contains($path, '..')) {
        $uri = 'public://' . substr($path, strlen(rtrim($base, '/')) + 1);
        if (is_file($uri)) {
          if (filesize($uri) > self::MAX_BYTES) {
            throw new \RuntimeException('The file is bigger than 40 MB, so it was not opened.');
          }
          return [(string) file_get_contents($uri), ''];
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
    return [(string) $response->getBody(), $response->getHeaderLine('Content-Disposition')];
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
    return $this->search(['state' => $state, 'used' => $linked ? 'yes' : ''], $page, $size);
  }

  /**
   * Documents that match every filter.
   *
   * @param array $filter
   *   'state', 'grade' (A to F, or 'none'), 'link' ('wrong'), 'used' ('yes' or
   *   'no') and 'text' (in the title or address).
   * @param bool $worst
   *   The worst grades first.
   */
  public function search(array $filter, int $page = 0, int $size = 50, bool $worst = FALSE): array {
    $query = $this->database->select('meck_ai_document', 'd')->fields('d');
    $query->addExpression('(SELECT COUNT(*) FROM {meck_ai_document_link} l WHERE l.url_hash = d.url_hash)', 'uses');
    $this->filter($query, $filter);
    if ($worst) {
      $query->orderBy('d.grade', 'DESC');
    }
    $query->orderBy('uses', 'DESC')->orderBy('d.title')->orderBy('d.id');
    if ($size) {
      $query->range($page * $size, $size);
    }
    return array_map([self::class, 'unpack'], $query->execute()->fetchAll(\PDO::FETCH_ASSOC));
  }

  private function filter($query, array $filter): void {
    $filter += ['state' => '', 'grade' => '', 'link' => '', 'used' => '', 'text' => ''];
    $filter['state'] !== '' ? $query->condition('d.state', $filter['state']) : $query->condition('d.state', self::OTHER, '<>');
    if ($filter['grade'] !== '') {
      $query->condition('d.grade', $filter['grade'] === 'none' ? '' : $filter['grade']);
    }
    if ($filter['link'] !== '') {
      $query->condition('d.link', '', '<>');
    }
    if ($filter['used'] !== '') {
      $query->where(($filter['used'] === 'no' ? 'NOT ' : '') . 'EXISTS (SELECT 1 FROM {meck_ai_document_link} k WHERE k.url_hash = d.url_hash)');
    }
    if ($filter['text'] !== '') {
      $like = '%' . $this->database->escapeLike($filter['text']) . '%';
      $query->condition($query->orConditionGroup()->condition('d.title', $like, 'LIKE')->condition('d.url', $like, 'LIKE'));
    }
  }

  /**
   * State => how many.
   */
  public function counts(bool $linked = FALSE): array {
    return $this->count('state', ['used' => $linked ? 'yes' : '']);
  }

  /**
   * How many documents there are for each grade, with the filters.
   *
   * @return array<string, int>
   *   By grade, '' for those without one, and 'wrong' for wrong DAM links.
   */
  public function grades(array $filter = []): array {
    unset($filter['grade'], $filter['link']);
    return $this->count('grade', $filter) + ['wrong' => array_sum($this->count('grade', ['link' => 'wrong'] + $filter))];
  }

  private function count(string $column, array $filter): array {
    $query = $this->database->select('meck_ai_document', 'd')->fields('d', [$column]);
    $query->addExpression('COUNT(*)', 'n');
    $this->filter($query, $filter);
    return array_map('intval', $query->groupBy("d.$column")->execute()->fetchAllKeyed());
  }

  /**
   * The links on a page to a document, as they are written there.
   *
   * @return array<string, string>
   *   Each link and the right one for it.
   */
  public function replacements(NodeInterface $node, array $row): array {
    $page = $this->pages->node($node);
    $out = [];
    foreach ((new \DOMXPath(PageFetcher::dom($page['html'])))->query('//a[@href]') as $a) {
      $href = trim($a->getAttribute('href'));
      [$address, $part] = explode('#', $href, 2) + [1 => ''];
      if ($address !== '' && preg_match('#^(?:https?:)?/#i', $address) && $this->local($this->links->absolute($address, $page['path'])) === $row['url']) {
        $out[$href] = $row['fix'] . ($part === '' ? '' : '#' . $part);
      }
    }
    // The longest first: one link can be the start of another.
    uksort($out, static fn($a, $b) => strlen($b) <=> strlen($a));
    return $out;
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
