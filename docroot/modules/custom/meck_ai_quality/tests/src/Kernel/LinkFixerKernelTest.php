<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;

/**
 * A10 fixes go into a draft; the published page stays; gate is enforced.
 *
 * @group meck_ai_quality
 */
final class LinkFixerKernelTest extends KernelTestBase {

  use ContentModerationTestTrait;

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'path_alias', 'workflows', 'content_moderation', 'meck_ai_core', 'meck_ai_quality'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['filter', 'node', 'content_moderation', 'meck_ai_core']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Body'])->save();
    $workflow = $this->createEditorialWorkflow();
    $workflow->getTypePlugin()->addEntityTypeAndBundle('node', 'page');
    $workflow->save();
  }

  public function testFixGoesToDraft(): void {
    $node = Node::create([
      'type' => 'page', 'title' => 'Parks', 'moderation_state' => 'published',
      'body' => ['value' => '<p><a href="https://old.mecknc.gov/parks">Parks</a></p>', 'format' => 'plain_text'],
    ]);
    $node->save();
    $fixer = $this->container->get('meck_ai_quality.fixer');

    // Off by default: refused, nothing changed.
    $r = $fixer->fix($node, ['https://old.mecknc.gov/parks' => 'https://www.mecknc.gov/parks']);
    $this->assertFalse($r['applied']);
    $this->assertStringContainsString('A10 is turned off', $r['note']);

    $this->container->get('meck_ai_core.gate')->setEnabled('A10', TRUE);
    $r = $fixer->fix(Node::load($node->id()), ['https://old.mecknc.gov/parks' => 'https://www.mecknc.gov/parks']);
    $this->assertTrue($r['applied'], $r['note']);
    $this->assertSame(['body'], $r['fields']);

    // The published (default) revision is unchanged; the latest is a draft.
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $published = $storage->loadUnchanged($node->id());
    $this->assertStringContainsString('old.mecknc.gov', $published->body->value);
    $latest = $storage->loadRevision($storage->getLatestRevisionId($node->id()));
    $this->assertSame('draft', $latest->moderation_state->value);
    $this->assertStringContainsString('https://www.mecknc.gov/parks', $latest->body->value);
    $this->assertStringContainsString('A10 link fix', $latest->getRevisionLogMessage());

    // A second fix is not stacked on the open draft.
    $r = $fixer->fix($published, ['https://www.mecknc.gov/x' => 'https://www.mecknc.gov/y']);
    $this->assertFalse($r['applied']);
    $this->assertStringContainsString('unpublished draft', $r['note']);
  }

}
