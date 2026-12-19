<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\linkit_convert\LinkConverterInterface;
use Drupal\linkit_convert_test\Hook\LinkitConvertTestHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the links that are not converted for technical reasons.
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class SkippedLinksTest extends LinkConvertKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block_content', 'linkit_convert_test'];

  /**
   * Tests that values exceeding the maximum length of the field are skipped.
   */
  public function testMaxLength(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_headline',
      'entity_type' => 'node',
      'type' => 'text',
      'settings' => ['max_length' => 100],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_headline',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Headline',
    ])->save();

    $id = $this->target->id();
    // 33 characters before the conversion, about 150 after it.
    $headline = '<a href="/node/' . $id . '">Headline</a>';
    $body = '<p><a href="/node/' . $id . '">Body</a></p>';
    $node = $this->createPage($body, [
      'field_headline' => ['value' => $headline, 'format' => 'linkit_html'],
    ]);

    $runner = $this->container->get('linkit_convert.runner');
    $rows = $this->converter->convertEntity($node, ['body', 'field_headline'], ['linkit_html'], [], TRUE);
    $this->assertSame([
      'body' => LinkConverterInterface::STATUS_CONVERT,
      'field_headline' => LinkConverterInterface::STATUS_SKIPPED_TOO_LONG,
    ], array_column($rows, 'status', 'field'));
    $this->assertStringContainsString('Links skipped: 1. Their field values would exceed the maximum length of the field', (string) $runner->getSummary($rows, TRUE)['warning']);

    // The other fields are converted and saved, the headline is unchanged.
    $this->converter->convertEntity($node, ['body', 'field_headline'], ['linkit_html']);
    $node = $this->reloadNode($node);
    $this->assertStringContainsString('data-entity-uuid', $node->get('body')->value);
    $this->assertSame($headline, $node->get('field_headline')->value);

    // A value that is only too long, doesn't create a new revision.
    $node = $this->createPage('', ['field_headline' => ['value' => $headline, 'format' => 'linkit_html']]);
    $revisionId = $node->getRevisionId();
    $rows = $this->converter->convertEntity($node, ['body', 'field_headline'], ['linkit_html']);
    $this->assertSame([LinkConverterInterface::STATUS_SKIPPED_TOO_LONG], array_column($rows, 'status'));
    $this->assertSame($revisionId, $this->reloadNode($node)->getRevisionId());

    // The conversion on save skips it, too, instead of failing.
    $this->setConvertOnSave(TRUE);
    $node = $this->createPage($body, ['field_headline' => ['value' => $headline, 'format' => 'linkit_html']]);
    $node = $this->reloadNode($node);
    $this->assertStringContainsString('data-entity-uuid', $node->get('body')->value);
    $this->assertSame($headline, $node->get('field_headline')->value);
  }

  /**
   * Tests that an entity that cannot be saved doesn't stop the conversion.
   */
  public function testSaveFailure(): void {
    $body = '<p><a href="/node/' . $this->target->id() . '">Link</a></p>';
    $failing = $this->createPage($body);
    $other = $this->createPage($body);
    $this->container->get('state')->set(LinkitConvertTestHooks::FAILING_NODES, [(int) $failing->id()]);

    $rows = $this->converter->convertEntities('node', [$failing->id(), $other->id()], ['body'], ['linkit_html']);
    $this->assertSame([
      $failing->id() => LinkConverterInterface::STATUS_FAILED,
      $other->id() => LinkConverterInterface::STATUS_CONVERT,
    ], array_column($rows, 'status', 'entity_id'));
    $this->assertSame($body, $this->reloadNode($failing)->get('body')->value);
    $this->assertStringContainsString('data-entity-uuid', $this->reloadNode($other)->get('body')->value);

    $summary = $this->container->get('linkit_convert.runner')->getSummary($rows, FALSE);
    $this->assertSame('Conversion finished. Links converted: 1. Entities saved: 1.', $summary['success']);
    $this->assertSame('Links not converted: 1. Saving their entities failed, see the log messages for details.', $summary['warning']);
  }

  /**
   * Tests that non-reusable (inline) content blocks are not converted.
   */
  public function testInlineBlocks(): void {
    $this->installEntitySchema('block_content');
    BlockContentType::create(['id' => 'basic', 'label' => 'Basic'])->save();
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'block_content',
      'type' => 'text_with_summary',
    ])->save();
    FieldConfig::create([
      'field_name' => 'body',
      'entity_type' => 'block_content',
      'bundle' => 'basic',
      'label' => 'Body',
    ])->save();

    $body = ['value' => '<a href="/node/' . $this->target->id() . '">Link</a>', 'format' => 'linkit_html'];
    $reusable = BlockContent::create(['type' => 'basic', 'info' => 'Reusable', 'body' => $body]);
    $reusable->save();
    $inline = BlockContent::create(['type' => 'basic', 'info' => 'Inline', 'body' => $body, 'reusable' => FALSE]);
    $inline->save();

    $this->assertSame([(int) $reusable->id()], array_map('intval', $this->converter->getEntityIds('block_content')));
    $rows = $this->converter->convertEntities('block_content', [$reusable->id(), $inline->id()], ['body'], ['linkit_html']);
    $this->assertSame([(int) $reusable->id()], array_map('intval', array_column($rows, 'entity_id')));

    $storage = $this->container->get('entity_type.manager')->getStorage('block_content');
    $storage->resetCache();
    $this->assertStringContainsString('data-entity-uuid', $storage->load($reusable->id())->get('body')->value);
    $this->assertSame($body['value'], $storage->load($inline->id())->get('body')->value);

    // The conversion on save still converts inline blocks, e.g. when Layout
    // Builder saves an edited inline block and stores its new revision.
    $this->setConvertOnSave(TRUE);
    $inline = $storage->load($inline->id());
    $inline->setNewRevision();
    $inline->save();
    $this->assertStringContainsString('data-entity-uuid', $inline->get('body')->value);
  }

}
