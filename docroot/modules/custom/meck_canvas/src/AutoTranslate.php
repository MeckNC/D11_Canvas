<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\DestructableInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\node\NodeInterface;

/**
 * Keeps the approved languages of a published page up to date with AI.
 *
 * When the English version of a page is published, the page is queued. The
 * queue (run by cron, or `drush meck-canvas:translate-now`) translates the
 * page into each approved language with AI Translate and publishes the
 * translation: a new one is created, an existing one is brought up to date
 * (its sections and settings follow the English page, its text is translated
 * again). Translations are marked as machine translated in their revision
 * log. A person's later edit of a translation is replaced the next time the
 * English page is published, except text approved or corrected in
 * Translation review (TranslationFixes, 0.28.0), which is kept.
 *
 * The queue is also run at the end of the request that published the page,
 * after the editor's page has been sent, so translations follow within a
 * minute without waiting for cron. Until an AI provider is set up, the queue
 * waits instead of failing.
 */
final class AutoTranslate implements DestructableInterface {

  /**
   * The queue's name.
   */
  public const QUEUE = 'meck_canvas_auto_translate';

  /**
   * Fields that belong to each translation and are never copied over.
   */
  private const OWN_FIELDS = [
    'langcode', 'default_langcode', 'path', 'status', 'moderation_state',
    'changed', 'revision_translation_affected', 'revision_log',
    'revision_timestamp', 'revision_uid', 'revision_default',
    'content_translation_source', 'content_translation_outdated',
    'content_translation_uid', 'content_translation_status',
    'content_translation_created', 'content_translation_changed',
  ];

  /**
   * Pages being saved by the queue: their saves are not queued again.
   *
   * @var array<int, true>
   */
  private static array $saving = [];

  /**
   * Pages queued in this request.
   *
   * @var array<int, true>
   */
  private array $pending = [];

  /**
   * When set, only these languages are translated (drush
   * meck-canvas:translate-now --languages=es,vi). Must be active languages.
   *
   * @var string[]|null
   */
  private ?array $only = NULL;

  /**
   * Limits this run to some of the active languages (NULL: all of them).
   */
  public function only(?array $codes): void {
    $this->only = $codes;
  }

  /**
   * Every published page whose type is set up for translation.
   *
   * @return int[]
   */
  public function translatablePages(): array {
    if (!\Drupal::moduleHandler()->moduleExists('content_translation')) {
      return [];
    }
    $manager = \Drupal::service('content_translation.manager');
    $bundles = array_keys(array_filter(
      \Drupal::service('entity_type.bundle.info')->getBundleInfo('node'),
      static fn($info, $bundle): bool => $manager->isEnabled('node', (string) $bundle),
      ARRAY_FILTER_USE_BOTH,
    ));
    if (!$bundles) {
      return [];
    }
    return array_map('intval', array_values($this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', $bundles, 'IN')
      ->condition('status', 1)
      ->condition('default_langcode', 1)
      ->sort('nid')
      ->execute()));
  }

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly QueueFactory $queueFactory,
    private readonly Languages $languages,
  ) {}

  /**
   * Where each page's automatic translation stands (0.33.0): nid => [state,
   * message, time]. States: queued, waiting (no AI answer yet; it stays
   * queued), failed, done.
   */
  public const STATUS = 'meck_canvas.translate_status';

  public static function setStatus(int $nid, string $state, string $message = ''): void {
    $all = (array) \Drupal::state()->get(self::STATUS, []);
    $all[$nid] = ['state' => $state, 'message' => mb_substr($message, 0, 500), 'time' => \Drupal::time()->getCurrentTime()];
    // Keep the 500 most recent.
    if (count($all) > 500) {
      uasort($all, static fn($a, $b) => $b['time'] <=> $a['time']);
      $all = array_slice($all, 0, 500, TRUE);
    }
    \Drupal::state()->set(self::STATUS, $all);
  }

  /**
   * @return array{state: string, message: string, time: int}|null
   */
  public static function status(int $nid): ?array {
    $all = (array) \Drupal::state()->get(self::STATUS, []);
    return $all[$nid] ?? NULL;
  }

  /**
   * Whether an AI provider is set for translating text.
   */
  public static function hasProvider(): bool {
    try {
      $provider = \Drupal::service('ai.provider')->getDefaultProviderForOperationType('translate_text');
      return !empty($provider['provider_id']);
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

  /**
   * Queues one page now, for a person asking again (Review translation).
   */
  public function queueNow(NodeInterface $node): void {
    $this->queueFactory->get(self::QUEUE)->createItem(['nid' => (int) $node->id()]);
    self::setStatus((int) $node->id(), 'queued');
  }

  /**
   * Translates one page now, ahead of the queue (0.33.1, Review
   * translation's "Translate now"). The queue may hold every page of the
   * site after drush meck-canvas:translate-site.
   */
  public function translateOne(NodeInterface $node): void {
    $nid = (int) $node->id();
    @set_time_limit(300);
    try {
      $this->translate($nid);
      self::setStatus($nid, 'done');
    }
    catch (SuspendQueueException $e) {
      self::setStatus($nid, 'waiting', $e->getMessage());
    }
    catch (\Throwable $e) {
      self::setStatus($nid, 'failed', $e->getMessage());
      \Drupal::logger('meck_canvas')->error('Translation of node @nid failed: @message', ['@nid' => $nid, '@message' => $e->getMessage()]);
    }
  }

  /**
   * Queues a page whose source language was just published.
   */
  public function queueIfPublished(NodeInterface $node): void {
    if (isset(self::$saving[(int) $node->id()]) || $node->isSyncing()) {
      return;
    }
    if (!$node->isDefaultTranslation() || !$node->isPublished() || !$node->isDefaultRevision()) {
      return;
    }
    if ($this->languages() === [] || !$this->translatable($node)) {
      return;
    }
    $this->queueFactory->get(self::QUEUE)->createItem(['nid' => (int) $node->id()]);
    $this->pending[(int) $node->id()] = TRUE;
    self::setStatus((int) $node->id(), 'queued');
  }

  /**
   * Runs the queue after the response, when this request queued a page.
   */
  public function destruct(): void {
    if ($this->pending === []) {
      return;
    }
    $nids = array_keys($this->pending);
    $this->pending = [];
    // 0.33.3 (QA): the pages just published go first. The queue runs oldest
    // first, and after drush meck-canvas:translate-site it can hold every
    // page of the site, so a new page waited behind all of them (and with
    // no cron, as on the IDE, for good). Their queue items stay; a later run
    // finds nothing changed.
    $start = time();
    $storage = $this->entityTypeManager->getStorage('node');
    foreach ($nids as $nid) {
      $node = $storage->load($nid);
      if ($node instanceof NodeInterface && time() - $start < 200) {
        $this->translateOne($node);
      }
    }
    $left = 240 - (time() - $start);
    if ($left > 20) {
      $this->runQueue($left);
    }
  }

  /**
   * Works through the queue for up to $seconds.
   *
   * @return array<int, array<string, string>>
   *   Page ID => language => what happened.
   */
  public function runQueue(int $seconds = 240): array {
    $queue = $this->queueFactory->get(self::QUEUE);
    $end = time() + $seconds;
    $done = [];
    @set_time_limit($seconds + 60);
    while (time() < $end && ($item = $queue->claimItem(600))) {
      $nid = (int) ($item->data['nid'] ?? 0);
      // A page queued for some languages only (translate-now --languages)
      // keeps that limit, also when cron runs it later.
      $before = $this->only;
      if (!empty($item->data['languages']) && is_array($item->data['languages'])) {
        $this->only = $item->data['languages'];
      }
      try {
        // The same page may be queued more than once; one run brings it up to
        // date, so the other items are spent.
        $done[$nid] = $done[$nid] ?? $this->translate($nid);
        $queue->deleteItem($item);
        self::setStatus($nid, 'done');
      }
      catch (SuspendQueueException $e) {
        $queue->releaseItem($item);
        self::setStatus($nid, 'waiting', $e->getMessage());
        \Drupal::logger('meck_canvas')->warning('Automatic translation is waiting: @message', ['@message' => $e->getMessage()]);
        break;
      }
      catch (\Throwable $e) {
        $queue->deleteItem($item);
        self::setStatus($nid, 'failed', $e->getMessage());
        \Drupal::logger('meck_canvas')->error('Automatic translation of node @nid failed: @message', ['@nid' => $nid, '@message' => $e->getMessage()]);
      }
      finally {
        $this->only = $before;
      }
    }
    // 0.25.0: photo alt texts asked for by the pages above (and by visits).
    if (\Drupal::hasService('meck_canvas.alt_translations') && time() < $end) {
      \Drupal::service('meck_canvas.alt_translations')->runQueue(max(10, min(120, $end - time())));
    }
    return $done;
  }

  /**
   * The active languages pages are translated into (County languages page),
   * that exist on this site.
   *
   * @return string[]
   */
  public function languages(): array {
    $targets = $this->languages->targets();
    return $this->only === NULL ? $targets : array_values(array_intersect($targets, $this->only));
  }

  /**
   * TRUE when the page's type is set up for translation.
   */
  public function translatable(ContentEntityInterface $entity): bool {
    if (!\Drupal::moduleHandler()->moduleExists('content_translation') || !\Drupal::moduleHandler()->moduleExists('ai_translate')) {
      return FALSE;
    }
    return \Drupal::service('content_translation.manager')->isEnabled($entity->getEntityTypeId(), $entity->bundle());
  }

  /**
   * Translates a page into every approved language and publishes it.
   *
   * @return array<string, string>
   *   Language => what happened.
   *
   * @throws \Drupal\Core\Queue\SuspendQueueException
   *   When no AI provider answers: the page stays queued.
   */
  public function translate(int $nid): array {
    // The AI module removes every link the AI returns unless its site is on
    // the allowed list (Configuration > AI > AI settings). A translation
    // returns the page's own links, so for this page the sites its English
    // version already links to (and every mecknc.gov site) are allowed too,
    // and email links are kept; a link the AI adds to another site is still
    // removed.
    $filter = \Drupal::hasService('ai.hostname_filter_service') ? \Drupal::service('ai.hostname_filter_service') : NULL;
    $node = $this->entityTypeManager->getStorage('node')->load($nid);
    if ($filter === NULL || !$node instanceof NodeInterface) {
      return $this->translatePage($nid);
    }
    $snapshot = $filter->snapshotSettings();
    try {
      $filter->setAllowedDomains(array_values(array_unique(array_merge($filter->getAllowedDomains(), $this->linkedHosts($node->getUntranslated()), ['mecknc.gov', '*.mecknc.gov']))));
      // Plain-text mode keeps email (mailto:) links, which the HTML mode
      // always removes, and still removes javascript:, data: and links to
      // sites not allowed above. It also leaves the HTML as the AI wrote it.
      $filter->setPlainTextMode(TRUE);
      return $this->translatePage($nid);
    }
    finally {
      $filter->restoreSettings($snapshot);
    }
  }

  /**
   * The sites a page links to or shows images from (host names).
   *
   * @return string[]
   */
  public function linkedHosts(NodeInterface $node): array {
    $text = json_encode($node->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
    $text = html_entity_decode(str_replace(['\\/', '\\u0022'], ['/', '"'], $text));
    preg_match_all('#\bhttps?://([a-z0-9.-]+\.[a-z]{2,})(?::\d+)?#i', $text, $m);
    $hosts = array_map('strtolower', $m[1] ?? []);
    // The site itself, for absolute links to its own pages.
    $hosts[] = \Drupal::request()->getHost();
    return array_values(array_unique(array_filter($hosts)));
  }

  /**
   * Translates one page (see translate()).
   *
   * @return array<string, string>
   */
  private function translatePage(int $nid): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $storage->resetCache([$nid]);
    $node = $storage->load($nid);
    if (!$node instanceof NodeInterface || !$node->isPublished() || !$this->translatable($node)) {
      return [];
    }
    // AI Translate uses the site's default provider for translating text.
    // Without one there is nothing to do yet: wait quietly.
    $provider = \Drupal::service('ai.provider')->getDefaultProviderForOperationType('translate_text');
    if (empty($provider['provider_id'])) {
      throw new SuspendQueueException('No AI provider is set for translating text (Configuration > AI > AI settings); pages wait in the queue.');
    }
    $source = $node->getUntranslated();
    /** @var \Drupal\ai_translate\EntityTranslationOrchestratorInterface $orchestrator */
    $orchestrator = \Drupal::service('ai_translate.translation_orchestrator');
    $from = $source->language();
    $context = class_exists('Drupal\ai_translate\AiTranslateEntityContext') ? \Drupal\ai_translate\AiTranslateEntityContext::toContext($source) : [];
    $pieces = $orchestrator->extractTextMetadata($source);
    $doneByCode = [];
    foreach ($this->languages() as $code) {
      if ($code === $from->getId()) {
        continue;
      }
      $to = $this->languageManager->getLanguage($code);
      $done = [];
      $failed = 0;
      foreach ($pieces as $piece) {
        // 0.28.0: text a person reviewed keeps their translation.
        $reviewed = TranslationFixes::apply($piece, $code);
        if ($reviewed !== NULL) {
          $done[] = $reviewed;
          continue;
        }
        // 0.33.7: a refused request (usually OpenAI's rate limit) is tried
        // again after a pause instead of keeping the old text.
        $result = NULL;
        foreach ([0, 5, 15, 30] as $wait) {
          if ($wait) {
            sleep($wait);
          }
          $result = $orchestrator->translateTextMetadataItem($piece, $from, $to, $context);
          if ($result !== NULL) {
            break;
          }
        }
        if ($result === NULL) {
          $failed++;
          continue;
        }
        $done[] = $result;
      }
      if ($pieces !== [] && $done === []) {
        // Nothing came back: no provider, or it is down. Try again later.
        throw new SuspendQueueException("AI translation into $code returned nothing; the page stays queued.");
      }
      if ($failed) {
        // 0.33.7: some pieces still failed after the retries. Save nothing for
        // this page and leave it queued, so it is not marked done with old or
        // English text; the run stops here, since the next page would fail too.
        throw new SuspendQueueException("AI translation into $code failed for $failed pieces (likely the AI service's rate limit); the page stays queued. Run the queue again in a few minutes.");
      }
      $doneByCode[$code] = $done;
    }
    return $this->saveTranslations($node, $doneByCode, 'Machine translation (AI)');
  }

  /**
   * Saves translated text into a page's translations and publishes them.
   *
   * 0.36.0: shared by the queue (translatePage) and batch runs
   * (BatchTranslate), so both follow the English page, publish and queue
   * photo alt texts the same way.
   *
   * @param array<string, array> $doneByCode
   *   Translated pieces (AI Translate's text metadata) by language code.
   * @param string $how
   *   Start of the revision log message.
   *
   * @return array<string, string>
   *   Language => what happened.
   */
  public function saveTranslations(NodeInterface $node, array $doneByCode, string $how): array {
    $source = $node->getUntranslated();
    $from = $source->language();
    /** @var \Drupal\ai_translate\TextExtractorInterface $extractor */
    $extractor = \Drupal::service('ai_translate.text_extractor');
    $report = [];
    foreach ($doneByCode as $code => $done) {
      $translation = $node->hasTranslation($code) ? $node->getTranslation($code) : $node->addTranslation($code, $source->toArray());
      $this->follow($source, $translation);
      $extractor->insertTextMetadata($translation, $done);
      $this->publish($source, $translation);
      $report[$code] = 'translated';
    }
    if ($report) {
      $nid = (int) $node->id();
      $this->queuePhotoAlts($source, array_keys($report));
      self::$saving[$nid] = TRUE;
      try {
        if ($node instanceof RevisionLogInterface) {
          $node->setNewRevision(TRUE);
          $node->setRevisionLogMessage($how . ' from ' . $from->getName() . ': ' . implode(', ', array_keys($report)) . '.');
          $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
        }
        $node->save();
      }
      finally {
        unset(self::$saving[$nid]);
      }
    }
    return $report;
  }

  /**
   * Queues the page's photo alt texts for its new languages (0.25.0).
   *
   * Each Canvas photo's own alt text (its DAM description) is English only;
   * AltTranslations translates it once per language for every page.
   *
   * @param string[] $langcodes
   */
  private function queuePhotoAlts(ContentEntityInterface $source, array $langcodes): void {
    if (!\Drupal::hasService('meck_canvas.alt_translations')) {
      return;
    }
    $ids = [];
    foreach ($source->getFields(FALSE) as $items) {
      if ($items->getFieldDefinition()->getType() !== 'component_tree') {
        continue;
      }
      foreach ($items as $item) {
        try {
          foreach (($item->getInputs() ?? []) as $input) {
            $id = PhotoAlt::targetId($input);
            if ($id !== NULL) {
              $ids[$id] = TRUE;
            }
          }
        }
        catch (\Throwable) {
          // An item Canvas cannot read has no photo to translate.
        }
      }
    }
    if (!$ids) {
      return;
    }
    $alts = \Drupal::service('meck_canvas.alt_translations');
    foreach (\Drupal::entityTypeManager()->getStorage('media')->loadMultiple(array_keys($ids)) as $media) {
      $alt = PhotoAlt::englishAlt($media);
      if ($alt === '') {
        continue;
      }
      foreach ($langcodes as $code) {
        if (\Drupal::keyValue(\Drupal\meck_component_base\AltText::TRANSLATIONS)->get($code . ':' . sha1($alt)) === NULL) {
          $alts->request($alt, $code, (int) $media->id());
        }
      }
    }
  }

  /**
   * Copies the source's translatable fields onto the translation.
   *
   * The translated text is put in after this, so images, links and settings
   * follow the English page.
   */
  private function follow(ContentEntityInterface $source, ContentEntityInterface $translation): void {
    foreach ($source->getFieldDefinitions() as $name => $definition) {
      if (!$definition->isTranslatable() || $definition->isComputed() || $definition->isReadOnly() || in_array($name, self::OWN_FIELDS, TRUE)) {
        continue;
      }
      $translation->set($name, $source->get($name)->getValue());
    }
    // The same address as the English page, under the language's prefix
    // (/es/social-media-policy), so a link can be switched by its prefix.
    if ($translation->hasField('path') && $source->hasField('path')) {
      $alias = (string) ($source->get('path')->alias ?? '');
      if ($alias !== '') {
        $translation->set('path', ['alias' => $alias, 'pathauto' => 0, 'langcode' => $translation->language()->getId()]);
      }
    }
    if (\Drupal::moduleHandler()->moduleExists('content_translation')) {
      $metadata = \Drupal::service('content_translation.manager')->getTranslationMetadata($translation);
      $metadata->setSource($source->language()->getId());
      $metadata->setOutdated(FALSE);
    }
  }

  /**
   * Publishes the translation, through the workflow when there is one.
   */
  private function publish(ContentEntityInterface $source, ContentEntityInterface $translation): void {
    if ($translation instanceof EntityPublishedInterface) {
      $translation->setPublished();
    }
    if ($translation->hasField('moderation_state') && $source->hasField('moderation_state')) {
      $translation->set('moderation_state', $source->get('moderation_state')->value ?: 'published');
    }
  }

}
