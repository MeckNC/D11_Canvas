<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Kernel;

use Drupal\Core\Queue\QueueInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\Utility\TextChunkerInterface;
use Drupal\ai\Utility\TokenizerInterface;
use Drupal\ai_tmgmt\Plugin\QueueWorker\AiTranslatorWorker;
use Drupal\ai_tmgmt\Plugin\tmgmt\Translator\AiTranslator;
use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\tmgmt\Entity\JobItem;
use Drupal\tmgmt\Entity\Translator;
use Drupal\tmgmt\JobInterface;
use Drupal\tmgmt\JobItemInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that queue processing respects job ownership and job state.
 *
 * @group ai_tmgmt
 */
#[RunTestsInSeparateProcesses]
#[Group('ai_tmgmt')]
class AiTranslatorQueueScopingTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'entity_test',
    'language',
    'locale',
    'options',
    'content_translation',
    'tmgmt',
    'tmgmt_test',
    'tmgmt_content',
    'key',
    'file',
    'ai',
    'ai_test',
    'ai_tmgmt',
  ];

  /**
   * The AI translator entity.
   */
  protected Translator $aiTranslator;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    // TMGMT has implicit-nullable parameter deprecations not yet fixed for
    // PHP 8.4, see the other kernel tests of this module.
    error_reporting(E_ALL & ~E_DEPRECATED);
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test_mul');
    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installEntitySchema('tmgmt_message');
    $this->installEntitySchema('tmgmt_remote');
    $this->installEntitySchema('file');
    $this->installConfig(['ai']);
    $this->installEntitySchema('ai_mock_provider_result');

    ConfigurableLanguage::createFromLangcode('de')->save();

    Translator::create([
      'name' => 'test_translator',
      'plugin' => 'test_translator',
      'remote_languages_mappings' => [],
    ])->save();

    $this->aiTranslator = Translator::create([
      'name' => 'ai_test_translator',
      'label' => 'AI Test Translator',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'echoai__gpt-test',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate from %source% into %target% language',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $this->aiTranslator->save();

    $tokenizer = $this->createMock(TokenizerInterface::class);
    $tokenizer->method('countTokens')->willReturn(5);
    $this->container->set('ai.tokenizer', $tokenizer);

    $text_chunker = $this->createMock(TextChunkerInterface::class);
    $text_chunker->method('chunkText')->willReturnCallback(fn(string $text) => [$text]);
    $this->container->set('ai.text_chunker', $text_chunker);
  }

  /**
   * Returns the AI translator queue.
   */
  private function queue(): QueueInterface {
    return $this->container->get('queue')->get('ai_translator_worker', TRUE);
  }

  /**
   * Returns the queue worker.
   */
  private function worker(): AiTranslatorWorker {
    return $this->container->get('plugin.manager.queue_worker')->createInstance('ai_translator_worker');
  }

  /**
   * Creates a job using the AI translator.
   */
  private function createJob(string $source_langcode = 'en', string $target_langcode = 'de'): JobInterface {
    $job = tmgmt_job_create($source_langcode, $target_langcode);
    $job->translator = $this->aiTranslator->id();
    $job->save();
    return $job;
  }

  /**
   * Creates an active job item with the test source.
   */
  private function createTestJobItem(JobInterface $job): JobItemInterface {
    $job_item = $job->addItem('test_source', 'test', 1);
    $job_item->active();
    return $job_item;
  }

  /**
   * Builds queue item data for a job item.
   */
  private function itemData(JobItemInterface $job_item, string $key = 'dummy][deep_nesting'): array {
    return [
      'job_item_id' => $job_item->id(),
      'translation' => [],
      'key' => $key,
      'keys_sequence' => [$key],
      'chunk' => 'Hello world',
      'rate_limit_delay' => 300,
      'max_attempts' => 3,
      'attempts' => 0,
    ];
  }

  /**
   * Returns the stored translation text of a job item.
   */
  private function translatedText(JobItemInterface $job_item): string {
    $data = JobItem::load($job_item->id())->getData();
    return $data['dummy']['deep_nesting']['#translation']['#text'] ?? '';
  }

  /**
   * The batch only contains the queue items created by the current request.
   */
  public function testBatchOnlyClaimsItemsOfCurrentRequest(): void {
    $other_job_item = $this->createTestJobItem($this->createJob());
    $this->queue()->createItem($this->itemData($other_job_item));

    $job_item = $this->createJob()->addItem('test_source', 'test', 1);
    $plugin = AiTranslator::create($this->container, [], 'ai', []);
    $plugin->requestJobItemsTranslation([$job_item]);

    $batch = batch_get();
    $operations = end($batch['sets'])['operations'];
    $this->assertNotEmpty($operations);
    foreach ($operations as $operation) {
      $this->assertSame($job_item->id(), $operation[1][0]);
    }

    // The other job's item is released and can be claimed by cron.
    $claimed = $this->queue()->claimItem();
    $this->assertNotFalse($claimed);
    $this->assertSame($other_job_item->id(), $claimed->data['job_item_id']);
    $this->assertFalse($this->queue()->claimItem());
  }

  /**
   * Aborting a job removes its queued items and keeps those of other jobs.
   */
  public function testAbortTranslationRemovesQueuedItems(): void {
    $job = $this->createJob();
    $job_item = $this->createTestJobItem($job);
    $other_job_item = $this->createTestJobItem($this->createJob());
    $this->queue()->createItem($this->itemData($job_item));
    $this->queue()->createItem($this->itemData($job_item));
    $this->queue()->createItem($this->itemData($other_job_item));

    $plugin = AiTranslator::create($this->container, [], 'ai', []);
    $this->assertTrue($plugin->abortTranslation($job));

    $this->assertTrue($job->isAborted());
    $this->assertSame(1, $this->queue()->numberOfItems());
    $claimed = $this->queue()->claimItem();
    $this->assertSame($other_job_item->id(), $claimed->data['job_item_id']);
  }

  /**
   * The queue worker does not translate aborted job items.
   */
  public function testWorkerSkipsAbortedJobItem(): void {
    $job_item = $this->createTestJobItem($this->createJob());
    $job_item->setState(JobItemInterface::STATE_ABORTED);

    $this->worker()->processItem($this->itemData($job_item));

    $this->assertSame('', $this->translatedText($job_item));
    $this->assertSame(0, $this->queue()->numberOfItems());
  }

  /**
   * The batch does not translate items of aborted jobs.
   */
  public function testBatchSkipsAbortedJob(): void {
    $job = $this->createJob();
    $job_item = $this->createTestJobItem($job);
    $job->aborted();
    $this->queue()->createItem($this->itemData($job_item));
    $queue_item = $this->queue()->claimItem();

    $context = [];
    AiTranslator::batchRequestTranslation($job_item->id(), [], 'dummy][deep_nesting', ['dummy][deep_nesting'], 'Hello world', $queue_item, 0, 1, $context);

    $this->assertSame([], $context['results']);
    $this->assertSame('', $this->translatedText($job_item));
    $this->assertSame(0, $this->queue()->numberOfItems());
  }

  /**
   * A job item is deleted when its source entity no longer exists.
   */
  public function testJobItemDeletedWhenSourceEntityIsGone(): void {
    $entity = EntityTestMul::create(['name' => 'Source', 'langcode' => 'en']);
    $entity->save();
    $job_item = $this->createJob()->addItem('content', 'entity_test_mul', $entity->id());
    $job_item->active();
    $entity->delete();

    $this->worker()->processItem($this->itemData($job_item, 'name][0][value'));

    $this->assertNull(JobItem::load($job_item->id()));
    $this->assertSame(0, $this->queue()->numberOfItems());
  }

  /**
   * A job item is kept and retried on other source errors.
   */
  public function testJobItemKeptOnRecoverableSourceError(): void {
    // The entity still exists but lost the job's source language translation.
    $entity = EntityTestMul::create(['name' => 'Original', 'langcode' => 'de']);
    $entity->addTranslation('en', ['name' => 'Source']);
    $entity->save();
    $job_item = $this->createJob()->addItem('content', 'entity_test_mul', $entity->id());
    $job_item->active();
    $entity->removeTranslation('en');
    $entity->save();

    $this->worker()->processItem($this->itemData($job_item, 'name][0][value'));

    $this->assertNotNull(JobItem::load($job_item->id()));
    $retry = $this->queue()->claimItem();
    $this->assertNotFalse($retry);
    $this->assertSame(1, $retry->data['attempts']);

    // In the batch the claimed item is handed back to the queue.
    $context = [];
    AiTranslator::batchRequestTranslation($job_item->id(), [], 'name][0][value', ['name][0][value'], 'Hello world', $retry, 0, 1, $context);

    $this->assertNotNull(JobItem::load($job_item->id()));
    $this->assertNotFalse($this->queue()->claimItem());
  }

}
