<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_translate\Kernel;

use Drupal\canvas\Entity\Component;
use Drupal\canvas\Entity\Page;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItemList;
use Drupal\canvas_translate\Controller\ApiTranslateController;
use Drupal\canvas_translate\Controller\PreviewController;
use Drupal\canvas_translate\Service\TranslationDraftStore;
use Drupal\canvas_translate\Service\TranslationStatus;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\content_translation\Traits\ContentTranslationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// cspell:ignore Bonjour Perdu Salut Titre

/**
 * Translating a node's own component tree (Canvas Override).
 *
 * A node bundle with a `component_tree` field carries a per-node layout. Its
 * component strings are translated in the workspace exactly like a page's:
 * listed, drafted in this module's store, published onto the current stored
 * structure, flagged outdated, and cleaned up on delete. Only the tree is
 * offered; the node's title stays with core content translation.
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(ApiTranslateController::class)]
#[Group('canvas')]
#[Group('canvas_translation')]
final class NodeComponentTreeTranslationTest extends CanvasKernelTestBase {

  use ContentTranslationTestTrait;
  use GenerateComponentConfigTrait;
  use UserCreationTrait;

  private const string UUID_A = '11111111-1111-4111-8111-111111111111';

  private const string UUID_B = '22222222-2222-4222-8222-222222222222';

  private const string TREE = 'field_canvas_layout';

  /**
   * The row key of the heading's text in the layout.
   */
  private const string TEXT_KEY = self::TREE . '.' . self::UUID_A . '.text';

  /**
   * A second tree field, as one exposed slot of a content template has.
   */
  private const string SLOT = 'field_canvas_slot';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    ...CanvasKernelTestBase::CANVAS_KERNEL_TEST_MINIMAL_MODULES,
    'canvas_test_sdc',
    'field',
    'node',
    'language',
    'content_translation',
    'canvas_translate',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['language', 'node']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => self::TREE,
      'type' => 'component_tree',
    ])->save();
    FieldConfig::create([
      'entity_type' => 'node',
      'bundle' => 'article',
      'field_name' => self::TREE,
      'label' => 'Canvas layout',
      'translatable' => TRUE,
    ])->save();
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => self::SLOT,
      'type' => 'component_tree',
    ])->save();
    FieldConfig::create([
      'entity_type' => 'node',
      'bundle' => 'article',
      'field_name' => self::SLOT,
      'label' => 'Slot',
      'translatable' => TRUE,
    ])->save();
    $this->enableContentTranslation('node', 'article');
    $this->generateComponentConfig();
    $this->setUpCurrentUser(permissions: [
      'access content',
      'edit any article content',
      'delete any article content',
      'translate any entity',
      'translate canvas content',
    ]);
  }

  /**
   * List, edit, draft, publish, outdated and delete for a node's own layout.
   */
  public function testNodeComponentTreeWorkflow(): void {
    $controller = ApiTranslateController::create($this->container);
    $drafts = $this->container->get(TranslationDraftStore::class);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $this->createNode();
    $id = (int) $node->id();

    // The node is listed, typed as a node, and not yet translated.
    $items = self::decode($controller->items(Request::create('/canvas-translate/api/items')));
    self::assertFalse($items['translationBlocked']);
    $item = self::findItem($items, 'node', $id);
    self::assertSame('content', $item['kind']);
    // The dashboard's Type column shows the content type.
    self::assertSame('Article', $item['typeLabel']);
    self::assertSame(TranslationStatus::NOT_TRANSLATED, $item['translations']['fr']['status']);

    // The per-entity overview filters by type + id.
    $overview = self::decode($controller->items(Request::create("/canvas-translate/api/items?type=node&id=$id")));
    self::assertCount(1, $overview['items']);

    // Only the tree's strings are offered — not the node title.
    $doc = self::decode($controller->getTranslation($node, 'fr'));
    self::assertSame('node', $doc['type']);
    $rows = self::allRows($doc);
    self::assertSame([self::TEXT_KEY], \array_keys($rows));
    self::assertSame('Hello', $rows[self::TEXT_KEY]['source']);

    // A draft lands in this module's store, keyed by entity type; a value for
    // the title is stripped.
    $save = self::decode($controller->saveDraft($node, 'fr', self::patch([
      'title' => 'Titre',
      self::TEXT_KEY => 'Bonjour',
    ])));
    self::assertSame("node:$id:fr", $save['savedKey']);
    self::assertSame('node', $save['entityType']);
    self::assertSame([self::TEXT_KEY => 'Bonjour'], $drafts->get("node:$id:fr"));

    // Publishing writes the tree onto the French translation only.
    $response = $controller->publish($storage->loadUnchanged($id), 'fr');
    self::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
    self::assertFalse($drafts->has("node:$id:fr"));
    $published = $storage->loadUnchanged($id);
    \assert($published instanceof Node);
    self::assertTrue($published->hasTranslation('fr'));
    $fr = $published->getTranslation('fr');
    self::assertSame('Bonjour', self::headingText($fr));
    // Source and the untouched title are unchanged.
    self::assertSame('Hello', self::headingText($published->getUntranslated()));
    self::assertSame('English article', $fr->label());
    self::assertSame(TranslationStatus::UP_TO_DATE, self::findItem(
      self::decode($controller->items(Request::create('/canvas-translate/api/items'))), 'node', $id,
    )['translations']['fr']['status']);

    // A source string change flags the translation outdated.
    $source = $storage->loadUnchanged($id);
    \assert($source instanceof Node);
    $list = $source->get(self::TREE);
    \assert($list instanceof ComponentTreeItemList);
    $heading = $list->getComponentTreeItemByUuid(self::UUID_A);
    \assert($heading instanceof ComponentTreeItem);
    $heading->setInput(['text' => 'Hello again', 'element' => 'h1']);
    $source->save();
    self::assertSame(TranslationStatus::OUTDATED, self::findItem(
      self::decode($controller->items(Request::create('/canvas-translate/api/items'))), 'node', $id,
    )['translations']['fr']['status']);

    // Deleting the node removes its open drafts.
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Salut']));
    self::assertTrue($drafts->has("node:$id:fr"));
    $storage->loadUnchanged($id)->delete();
    self::assertFalse($drafts->has("node:$id:fr"));
  }

  /**
   * Batch publish addresses content by entity type.
   */
  public function testBatchPublishNode(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $id = (int) $this->createNode()->id();
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));

    $request = Request::create('/canvas-translate/api/publish-batch', 'POST', content: (string) \json_encode([
      'items' => [['type' => 'node', 'id' => $id, 'langcode' => 'fr']],
    ]));
    $result = self::decode($controller->publishBatch($request));
    self::assertSame(1, $result['published']);
    self::assertSame('node', $result['items'][0]['type']);
    $published = $storage->loadUnchanged($id);
    \assert($published instanceof Node);
    self::assertSame('Bonjour', self::headingText($published->getTranslation('fr')));
  }

  /**
   * A bundle without content translation is not offered, and refuses.
   */
  public function testRefusesWhenNodeBundleTranslationDisabled(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $id = (int) $this->createNode()->id();

    $this->container->get('content_translation.manager')->setEnabled('node', 'article', FALSE);
    $this->container->get('entity_type.bundle.info')->clearCachedBundles();

    $items = self::decode($controller->items(Request::create('/canvas-translate/api/items')));
    self::assertSame([], \array_filter($items['items'], static fn (array $i): bool => $i['type'] === 'node'));
    // Pages are not translation-enabled in this test either: nothing works.
    self::assertTrue($items['translationBlocked']);

    $response = $controller->getTranslation($storage->loadUnchanged($id), 'fr');
    self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
    self::assertSame('translation_not_enabled', self::decode($response)['code']);
    self::assertSame(Response::HTTP_CONFLICT, $controller->publish($storage->loadUnchanged($id), 'fr')->getStatusCode());
  }

  /**
   * A node without a layout (every tree field empty) is not listed.
   */
  public function testNodeWithoutLayoutIsNotListed(): void {
    $controller = ApiTranslateController::create($this->container);
    $node = Node::create(['type' => 'article', 'title' => 'No layout']);
    $node->save();
    $items = self::decode($controller->items(Request::create('/canvas-translate/api/items')))['items'];
    self::assertSame([], \array_filter($items, static fn (array $i): bool => $i['type'] === 'node'));
  }

  /**
   * The content routes refuse entities without a component tree.
   */
  public function testUnsupportedEntityIsNotFound(): void {
    $user = $this->createUser();
    $response = ApiTranslateController::create($this->container)->getTranslation($user, 'fr');
    self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    $this->expectException(NotFoundHttpException::class);
    PreviewController::create($this->container)->preview($user, 'fr');
  }

  /**
   * Every tree field is translated; rows are namespaced by field name.
   *
   * With the first tree empty, the node is still listed for its second one.
   */
  public function testSeveralTreeFields(): void {
    $controller = ApiTranslateController::create($this->container);
    $drafts = $this->container->get(TranslationDraftStore::class);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $this->createNode(self::SLOT);
    $id = (int) $node->id();
    $key = self::SLOT . '.' . self::UUID_A . '.text';

    self::findItem(self::decode($controller->items(Request::create('/canvas-translate/api/items'))), 'node', $id);
    $rows = self::allRows(self::decode($controller->getTranslation($node, 'fr')));
    self::assertSame([$key], \array_keys($rows));

    // A key under the empty first tree has no component to write onto: it is
    // kept in the draft but publishing leaves that tree empty.
    $controller->saveDraft($node, 'fr', self::patch([self::TEXT_KEY => 'Nope', $key => 'Bonjour']));
    self::assertSame('Bonjour', $drafts->get("node:$id:fr")[$key]);
    $controller->publish($storage->loadUnchanged($id), 'fr');
    $published = $storage->loadUnchanged($id);
    \assert($published instanceof Node);
    self::assertSame('Bonjour', self::headingText($published->getTranslation('fr'), self::SLOT));
    self::assertTrue($published->getTranslation('fr')->get(self::TREE)->isEmpty());

    // A change in the second tree flags the translation outdated.
    $list = $published->get(self::SLOT);
    \assert($list instanceof ComponentTreeItemList);
    $heading = $list->getComponentTreeItemByUuid(self::UUID_A);
    \assert($heading instanceof ComponentTreeItem);
    $heading->setInput(['text' => 'Hello again', 'element' => 'h1']);
    $published->save();
    self::assertSame(TranslationStatus::OUTDATED, self::findItem(
      self::decode($controller->items(Request::create('/canvas-translate/api/items'))), 'node', $id,
    )['translations']['fr']['status']);
  }

  /**
   * The dashboard filters by status in its query, and pages the result.
   */
  public function testStatusFilterAndPaging(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $untranslated = (int) $this->createNode()->id();
    $drafted = (int) $this->createNode()->id();
    $published = (int) $this->createNode()->id();
    $outdated = (int) $this->createNode()->id();
    $controller->saveDraft($storage->loadUnchanged($drafted), 'fr', self::patch([self::TEXT_KEY => 'Salut']));
    foreach ([$published, $outdated] as $id) {
      $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));
      $controller->publish($storage->loadUnchanged($id), 'fr');
    }
    $source = $storage->loadUnchanged($outdated);
    \assert($source instanceof Node);
    $list = $source->get(self::TREE);
    \assert($list instanceof ComponentTreeItemList);
    $heading = $list->getComponentTreeItemByUuid(self::UUID_A);
    \assert($heading instanceof ComponentTreeItem);
    $heading->setInput(['text' => 'Hello again', 'element' => 'h1']);
    $source->save();

    $ids = static fn (array $response): array => \array_column(
      \array_filter($response['items'], static fn (array $i): bool => $i['type'] === 'node'),
      'id',
    );
    $get = fn (string $query): array => self::decode($controller->items(Request::create("/canvas-translate/api/items?$query")));
    foreach ([
      TranslationStatus::NOT_TRANSLATED => $untranslated,
      TranslationStatus::DRAFT => $drafted,
      TranslationStatus::UP_TO_DATE => $published,
      TranslationStatus::OUTDATED => $outdated,
    ] as $status => $id) {
      self::assertSame([$id], $ids($get("langcode=fr&status=$status")), $status);
      // With no language, any language with the status matches.
      self::assertSame([$id], $ids($get("status=$status")), $status);
    }
    self::assertSame([$published], $ids($get('search=article&langcode=fr&status=up_to_date')));
    self::assertSame([], $ids($get('search=nothing')));

    // The summary counts every match; a page is a slice of them.
    $all = $get('');
    self::assertSame(4, $all['total']);
    self::assertSame(['total' => 4, 'upToDate' => 1, 'outdated' => 1, 'draft' => 1], $all['summary']['fr']);
    self::assertSame(0, $all['summary']['en']['total']);
    $first = $get('limit=3');
    $second = $get('limit=3&offset=3');
    self::assertSame(4, $first['total']);
    self::assertCount(3, $first['items']);
    self::assertCount(1, $second['items']);
    self::assertEqualsCanonicalizing(
      [$untranslated, $drafted, $published, $outdated],
      [...$ids($first), ...$ids($second)],
    );
    // The setup check counts nothing; the single-entity overview has no
    // summary.
    self::assertSame(['languages', 'translationBlocked'], \array_keys($get('limit=0')));
    self::assertArrayNotHasKey('summary', $get("type=node&id=$drafted"));
  }

  /**
   * One page of results runs across pages, nodes and config items.
   */
  public function testPagingAcrossEntityTypes(): void {
    $this->installEntitySchema(Page::ENTITY_TYPE_ID);
    $this->enableContentTranslation(Page::ENTITY_TYPE_ID, Page::ENTITY_TYPE_ID);
    $this->setUpCurrentUser(permissions: [
      'access content',
      'edit any article content',
      Page::EDIT_PERMISSION,
      'administer page template',
      'translate any entity',
      'translate canvas content',
    ]);
    $tree = [[
      'uuid' => self::UUID_A,
      'component_id' => 'sdc.canvas_test_sdc.heading',
      'component_version' => $this->headingVersion(),
      'inputs' => ['text' => 'Hello', 'element' => 'h1'],
      'label' => 'Heading',
    ],
    ];
    $expected = [];
    foreach ([1, 2] as $n) {
      $page = Page::create(['title' => "Page $n", 'status' => TRUE, 'components' => $tree]);
      $page->save();
      $expected[] = 'canvas_page:' . $page->id();
      $expected[] = 'node:' . $this->createNode()->id();
    }
    $region = $this->container->get('entity_type.manager')->getStorage('page_region')->create([
      'theme' => $this->container->get('theme_handler')->getDefault(),
      'region' => 'sidebar_first',
      'component_tree' => $tree,
    ]);
    $region->enable()->save();
    $expected[] = 'page_region:' . $region->id();

    $controller = ApiTranslateController::create($this->container);
    $seen = [];
    foreach ([0 => 2, 2 => 2, 4 => 1] as $offset => $size) {
      $response = self::decode($controller->items(Request::create("/canvas-translate/api/items?limit=2&offset=$offset")));
      self::assertSame(5, $response['total']);
      self::assertSame(5, $response['summary']['fr']['total']);
      self::assertCount($size, $response['items'], "offset $offset");
      foreach ($response['items'] as $item) {
        $seen[] = $item['type'] . ':' . $item['id'];
      }
    }
    self::assertEqualsCanonicalizing($expected, $seen);
  }

  /**
   * Entities the user can view but not update are listed read-only.
   *
   * Counted like every other match, so pages and totals agree.
   */
  public function testViewOnlyEntitiesAreReadOnly(): void {
    $controller = ApiTranslateController::create($this->container);
    // Created by the setUp() user, who can edit any article.
    $other = (int) $this->createNode()->id();
    $this->setUpCurrentUser(permissions: [
      'access content',
      'edit own article content',
      'translate any entity',
      'translate canvas content',
    ]);
    $own = (int) $this->createNode()->id();

    $get = fn (string $query): array => self::decode($controller->items(Request::create("/canvas-translate/api/items?$query")));
    $all = $get('');
    self::assertSame(2, $all['total']);
    self::assertSame(2, $all['summary']['fr']['total']);
    self::assertTrue(self::findItem($all, 'node', $own)['editable']);
    self::assertFalse(self::findItem($all, 'node', $other)['editable']);
    // Paging never comes back short.
    self::assertCount(1, $get('limit=1')['items']);
    self::assertCount(1, $get('limit=1&offset=1')['items']);
  }

  /**
   * Update access is checked on the target translation, not the source.
   */
  public function testAccessIsCheckedOnTheTargetTranslation(): void {
    $controller = ApiTranslateController::create($this->container);
    $other = (int) \Drupal::currentUser()->id();
    $this->setUpCurrentUser(permissions: [
      'access content',
      'edit own article content',
      'translate any entity',
      'translate canvas content',
    ]);
    // The current user owns the source; someone else owns the fr translation.
    $node = $this->createNode();
    $node->addTranslation('fr', ['uid' => $other, 'content_translation_source' => 'en'] + $node->toArray())->save();
    $node = Node::load($node->id());
    self::assertTrue($node->access('update'));

    $forbidden = Response::HTTP_FORBIDDEN;
    self::assertSame($forbidden, $controller->getTranslation($node, 'fr')->getStatusCode());
    self::assertSame($forbidden, $controller->saveDraft($node, 'fr', self::patch([self::TEXT_KEY => 'Bonjour']))->getStatusCode());
    self::assertSame($forbidden, $controller->approve($node, 'fr')->getStatusCode());
    self::assertSame($forbidden, $controller->unapprove($node, 'fr')->getStatusCode());
    try {
      PreviewController::create($this->container)->preview($node, 'fr');
      self::fail('The preview of a translation the user cannot update is denied.');
    }
    catch (AccessDeniedHttpException) {
    }

    // A translation that does not exist yet is checked as it would be seeded:
    // from the source, which this user owns.
    ConfigurableLanguage::createFromLangcode('de')->save();
    self::assertSame(Response::HTTP_OK, $controller->getTranslation($node, 'de')->getStatusCode());
    self::assertFalse(Node::load($node->id())->hasTranslation('de'));
  }

  /**
   * Unpublished content is listed only to users who can view it.
   */
  public function testUnpublishedContentIsHidden(): void {
    $this->installEntitySchema(Page::ENTITY_TYPE_ID);
    $this->enableContentTranslation(Page::ENTITY_TYPE_ID, Page::ENTITY_TYPE_ID);
    $controller = ApiTranslateController::create($this->container);
    // Created by the setUp() user.
    $published = (int) $this->createNode()->id();
    $other = $this->createNode();
    $other->setUnpublished()->save();
    // A published translation does not make an unpublished source visible:
    // the row would show the source's label.
    $translated = $this->createNode();
    $translated->setUnpublished();
    $translated->addTranslation('fr', [
      'title' => 'Published translation',
      'status' => TRUE,
      'content_translation_source' => 'en',
    ] + $translated->toArray());
    $translated->save();
    $page = Page::create([
      'title' => 'Draft page',
      'status' => FALSE,
      'components' => [[
        'uuid' => self::UUID_A,
        'component_id' => 'sdc.canvas_test_sdc.heading',
        'component_version' => $this->headingVersion(),
        'inputs' => ['text' => 'Hello', 'element' => 'h1'],
        'label' => 'Heading',
      ],
      ],
    ]);
    $page->save();
    $this->setUpCurrentUser(permissions: [
      'access content',
      'edit own article content',
      'view own unpublished content',
      'translate any entity',
      'translate canvas content',
    ]);
    $own = $this->createNode();
    $own->setUnpublished()->save();

    $listed = function () use ($controller): array {
      $response = self::decode($controller->items(Request::create('/canvas-translate/api/items')));
      $content = \array_filter($response['items'], static fn (array $i): bool => $i['kind'] === 'content');
      self::assertSame(\count($content), $response['total']);
      return \array_map(static fn (array $i): string => $i['type'] . ':' . $i['id'], \array_values($content));
    };
    self::assertEqualsCanonicalizing(["node:$published", 'node:' . $own->id()], $listed());

    $this->setUpCurrentUser(permissions: [
      'bypass node access',
      Page::EDIT_PERMISSION,
      'translate any entity',
      'translate canvas content',
    ]);
    self::assertEqualsCanonicalizing(
      [
        "node:$published",
        'node:' . $other->id(),
        'node:' . $translated->id(),
        'node:' . $own->id(),
        'canvas_page:' . $page->id(),
      ],
      $listed(),
    );
  }

  /**
   * A node translation created on publish starts unpublished.
   *
   * Its title is still the source's, so it must not go live until the editor
   * translates and publishes it through core.
   */
  public function testNewTranslationStartsUnpublished(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $id = (int) $this->createNode()->id();
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));
    $controller->publish($storage->loadUnchanged($id), 'fr');
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    self::assertTrue($node->isPublished());
    self::assertFalse($node->getTranslation('fr')->isPublished());
    self::assertSame('Bonjour', self::headingText($node->getTranslation('fr')));

    // Once published through core, publishing again keeps it published.
    $node->getTranslation('fr')->setPublished()->save();
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Salut']));
    $controller->publish($storage->loadUnchanged($id), 'fr');
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    self::assertTrue($node->getTranslation('fr')->isPublished());
    self::assertSame('Salut', self::headingText($node->getTranslation('fr')));
  }

  /**
   * A translation core created, with no Canvas strings translated, is not done.
   *
   * Core's Translate tab copies the source's Canvas strings into the new
   * translation. Until they are translated here, the dashboard reports it as
   * not translated: in its row, its filter and the summary.
   */
  public function testCoreCreatedTranslationIsNotTranslated(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $node = $this->createNode();
    $id = (int) $node->id();
    $node->addTranslation('fr', ['title' => 'Titre'] + $node->toArray())->save();

    $get = fn (string $query): array => self::decode($controller->items(Request::create("/canvas-translate/api/items?$query")));
    $fr = self::findItem($get(''), 'node', $id)['translations']['fr'];
    self::assertSame(TranslationStatus::NOT_TRANSLATED, $fr['status']);
    self::assertSame(0, $fr['percent']);
    $ids = static fn (array $response): array => \array_column(
      \array_filter($response['items'], static fn (array $i): bool => $i['type'] === 'node'),
      'id',
    );
    self::assertSame([$id], $ids($get('langcode=fr&status=not_translated')));
    self::assertSame([], $ids($get('langcode=fr&status=up_to_date')));
    // The source language is never untranslated.
    self::assertSame([], $ids($get('langcode=en&status=not_translated')));
    self::assertSame(['total' => 1, 'upToDate' => 0, 'outdated' => 0, 'draft' => 0], $get('')['summary']['fr']);

    // The editor says the translation is unpublished and links to core.
    $doc = self::decode($controller->getTranslation($storage->loadUnchanged($id), 'fr'));
    self::assertTrue($doc['targetPublished']);
    self::assertStringEndsWith("/node/$id/translations", $doc['coreTranslateUrl']);

    // Publishing the Canvas strings makes it up to date.
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));
    $controller->publish($storage->loadUnchanged($id), 'fr');
    self::assertSame(TranslationStatus::UP_TO_DATE, self::findItem($get(''), 'node', $id)['translations']['fr']['status']);
    self::assertSame([$id], $ids($get('langcode=fr&status=up_to_date')));
    self::assertSame([], $ids($get('langcode=fr&status=not_translated')));

    // A translation core deletes and adds again starts untranslated.
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    $node->removeTranslation('fr');
    $node->save();
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    $node->addTranslation('fr', ['title' => 'Titre'] + $node->toArray())->save();
    self::assertSame(TranslationStatus::NOT_TRANSLATED, self::findItem($get(''), 'node', $id)['translations']['fr']['status']);
  }

  /**
   * Canvas staleness and core's outdated flag never touch each other.
   *
   * Core's flag also covers the title, body and other fields translated
   * through core, so publishing Canvas strings or marking them reviewed must
   * not clear it, and a flag set for those fields must not make the Canvas
   * strings outdated.
   */
  public function testCoreOutdatedFlagIsSeparate(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $id = (int) $this->createNode()->id();
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));
    $controller->publish($storage->loadUnchanged($id), 'fr');
    $status = fn (): array => self::findItem(
      self::decode($controller->items(Request::create('/canvas-translate/api/items'))), 'node', $id,
    )['translations']['fr'];
    $core_flag = static fn (): bool => (bool) $storage->loadUnchanged($id)->getTranslation('fr')->get('content_translation_outdated')->value;
    self::assertFalse($core_flag());

    // An editor flags French outdated in core, for the body.
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    $node->getTranslation('fr')->set('content_translation_outdated', TRUE)->save();
    self::assertSame(TranslationStatus::UP_TO_DATE, $status()['status']);

    // Publishing Canvas strings keeps core's reminder.
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Salut']));
    $controller->publish($storage->loadUnchanged($id), 'fr');
    self::assertTrue($core_flag());

    // A source Canvas string change makes French outdated here, not in core.
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    $node->getTranslation('fr')->set('content_translation_outdated', FALSE)->save();
    $source = $storage->loadUnchanged($id);
    \assert($source instanceof Node);
    $list = $source->get(self::TREE);
    \assert($list instanceof ComponentTreeItemList);
    $heading = $list->getComponentTreeItemByUuid(self::UUID_A);
    \assert($heading instanceof ComponentTreeItem);
    $heading->setInput(['text' => 'Hello again', 'element' => 'h1']);
    $source->save();
    self::assertFalse($core_flag());
    self::assertSame(TranslationStatus::OUTDATED, $status()['status']);
    self::assertSame(1, $status()['changedStrings']);
    $rows = self::allRows(self::decode($controller->getTranslation($storage->loadUnchanged($id), 'fr')));
    self::assertSame('Hello', $rows[self::TEXT_KEY]['sourceWas']);
    self::assertSame(['total' => 1, 'upToDate' => 0, 'outdated' => 1, 'draft' => 0], self::decode(
      $controller->items(Request::create('/canvas-translate/api/items')),
    )['summary']['fr']);

    // "Mark as reviewed" clears it without a new revision or core's flag.
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    $node->getTranslation('fr')->set('content_translation_outdated', TRUE)->save();
    $revision = $storage->loadUnchanged($id)->getRevisionId();
    $response = $controller->markReviewed($storage->loadUnchanged($id), 'fr');
    self::assertSame(TranslationStatus::UP_TO_DATE, self::decode($response)['status']);
    self::assertSame($revision, $storage->loadUnchanged($id)->getRevisionId());
    self::assertTrue($core_flag());
  }

  /**
   * A draft stays on its component when one is inserted before it.
   *
   * Row keys name the component's UUID, not its position.
   */
  public function testDraftFollowsItsComponent(): void {
    $controller = ApiTranslateController::create($this->container);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $id = (int) $this->createNode()->id();
    $controller->saveDraft($storage->loadUnchanged($id), 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));

    $source = $storage->loadUnchanged($id);
    \assert($source instanceof Node);
    $source->set(self::TREE, [$this->heading(self::UUID_B, 'Our team'), ...$source->get(self::TREE)->getValue()]);
    $source->save();

    $controller->publish($storage->loadUnchanged($id), 'fr');
    $node = $storage->loadUnchanged($id);
    \assert($node instanceof Node);
    self::assertSame('Bonjour', self::headingText($node->getTranslation('fr')));
    self::assertSame('Our team', self::headingText($node->getTranslation('fr'), self::TREE, self::UUID_B));
  }

  /**
   * The update maps position-keyed drafts onto the components' UUIDs.
   */
  public function testPostUpdateKeysDraftsByUuid(): void {
    $drafts = $this->container->get(TranslationDraftStore::class);
    $node = $this->createNode();
    $id = (int) $node->id();
    $drafts->set("node:$id:fr", [
      self::TREE . '.0.text' => 'Bonjour',
      // No component at this position: nothing to write it onto.
      self::TREE . '.5.text' => 'Perdu',
    ]);
    $drafts->set('canvas.content_template.node.article.full:fr', ['0.text' => 'Config']);

    $this->container->get('module_handler')->loadInclude('canvas_translate', 'php', 'canvas_translate.post_update');
    canvas_translate_post_update_0003_key_content_drafts_by_uuid();

    self::assertSame([self::TEXT_KEY => 'Bonjour'], $drafts->get("node:$id:fr"));
    self::assertSame(['0.text' => 'Config'], $drafts->get('canvas.content_template.node.article.full:fr'));
  }

  /**
   * The preview renders a node's layout with the French draft applied.
   */
  public function testPreviewRendersDraft(): void {
    $this->container->get('entity_display.repository')->getViewDisplay('node', 'article')
      ->setComponent(self::TREE, ['type' => 'canvas_naive_render_sdc_tree'])
      ->save();
    $node = $this->createNode();
    ApiTranslateController::create($this->container)
      ->saveDraft($node, 'fr', self::patch([self::TEXT_KEY => 'Bonjour']));

    $response = PreviewController::create($this->container)->preview($node, 'fr');
    self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    self::assertStringContainsString('Bonjour', (string) $response->getContent());
    self::assertStringNotContainsString('Hello', (string) $response->getContent());
  }

  /**
   * A node with Canvas content links to it from its row's operations.
   */
  public function testRowOperation(): void {
    $operations = fn (Node $node): array => $this->container->get('entity_type.manager')
      ->getListBuilder('node')->getOperations($node);
    $node = $this->createNode();
    $operation = $operations($node)['canvas_translate_content'];
    self::assertSame('Translate Canvas content', (string) $operation['title']);
    self::assertStringEndsWith('/canvas/app/canvas_translate/content/node/' . $node->id(), $operation['url']->toString());

    $without = Node::create(['type' => 'article', 'title' => 'No layout']);
    $without->save();
    self::assertArrayNotHasKey('canvas_translate_content', $operations($without));
  }

  /**
   * The active version of the test heading component.
   */
  private function headingVersion(): string {
    $component = $this->container->get('entity_type.manager')->getStorage('component')->load('sdc.canvas_test_sdc.heading');
    \assert($component instanceof Component);
    return $component->getActiveVersion();
  }

  /**
   * Creates a saved article whose layout holds one heading.
   */
  private function createNode(string $field = self::TREE): Node {
    $node = Node::create([
      'type' => 'article',
      'title' => 'English article',
      'status' => TRUE,
      $field => [$this->heading(self::UUID_A, 'Hello')],
    ]);
    $node->save();
    return $node;
  }

  /**
   * A heading component tree item's values.
   */
  private function heading(string $uuid, string $text): array {
    return [
      'uuid' => $uuid,
      'component_id' => 'sdc.canvas_test_sdc.heading',
      'component_version' => $this->headingVersion(),
      'inputs' => ['text' => $text, 'element' => 'h1'],
      'label' => 'Heading',
    ];
  }

  /**
   * Returns the heading's text input in an entity's layout.
   */
  private static function headingText(ContentEntityInterface $entity, string $field = self::TREE, string $uuid = self::UUID_A): mixed {
    $list = $entity->get($field);
    \assert($list instanceof ComponentTreeItemList);
    $item = $list->getComponentTreeItemByUuid($uuid);
    \assert($item instanceof ComponentTreeItem);
    return $item->getInputs()['text'] ?? NULL;
  }

  /**
   * Finds one dashboard item by type and id.
   */
  private static function findItem(array $items, string $type, int $id): array {
    foreach ($items['items'] as $item) {
      if ($item['type'] === $type && $item['id'] === $id) {
        return $item;
      }
    }
    self::fail("$type $id not found in dashboard.");
  }

  /**
   * A PATCH request carrying a draft values map.
   */
  private static function patch(array $values): Request {
    $request = Request::create('/', 'PATCH', content: (string) \json_encode(['values' => $values]));
    $request->headers->set('Content-Type', 'application/json');
    return $request;
  }

  /**
   * Decodes a JSON response body to an array.
   */
  private static function decode(JsonResponse $response): array {
    return \json_decode((string) $response->getContent(), TRUE, flags: \JSON_THROW_ON_ERROR);
  }

  /**
   * Flattens a getTranslation() document to rows keyed by their `key`.
   */
  private static function allRows(array $doc): array {
    $rows = [];
    foreach ($doc['groups'] as $group) {
      foreach ($group['rows'] as $row) {
        $rows[$row['key']] = $row;
      }
    }
    return $rows;
  }

}
