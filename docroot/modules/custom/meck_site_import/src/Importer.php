<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\meck_ai_core\Style;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\meck_canvas\TypeMover;
use Drupal\node\NodeInterface;

/**
 * Makes the new pages of one live site, as drafts under the site's path.
 *
 * It only ever changes pages that it made itself and that nobody has edited or
 * approved since.
 */
final class Importer {

  private array $media = [];
  private array $terms = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LayoutConverter $converter,
    private readonly Store $store,
    private readonly Checker $checker,
  ) {}

  /**
   * The title that YouTube has for a video, or "".
   */
  public static function videoTitle(string $url): string {
    static $known = [];
    if (!preg_match('~(?:embed/|v=|youtu\.be/)([\w-]{11})(?![\w-])~', $url, $m) || $m[1] === 'videoseries') {
      return '';
    }
    if (!isset($known[$m[1]])) {
      try {
        $data = Json::decode((string) \Drupal::httpClient()->get('https://www.youtube.com/oembed', ['query' => ['format' => 'json', 'url' => "https://www.youtube.com/watch?v={$m[1]}"], 'timeout' => 10])->getBody());
      }
      catch (\Throwable) {
        $data = [];
      }
      $known[$m[1]] = trim((string) ($data['title'] ?? ''));
    }
    return $known[$m[1]];
  }

  /**
   * Why a live page stays behind, or NULL when it comes over.
   */
  public static function staysBehind(Source $source, array $page): ?string {
    require_once DRUPAL_ROOT . '/../scripts/lib/MeckImportRules.php';
    $why = Answers::leave($source->key, (int) $page['nid']);
    if ($why !== NULL) {
      return $why;
    }
    if (!isset(TypeMover::MOVES[$page['type']])) {
      return "no new content type for \"$page[type]\"";
    }
    if (preg_match('/\b(404|page not found|access denied)\b|^(test|copy of|template)\b|\b(test|template) page\b/i', $page['title'])) {
      return 'a 404, test or template page';
    }
    if ($page['type'] === 'global' && !\MeckImportRules::keepGlobal($page['alias'], "https://$source->host/")) {
      return 'a County page that is only on www now';
    }
    if ($page['type'] === 'news' && !\MeckImportRules::keepNews(['created' => $page['created'], 'field_published_date' => $page['fields']['field_published_date'][0]['value'] ?? NULL])) {
      return 'news from before July 1, 2026';
    }
    return NULL;
  }

  /**
   * Brings one page over.
   *
   * @return array{result: string, row: array}
   *   "made", "updated", "kept" (approved or edited), or "skipped".
   */
  public function page(Source $source, array $page, bool $dry = FALSE): array {
    $old_nid = (int) $page['nid'];
    $reason = self::staysBehind($source, $page);
    if ($reason !== NULL) {
      return ['result' => 'skipped', 'row' => ['notes' => [$reason]]];
    }
    $row = $this->store->page($source->key, $old_nid);
    $storage = $this->entityTypeManager->getStorage('node');
    $node = NULL;
    if ($row && $row['nid']) {
      $vid = $storage->getLatestRevisionId($row['nid']);
      $node = $vid ? $storage->loadRevision($vid) : NULL;
      if ($row['status'] === Store::APPROVED) {
        return ['result' => 'kept', 'row' => ['notes' => ['approved']] + $row];
      }
      if ($node && (int) $vid !== (int) $row['vid']) {
        return ['result' => 'kept', 'row' => ['notes' => ['edited by hand since']] + $row];
      }
    }
    $type = Answers::type($source->key, $old_nid) ?? TypeMover::MOVES[$page['type']];
    $path = $source->newPath($old_nid);
    $old = $node && $node->bundle() !== $type ? $node : NULL;
    $node = $old ? NULL : $node;
    if (!$node && !$old && !$dry) {
      foreach ($this->entityTypeManager->getStorage('path_alias')->loadByProperties(['alias' => $path]) as $alias) {
        return ['result' => 'skipped', 'row' => ['notes' => ["another page has the address $path ({$alias->getPath()})"]]];
      }
    }
    $mapper = new Mapper($source, fn(string $id): ?string => $this->media($source, $id, $dry), $this->term(...), self::videoTitle(...));
    $mapped = $mapper->map($page);
    $front = $source->front();
    $card = $front && (int) $front['nid'] !== $old_nid ? Commissioner::card($mapper->map($front)['sections'], $path) : NULL;
    if ($card) {
      $mapped['sections'] = Commissioner::page($mapped['sections'], $card);
    }
    $office = $card ? Commissioner::office($card) : Director::page($mapped['sections']);
    $record = Style::isRecord($type) ? Policy::fields($mapped['sections'], $page, $type) : NULL;
    $made = $record === NULL ? $this->converter->convertSections($mapped['sections']) : ['tree' => [], 'problems' => $record['problems'], 'notes' => []];
    $notes = [...$mapped['notes'], ...array_map(static fn(string $p): string => "Not exact: $p", $made['problems']), ...array_map(ucfirst(...), $made['notes'])];
    $row = [
      'title' => mb_substr($page['title'], 0, 255),
      'type' => $type,
      'path' => $path,
      'map' => $mapped['map'],
      'notes' => $notes,
    ];
    if ($dry) {
      return ['result' => 'made', 'row' => $row];
    }
    if ($old) {
      $this->retire($old);
    }
    $new = !$node;
    $node ??= $storage->create([
      'type' => $row['type'],
      'uid' => \Drupal::currentUser()->id(),
      'created' => $page['created'],
      'path' => ['alias' => $path, 'pathauto' => 0],
    ]);
    $node->setTitle($row['title']);
    if ($record === NULL) {
      $node->set(TemplateBuilder::FIELD, $made['tree']);
    }
    foreach ($record['fields'] ?? [] as $field => $value) {
      $node->set($field, $value);
    }
    foreach ($this->fields($source, $page, $node, $row['notes']) as $field => $value) {
      $node->set($field, $value);
    }
    $summary = Answers::summary($source->key, $old_nid);
    if ($summary !== NULL && $node->hasField('field_summary')) {
      $node->set('field_summary', ['value' => "<p>$summary</p>", 'format' => 'simple']);
    }
    if ($office !== '' && $node->hasField('field_summary')) {
      // Search results keep the sentences that stood in the title band.
      $words = trim(strip_tags((string) $node->get('field_summary')->value));
      if ($words !== '' && $node->hasField('field_metatag')) {
        $node->set('field_metatag', Json::encode(['description' => Html::decodeEntities($words)]));
      }
      $node->set('field_summary', ['value' => "<p>$office</p>", 'format' => 'simple']);
    }
    if ($node->hasField('field_page_title_color')) {
      // A hero that gives the page its title takes the title band's place.
      $first = $mapped['sections'][0] ?? NULL;
      $hero = $first ? array_values($first->getComponents())[0]->get('configuration') : [];
      $value = $node->get('field_page_title_color')->first()?->getValue() ?? [];
      $node->set('field_page_title_color', ['hide_title' => (int) (in_array($hero['id'] ?? '', ['meck_hero', 'meck_hero_dept'], TRUE) && ($hero['data']['heading_level'] ?? $hero['heading_level'] ?? '') === '1')] + $value);
    }
    $node->set('moderation_state', 'draft');
    $node->setNewRevision();
    $node->setRevisionUserId((int) \Drupal::currentUser()->id());
    $node->setRevisionLogMessage("Brought over from $source->host$page[alias].");
    foreach ($node->validate() as $error) {
      $row['notes'][] = 'Before this page can be published: ' . strip_tags((string) $error->getMessage()) . ' (' . $error->getPropertyPath() . ')';
    }
    $node->save();
    $row['nid'] = (int) $node->id();
    $row['vid'] = (int) $node->getRevisionId();
    $row['notes'] = array_values(array_unique($row['notes']));
    $this->store->imported($source->key, $old_nid, $row);
    return ['result' => $new ? 'made' : 'updated', 'row' => $row];
  }

  /**
   * Takes a page off its address when the live page gets another content type.
   *
   * It is kept, unpublished. A person deletes it.
   */
  private function retire(NodeInterface $node): void {
    $storage = $this->entityTypeManager->getStorage('path_alias');
    $storage->delete($storage->loadByProperties(['path' => '/node/' . $node->id()]));
    $node->set('path', ['alias' => '', 'pathauto' => 0]);
    $node->setTitle(mb_substr('Old copy: ' . $node->label(), 0, 255));
    $node->setUnpublished();
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', 'archived');
    }
    $node->setNewRevision();
    $node->setRevisionLogMessage('Replaced by a page of another content type.');
    $node->save();
  }

  /**
   * Compares a page that was brought over with the live one.
   */
  public function check(Source $source, int $old_nid): array {
    $row = $this->store->page($source->key, $old_nid);
    $storage = $this->entityTypeManager->getStorage('node');
    $vid = $row ? $storage->getLatestRevisionId($row['nid']) : NULL;
    $node = $vid ? $storage->loadRevision($vid) : NULL;
    if (!$node instanceof NodeInterface) {
      return ['The new page is gone'];
    }
    $missing = $this->checker->missing($source, $old_nid, $node);
    $keep = array_intersect_key($row, array_flip(['nid', 'vid', 'title', 'type', 'path', 'map', 'notes', 'status']));
    $this->store->imported($source->key, $old_nid, ['missing' => $missing] + $keep);
    return $missing;
  }

  /**
   * The page's own fields: summary, photo, department and the like.
   */
  private function fields(Source $source, array $page, NodeInterface $node, array &$notes): array {
    $out = [];
    foreach ($page['fields'] as $name => $items) {
      if (!$node->hasField($name) || $items === []) {
        continue;
      }
      $def = $node->getFieldDefinition($name);
      $target = $def->getSetting('target_type');
      if ($target === 'taxonomy_term') {
        $bundles = array_values($def->getSetting('handler_settings')['target_bundles'] ?? []);
        foreach ($items as $item) {
          $old = $source->term((int) ($item['target_id'] ?? 0));
          $uuid = $old ? $this->term($bundles[0] ?? $old['vid'], $old['name']) : NULL;
          $term = $uuid ? $this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties(['uuid' => $uuid]) : [];
          if ($term) {
            $out[$name][] = ['target_id' => reset($term)->id()];
          }
          elseif ($old) {
            $notes[] = $def->getLabel() . " \"$old[name]\" is not on this site yet";
          }
        }
      }
      elseif ($target === 'media') {
        $uuid = $this->media($source, (string) ($items[0]['target_id'] ?? ''), FALSE);
        $media = $uuid ? $this->entityTypeManager->getStorage('media')->loadByProperties(['uuid' => $uuid]) : [];
        if ($media) {
          $out[$name] = ['target_id' => reset($media)->id()];
        }
      }
      elseif (in_array($def->getType(), ['text_long', 'text', 'text_with_summary'], TRUE)) {
        $words = Cleaner::words((string) ($items[0]['value'] ?? ''));
        if ($words !== '') {
          $out[$name] = ['value' => '<p>' . htmlspecialchars($words, ENT_NOQUOTES) . '</p>', 'format' => 'simple'];
        }
      }
      elseif (in_array($def->getType(), ['string', 'string_long'], TRUE)) {
        $words = Cleaner::words((string) ($items[0]['value'] ?? ''));
        if ($words !== '') {
          $out[$name] = $words;
        }
      }
      elseif ($def->getType() === 'boolean') {
        $out[$name] = (int) ($items[0]['value'] ?? 0);
      }
      elseif ($def->getType() === 'metatag') {
        $tags = self::metatags((string) ($items[0]['value'] ?? ''));
        if ($tags) {
          $out[$name] = Json::encode($tags);
        }
      }
    }
    return $out;
  }

  /**
   * A live page's own search and sharing settings.
   *
   * Its addresses are left out: the new page makes its own from its path.
   */
  public static function metatags(string $json): array {
    $tags = Json::decode($json);
    $tags = is_array($tags) ? array_filter($tags, static fn(mixed $v): bool => is_string($v) && trim($v) !== '') : [];
    $tags = array_filter($tags, static fn(string $k): bool => !preg_match('/url|shortlink|canonical/i', $k), ARRAY_FILTER_USE_KEY);
    if (preg_match('/^index,\s*follow$/i', $tags['robots'] ?? '')) {
      unset($tags['robots']);
    }
    return $tags;
  }

  /**
   * This site's copy of a live media item: the same asset in the DAM.
   */
  private function media(Source $source, string $id, bool $dry): ?string {
    if ($id === '') {
      return NULL;
    }
    [, $external, $file] = str_starts_with($id, 'dam:') ? explode(':', $id, 3) + [1 => '', 2 => ''] : ['', '', ''];
    $old = $external !== '' ? $source->damMedia($external) : $source->media($id);
    if (!$old && $external !== '') {
      return $this->media[$id] ??= $this->findInDam($external, $file, $dry);
    }
    if (!$old) {
      // It is this site's already, or unknown.
      return NULL;
    }
    $key = $old['uuid'];
    if (array_key_exists($key, $this->media)) {
      return $this->media[$key];
    }
    $asset = $old['fields']['acquia_dam_asset_id'][0] ?? [];
    if (empty($asset['asset_id']) || !str_starts_with($old['bundle'], 'acquia_dam_')) {
      return $this->media[$key] = NULL;
    }
    $storage = $this->entityTypeManager->getStorage('media');
    try {
      $found = $storage->loadByProperties(['bundle' => $old['bundle'], 'acquia_dam_asset_id.asset_id' => $asset['asset_id']]);
    }
    catch (\Throwable) {
      // No Acquia DAM on this site.
      return $this->media[$key] = NULL;
    }
    $media = $found ? reset($found) : NULL;
    if (!$media && $dry) {
      return $this->media[$key] = $old['uuid'];
    }
    if (!$media) {
      try {
        $media = $storage->create([
          'bundle' => $old['bundle'],
          'name' => $old['name'],
          'acquia_dam_asset_id' => ['asset_id' => $asset['asset_id'], 'version_id' => $asset['version_id'] ?? NULL, 'external_id' => $asset['external_id'] ?? NULL],
          'status' => 1,
          'uid' => \Drupal::currentUser()->id(),
        ]);
        $media->save();
      }
      catch (\Throwable) {
        $media = NULL;
      }
    }
    return $this->media[$key] = $media?->uuid();
  }

  /**
   * A picture known only by its public DAM address: on this site already, or
   * found in the DAM by its file name and that number.
   */
  private function findInDam(string $external, string $file, bool $dry): ?string {
    $storage = $this->entityTypeManager->getStorage('media');
    try {
      $found = $storage->loadByProperties(['bundle' => 'acquia_dam_image', 'acquia_dam_asset_id.external_id' => $external]);
      if ($found || $dry || !\Drupal::hasService('acquia_dam.client.factory')) {
        return $found ? reset($found)->uuid() : NULL;
      }
      $items = \Drupal::service('acquia_dam.client.factory')->getSiteClient()->search('fn:' . strtok($file, ' ') . '*', '-created_date', 20)['items'] ?? [];
      foreach ($items as $item) {
        if (strtolower((string) ($item['external_id'] ?? '')) === $external) {
          $media = $storage->create([
            'bundle' => 'acquia_dam_image',
            'name' => $item['filename'] ?? $external,
            'acquia_dam_asset_id' => ['asset_id' => $item['id'], 'version_id' => $item['version_id'] ?? NULL, 'external_id' => $item['external_id']],
            'status' => 1,
            'uid' => \Drupal::currentUser()->id(),
          ]);
          $media->save();
          return $media->uuid();
        }
      }
    }
    catch (\Throwable) {
      // Listed for the reviewer below.
    }
    return NULL;
  }

  /**
   * Live categories whose name is another one here.
   */
  private const SAME_TERMS = [
    'events_category|bocc commissioner meeting' => 'Board of County Commissioners',
    'news_category|bocc news' => 'Board of County Commissioners',
    'news_category|afm news' => 'Asset and Facility Management',
  ];

  /**
   * This site's term with the same name, whatever its punctuation.
   *
   * None is ever added.
   */
  private function term(string $vid, string $name): ?string {
    $key = "$vid|" . mb_strtolower($name);
    if (!array_key_exists($key, $this->terms)) {
      $letters = static fn(string $s): string => (string) preg_replace('/[^a-z0-9]+/', '', strtolower($s));
      $want = [$letters($name), $letters((string) preg_replace('/\s*\([^)]*\)$/', '', $name)), $letters(self::SAME_TERMS[$key] ?? '')];
      $found = [];
      foreach ($this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties(['vid' => $vid]) as $term) {
        $found[$letters((string) $term->label())] ??= $term->uuid();
      }
      $this->terms[$key] = NULL;
      foreach (array_filter($want) as $w) {
        $this->terms[$key] ??= $found[$w] ?? NULL;
      }
    }
    return $this->terms[$key];
  }

}
