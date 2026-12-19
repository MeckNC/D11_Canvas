<?php

declare(strict_types=1);

namespace Drupal\canvas_translate\Controller;

use Drupal\canvas\Entity\ComponentTreeConfigEntityBase;
use Drupal\canvas\Entity\ContentTemplate;
use Drupal\canvas\Entity\Page;
use Drupal\canvas\Entity\PageRegion;
use Drupal\canvas\Entity\PageVariant;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas_translate\Service\ApprovalStore;
use Drupal\canvas_translate\Service\CanvasSyncStore;
use Drupal\canvas_translate\Service\ConfigTranslatableGlue;
use Drupal\canvas_translate\Service\RichTextGuard;
use Drupal\canvas_translate\Service\TranslatableFieldGlue;
use Drupal\canvas_translate\Service\TranslationDraftStore;
use Drupal\canvas_translate\Service\TranslationStatus;
use Drupal\Component\Utility\NestedArray;
use Drupal\content_translation\ContentTranslationManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\Entity\ConfigEntityStorageInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * JSON API backing the Canvas Translate page extension.
 *
 * Translation drafts are stored in this module's own draft store
 * (\Drupal\canvas_translate\Service\TranslationDraftStore) — a per-language map
 * of the translator's target text — NOT in Canvas's auto-save store, so
 * Canvas's "publish all" workflow never publishes an in-progress translation.
 * Publishing applies the stored text onto the current stored translation as a
 * new revision (see ::applyDraftToTarget()). No Canvas core changes.
 *
 * @see \Drupal\canvas_translate\Service\TranslationDraftStore
 */
final class ApiTranslateController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * Source text placeholder the extractor emits for empty optional props.
   *
   * @see \Drupal\canvas\Tmgmt\ComponentInputsTranslatablesExtractor
   */
  private const string EMPTY_PLACEHOLDER = '∅';

  /**
   * Plain translatable string fields handled outside the component tree.
   */
  private const array SIMPLE_FIELDS = ['title', 'description'];

  /**
   * Config entity types whose component trees are translatable.
   *
   * Also the `{type}` route parameter.
   *
   * @see \Drupal\canvas\Hook\ConfigTranslationHooks::TRANSLATABLE_ENTITY_TYPE_IDS
   */
  private const array CONFIG_TYPES = [
    ContentTemplate::ENTITY_TYPE_ID,
    PageRegion::ENTITY_TYPE_ID,
    PageVariant::ENTITY_TYPE_ID,
  ];

  /**
   * The statuses counted in the dashboard summary, keyed by summary key.
   */
  private const array SUMMARY_STATUSES = [
    'upToDate' => TranslationStatus::UP_TO_DATE,
    'outdated' => TranslationStatus::OUTDATED,
    'draft' => TranslationStatus::DRAFT,
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
    private readonly TranslationDraftStore $draftStore,
    private readonly TranslatableFieldGlue $glue,
    private readonly TranslationStatus $translationStatus,
    private readonly AccountInterface $currentUser,
    private readonly ConfigTranslatableGlue $configGlue,
    private readonly Connection $database,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ApprovalStore $approvalStore,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly EntityTypeBundleInfoInterface $entityTypeBundleInfo,
    private readonly RichTextGuard $richText,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ContentTranslationManagerInterface $contentTranslationManager,
    private readonly CanvasSyncStore $syncStore,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('language_manager'),
      $container->get(TranslationDraftStore::class),
      $container->get(TranslatableFieldGlue::class),
      $container->get(TranslationStatus::class),
      $container->get('current_user'),
      $container->get(ConfigTranslatableGlue::class),
      $container->get('database'),
      $container->get('module_handler'),
      $container->get(ApprovalStore::class),
      $container->get('entity_field.manager'),
      $container->get('entity_type.bundle.info'),
      $container->get(RichTextGuard::class),
      $container->get('config.factory'),
      $container->get('content_translation.manager'),
      $container->get(CanvasSyncStore::class),
    );
  }

  /**
   * Translation setup state of a bundle, derived from field and bundle config.
   *
   * Writing to a non-translatable field lands on the values shared with the
   * source language and silently overwrites the original. Canvas ships
   * canvas_page base fields as non-translatable (see tests/manual-setup.php),
   * and a config import can revert them, so translation degrades per field.
   *
   * 'fields' are the written fields that are NOT translatable — a normal site
   * configuration choice, silently excluded from translation everywhere
   * (editor rows, drafts, publish, completeness) so the rest of the entity
   * stays translatable without ever overwriting source values. 'blocked'
   * means translation cannot work at all — content translation is not enabled
   * for the bundle, or no written field is translatable — and the endpoints
   * refuse outright.
   *
   * Shared with the status report check (RequirementsHooks).
   *
   * @param array<string, \Drupal\Core\Field\FieldDefinitionInterface> $field_definitions
   *   Field definitions for the bundle.
   * @param array<string, array{translatable?: bool}> $bundle_info
   *   Bundle info for the bundle's entity type (content_translation sets
   *   'translatable' per bundle).
   * @param string $entity_type_id
   *   The bundle's entity type. Pages write ::SIMPLE_FIELDS and their tree;
   *   any other entity only its component tree fields.
   * @param string $bundle
   *   The bundle to check; canvas_page for pages.
   *
   * @return array{blocked: bool, fields: list<string>}
   *   Whether translation is blocked, and the written fields that are not
   *   translatable.
   */
  public static function translatabilitySetup(array $field_definitions, array $bundle_info, string $entity_type_id, string $bundle): array {
    $written = [
      ...($entity_type_id === Page::ENTITY_TYPE_ID ? self::SIMPLE_FIELDS : []),
      ...TranslatableFieldGlue::treeFields($field_definitions),
    ];
    $fields = \array_values(\array_filter(
      $written,
      static fn (string $name): bool => isset($field_definitions[$name]) && !$field_definitions[$name]->isTranslatable(),
    ));
    $present = \array_values(\array_intersect($written, \array_keys($field_definitions)));
    $blocked = empty($bundle_info[$bundle]['translatable']) || $fields === $present;
    return ['blocked' => $blocked, 'fields' => $fields];
  }

  /**
   * Runs ::translatabilitySetup() for an entity's bundle.
   *
   * @return array{blocked: bool, fields: list<string>}
   *   See ::translatabilitySetup().
   */
  private function setupFor(ContentEntityInterface $entity): array {
    return $this->setupForBundle($entity->getEntityTypeId(), $entity->bundle());
  }

  /**
   * Runs ::translatabilitySetup() for an entity type + bundle.
   *
   * @return array{blocked: bool, fields: list<string>}
   *   See ::translatabilitySetup().
   */
  private function setupForBundle(string $entity_type_id, string $bundle): array {
    return self::translatabilitySetup(
      $this->entityFieldManager->getFieldDefinitions($entity_type_id, $bundle),
      $this->entityTypeBundleInfo->getBundleInfo($entity_type_id),
      $entity_type_id,
      $bundle,
    );
  }

  /**
   * A structured 409 when translation cannot work at all for the entity.
   *
   * NULL unless setup is 'blocked' (individual non-translatable fields degrade
   * gracefully instead — see ::translatabilitySetup()). The `code` key lets
   * the SPA render setup instructions instead of a raw error string.
   */
  private function translatabilitySetupError(ContentEntityInterface $entity): ?JsonResponse {
    if (!$this->setupFor($entity)['blocked']) {
      return NULL;
    }
    $what = $entity->getEntityTypeId() === Page::ENTITY_TYPE_ID ? 'Canvas pages' : 'this content type';
    return new JsonResponse([
      'error' => "Translation is not enabled for $what, so translating would overwrite the original language. Enable it under Content language settings.",
      'code' => 'translation_not_enabled',
    ], Response::HTTP_CONFLICT);
  }

  /**
   * The plain string fields translated alongside the tree: pages only.
   *
   * Every other entity's title and fields belong to core content translation.
   *
   * @return list<string>
   *   Field names.
   */
  private static function simpleFields(EntityInterface $entity): array {
    return $entity->getEntityTypeId() === Page::ENTITY_TYPE_ID ? self::SIMPLE_FIELDS : [];
  }

  /**
   * Rejects entities the workspace cannot translate (no component tree field).
   *
   * The content routes take any entity type, so this keeps them from being
   * pointed at arbitrary entities.
   */
  private function unsupportedError(EntityInterface $entity): ?JsonResponse {
    if ($entity instanceof ContentEntityInterface && $this->glue->treeFieldNames($entity) !== []) {
      return NULL;
    }
    return new JsonResponse(['error' => 'Not found.'], Response::HTTP_NOT_FOUND);
  }

  /**
   * The draft-store key for a content translation ("{type}:{id}:{langcode}").
   */
  private static function draftKey(string $entity_type_id, int|string $id, string $langcode): string {
    return TranslationDraftStore::key(
      TranslationDraftStore::contentSubject($entity_type_id, $id),
      $langcode,
    );
  }

  /**
   * Lists translatable content with per-language status (dashboard).
   *
   * Covers every content entity with a component tree field: pages, and e.g.
   * nodes using Canvas Override. With `?id=` (and `?type=`, default
   * canvas_page), lists only that entity (the per-page overview) and no config
   * items.
   *
   * Content is filtered in the entity query — bundle, a non-empty tree, label
   * search, and status — so only the requested page is loaded: `?limit=` and
   * `?offset=` page through content first, then config items. Without `limit`
   * every match is listed. `total` and the per-language `summary` cover every
   * match, not just the page; the summary is left out for `?id=`.
   *
   * Content is listed by view access, like core's content overview; rows the
   * user cannot update (translate) come back with `editable: FALSE`. Filtering
   * them out would mean loading every match to check access. Unpublished
   * content is left out in the query; see ::addPublishedCondition().
   *
   * `?limit=0` is the workspace setup check: it returns only `languages` and
   * `translationBlocked`, without counting anything.
   */
  public function items(Request $request): JsonResponse {
    $search = \trim((string) $request->query->get('search', ''));
    $filter_langcode = (string) $request->query->get('langcode', '');
    $filter_status = (string) $request->query->get('status', '');
    $filter_id = $request->query->getInt('id');
    $filter_type = (string) $request->query->get('type', Page::ENTITY_TYPE_ID);
    $limit = $request->query->has('limit') ? \max(0, $request->query->getInt('limit')) : NULL;
    // Paging: entities to skip, and slots left on the page.
    $skip = \max(0, $request->query->getInt('offset'));
    $room = $limit;
    if ($limit === 0) {
      return new JsonResponse([
        'languages' => $this->languages(),
        'translationBlocked' => $this->translationBlocked(),
      ]);
    }
    $langcodes = \array_keys($this->languageManager->getLanguages());

    $draft_keys = $this->translationStatus->loadDraftKeys();
    $approval_keys = $this->translationStatus->loadApprovalKeys();
    $sync_records = $this->translationStatus->loadSyncRecords();

    $items = [];
    $total = 0;
    $summary = \array_fill_keys($langcodes, ['total' => 0, 'upToDate' => 0, 'outdated' => 0, 'draft' => 0]);
    foreach ($this->glue->treeBundles() as $entity_type_id => $bundles) {
      if ($filter_id > 0 && $entity_type_id !== $filter_type) {
        continue;
      }
      $drafts = self::draftIdsByLangcode($draft_keys, $entity_type_id);
      $synced = self::syncIdsByLangcode($sync_records, $entity_type_id);
      $query = $this->contentQuery($entity_type_id, $bundles, $search, $filter_id, $filter_langcode, $filter_status, $drafts, $synced);
      $count = $query ? (int) (clone $query)->count()->execute() : 0;
      if ($count === 0) {
        continue;
      }
      $total += $count;
      if ($filter_id === 0) {
        $this->addContentSummary($summary, $query, $entity_type_id, $drafts, $synced);
      }

      // This entity type's share of the requested page.
      $take = $room === NULL ? $count : \min($room, $count - $skip);
      if ($take <= 0) {
        $skip = \max(0, $skip - $count);
        continue;
      }
      $storage = $this->entityTypeManager->getStorage($entity_type_id);
      $entity_type = $storage->getEntityType();
      if ($entity_type->entityClassImplements(EntityChangedInterface::class)) {
        $query->sort('changed', 'DESC');
      }
      // A stable order, so pages never overlap.
      $query->sort((string) $entity_type->getKey('id'), 'DESC');
      if ($room !== NULL) {
        $query->range($skip, $take);
        $room -= $take;
      }
      $skip = 0;
      $bundle_info = $this->entityTypeBundleInfo->getBundleInfo($entity_type_id);
      foreach ($storage->loadMultiple($query->execute()) as $entity) {
        if (!$entity instanceof ContentEntityInterface) {
          continue;
        }
        $editable = $entity->access('update');
        $translations = $this->translationStatus->forEntity($entity, $draft_keys, $approval_keys, $sync_records);
        $this->addPercentages($entity, $translations);
        $this->addChangedCounts($entity, $translations);
        $items[] = [
          'kind' => 'content',
          'type' => $entity_type_id,
          // The bundle label (e.g. "Article"), for the dashboard's Type column.
          'typeLabel' => (string) ($bundle_info[$entity->bundle()]['label'] ?? $entity_type->getLabel()),
          'id' => (int) $entity->id(),
          'label' => (string) $entity->label(),
          'sourceLangcode' => $entity->getUntranslated()->language()->getId(),
          'translations' => $translations,
          'editable' => $editable,
        ];
      }
    }

    // Append config items (Content Templates + Page Regions), so the dashboard
    // is a single unified list. There are few of them, so they are filtered in
    // PHP.
    if ($filter_id === 0) {
      $config_items = $this->configItems(\mb_strtolower($search), $filter_langcode, $filter_status);
      $total += \count($config_items);
      foreach ($config_items as $config_item) {
        foreach ($config_item['translations'] as $langcode => $state) {
          if (isset($summary[$langcode]) && $state['status'] !== TranslationStatus::SOURCE) {
            $summary[$langcode]['total']++;
            $key = \array_search($state['status'], self::SUMMARY_STATUSES, TRUE);
            if ($key !== FALSE) {
              $summary[$langcode][$key]++;
            }
          }
        }
      }
      if ($room !== NULL) {
        $config_items = \array_slice($config_items, $skip, $room);
      }
      \array_push($items, ...$config_items);
    }

    return new JsonResponse([
      'languages' => $this->languages(),
      'total' => $total,
      'items' => $items,
      // TRUE when translation cannot work for any bundle with a component tree
      // — the SPA hides the whole workspace behind setup instructions.
      'translationBlocked' => $this->translationBlocked(),
    ] + ($filter_id === 0 ? [
      // Per-language counts over every match (not just this page), for the
      // dashboard's language rail and its draft / outdated counts. `total`
      // excludes items sourced in that language.
      'summary' => $summary,
    ] : []));
  }

  /**
   * The ids with a draft per language, from the draft store's keys.
   *
   * @param array<string, true> $draft_keys
   *   See TranslationStatus::loadDraftKeys().
   * @param string $entity_type_id
   *   The entity type to pick.
   *
   * @return array<string, list<string>>
   *   Entity ids keyed by langcode.
   */
  private static function draftIdsByLangcode(array $draft_keys, string $entity_type_id): array {
    $ids = [];
    foreach (\array_keys($draft_keys) as $key) {
      $parts = \explode(':', (string) $key);
      if (\count($parts) === 3 && $parts[0] === $entity_type_id) {
        $ids[$parts[2]][] = $parts[1];
      }
    }
    return $ids;
  }

  /**
   * The ids with a Canvas sync record per language, split by outdated.
   *
   * @param array<string, bool> $records
   *   See TranslationStatus::loadSyncRecords().
   * @param string $entity_type_id
   *   The entity type to pick.
   *
   * @return array<string, array{current: list<string>, outdated: list<string>}>
   *   Entity ids keyed by langcode. Empty for pages, which keep core's
   *   outdated flag (see CanvasSyncStore::applies()).
   */
  private static function syncIdsByLangcode(array $records, string $entity_type_id): array {
    if (!CanvasSyncStore::applies($entity_type_id)) {
      return [];
    }
    $ids = [];
    foreach ($records as $key => $outdated) {
      $parts = \explode(':', (string) $key);
      if (\count($parts) === 3 && $parts[0] === $entity_type_id) {
        $ids[$parts[2]] ??= ['current' => [], 'outdated' => []];
        $ids[$parts[2]][$outdated ? 'outdated' : 'current'][] = $parts[1];
      }
    }
    return $ids;
  }

  /**
   * The dashboard's entity query for one entity type, NULL if nothing matches.
   *
   * Conditions only, no sort or range: the caller counts, summarizes and pages
   * it. Bundles where translation cannot work are left out, and so is any
   * entity other than a page whose component trees are all empty (a page's
   * title is translatable on its own).
   *
   * @param string $entity_type_id
   *   The entity type.
   * @param list<string> $bundles
   *   Its bundles with a component tree field.
   * @param string $search
   *   Label search, or ''.
   * @param int $filter_id
   *   A single entity id, or 0.
   * @param string $filter_langcode
   *   The status filter's language, or '' for any language.
   * @param string $filter_status
   *   The status filter, or ''.
   * @param array<string, list<string>> $drafts
   *   See ::draftIdsByLangcode().
   * @param array<string, array{current: list<string>, outdated: list<string>}> $synced
   *   See ::syncIdsByLangcode().
   */
  private function contentQuery(string $entity_type_id, array $bundles, string $search, int $filter_id, string $filter_langcode, string $filter_status, array $drafts, array $synced): ?QueryInterface {
    $bundles = \array_values(\array_filter(
      $bundles,
      fn (string $bundle): bool => !$this->setupForBundle($entity_type_id, $bundle)['blocked'],
    ));
    if ($bundles === []) {
      return NULL;
    }
    $storage = $this->entityTypeManager->getStorage($entity_type_id);
    $entity_type = $storage->getEntityType();
    $query = $storage->getQuery()->accessCheck(TRUE);
    $this->addPublishedCondition($query, $entity_type);
    if ($bundle_key = $entity_type->getKey('bundle')) {
      $query->condition($bundle_key, $bundles, 'IN');
    }
    if ($entity_type_id !== Page::ENTITY_TYPE_ID) {
      $trees = [];
      foreach ($bundles as $bundle) {
        \array_push($trees, ...TranslatableFieldGlue::treeFields($this->entityFieldManager->getFieldDefinitions($entity_type_id, $bundle)));
      }
      $has_tree = $query->orConditionGroup();
      foreach (\array_unique($trees) as $tree) {
        $has_tree->exists($tree . '.component_id');
      }
      $query->condition($has_tree);
    }
    if ($filter_id > 0) {
      $query->condition((string) $entity_type->getKey('id'), $filter_id);
    }
    if ($search !== '') {
      if (!$label_key = $entity_type->getKey('label')) {
        return NULL;
      }
      // Any translation's label matches, like core's content overview.
      $query->condition($label_key, $search, 'CONTAINS');
    }
    if ($filter_status === '') {
      return $query;
    }
    // Any language: an entity matches when one of its languages has the
    // status. Collect the ids per language, then narrow to them.
    $ids = [];
    foreach ($filter_langcode !== '' ? [$filter_langcode] : \array_keys($this->languageManager->getLanguages()) as $langcode) {
      $status_query = $this->withStatus(clone $query, $entity_type_id, $langcode, $filter_status, $drafts[$langcode] ?? [], $synced[$langcode] ?? NULL);
      \array_push($ids, ...\array_values($status_query?->execute() ?? []));
    }
    if ($ids === []) {
      return NULL;
    }
    return $query->condition((string) $entity_type->getKey('id'), \array_unique($ids), 'IN');
  }

  /**
   * Leaves unpublished content out unless the user can view it.
   *
   * Query access does not cover this: pages have no query access, and nodes
   * only get it from a node grants module. The permissions mirror the view
   * access of pages and nodes.
   */
  private function addPublishedCondition(QueryInterface $query, EntityTypeInterface $entity_type): void {
    $published_key = $entity_type->getKey('published');
    if (!$published_key || !$entity_type->entityClassImplements(EntityPublishedInterface::class)) {
      return;
    }
    $is_node = $entity_type->id() === 'node';
    if ($is_node && $this->moduleHandler->hasImplementations('node_grants')) {
      return;
    }
    $permissions = match ($entity_type->id()) {
      Page::ENTITY_TYPE_ID => [Page::CREATE_PERMISSION, Page::EDIT_PERMISSION, Page::DELETE_PERMISSION],
      'node' => ['bypass node access', 'view any unpublished content'],
      default => [],
    };
    if ($admin_permission = $entity_type->getAdminPermission()) {
      $permissions[] = $admin_permission;
    }
    foreach ($permissions as $permission) {
      if ($this->currentUser->hasPermission($permission)) {
        return;
      }
    }
    // The row shows the default translation, so that is the one that must be
    // visible. Without a langcode, these conditions would match any
    // translation, listing an unpublished source by its label as soon as one
    // translation is published. Each language gets its own join, so the
    // label search keeps matching any translation.
    $default_key = (string) $entity_type->getKey('default_langcode');
    $own = $is_node && $this->currentUser->isAuthenticated() && $this->currentUser->hasPermission('view own unpublished content');
    $visible = $query->orConditionGroup();
    foreach (\array_keys($this->languageManager->getLanguages(LanguageInterface::STATE_ALL)) as $langcode) {
      $visible->condition($query->andConditionGroup()
        ->condition($default_key, 1, '=', $langcode)
        ->condition($published_key, 1, '=', $langcode));
      if ($own) {
        $visible->condition($query->andConditionGroup()
          ->condition($default_key, 1, '=', $langcode)
          ->condition((string) $entity_type->getKey('owner'), $this->currentUser->id(), '=', $langcode));
      }
    }
    $query->condition($visible);
  }

  /**
   * Narrows a query to entities with a status in one language.
   *
   * The same states as TranslationStatus::forEntity(), as query conditions
   * pinned to that language's translation: a draft wins over outdated and up
   * to date. For entities other than pages, a translation without a Canvas
   * sync record is not translated, and outdated comes from that record.
   *
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The query to narrow.
   * @param string $entity_type_id
   *   Its entity type.
   * @param string $langcode
   *   The language.
   * @param string $status
   *   A TranslationStatus constant other than SOURCE.
   * @param list<string> $draft_ids
   *   The ids with a draft in that language.
   * @param array{current: list<string>, outdated: list<string>}|null $synced
   *   The ids with a Canvas sync record in that language, see
   *   ::syncIdsByLangcode().
   *
   * @return \Drupal\Core\Entity\Query\QueryInterface|null
   *   The query, or NULL when nothing can match.
   */
  private function withStatus(QueryInterface $query, string $entity_type_id, string $langcode, string $status, array $draft_ids, ?array $synced): ?QueryInterface {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id);
    $id_key = (string) $entity_type->getKey('id');
    if ($status === TranslationStatus::DRAFT) {
      return $draft_ids === [] ? NULL : $query->condition($id_key, $draft_ids, 'IN');
    }
    if ($draft_ids !== []) {
      $query->condition($id_key, $draft_ids, 'NOT IN');
    }
    if (CanvasSyncStore::applies($entity_type_id)) {
      return self::withSyncStatus($query, $entity_type, $langcode, $status, $synced);
    }
    if ($status === TranslationStatus::NOT_TRANSLATED) {
      return $query->notExists((string) $entity_type->getKey('langcode'), $langcode);
    }
    if ($status !== TranslationStatus::UP_TO_DATE && $status !== TranslationStatus::OUTDATED) {
      return NULL;
    }
    $query->condition((string) $entity_type->getKey('default_langcode'), 0, '=', $langcode);
    // Without content_translation's outdated flag nothing is ever outdated.
    $outdated = $status === TranslationStatus::OUTDATED;
    if (!isset($this->entityFieldManager->getBaseFieldDefinitions($entity_type_id)['content_translation_outdated'])) {
      return $outdated ? NULL : $query;
    }
    return $query->condition('content_translation_outdated', (int) $outdated, '=', $langcode);
  }

  /**
   * Narrows a query to a status, for an entity type in CanvasSyncStore.
   *
   * See ::withStatus(), which has already left out the drafts.
   *
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The query to narrow.
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   Its entity type.
   * @param string $langcode
   *   The language.
   * @param string $status
   *   A TranslationStatus constant other than SOURCE and DRAFT.
   * @param array{current: list<string>, outdated: list<string>}|null $synced
   *   The ids with a Canvas sync record in that language.
   *
   * @return \Drupal\Core\Entity\Query\QueryInterface|null
   *   The query, or NULL when nothing can match.
   */
  private static function withSyncStatus(QueryInterface $query, EntityTypeInterface $entity_type, string $langcode, string $status, ?array $synced): ?QueryInterface {
    $id_key = (string) $entity_type->getKey('id');
    $langcode_key = (string) $entity_type->getKey('langcode');
    $default_key = (string) $entity_type->getKey('default_langcode');
    $synced ??= ['current' => [], 'outdated' => []];
    if ($status === TranslationStatus::NOT_TRANSLATED) {
      // No translation, or a translation without a sync record.
      $unsynced = $query->andConditionGroup()->condition($default_key, 0, '=', $langcode);
      $all_synced = [...$synced['current'], ...$synced['outdated']];
      if ($all_synced !== []) {
        $unsynced->condition($id_key, $all_synced, 'NOT IN');
      }
      return $query->condition($query->orConditionGroup()
        ->notExists($langcode_key, $langcode)
        ->condition($unsynced));
    }
    $ids = match ($status) {
      TranslationStatus::UP_TO_DATE => $synced['current'],
      TranslationStatus::OUTDATED => $synced['outdated'],
      default => [],
    };
    if ($ids === []) {
      return NULL;
    }
    return $query
      ->condition($default_key, 0, '=', $langcode)
      ->condition($id_key, $ids, 'IN');
  }

  /**
   * Adds one entity type's per-language counts to the dashboard summary.
   *
   * @param array<string, array{total: int, upToDate: int, outdated: int, draft: int}> $summary
   *   The summary, keyed by langcode.
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The type's ::contentQuery(), not yet executed.
   * @param string $entity_type_id
   *   The entity type.
   * @param array<string, list<string>> $drafts
   *   See ::draftIdsByLangcode().
   * @param array<string, array{current: list<string>, outdated: list<string>}> $synced
   *   See ::syncIdsByLangcode().
   */
  private function addContentSummary(array &$summary, QueryInterface $query, string $entity_type_id, array $drafts, array $synced): void {
    $default_key = (string) $this->entityTypeManager->getDefinition($entity_type_id)->getKey('default_langcode');
    $count = static fn (?QueryInterface $q): int => $q ? (int) $q->count()->execute() : 0;
    $all = $count(clone $query);
    foreach ($summary as $langcode => &$counts) {
      $counts['total'] += $all - $count((clone $query)->condition($default_key, 1, '=', $langcode));
      foreach (self::SUMMARY_STATUSES as $key => $status) {
        $counts[$key] += $count($this->withStatus(clone $query, $entity_type_id, $langcode, $status, $drafts[$langcode] ?? [], $synced[$langcode] ?? NULL));
      }
    }
  }

  /**
   * Whether translation is blocked for every bundle with a component tree.
   */
  private function translationBlocked(): bool {
    foreach ($this->glue->treeBundles() as $entity_type_id => $bundles) {
      foreach ($bundles as $bundle) {
        if (!$this->setupForBundle($entity_type_id, $bundle)['blocked']) {
          return FALSE;
        }
      }
    }
    return TRUE;
  }

  /**
   * Lists translatable config entities with per-language status + percent.
   *
   * @return list<array{kind: string, type: string, id: string, label: string, sourceLangcode: string, translations: array}>
   *   The dashboard items.
   */
  private function configItems(string $search, string $filter_langcode, string $filter_status): array {
    $items = [];
    foreach (self::CONFIG_TYPES as $entity_type_id) {
      // Canvas renders page regions only when no page variant resolves. Once
      // a default variant is set (the region-to-variant migration sets one),
      // regions never render, so their translations are not worth offering.
      // @see \Drupal\canvas\EventSubscriber\PageVariantSelectorSubscriber
      if ($entity_type_id === 'page_region' && $this->configFactory->get('canvas.settings')->get('default_page_variant')) {
        continue;
      }
      $storage = $this->entityTypeManager->getStorage($entity_type_id);
      \assert($storage instanceof ConfigEntityStorageInterface);
      // Override-free: language config overrides would otherwise make the
      // source strings we diff translations against the *overridden* ones.
      foreach ($storage->loadMultipleOverrideFree() as $entity) {
        if (!$entity instanceof ComponentTreeConfigEntityBase) {
          continue;
        }
        if (!$entity->access('update')) {
          continue;
        }
        $source_strings = \array_filter(
          $this->configGlue->sourceStringsByKey($entity),
          static fn(string $v): bool => $v !== '',
        );
        // Nothing translatable → don't surface it in the dashboard.
        if ($source_strings === []) {
          continue;
        }
        $label = (string) $entity->label();
        if ($search !== '' && !\str_contains(\mb_strtolower($label), $search)) {
          continue;
        }
        $source_langcode = $entity->language()->getId();
        $translations = $this->configTranslations($entity, $source_strings);
        if (!$this->matchesStatusFilter($translations, $source_langcode, $filter_langcode, $filter_status)) {
          continue;
        }
        $items[] = [
          'kind' => 'config',
          'type' => $entity_type_id,
          'id' => (string) $entity->id(),
          'label' => $label,
          'sourceLangcode' => $source_langcode,
          'translations' => $translations,
          // Only layouts the user can update are listed (see above).
          'editable' => TRUE,
        ];
      }
    }
    return $items;
  }

  /**
   * Computes per-language status + percent for one config entity.
   *
   * @param \Drupal\canvas\Entity\ComponentTreeConfigEntityBase $entity
   *   The config entity being translated.
   * @param array<string, string> $source_strings
   *   The non-empty source strings (the completeness denominator).
   *
   * @return array<string, array{status: string, hasDraft: bool, changed: ?int, percent: int}>
   *   Keyed by langcode.
   */
  private function configTranslations(ComponentTreeConfigEntityBase $entity, array $source_strings): array {
    $source_langcode = $entity->language()->getId();
    $total = \count($source_strings);
    $result = [];
    foreach (\array_keys($this->languageManager->getLanguages()) as $langcode) {
      if ($langcode === $source_langcode) {
        $result[$langcode] = [
          'status' => TranslationStatus::SOURCE,
          'hasDraft' => FALSE,
          'changed' => NULL,
          'percent' => 100,
        ];
        continue;
      }
      $has_draft = $this->configGlue->hasDraft($entity, $langcode);
      if (!$has_draft && !$this->configGlue->hasOverride($entity, $langcode)) {
        $result[$langcode] = [
          'status' => TranslationStatus::NOT_TRANSLATED,
          'hasDraft' => FALSE,
          'changed' => NULL,
          'percent' => 0,
        ];
        continue;
      }
      // Percent is computed from the draft-aware target strings, so a pending
      // draft's completeness is what the dashboard reflects.
      $target_strings = $this->configGlue->targetStringsByKey($entity, $langcode);
      $filled = 0;
      foreach (\array_keys($source_strings) as $key) {
        if (($target_strings[$key] ?? '') !== '') {
          $filled++;
        }
      }
      $percent = $total > 0 ? (int) \round($filled / $total * 100) : 100;
      // Precedence mirrors content: draft > outdated > up_to_date.
      if ($has_draft) {
        $status = TranslationStatus::DRAFT;
      }
      elseif ($this->configGlue->isOutdated($entity, $langcode)) {
        $status = TranslationStatus::OUTDATED;
      }
      else {
        $status = TranslationStatus::UP_TO_DATE;
      }
      $result[$langcode] = [
        'status' => $status,
        'hasDraft' => $has_draft,
        'approved' => $has_draft && $this->approvalStore->isApproved(self::configApprovalKey($entity, $langcode)),
        'changed' => NULL,
        'changedStrings' => $status === TranslationStatus::OUTDATED
          ? \count($this->configGlue->changedSourceStrings($entity, $langcode))
          : NULL,
        'percent' => $percent,
      ];
    }
    return $result;
  }

  /**
   * Returns the side-by-side field list for one page + target language.
   */
  public function getTranslation(EntityInterface $entity, string $langcode): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    $stored = $this->loadUnchanged($entity);
    if (!self::canUpdateTarget($stored, $langcode)) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }
    // Blocked setup (translation not enabled at all) refuses outright; fields
    // that are individually non-translatable are normal site configuration and
    // are silently excluded from the rows below.
    $setup = $this->setupFor($entity);
    if ($setup['blocked']) {
      return $this->translatabilitySetupError($entity);
    }
    $excluded = $setup['fields'];
    $source = $stored->getUntranslated();

    // When a draft exists, its flat values map is the authoritative source of
    // target values (overlaid per row below). With no draft we read the stored
    // translation and apply source fallback. $target is the stored translation,
    // used for non-draft values.
    $draft_values = $this->draftStore->get(self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode));
    $target = $stored->hasTranslation($langcode) ? $stored->getTranslation($langcode) : NULL;

    // When the translation has drifted from the source, derive the source as it
    // was at the translation's last publish so the editor can show, per field,
    // what changed ("Source was: …"). Computed live from revision history — see
    // ::baselineSource() — and only for outdated docs, so the revision walk
    // runs only when there is actually drift to surface.
    $status = $this->singleStatus($stored, $langcode);
    // Per-field "what changed in the source since the last publish": key =>
    // prior source text, only for keys that actually changed (see
    // ::changedSourceStrings()). Empty when in sync or never published.
    $changed = $status === TranslationStatus::OUTDATED ? $this->changedSourceStrings($stored, $langcode) : [];

    $groups = [];

    // Simple string fields (pages only) → a "Page" group.
    $page_rows = [];
    foreach (self::simpleFields($source) as $field_name) {
      if (!$source->hasField($field_name) || \in_array($field_name, $excluded, TRUE)) {
        continue;
      }
      $source_val = (string) ($source->get($field_name)->value ?? '');
      $stored_val = $target ? (string) ($target->get($field_name)->value ?? '') : '';
      $row = [
        'key' => $field_name,
        'label' => (string) $source->get($field_name)->getFieldDefinition()->getLabel(),
        'format' => NULL,
        'source' => $source_val,
        // Draft value when a draft exists; otherwise the stored value with
        // source fallback (a target equal to the source is an untranslated
        // prop, shown empty so the editor surfaces what still needs
        // translating).
        'target' => self::targetText($field_name, $draft_values, $stored_val, $source_val),
      ];
      if (isset($changed[$field_name])) {
        $row['sourceWas'] = $changed[$field_name];
      }
      // The currently-published target, so the review screen can diff "what
      // changes on publish". Only meaningful while a draft is pending, and only
      // when it actually differs from the draft value.
      if ($draft_values !== NULL) {
        $published = self::targetText($field_name, NULL, $stored_val, $source_val);
        if ($published !== $row['target']) {
          $row['targetWas'] = $published;
        }
      }
      $page_rows[] = $row;
    }
    if ($page_rows) {
      $groups[] = ['component' => NULL, 'label' => (string) $this->t('Page'), 'rows' => $page_rows];
    }

    // Component tree fields. The stored translation's strings supply targets
    // when there is no draft, and the published baseline for the "what changes
    // on publish" diff when there is one, so extract them whenever a target
    // translation exists. A non-translatable components field is excluded
    // entirely (writing it would overwrite the source's layout content). Each
    // tree field (e.g. one per exposed slot) adds its groups in field order.
    foreach ($this->glue->treeFieldNames($source) as $tree) {
      if (\in_array($tree, $excluded, TRUE)) {
        continue;
      }
      $source_data = $this->glue->extractTranslatableData($source->get($tree));
      $target_data = $target ? $this->glue->extractTranslatableData($target->get($tree)) : [];
      foreach (Element::children($source_data) as $delta) {
        $item = $source->get($tree)->get($delta);
        \assert($item instanceof ComponentTreeItem);
        $rows = [];
        $target_subtree = $target_data[$delta] ?? [];
        foreach (self::flattenLeaves($source_data[$delta], []) as $found) {
          ['path' => $path, 'leaf' => $leaf] = $found;
          $target_leaf = NestedArray::getValue($target_subtree, $path);
          $source_text = self::normalizeText($leaf['#text'] ?? '');
          $stored_text = self::normalizeText($target_leaf['#text'] ?? '');
          $key = TranslatableFieldGlue::rowKey($tree, (string) $item->getUuid(), $path);
          $row = [
            'key' => $key,
            'label' => (string) ($leaf['#label'] ?? \end($path)),
            'format' => $leaf['#format'] ?? NULL,
            'source' => $source_text,
            // Draft value when a draft exists; else stored value with source
            // fallback (target == source means untranslated → show empty).
            'target' => self::targetText($key, $draft_values, $stored_text, $source_text),
          ];
          if (isset($changed[$key])) {
            $row['sourceWas'] = $changed[$key];
          }
          if ($draft_values !== NULL) {
            $published = self::targetText($key, NULL, $stored_text, $source_text);
            if ($published !== $row['target']) {
              $row['targetWas'] = $published;
            }
          }
          $rows[] = $row;
        }
        if ($rows) {
          $component = $item->getComponent();
          $groups[] = [
            'component' => [
              'uuid' => $item->getUuid(),
              'label' => (string) ($item->getLabel() ?? $component?->label() ?? $item->getComponentId()),
            ],
            'label' => (string) ($component?->label() ?? $item->getComponentId()),
            'rows' => $rows,
          ];
        }
      }
    }

    // Outside pages, publishing never changes whether the translation is
    // published (see ::applyDraftToTarget()), so the editor shows that state
    // and links to core's Translate tab.
    $published_state = [];
    if ($stored->getEntityTypeId() !== Page::ENTITY_TYPE_ID && $stored instanceof EntityPublishedInterface) {
      $published_state['targetPublished'] = $target !== NULL
        ? $this->contentTranslationManager->getTranslationMetadata($target)->isPublished()
        : NULL;
      if ($stored->hasLinkTemplate('drupal:content-translation-overview')) {
        $url = $stored->toUrl('drupal:content-translation-overview');
        if ($url->access()) {
          $published_state['coreTranslateUrl'] = $url->toString();
        }
      }
    }

    return new JsonResponse($published_state + [
      'kind' => 'content',
      'type' => $stored->getEntityTypeId(),
      'id' => (int) $stored->id(),
      'label' => (string) $stored->label(),
      'sourceLangcode' => $source->language()->getId(),
      'targetLangcode' => $langcode,
      'languages' => $this->languages(),
      'status' => $status,
      // Whether the pending draft has been approved (review pipeline step).
      'approved' => $draft_values !== NULL && $this->approvalStore->isApproved(self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode)),
      // A fingerprint of the source's translatable strings, so the editor can
      // detect a concurrent source edit on its next autosave (see
      // ::saveDraft()).
      'sourceHash' => $this->sourceHash($source),
      'aiAvailable' => $this->aiAvailable(),
      'groups' => $this->richText->secureGroups($groups),
    ]);
  }

  /**
   * Saves target values as a langcode-keyed auto-save draft.
   */
  public function saveDraft(EntityInterface $entity, string $langcode, Request $request): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    $setup = $this->setupFor($entity);
    if ($setup['blocked']) {
      return $this->translatabilitySetupError($entity);
    }
    $body = \json_decode($request->getContent(), TRUE);
    $values = \is_array($body['values'] ?? NULL) ? $body['values'] : [];

    $stored = $this->loadUnchanged($entity);
    // Access is checked against the target translation (seeded from source when
    // it does not yet exist). We do NOT persist this entity — only the values
    // map.
    $translation = $stored->hasTranslation($langcode)
      ? $stored->getTranslation($langcode)
      : $stored->addTranslation($langcode, $stored->toArray());
    if (!$translation->access('update')) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }

    // Persist the translator's target text in this module's own draft store.
    // The page, its structure, and every other translation are untouched until
    // publish — and the draft is invisible to Canvas's publish workflow. Only
    // the editor's string keys are kept — minus non-translatable (excluded)
    // fields, which can never be written; structure/fallback are applied at
    // read and publish time (see ::getTranslation() and
    // ::applyDraftToTarget()).
    $excluded = $setup['fields'];
    $simple = \array_diff(self::simpleFields($stored), $excluded);
    $trees = \array_diff($this->glue->treeFieldNames($stored), $excluded);
    $values = \array_filter(
      $values,
      static fn($v, $k): bool => \is_string($v)
        && (\in_array($k, $simple, TRUE) || \in_array(\strstr((string) $k, '.', TRUE), $trees, TRUE)),
      \ARRAY_FILTER_USE_BOTH,
    );
    $key = self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode);
    // A rich-text row in a format the user may not use stays as it is, as in
    // core's own forms.
    $source = $stored->getUntranslated();
    $current = [];
    $draft_values = $this->draftStore->get($key);
    $stored_strings = $stored->hasTranslation($langcode) ? $this->stringsByKey($translation) : [];
    foreach ($this->stringsByKey($source) as $row_key => $source_text) {
      $current[$row_key] = self::targetText($row_key, $draft_values, $stored_strings[$row_key] ?? '', $source_text);
    }
    $values = $this->richText->lockValues($values, $this->formatsByKey($source), $current);
    $this->draftStore->set($key, $values);
    // Editing a draft invalidates any prior approval — it must be reviewed
    // again.
    $this->approvalStore->clear($key);

    // Concurrent-edit detection: the editor sends the source fingerprint it
    // loaded with; if the source changed in Canvas since then, tell it to
    // refetch and review (see editor's autosave handler). No server-side state
    // — the basis travels with the request.
    $base = \is_string($body['baseSourceHash'] ?? NULL) ? $body['baseSourceHash'] : NULL;
    $source_hash = $this->sourceHash($stored->getUntranslated());

    return new JsonResponse([
      'savedKey' => $key,
      'dataHash' => \hash('xxh64', (string) \json_encode($values)),
      'entityType' => $stored->getEntityTypeId(),
      'entityId' => (int) $stored->id(),
      'status' => $this->singleStatus($stored, $langcode),
      'sourceChanged' => $base !== NULL && $base !== $source_hash,
      'sourceHash' => $source_hash,
    ]);
  }

  /**
   * Discards the draft for one page + target language.
   */
  public function discardDraft(EntityInterface $entity, string $langcode): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    $stored = $this->loadUnchanged($entity);
    $probe = $stored->hasTranslation($langcode)
      ? $stored->getTranslation($langcode)
      : $stored->addTranslation($langcode, $stored->toArray());
    if (!$probe->access('update')) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }
    $key = self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode);
    if (!$this->draftStore->has($key)) {
      return new JsonResponse(['error' => 'No draft to discard.'], Response::HTTP_NOT_FOUND);
    }
    $this->draftStore->delete($key);
    $this->approvalStore->clear($key);
    return new JsonResponse(['status' => $this->singleStatus($stored, $langcode)]);
  }

  /**
   * Marks a pending draft approved (the middle step before batch publish).
   *
   * Approval is per-draft review state: a reviewer has read the diff and judged
   * the draft ready. It is cleared automatically when the draft changes, is
   * discarded, or is published, so an approval always refers to the exact draft
   * that was reviewed.
   */
  public function approve(EntityInterface $entity, string $langcode): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    $stored = $this->loadUnchanged($entity);
    if (!self::canUpdateTarget($stored, $langcode)) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }
    $key = self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode);
    if (!$this->draftStore->has($key)) {
      return new JsonResponse(['error' => 'There is no draft to approve.'], Response::HTTP_BAD_REQUEST);
    }
    $this->approvalStore->approve($key);
    return new JsonResponse(['approved' => TRUE, 'status' => $this->singleStatus($stored, $langcode)]);
  }

  /**
   * Withdraws approval for a pending draft (no-op when not approved).
   */
  public function unapprove(EntityInterface $entity, string $langcode): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    $stored = $this->loadUnchanged($entity);
    if (!self::canUpdateTarget($stored, $langcode)) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }
    $this->approvalStore->clear(self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode));
    return new JsonResponse(['approved' => FALSE, 'status' => $this->singleStatus($stored, $langcode)]);
  }

  /**
   * Publishes the draft translation as a new revision.
   *
   * Unlike Canvas's auto-save publish endpoint, this writes the translated
   * field values onto the target translation *unconditionally* — it does not
   * diff them against the source. That diff is wrong for translations: a value
   * that legitimately equals the source (e.g. after "copy source", or an
   * untranslated brand name) would otherwise be treated as "no change" and the
   * translation would publish empty. Non-translatable fields stay shared with
   * the source, so the symmetric-translation constraint is satisfied.
   *
   * UPSTREAM(canvas): publish() / publishBatch() / applyDraftToTarget() /
   * prepareNewRevision() reimplement Canvas's auto-save publish (revision
   * creation, validation, batch transaction, draft cleanup).
   *
   * PARTIALLY ADDRESSED, STILL BLOCKED as of #3591596 (ADR #13): Canvas now has
   * a native translation publish (ApiAutoSaveController::post() →
   * applyAutoSaveTranslationSnapshots()). It diffs the draft against the stored
   * *target* translation — not the source — so the original blocker
   * (source-equal values dropped on an EXISTING translation) is gone. Three new
   * blockers keep us off it:
   *   1. New-translation copy-source regresses. For a not-yet-existing
   *      translation it diffs the snapshot against the default (source), so
   *      source-equal fields are skipped and a brand-new "copy source"
   *      translation publishes empty — exactly what our unconditional write
   *      avoids. @see CanvasTranslateWorkflowTest::testCopySourcePublishesNonEmptyTranslation
   *   2. Sibling grouping. Canvas now forces every pending translation of an
   *      entity to publish together (includeSiblingTranslationAutoSaves); our
   *      per-language publish() / publishBatch() publish languages
   *      independently.
   *   3. It reconciles only the edited translation's component version on
   *      publish, assuming the editor flow already propagated the rest.
   *   Minimal Canvas change: a "translation publish" mode that (a) writes the
   *   stored draft onto the target WITHOUT the source diff even when the target
   *   is new, and (b) allows publishing a single language. Then these methods
   *   collapse into a call to Canvas's publisher. Net here: ~−150 lines.
   */
  public function publish(EntityInterface $entity, string $langcode): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    if (($error = $this->translatabilitySetupError($entity)) !== NULL) {
      return $error;
    }
    $stored = $this->loadUnchanged($entity);
    $target = self::resolveTarget($stored, $langcode);
    if (!$target->access('update')) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }
    if (!$this->applyDraftToTarget($stored, $target)) {
      return new JsonResponse(['error' => 'No draft to publish.'], Response::HTTP_NOT_FOUND);
    }
    $this->prepareNewRevision($stored);

    $violations = $stored->validate();
    if ($violations->count() > 0) {
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = (string) $violation->getMessage();
      }
      return new JsonResponse(['error' => 'The translation could not be published.', 'details' => $messages], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
    // Save in a transaction so a mid-save failure rolls back cleanly instead of
    // leaving a partial revision (matches ::publishBatch()).
    $transaction = $this->database->startTransaction();
    try {
      $stored->save();
      $transaction->commitOrRelease();
    }
    catch (\Exception $e) {
      $transaction->rollBack();
      return new JsonResponse(['error' => 'The translation could not be published.', 'details' => [$e->getMessage()]], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
    $key = self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode);
    $this->draftStore->delete($key);
    $this->approvalStore->clear($key);
    $this->markInSync($stored, $langcode);

    return new JsonResponse(['status' => $this->singleStatus($stored, $langcode)]);
  }

  /**
   * Marks an outdated translation reviewed without rewriting its values.
   *
   * "Mark as reviewed" — the translator judged the existing translation still
   * valid for the changed source. Unlike ::publish() there is no draft to
   * apply; we only flip content_translation_outdated to FALSE and cut a new
   * default revision. That revision becomes the next ::baselineSource() anchor,
   * so a later source edit measures "what changed" from now, not from the last
   * content publish. Outside pages only the Canvas sync record is updated.
   */
  public function markReviewed(EntityInterface $entity, string $langcode): JsonResponse {
    if (($error = $this->unsupportedError($entity)) !== NULL) {
      return $error;
    }
    \assert($entity instanceof ContentEntityInterface);
    if (($error = $this->validateLangcode($langcode, $entity)) !== NULL) {
      return $error;
    }
    $stored = $this->loadUnchanged($entity);
    if (!$stored->hasTranslation($langcode)) {
      return new JsonResponse(['error' => 'There is no translation to mark as reviewed.'], Response::HTTP_NOT_FOUND);
    }
    $target = $stored->getTranslation($langcode);
    if (!$target->access('update')) {
      return new JsonResponse(['error' => 'You do not have permission to translate this content.'], Response::HTTP_FORBIDDEN);
    }
    // Outside pages only the sync record changes: core's flag stays the
    // editor's reminder about the other fields, and nothing is saved.
    if (CanvasSyncStore::applies($stored->getEntityTypeId())) {
      $this->markInSync($stored, $langcode);
      return new JsonResponse(['status' => $this->singleStatus($stored, $langcode)]);
    }
    // Nothing to clear (e.g. translatability not enabled) — report current
    // state.
    if (!$target->hasField('content_translation_outdated')) {
      return new JsonResponse(['status' => $this->singleStatus($stored, $langcode)]);
    }
    $target->set('content_translation_outdated', FALSE);
    $this->prepareNewRevision($stored);

    $violations = $stored->validate();
    if ($violations->count() > 0) {
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = (string) $violation->getMessage();
      }
      return new JsonResponse(['error' => 'The translation could not be saved.', 'details' => $messages], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
    $transaction = $this->database->startTransaction();
    try {
      $stored->save();
      $transaction->commitOrRelease();
    }
    catch (\Exception $e) {
      $transaction->rollBack();
      return new JsonResponse(['error' => 'The translation could not be saved.', 'details' => [$e->getMessage()]], Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    return new JsonResponse(['status' => $this->singleStatus($stored, $langcode)]);
  }

  /**
   * Publishes a reviewed set of drafts in one all-or-nothing operation.
   *
   * Mirrors Canvas's "publish all" (see ApiAutoSaveController::post): every
   * requested draft is applied and validated first; if any fails, nothing is
   * saved. Items are grouped by page so multiple languages of one page produce
   * a single new revision. Reuses the same source-safe per-language logic as
   * ::publish().
   *
   * Body: `{ "items": [ { "type": "<entity type>", "id": <id>, "langcode":
   * "<lc>" }, ... ] }`; `type` defaults to canvas_page.
   *
   * @see \Drupal\canvas\Controller\ApiAutoSaveController::post()
   */
  public function publishBatch(Request $request): JsonResponse {
    $body = \json_decode($request->getContent(), TRUE);
    $items = \is_array($body['items'] ?? NULL) ? $body['items'] : [];

    // Group requested langcodes by entity (deduplicated).
    $by_entity = [];
    foreach ($items as $item) {
      $type = (string) ($item['type'] ?? Page::ENTITY_TYPE_ID);
      $id = (int) ($item['id'] ?? 0);
      $langcode = (string) ($item['langcode'] ?? '');
      if ($id > 0 && $langcode !== '') {
        $by_entity["$type:$id"]['type'] = $type;
        $by_entity["$type:$id"]['id'] = $id;
        $by_entity["$type:$id"]['langcodes'][$langcode] = TRUE;
      }
    }
    if ($by_entity === []) {
      return new JsonResponse(['error' => 'No items to publish.'], Response::HTTP_BAD_REQUEST);
    }

    $tree_types = $this->glue->treeBundles();
    $known_languages = $this->languageManager->getLanguages();
    // Prepared, validated entities keyed by "type:id": ['stored' => entity,
    // 'targets' => [lc => target]].
    $prepared = [];
    $errors = [];
    foreach ($by_entity as $entity_key => ['type' => $type, 'id' => $id, 'langcodes' => $langcodes]) {
      $stored = isset($tree_types[$type]) ? $this->entityTypeManager->getStorage($type)->loadUnchanged($id) : NULL;
      if (!$stored instanceof ContentEntityInterface || $this->glue->treeFieldNames($stored) === []) {
        foreach (\array_keys($langcodes) as $langcode) {
          $errors[] = ['type' => $type, 'id' => $id, 'langcode' => $langcode, 'detail' => 'Not found.'];
        }
        continue;
      }
      // Translation not enabled at all: refuse the whole batch.
      if (($error = $this->translatabilitySetupError($stored)) !== NULL) {
        return $error;
      }
      $source_langcode = $stored->getUntranslated()->language()->getId();
      $targets = [];
      foreach (\array_keys($langcodes) as $langcode) {
        if (!\array_key_exists($langcode, $known_languages) || $langcode === $source_langcode) {
          $errors[] = [
            'type' => $type,
            'id' => $id,
            'langcode' => $langcode,
            'detail' => 'Cannot publish this language.',
          ];
          continue;
        }
        $target = self::resolveTarget($stored, $langcode);
        if (!$target->access('update')) {
          $errors[] = [
            'type' => $type,
            'id' => $id,
            'langcode' => $langcode,
            'detail' => 'You do not have permission to translate this content.',
          ];
          continue;
        }
        if (!$this->applyDraftToTarget($stored, $target)) {
          $errors[] = ['type' => $type, 'id' => $id, 'langcode' => $langcode, 'detail' => 'No draft to publish.'];
          continue;
        }
        $targets[$langcode] = $target;
      }
      if ($targets !== []) {
        $this->prepareNewRevision($stored);
        $prepared[$entity_key] = ['stored' => $stored, 'targets' => $targets];
      }
    }

    // Validate every prepared page before saving any (all-or-nothing).
    foreach ($prepared as ['stored' => $stored]) {
      $violations = $stored->validate();
      foreach ($violations as $violation) {
        $errors[] = [
          'type' => $stored->getEntityTypeId(),
          'id' => (int) $stored->id(),
          'detail' => (string) $violation->getMessage(),
        ];
      }
    }
    if ($errors !== []) {
      return new JsonResponse(['error' => 'No translations were published.', 'details' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    // Save all pages in one transaction; roll back on any failure.
    $transaction = $this->database->startTransaction();
    try {
      foreach ($prepared as ['stored' => $stored]) {
        $stored->save();
      }
      $transaction->commitOrRelease();
    }
    catch (\Exception $e) {
      $transaction->rollBack();
      return new JsonResponse([
        'error' => 'The translations could not be published.',
        'details' => [['detail' => $e->getMessage()]],
      ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    // Clear the published drafts only after a successful save.
    foreach ($prepared as ['stored' => $stored, 'targets' => $targets]) {
      foreach (\array_keys($targets) as $langcode) {
        $batch_key = self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode);
        $this->draftStore->delete($batch_key);
        $this->approvalStore->clear($batch_key);
        $this->markInSync($stored, $langcode);
      }
    }

    $results = [];
    foreach ($prepared as ['stored' => $stored, 'targets' => $targets]) {
      foreach (\array_keys($targets) as $langcode) {
        $results[] = [
          'type' => $stored->getEntityTypeId(),
          'id' => (int) $stored->id(),
          'langcode' => $langcode,
          'status' => $this->singleStatus($stored, $langcode),
        ];
      }
    }
    return new JsonResponse(['published' => \count($results), 'items' => $results]);
  }

  /**
   * Resolves (loading or seeding from source) one translation of a page.
   *
   * A new translation is seeded from the source so untranslated props keep
   * their source value (the no-data-loss invariant).
   */
  private static function resolveTarget(ContentEntityInterface $stored, string $langcode): ContentEntityInterface {
    return $stored->hasTranslation($langcode)
      ? $stored->getTranslation($langcode)
      : $stored->addTranslation($langcode, $stored->toArray());
  }

  /**
   * Whether the current user may update one translation of an entity.
   *
   * Update access can differ per translation (a node's author is per
   * translation, and node grants are per language), so this checks the
   * target, not the source or the negotiated translation. A missing
   * translation is checked as ::resolveTarget() would seed it, on a copy, so
   * $entity does not gain a translation.
   */
  public static function canUpdateTarget(ContentEntityInterface $entity, string $langcode): bool {
    $entity = $entity->getUntranslated();
    return self::resolveTarget($entity->hasTranslation($langcode) ? $entity : clone $entity, $langcode)->access('update');
  }

  /**
   * Applies a stored draft's translated text onto the target translation.
   *
   * Writes the draft's non-empty values onto the **current** stored structure
   * of $target (seeded from source for a new translation, loaded from storage
   * for an existing one). Applying onto current structure — rather than copying
   * a stored snapshot's whole component tree — preserves a structural change
   * (e.g. a component version update) published since the draft was saved.
   *
   * Only non-empty translatable values are written, with no diff against the
   * source: a value that legitimately equals the source (after "copy source",
   * or an untranslated brand name) is still written, so the translation never
   * publishes empty. Untranslated props keep their source-seeded value; the
   * structural and non-translatable columns stay shared with the source,
   * satisfying the symmetric-translation constraint.
   *
   * Mutates $target in place; does not set revision metadata or save (the
   * caller does that once per page, so multiple languages share a single
   * revision).
   *
   * @return bool
   *   TRUE if a draft was applied; FALSE if there is no draft to publish.
   */
  private function applyDraftToTarget(ContentEntityInterface $stored, ContentEntityInterface $target): bool {
    $values = $this->draftStore->get(self::draftKey($stored->getEntityTypeId(), $stored->id(), $target->language()->getId()));
    if ($values === NULL) {
      return FALSE;
    }
    // Never write a non-translatable field: its storage is shared with the
    // source language, so the write would overwrite the original page. Such
    // fields are excluded from the editor and stripped from drafts upstream;
    // this is the last line of defense at the write site.
    foreach (self::simpleFields($target) as $field_name) {
      if (($values[$field_name] ?? '') !== ''
        && $target->hasField($field_name)
        && $target->getFieldDefinition($field_name)->isTranslatable()) {
        $target->set($field_name, $values[$field_name]);
      }
    }
    foreach ($this->glue->treeFieldNames($target) as $tree) {
      if ($target->get($tree)->getFieldDefinition()->isTranslatable()) {
        $this->glue->applyValuesToComponents($values, $target->get($tree));
      }
    }

    // A page translation goes live on publish. Any other entity's translation
    // keeps the published state its editor set through core. A new one starts
    // unpublished: its title and other fields are still the source's until the
    // editor translates them through core.
    if ($target->getEntityTypeId() === Page::ENTITY_TYPE_ID) {
      if ($target instanceof EntityPublishedInterface) {
        $target->setPublished();
      }
    }
    elseif ($target->isNewTranslation()) {
      $this->contentTranslationManager->getTranslationMetadata($target)->setPublished(FALSE);
    }
    // A page translation is now in sync with the source. Elsewhere core's flag
    // also covers fields translated through core, so it is left alone; the
    // Canvas sync record is updated after the save (see ::markInSync()).
    if (!CanvasSyncStore::applies($target->getEntityTypeId()) && $target->hasField('content_translation_outdated')) {
      $target->set('content_translation_outdated', FALSE);
    }
    if ($target->hasField('content_translation_source')) {
      $source = $target->get('content_translation_source');
      // A translation seeded from the source (addTranslation) copies the
      // source's content_translation_source, which defaults to `und` (a real
      // value), so isEmpty() is FALSE. Treat that `und` sentinel as "not yet
      // set".
      if ($source->isEmpty() || $source->value === LanguageInterface::LANGCODE_NOT_SPECIFIED) {
        $target->set('content_translation_source', $stored->getUntranslated()->language()->getId());
      }
    }
    return TRUE;
  }

  /**
   * Records that a translation's Canvas strings match the saved source.
   *
   * No-op for pages, which use core's outdated flag.
   */
  private function markInSync(ContentEntityInterface $stored, string $langcode): void {
    if (CanvasSyncStore::applies($stored->getEntityTypeId())) {
      $this->syncStore->markInSync(
        self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode),
        $this->stringsByKey($stored->getUntranslated()),
      );
    }
  }

  /**
   * Flags the stored page for a new default revision attributed to the user.
   */
  private function prepareNewRevision(ContentEntityInterface $stored): void {
    $stored->setNewRevision(TRUE);
    $stored->isDefaultRevision(TRUE);
    if ($revision_user = $stored->getEntityType()->getRevisionMetadataKey('revision_user')) {
      $stored->set($revision_user, $this->currentUser->id());
    }
  }

  /**
   * Returns the side-by-side field list for one config entity + language.
   *
   * Config "translations" are language config overrides, not entity
   * translations, so this reads the active config as the source and the `fr`
   * (etc.) override as the target.
   */
  public function getConfigTranslation(string $type, string $id, string $langcode): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    $groups = $this->configGlue->groups($entity, $langcode);
    // Whether the pending draft has been approved (review pipeline step).
    $approved = $this->configGlue->hasDraft($entity, $langcode)
      && $this->approvalStore->isApproved(self::configApprovalKey($entity, $langcode));
    return new JsonResponse([
      'kind' => 'config',
      'type' => $type,
      'id' => (string) $entity->id(),
      'label' => (string) $entity->label(),
      'sourceLangcode' => $entity->language()->getId(),
      'targetLangcode' => $langcode,
      'languages' => $this->languages(),
      'status' => $this->singleConfigStatus($entity, $langcode),
      'approved' => $approved,
      // Fingerprint of the source config's translatable strings, so the editor
      // can detect a concurrent source edit on its next autosave.
      'sourceHash' => $this->configGlue->sourceHash($entity),
      'aiAvailable' => $this->aiAvailable(),
      'groups' => $this->richText->secureGroups($groups),
    ]);
  }

  /**
   * Writes posted target strings into the language override.
   *
   * There is no autosave/draft layer for config in v1: a save writes straight
   * into the language override, and publish is a confirmation no-op. Writing a
   * target string changes only the override; the active (source) config is
   * untouched.
   */
  public function saveConfigTranslation(string $type, string $id, string $langcode, Request $request): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    $body = \json_decode($request->getContent(), TRUE);
    $values = \is_array($body['values'] ?? NULL) ? $body['values'] : [];
    // A rich-text row in a format the user may not use stays as it is, as in
    // core's own forms.
    $rows = \array_merge(...\array_column($this->configGlue->groups($entity, $langcode), 'rows'));
    $values = $this->richText->lockValues($values, \array_column($rows, 'format', 'key'), \array_column($rows, 'target', 'key'));
    $this->configGlue->save($entity, $langcode, $values);
    // Editing a draft invalidates any prior approval — it must be reviewed
    // again.
    $this->approvalStore->clear(self::configApprovalKey($entity, $langcode));
    $base = \is_string($body['baseSourceHash'] ?? NULL) ? $body['baseSourceHash'] : NULL;
    $source_hash = $this->configGlue->sourceHash($entity);
    return new JsonResponse([
      'entityType' => $type,
      'entityId' => (string) $entity->id(),
      'status' => $this->singleConfigStatus($entity, $langcode),
      'sourceChanged' => $base !== NULL && $base !== $source_hash,
      'sourceHash' => $source_hash,
    ]);
  }

  /**
   * Discards a config translation draft (or removes the translation).
   *
   * Mirrors content's discardDraft: a pending draft is dropped, reverting to
   * the last published state. When nothing is pending, the published override
   * itself is removed.
   */
  public function discardConfigTranslation(string $type, string $id, string $langcode): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    if (!$this->configGlue->hasDraft($entity, $langcode) && !$this->configGlue->hasOverride($entity, $langcode)) {
      return new JsonResponse(['error' => 'No translation to discard.'], Response::HTTP_NOT_FOUND);
    }
    $this->configGlue->discard($entity, $langcode);
    $this->approvalStore->clear(self::configApprovalKey($entity, $langcode));
    return new JsonResponse(['status' => $this->singleConfigStatus($entity, $langcode)]);
  }

  /**
   * Publishes a config translation.
   *
   * Flushes the staged draft to the live override. Any posted values are
   * staged first (so an explicit publish carries the latest edits), then the
   * draft is published. Canvas's batch publish endpoint cannot flush a
   * translation-only override, so this drives the single-override publish.
   *
   * @see \Drupal\canvas_translate\Service\ConfigTranslatableGlue::publish()
   */
  public function publishConfigTranslation(string $type, string $id, string $langcode, Request $request): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    $body = \json_decode($request->getContent(), TRUE);
    $values = \is_array($body['values'] ?? NULL) ? $body['values'] : [];
    if ($values !== []) {
      $this->configGlue->save($entity, $langcode, $values);
    }
    $this->configGlue->publish($entity, $langcode);
    $this->approvalStore->clear(self::configApprovalKey($entity, $langcode));
    return new JsonResponse(['status' => $this->singleConfigStatus($entity, $langcode)]);
  }

  /**
   * Marks a pending config translation draft approved.
   *
   * The config twin of ::approve(); see it for the approval lifecycle.
   */
  public function approveConfig(string $type, string $id, string $langcode): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    if (!$this->configGlue->hasDraft($entity, $langcode)) {
      return new JsonResponse(['error' => 'There is no draft to approve.'], Response::HTTP_BAD_REQUEST);
    }
    $this->approvalStore->approve(self::configApprovalKey($entity, $langcode));
    return new JsonResponse(['approved' => TRUE, 'status' => $this->singleConfigStatus($entity, $langcode)]);
  }

  /**
   * Withdraws approval for a pending config translation draft.
   */
  public function unapproveConfig(string $type, string $id, string $langcode): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    $this->approvalStore->clear(self::configApprovalKey($entity, $langcode));
    return new JsonResponse(['approved' => FALSE, 'status' => $this->singleConfigStatus($entity, $langcode)]);
  }

  /**
   * The approval-store key for a config translation.
   *
   * Aligned with its draft key.
   */
  private static function configApprovalKey(ComponentTreeConfigEntityBase $entity, string $langcode): string {
    return TranslationDraftStore::key($entity->getConfigDependencyName(), $langcode);
  }

  /**
   * Marks a config override reviewed: clears outdated without rewriting it.
   *
   * The config twin of ::markReviewed() — the translator judged the existing
   * override still valid for the changed source. Advances the staleness
   * baseline to the current source; the live override is untouched.
   */
  public function markConfigReviewed(string $type, string $id, string $langcode): JsonResponse {
    [$entity, $error] = $this->loadConfigEntity($type, $id, $langcode);
    if ($error !== NULL) {
      return $error;
    }
    \assert($entity instanceof ComponentTreeConfigEntityBase);
    $this->configGlue->markReviewed($entity, $langcode);
    return new JsonResponse(['status' => $this->singleConfigStatus($entity, $langcode)]);
  }

  /**
   * Loads + access-checks a translatable config entity for the given type.
   *
   * @return array{0: ?ComponentTreeConfigEntityBase, 1: ?\Symfony\Component\HttpFoundation\JsonResponse}
   *   A tuple of [entity, error]; exactly one is non-NULL.
   */
  private function loadConfigEntity(string $type, string $id, string $langcode): array {
    if (!\in_array($type, self::CONFIG_TYPES, TRUE)) {
      return [NULL, new JsonResponse(['error' => 'Unknown config type.'], Response::HTTP_NOT_FOUND)];
    }
    if (!\array_key_exists($langcode, $this->languageManager->getLanguages())) {
      return [NULL, new JsonResponse(['error' => 'Unknown language.'], Response::HTTP_BAD_REQUEST)];
    }
    $storage = $this->entityTypeManager->getStorage($type);
    \assert($storage instanceof ConfigEntityStorageInterface);
    $entity = $storage->loadOverrideFree($id);
    if (!$entity instanceof ComponentTreeConfigEntityBase) {
      return [NULL, new JsonResponse(['error' => 'Not found.'], Response::HTTP_NOT_FOUND)];
    }
    if ($langcode === $entity->language()->getId()) {
      $message = 'Cannot translate the source language. Edit the layout in the Canvas editor instead.';
      return [NULL, new JsonResponse(['error' => $message], Response::HTTP_BAD_REQUEST)];
    }
    if (!$entity->access('update')) {
      $message = 'You do not have permission to translate this layout.';
      return [NULL, new JsonResponse(['error' => $message], Response::HTTP_FORBIDDEN)];
    }
    return [$entity, NULL];
  }

  /**
   * Computes the single-language status string for a config entity.
   */
  private function singleConfigStatus(ComponentTreeConfigEntityBase $entity, string $langcode): string {
    if ($this->configGlue->hasDraft($entity, $langcode)) {
      return TranslationStatus::DRAFT;
    }
    if (!$this->configGlue->hasOverride($entity, $langcode)) {
      return TranslationStatus::NOT_TRANSLATED;
    }
    return $this->configGlue->isOutdated($entity, $langcode)
      ? TranslationStatus::OUTDATED
      : TranslationStatus::UP_TO_DATE;
  }

  /**
   * Loads a fresh, unchanged copy of the entity (ignores auto-save state).
   */
  private function loadUnchanged(ContentEntityInterface $entity): ContentEntityInterface {
    $stored = $this->entityTypeManager->getStorage($entity->getEntityTypeId())->loadUnchanged($entity->id());
    \assert($stored instanceof ContentEntityInterface);
    return $stored;
  }

  /**
   * The source as it was when a translation was last published.
   *
   * Pages only (see ::changedSourceStrings()). Publishing a translation writes
   * content_translation_outdated = FALSE on the target (see
   * ::applyDraftToTarget()); a later source edit writes TRUE (see
   * OutdatedFlagHooks). content_translation_outdated is revisionable, so the
   * most recent revision whose target translation has it FALSE holds the source
   * exactly as the translator last saw it. Diffing that against the current
   * source yields the per-field "what changed".
   *
   * (Until Canvas's symmetric translation landed we keyed off
   * isRevisionTranslationAffected(), but a source-only component edit now marks
   * EVERY translation's revision affected — synchronizing the shared
   * non-translatable columns — so that flag no longer isolates the last
   * publish.)
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|null
   *   The default (source) translation of that revision, or NULL if the
   *   translation has never been published (no in-sync revision).
   */
  private function baselineSource(ContentEntityInterface $stored, string $langcode): ?ContentEntityInterface {
    $type = $stored->getEntityType();
    if (!$type->isRevisionable()) {
      return NULL;
    }
    $storage = $this->entityTypeManager->getStorage($stored->getEntityTypeId());
    $revision_ids = $storage->getQuery()
      ->allRevisions()
      ->condition($type->getKey('id'), $stored->id())
      ->sort($type->getKey('revision'), 'DESC')
      ->accessCheck(FALSE)
      ->execute();
    foreach (\array_keys($revision_ids) as $revision_id) {
      $revision = $storage->loadRevision($revision_id);
      if (!$revision instanceof ContentEntityInterface || !$revision->hasTranslation($langcode)) {
        continue;
      }
      $translation = $revision->getTranslation($langcode);
      if ($translation->hasField('content_translation_outdated') && !$translation->get('content_translation_outdated')->value) {
        return $revision->getUntranslated();
      }
    }
    return NULL;
  }

  /**
   * The source strings that changed since the translation was last published.
   *
   * Diffs the current source against ::baselineSource() (the source as it was
   * at the translation's last publish). Callers guard on outdated status; for
   * an in-sync or never-published translation the baseline is the current
   * source or NULL, so this returns an empty map either way.
   *
   * @return array<string, string>
   *   Keyed by the editor's dotted row key; the value is the prior source text.
   *   Only keys whose source actually changed are present.
   */
  private function changedSourceStrings(ContentEntityInterface $stored, string $langcode): array {
    if (CanvasSyncStore::applies($stored->getEntityTypeId())) {
      // Outside pages, the sync record holds the source strings of the last
      // publish or "mark as reviewed".
      $prev = $this->syncStore->get(self::draftKey($stored->getEntityTypeId(), $stored->id(), $langcode))['source'] ?? NULL;
      if ($prev === NULL) {
        return [];
      }
    }
    else {
      $baseline = $this->baselineSource($stored, $langcode);
      if ($baseline === NULL) {
        return [];
      }
      $prev = $this->stringsByKey($baseline);
    }
    $now = $this->stringsByKey($stored->getUntranslated());
    return \array_filter($prev, static fn($v, $k): bool => ($now[$k] ?? '') !== $v, \ARRAY_FILTER_USE_BOTH);
  }

  /**
   * Recomputes status for a single language (post-save / post-discard).
   */
  private function singleStatus(ContentEntityInterface $entity, string $langcode): string {
    $fresh = $this->loadUnchanged($entity);
    return $this->translationStatus->forEntity($fresh, $this->translationStatus->loadDraftKeys())[$langcode]['status'];
  }

  /**
   * Whether an item passes the dashboard status filter.
   *
   * With no status filter, everything passes. With a language + status, that
   * language's status must match. With a status but no language (the UI allows
   * this), the item passes when ANY non-source language has that status.
   *
   * @param array<string, array{status: string}> $translations
   *   Per-language status entries, keyed by langcode.
   * @param string $source_langcode
   *   The item's source language, skipped when matching any language.
   * @param string $filter_langcode
   *   The language filter, or '' for any language.
   * @param string $filter_status
   *   The status filter, or '' for any status.
   */
  private function matchesStatusFilter(array $translations, string $source_langcode, string $filter_langcode, string $filter_status): bool {
    if ($filter_status === '') {
      return TRUE;
    }
    if ($filter_langcode !== '') {
      $entry = $translations[$filter_langcode] ?? NULL;
      return $entry !== NULL && $entry['status'] === $filter_status;
    }
    foreach ($translations as $langcode => $entry) {
      if ($langcode !== $source_langcode && $entry['status'] === $filter_status) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Rejects the source langcode and unknown languages.
   */
  private function validateLangcode(string $langcode, ContentEntityInterface $entity): ?JsonResponse {
    if (!\array_key_exists($langcode, $this->languageManager->getLanguages())) {
      return new JsonResponse(['error' => 'Unknown language.'], Response::HTTP_BAD_REQUEST);
    }
    if ($langcode === $entity->getUntranslated()->language()->getId()) {
      return new JsonResponse(['error' => 'Cannot translate the source language. Edit the page in the Canvas editor instead.'], Response::HTTP_BAD_REQUEST);
    }
    return NULL;
  }

  /**
   * Adds a completeness `percent` to each per-language status entry.
   *
   * The percentage is filled target strings divided by source strings.
   */
  private function addPercentages(ContentEntityInterface $entity, array &$translations): void {
    $source = $entity->getUntranslated();
    // Only strings that actually have source content count toward completeness;
    // an empty source field has nothing to translate.
    $source_strings = \array_filter($this->stringsByKey($source), static fn(string $v): bool => $v !== '');
    $total = \count($source_strings);
    $source_langcode = $source->language()->getId();
    foreach ($translations as $langcode => &$state) {
      if ($langcode === $source_langcode) {
        $state['percent'] = 100;
      }
      elseif (!$entity->hasTranslation($langcode)) {
        $state['percent'] = 0;
      }
      else {
        $target_strings = $this->stringsByKey($entity->getTranslation($langcode));
        $filled = 0;
        foreach ($source_strings as $key => $source_value) {
          $target_value = $target_strings[$key] ?? '';
          // Translated = a non-empty target that differs from the source. A
          // target equal to the source is an untranslated (source-fallback)
          // prop.
          if ($target_value !== '' && $target_value !== $source_value) {
            $filled++;
          }
        }
        $state['percent'] = $total > 0 ? (int) \round($filled / $total * 100) : 100;
      }
    }
  }

  /**
   * Adds `changedStrings` to each per-language status entry.
   *
   * The count of source strings changed since the last publish, non-NULL only
   * for outdated languages.
   */
  private function addChangedCounts(ContentEntityInterface $entity, array &$translations): void {
    foreach ($translations as $langcode => &$state) {
      $state['changedStrings'] = ($state['status'] ?? NULL) === TranslationStatus::OUTDATED
        ? \count($this->changedSourceStrings($entity, $langcode))
        : NULL;
    }
  }

  /**
   * Flattens every translatable string of an entity to a key => text map.
   *
   * The keys match the dotted keys used by the editor and ::saveDraft(), so the
   * completeness denominator is exactly the set of rows shown in the editor.
   *
   * @return array<string, string>
   *   Source text, keyed by dotted key.
   */
  private function stringsByKey(ContentEntityInterface $entity): array {
    $strings = [];
    // Non-translatable fields are excluded from translation everywhere
    // (editor rows, drafts, publish), so keep them out of the denominator
    // too — completeness, the source hash, and outdated diffs all key off
    // this map and must match what the editor actually offers.
    foreach (self::simpleFields($entity) as $field_name) {
      if ($entity->hasField($field_name) && $entity->getFieldDefinition($field_name)->isTranslatable()) {
        $strings[$field_name] = self::normalizeText($entity->get($field_name)->value ?? '');
      }
    }
    foreach ($this->glue->treeFieldNames($entity) as $tree) {
      if (!$entity->get($tree)->getFieldDefinition()->isTranslatable()) {
        continue;
      }
      $data = $this->glue->extractTranslatableData($entity->get($tree));
      foreach (Element::children($data) as $delta) {
        $uuid = self::itemUuid($entity, $tree, $delta);
        foreach (self::flattenLeaves($data[$delta], []) as $found) {
          $key = TranslatableFieldGlue::rowKey($tree, $uuid, $found['path']);
          $strings[$key] = self::normalizeText($found['leaf']['#text'] ?? '');
        }
      }
    }
    return $strings;
  }

  /**
   * Each component-tree row's text format, keyed like ::stringsByKey().
   *
   * @return array<string, ?string>
   *   The text format machine name, or NULL for plain text.
   */
  private function formatsByKey(ContentEntityInterface $entity): array {
    $formats = [];
    foreach ($this->glue->treeFieldNames($entity) as $tree) {
      $data = $this->glue->extractTranslatableData($entity->get($tree));
      foreach (Element::children($data) as $delta) {
        $uuid = self::itemUuid($entity, $tree, $delta);
        foreach (self::flattenLeaves($data[$delta], []) as $found) {
          $formats[TranslatableFieldGlue::rowKey($tree, $uuid, $found['path'])] = $found['leaf']['#format'] ?? NULL;
        }
      }
    }
    return $formats;
  }

  /**
   * The UUID of one component in a tree field.
   */
  private static function itemUuid(ContentEntityInterface $entity, string $tree, int|string $delta): string {
    $item = $entity->get($tree)->get((int) $delta);
    \assert($item instanceof ComponentTreeItem);
    return (string) $item->getUuid();
  }

  /**
   * A stable fingerprint of an entity's translatable source strings.
   *
   * Same inputs OutdatedFlagHooks watches; used by the editor to detect a
   * concurrent source edit (see ::saveDraft()). ksort so key order never
   * perturbs the hash.
   */
  private function sourceHash(ContentEntityInterface $source): string {
    $strings = $this->stringsByKey($source);
    \ksort($strings);
    return \hash('xxh64', (string) \json_encode($strings));
  }

  /**
   * Whether the optional AI translation submodule is enabled.
   *
   * Checking module presence (not the `ai` service) keeps this module free of
   * any dependency on Drupal AI. The editor shows AI controls only when TRUE.
   */
  private function aiAvailable(): bool {
    return $this->moduleHandler->moduleExists('canvas_translate_ai');
  }

  /**
   * The site's languages, for the editor's language pickers.
   *
   * @return list<array{id: string, name: string, direction: string, isDefault: bool}>
   *   One entry per language.
   */
  private function languages(): array {
    $data = [];
    foreach ($this->languageManager->getLanguages() as $language) {
      $data[] = [
        'id' => $language->getId(),
        'name' => $language->getName(),
        'direction' => $language->getDirection(),
        'isDefault' => $language->isDefault(),
      ];
    }
    return $data;
  }

  /**
   * Recursively collects translatable leaves with their path.
   *
   * @return list<array{path: list<string|int>, leaf: array}>
   *   The leaves, in document order.
   */
  private static function flattenLeaves(array $node, array $path): array {
    if (($node['#translate'] ?? FALSE) === TRUE) {
      return [['path' => $path, 'leaf' => $node]];
    }
    $leaves = [];
    foreach (Element::children($node) as $key) {
      if (\is_array($node[$key])) {
        $leaves = \array_merge($leaves, self::flattenLeaves($node[$key], [...$path, $key]));
      }
    }
    return $leaves;
  }

  /**
   * Resolves a row's target text for the editor.
   *
   * When a draft exists, its stored value is authoritative (it already holds
   * the editor's post-fallback state). Otherwise the stored translation value
   * is used, with source fallback: a target equal to the source is an
   * untranslated prop and is shown empty.
   *
   * @param string $key
   *   The row's dotted key.
   * @param array<string, string>|null $draft_values
   *   The draft values map, or NULL when no draft exists.
   * @param string $stored_text
   *   The stored translation's value for this row.
   * @param string $source_text
   *   The source value for this row.
   *
   * @return string
   *   The target text to show in the editor.
   */
  private static function targetText(string $key, ?array $draft_values, string $stored_text, string $source_text): string {
    if ($draft_values !== NULL) {
      return (string) ($draft_values[$key] ?? '');
    }
    return $stored_text === $source_text ? '' : $stored_text;
  }

  /**
   * Casts a stored value to text, mapping the empty placeholder to "".
   */
  private static function normalizeText(mixed $text): string {
    if (!\is_scalar($text)) {
      return '';
    }
    $text = (string) $text;
    return $text === self::EMPTY_PLACEHOLDER ? '' : $text;
  }

}
