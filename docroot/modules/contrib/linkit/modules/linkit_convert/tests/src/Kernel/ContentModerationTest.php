<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\linkit_convert\LinkConverterInterface;
use Drupal\node\NodeInterface;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the conversion of pending revisions of Content Moderation.
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class ContentModerationTest extends LinkConvertKernelTestBase {

  use ContentModerationTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['workflows', 'content_moderation'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('workflow');
    $this->installEntitySchema('content_moderation_state');
    $workflow = $this->createEditorialWorkflow();
    $this->addEntityTypeAndBundleToWorkflow($workflow, 'node', 'page');
  }

  /**
   * Creates a published page with a newer draft.
   *
   * @return array{0: \Drupal\node\NodeInterface, 1: int|string}
   *   The default revision and the revision ID of the draft.
   */
  protected function createPageWithDraft(string $published, string $draft): array {
    $node = $this->createPage($published, ['moderation_state' => 'published']);
    $node->set('body', ['value' => $draft, 'format' => 'linkit_html']);
    $node->set('moderation_state', 'draft');
    $node->save();
    return [$this->reloadNode($node), $node->getRevisionId()];
  }

  /**
   * Loads the latest revision of a node.
   */
  protected function loadLatestRevision(NodeInterface $node): NodeInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();
    return $storage->loadRevision($storage->getLatestRevisionId($node->id()));
  }

  /**
   * Tests the conversion of the published revision and the draft.
   */
  public function testPendingRevisions(): void {
    $id = $this->target->id();
    $attributes = $this->linkitAttributes('node', $this->target->uuid());
    $aliasedAttributes = $this->linkitAttributes('node', $this->aliasedTarget->uuid());
    [$node, $draftRevisionId] = $this->createPageWithDraft(
      '<a href="/node/' . $id . '">Published</a>',
      '<a href="/node/' . $id . '">Published</a> <a href="/about-us">Draft</a>',
    );
    $publishedRevisionId = $node->getRevisionId();

    // Without the option, the entity is skipped.
    $rows = $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html']);
    $this->assertSame([LinkConverterInterface::STATUS_SKIPPED_PENDING_REVISION], array_column($rows, 'status'));
    $this->assertSame((string) $draftRevisionId, (string) $this->loadLatestRevision($node)->getRevisionId());

    // A dry run reports the links of both revisions.
    $rows = $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html'], ['pending_revisions' => TRUE], TRUE);
    $this->assertSame([
      ['default', "/node/$id", LinkConverterInterface::STATUS_CONVERT],
      ['pending', "/node/$id", LinkConverterInterface::STATUS_CONVERT],
      ['pending', '/about-us', LinkConverterInterface::STATUS_CONVERT],
    ], array_map(static fn (array $row): array => [$row['revision'], $row['href'], $row['status']], $rows));
    $this->assertSame((string) $publishedRevisionId, (string) $this->reloadNode($node)->getRevisionId());

    $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html'], ['pending_revisions' => TRUE]);

    // The published revision is converted and stays published.
    $default = $this->reloadNode($node);
    $this->assertNotSame((string) $publishedRevisionId, (string) $default->getRevisionId());
    $this->assertSame('published', $default->get('moderation_state')->value);
    $this->assertTrue($default->isPublished());
    $this->assertSame('<a href="/node/' . $id . '" ' . $attributes . '>Published</a>', $default->get('body')->value);

    // The draft is converted and stays the latest revision.
    $latest = $this->loadLatestRevision($node);
    $this->assertNotSame((string) $draftRevisionId, (string) $latest->getRevisionId());
    $this->assertNotSame((string) $default->getRevisionId(), (string) $latest->getRevisionId());
    $this->assertFalse($latest->isDefaultRevision());
    $this->assertSame('draft', $latest->get('moderation_state')->value);
    $this->assertSame('<a href="/node/' . $id . '" ' . $attributes . '>Published</a> <a href="/about-us" ' . $aliasedAttributes . '>Draft</a>', $latest->get('body')->value);
    $this->assertSame('Converted internal links to Linkit links.', $latest->getRevisionLogMessage());

    // Running it again changes nothing.
    $this->assertSame([], $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html'], ['pending_revisions' => TRUE]));
  }

  /**
   * Tests the conversion of pending revisions without keeping the date.
   *
   * Content Moderation then sets the revision flags from the moderation
   * state.
   */
  public function testPendingRevisionsUpdateChanged(): void {
    $id = $this->target->id();
    [$node, $draftRevisionId] = $this->createPageWithDraft(
      '<a href="/node/' . $id . '">Published</a>',
      '<a href="/node/' . $id . '">Draft</a>',
    );

    $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html'], [
      'pending_revisions' => TRUE,
      'keep_changed' => FALSE,
    ]);

    $default = $this->reloadNode($node);
    $this->assertSame('published', $default->get('moderation_state')->value);
    $this->assertStringContainsString('data-entity-uuid', $default->get('body')->value);
    $latest = $this->loadLatestRevision($node);
    $this->assertNotSame((string) $draftRevisionId, (string) $latest->getRevisionId());
    $this->assertSame('draft', $latest->get('moderation_state')->value);
    $this->assertFalse($latest->isDefaultRevision());
    $this->assertSame('<a href="/node/' . $id . '" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>Draft</a>', $latest->get('body')->value);
  }

  /**
   * Tests that drafts are converted on save.
   */
  public function testConvertOnSave(): void {
    $this->setConvertOnSave(TRUE);
    [$node] = $this->createPageWithDraft('<p>Published</p>', '<a href="/about-us">Draft</a>');
    $this->assertSame('<p>Published</p>', $node->get('body')->value);
    $this->assertSame('<a href="/about-us" ' . $this->linkitAttributes('node', $this->aliasedTarget->uuid()) . '>Draft</a>', $this->loadLatestRevision($node)->get('body')->value);
    $this->assertTrue($this->converter->getIntegrations()['content_moderation']['installed']);
  }

}
