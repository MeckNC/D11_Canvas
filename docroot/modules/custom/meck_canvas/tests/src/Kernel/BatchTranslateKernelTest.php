<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\meck_canvas\AutoTranslate;
use Drupal\meck_canvas\BatchTranslate;
use Drupal\meck_canvas\TranslationFixes;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A page through batch translation, with a made-up Azure answer (0.36.0).
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class BatchTranslateKernelTest extends CanvasKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'text', 'filter', 'language', 'content_translation', 'key', 'ai', 'ai_translate', 'layout_discovery', 'layout_builder', 'meck_lb_hide'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node', 'filter', 'language', 'content_translation']);
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
    ConfigurableLanguage::createFromLangcode('es')->save();
    NodeType::create(['type' => 'meck_page', 'name' => 'Meck Page'])->save();
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_with_summary', 'translatable' => TRUE])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'meck_page', 'label' => 'Body', 'translatable' => TRUE])->save();
    \Drupal::service('content_translation.manager')->setEnabled('node', 'meck_page', TRUE);
    \Drupal::service('module_installer')->install(['meck_canvas']);
    \Drupal::service('router.builder')->rebuild();
  }

  public function testBatchRoundTrip(): void {
    $page = Node::create([
      'type' => 'meck_page',
      'title' => 'Property tax help',
      'status' => 1,
      'body' => ['value' => '<p>See <a href="https://www.mecknc.gov/tax">tax help</a> by Aug. 6, 2026.</p>', 'format' => 'full_html'],
    ]);
    $page->save();
    $other = Node::create(['type' => 'meck_page', 'title' => 'Recycling', 'status' => 1, 'body' => ['value' => '<p>Bring bins to the curb.</p>', 'format' => 'full_html']]);
    $other->save();
    $draft = Node::create(['type' => 'meck_page', 'title' => 'Draft', 'status' => 0]);
    $draft->save();

    $batch = \Drupal::service('meck_canvas.batch_translate');
    $this->assertInstanceOf(BatchTranslate::class, $batch);

    // A dry run counts the published pages and writes nothing.
    $dry = $batch->prepare(['es'], [], FALSE);
    $this->assertSame('', $dry['job']);
    $this->assertSame(2, $dry['pages']);
    $this->assertSame(2, $dry['requests']);
    $this->assertGreaterThan(0, $dry['inputTokens']);
    $this->assertGreaterThan(0, $dry['outputTokens']);

    // A reviewed title is not sent.
    TranslationFixes::set('es', 'Recycling', 'Reciclaje');
    $report = $batch->prepare(['es'], [], TRUE);
    $this->assertNotSame('', $report['job']);
    $lines = array_values(array_filter(explode("\n", (string) file_get_contents($report['files'][0]['path']))));
    $this->assertCount(2, $lines);
    $requests = [];
    foreach ($lines as $line) {
      $row = json_decode($line, TRUE);
      $items = json_decode($row['body']['messages'][1]['content'], TRUE)['items'];
      $requests[$row['custom_id']] = array_column($items, 'text', 'id');
      $this->assertStringContainsString('from English to Spanish', $row['body']['messages'][0]['content']);
    }
    $pageId = (string) array_key_first(array_filter($requests, static fn($i) => in_array('Property tax help', $i, TRUE)));
    $otherId = (string) array_key_first(array_filter($requests, static fn($i) => !in_array('Property tax help', $i, TRUE)));
    $this->assertNotContains('Recycling', $requests[$otherId]);

    // The made-up answers: Spanish for the tax page, and an added link for the
    // recycling page (refused, so it is queued instead).
    $answer = static fn(string $id, array $items): string => json_encode([
      'custom_id' => $id,
      'response' => ['status_code' => 200, 'body' => ['choices' => [['message' => ['content' => json_encode(['items' => array_map(static fn($k, $v) => ['id' => $k, 'text' => $v], array_keys($items), $items)])]]]]],
    ]);
    $spanish = [];
    foreach ($requests[$pageId] as $key => $text) {
      $spanish[$key] = $text === 'Property tax help' ? 'Ayuda con el impuesto a la propiedad' : '<p>Vea <a href="https://www.mecknc.gov/tax">ayuda</a> antes del 6 de agosto de 2026.</p>';
    }
    $bad = array_map(static fn($t) => '<p>Visite <a href="https://evil.example">aquí</a>.</p>', $requests[$otherId]);
    $output = $answer($pageId, $spanish) . "\n" . $answer($otherId, $bad) . "\n";

    // Publishing pages queues them already; count only what the batch adds.
    $queued = \Drupal::queue(AutoTranslate::QUEUE)->numberOfItems();
    $result = $batch->applyOutput($output, array_keys($requests));
    $this->assertSame(1, $result['saved']);
    $this->assertSame(1, $result['queued']);

    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    $saved = $storage->load($page->id());
    $this->assertTrue($saved->hasTranslation('es'));
    $es = $saved->getTranslation('es');
    $this->assertSame('Ayuda con el impuesto a la propiedad', $es->label());
    $this->assertStringContainsString('6 de agosto de 2026', $es->get('body')->value);
    $this->assertTrue($es->isPublished());
    $this->assertStringStartsWith('Batch machine translation (AI) from English: es', (string) $saved->getRevisionLogMessage());
    $this->assertFalse($storage->load($other->id())->hasTranslation('es'));
    $this->assertSame($queued + 1, \Drupal::queue(AutoTranslate::QUEUE)->numberOfItems());

    // A page changed after it was prepared is queued, not overwritten.
    $page = $storage->load($page->id());
    $page->set('title', 'Property tax help and deadlines')->save();
    $again = $batch->applyOutput($answer($pageId, $spanish), [$pageId]);
    $this->assertSame(0, $again['saved']);
    $this->assertStringContainsString('changed since it was prepared', $again['notes'][0]);
  }

}
