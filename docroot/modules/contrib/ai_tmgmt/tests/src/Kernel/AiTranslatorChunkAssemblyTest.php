<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatInterface;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai\Utility\TextChunkerInterface;
use Drupal\ai\Utility\TokenizerInterface;
use Drupal\ai_tmgmt\Plugin\tmgmt\Translator\AiTranslator;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\tmgmt\Entity\JobItem;
use Drupal\tmgmt\Entity\Translator;
use Drupal\tmgmt\JobItemInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that chunked texts are assembled completely and in order.
 *
 * @group ai_tmgmt
 */
#[RunTestsInSeparateProcesses]
#[Group('ai_tmgmt')]
class AiTranslatorChunkAssemblyTest extends KernelTestBase {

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
    'tmgmt',
    'tmgmt_test',
    'key',
    'file',
    'ai',
    'ai_test',
    'ai_tmgmt',
  ];

  /**
   * The data key of the test source text.
   */
  const KEY = 'dummy][deep_nesting';

  /**
   * The job item under test.
   */
  protected JobItemInterface $jobItem;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    // TMGMT has implicit-nullable parameter deprecations not yet fixed for
    // PHP 8.4, see the other kernel tests of this module.
    error_reporting(E_ALL & ~E_DEPRECATED);
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installEntitySchema('tmgmt_message');
    $this->installEntitySchema('tmgmt_remote');
    $this->installEntitySchema('file');
    $this->installConfig(['ai']);

    ConfigurableLanguage::createFromLangcode('de')->save();

    Translator::create([
      'name' => 'test_translator',
      'plugin' => 'test_translator',
      'remote_languages_mappings' => [],
    ])->save();

    $translator = Translator::create([
      'name' => 'ai_test_translator',
      'label' => 'AI Test Translator',
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'mock__model',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate from %source% into %target% language',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();

    // A provider that returns the chunk it was given with a prefix.
    $provider = $this->createMock(ChatInterface::class);
    $provider->method('chat')->willReturnCallback(function (ChatInput $input) {
      $messages = $input->getMessages();
      return new ChatOutput(new ChatMessage('assistant', 'translated ' . end($messages)->getText()), [], []);
    });
    // The provider manager is final and cannot be mocked.
    $this->container->set('ai.provider', new class($provider) {

      public function __construct(protected ChatInterface $provider) {
      }

      /**
       * Returns the mock provider.
       */
      public function loadProviderFromSimpleOption(string $simple_option): ChatInterface {
        return $this->provider;
      }

      /**
       * Returns a model name.
       */
      public function getModelNameFromSimpleOption(string $simple_option): string {
        return 'model';
      }

    });

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $translator->id();
    $job->save();
    $this->jobItem = $job->addItem('test_source', 'test', 1);
    $this->jobItem->active();
  }

  /**
   * Processes one chunk of the test source text with the queue worker.
   */
  private function processChunk(int $chunk_index, int $chunk_count): void {
    $this->container->get('plugin.manager.queue_worker')->createInstance('ai_translator_worker')->processItem([
      'job_item_id' => $this->jobItem->id(),
      'translation' => [],
      'key' => static::KEY,
      'keys_sequence' => [static::KEY],
      'chunk' => 'chunk ' . $chunk_index,
      'chunk_index' => $chunk_index,
      'chunk_count' => $chunk_count,
    ]);
  }

  /**
   * Returns the stored translation text of the job item.
   */
  private function translatedText(): ?string {
    $data = JobItem::load($this->jobItem->id())->getData();
    return $data['dummy']['deep_nesting']['#translation']['#text'] ?? NULL;
  }

  /**
   * The queue worker assembles all chunks in order, whatever order they run in.
   */
  public function testWorkerAssemblesChunksInOrder(): void {
    $this->processChunk(2, 3);
    $this->processChunk(0, 3);

    // Nothing is stored and the item stays active until the text is complete.
    $this->assertNull($this->translatedText());
    $this->assertTrue(JobItem::load($this->jobItem->id())->isActive());

    $this->processChunk(1, 3);

    $this->assertSame("translated chunk 0\ntranslated chunk 1\ntranslated chunk 2", $this->translatedText());
    $this->assertTrue(JobItem::load($this->jobItem->id())->isNeedsReview());
    $this->assertSame([], AiTranslator::chunkStore($this->jobItem->id())->getAll());
  }

  /**
   * Chunks translated in the batch and by the queue worker are combined.
   */
  public function testBatchAndWorkerChunksAreCombined(): void {
    $context = [];
    AiTranslator::batchRequestTranslation($this->jobItem->id(), [], static::KEY, [static::KEY], 'chunk 0', NULL, 0, 2, $context);
    $this->assertNull($this->translatedText());

    $this->processChunk(1, 2);

    $this->assertSame("translated chunk 0\ntranslated chunk 1", $this->translatedText());
  }

  /**
   * Stored chunks are removed when the job item is deleted.
   */
  public function testChunksRemovedWithJobItem(): void {
    $this->processChunk(0, 2);
    $this->assertCount(1, AiTranslator::chunkStore($this->jobItem->id())->getAll());

    $this->jobItem->delete();

    $this->assertSame([], AiTranslator::chunkStore($this->jobItem->id())->getAll());
  }

  /**
   * Queue items record the position of each chunk, skipping empty chunks.
   */
  public function testQueueItemsRecordChunkPosition(): void {
    $tokenizer = $this->createMock(TokenizerInterface::class);
    $tokenizer->method('countTokens')->willReturn(5);
    $this->container->set('ai.tokenizer', $tokenizer);
    $text_chunker = $this->createMock(TextChunkerInterface::class);
    $text_chunker->method('chunkText')->willReturn(['first', '  ', 'second']);
    $this->container->set('ai.text_chunker', $text_chunker);

    $job = $this->jobItem->getJob();
    $job->set('job_type', 'continuous')->save();
    AiTranslator::create($this->container, [], 'ai', [])->requestJobItemsTranslation([$this->jobItem]);

    $queue = $this->container->get('queue')->get('ai_translator_worker', TRUE);
    $positions = [];
    while ($item = $queue->claimItem()) {
      if ($item->data['key'] === static::KEY) {
        $positions[$item->data['chunk']] = [$item->data['chunk_index'], $item->data['chunk_count']];
      }
    }
    $this->assertSame(['first' => [0, 2], 'second' => [1, 2]], $positions);
  }

}
