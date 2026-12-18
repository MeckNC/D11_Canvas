<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\ai\Exception\AiRateLimitException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ai_tmgmt\Plugin\QueueWorker\AiTranslatorWorker;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\tmgmt\Entity\JobItem;
use Drupal\tmgmt\Entity\Translator;
use Drupal\tmgmt\JobItemInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Kernel tests for AiTranslatorWorker queue-item processing.
 *
 * @group ai_tmgmt
 */
#[RunTestsInSeparateProcesses]
#[Group('ai_tmgmt')]
class AiTranslatorWorkerTest extends KernelTestBase {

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
   * {@inheritdoc}
   */
  public function setUp(): void {
    // TMGMT has implicit-nullable parameter deprecations not yet fixed for
    // PHP 8.4. Suppress E_DEPRECATED for the lifetime of this test process
    // so these pre-existing TMGMT issues do not abort our tests. The
    // suppression is intentionally not restored so it also covers test methods.
    error_reporting(E_ALL & ~E_DEPRECATED);
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installEntitySchema('tmgmt_message');
    $this->installEntitySchema('file');
    $this->installConfig(['ai']);
    $this->installEntitySchema('ai_mock_provider_result');

    ConfigurableLanguage::createFromLangcode('de')->save();

    Translator::create([
      'name' => 'test_translator',
      'plugin' => 'test_translator',
      'remote_languages_mappings' => [],
    ])->save();
  }

  /**
   * Instantiates the queue worker through the plugin manager.
   */
  private function getWorker(): AiTranslatorWorker {
    /** @var \Drupal\ai_tmgmt\Plugin\QueueWorker\AiTranslatorWorker $worker */
    $worker = $this->container
      ->get('plugin.manager.queue_worker')
      ->createInstance('ai_translator_worker');
    return $worker;
  }

  /**
   * ProcessItem() with an unknown job item ID logs rather than throws.
   */
  public function testProcessItemWithMissingJobItemDoesNotThrow(): void {
    $worker = $this->getWorker();

    $worker->processItem([
      'job_item_id' => '99999',
      'translation' => [],
      'key' => 'dummy][deep_nesting',
      'keys_sequence' => ['dummy][deep_nesting'],
      'chunk' => 'Hello world',
    ]);

    // No exception surfaced — the worker logged the error internally.
    $this->assertTrue(TRUE);
  }

  /**
   * Build minimal item data for the failing-provider translator.
   *
   * @param int $jobItemId
   *   The job item to translate.
   * @param int $attempts
   *   Current attempt count (0-based, before this processing round).
   * @param int $maxAttempts
   *   Maximum allowed attempts before aborting.
   */
  private function makeItemData(string|int $jobItemId, int $attempts = 0, int $maxAttempts = 3): array {
    return [
      'job_item_id' => $jobItemId,
      'translation' => [],
      'key' => 'dummy][text',
      'keys_sequence' => ['dummy][text'],
      'chunk' => 'Hello world',
      'rate_limit_delay' => 300,
      'max_attempts' => $maxAttempts,
      'attempts' => $attempts,
    ];
  }

  /**
   * Build a translator configured with a non-existent AI provider.
   *
   * Any call to doRequest() with this translator will throw a
   * PluginNotFoundException, which is treated as a retry-able error.
   */
  private function createFailingTranslator(string $name): Translator {
    $translator = Translator::create([
      'name' => $name,
      'label' => $name,
      'plugin' => 'ai',
      'remote_languages_mappings' => [],
      'settings' => [
        'model_selection_type' => 'ai_tmgmt',
        'chat_model' => 'nonexistent_provider__model',
        'tokenizer_model' => 'gpt-3.5-turbo',
        'advanced' => [
          'prompt' => 'Translate from %source% into %target% language',
          'max_tokens' => 1024,
        ],
      ],
    ]);
    $translator->save();
    return $translator;
  }

  /**
   * Failed item below max_attempts is re-queued with an incremented counter.
   */
  public function testProcessItemRequeuesWithIncrementedAttemptsOnFailure(): void {
    $translator = $this->createFailingTranslator('ai_retry_test');

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $translator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->active();
    $jobItem->save();

    $queue = \Drupal::service('queue')->get('ai_translator_worker');
    $sizeBefore = $queue->numberOfItems();

    $this->getWorker()->processItem($this->makeItemData($jobItem->id(), 0, 3));

    // A new item with attempts = 1 must have been queued.
    $this->assertEquals($sizeBefore + 1, $queue->numberOfItems(),
      'A retry item should be added to the queue on first failure.');

    $newItem = $queue->claimItem();
    $this->assertIsObject($newItem, 'A new queue item should be claimable.');
    $this->assertEquals(1, $newItem->data['attempts'],
      'The re-queued item should have attempts = 1.');

    // Job item state should not have changed on a retry-able failure.
    $reloaded = JobItem::load($jobItem->id());
    $this->assertNotEquals(JobItemInterface::STATE_ABORTED, $reloaded->getState(),
      'Job item must not be aborted while retries remain.');
  }

  /**
   * After max_attempts the job item is aborted and not re-queued.
   */
  public function testProcessItemAbortsJobItemAtMaxAttempts(): void {
    $translator = $this->createFailingTranslator('ai_abort_test');

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $translator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->active();
    $jobItem->save();

    $queue = \Drupal::service('queue')->get('ai_translator_worker');
    $sizeBefore = $queue->numberOfItems();

    // Attempts = 2 means this is the 3rd attempt, reaching max_attempts = 3.
    $this->getWorker()->processItem($this->makeItemData($jobItem->id(), 2, 3));

    // No new retry item should be added.
    $this->assertEquals($sizeBefore, $queue->numberOfItems(),
      'No retry item should be queued after max attempts are reached.');

    // Job item should be aborted.
    $reloaded = JobItem::load($jobItem->id());
    $this->assertEquals(JobItemInterface::STATE_ABORTED, $reloaded->getState(),
      'Job item should be in the aborted state after max attempts.');
  }

  /**
   * Builds a worker whose doTranslate() throws the given exception.
   *
   * This lets tests exercise the full processItem() error-handling paths
   * (state management, retry logic, abort logic) without needing a real AI
   * provider that produces specific error responses.
   */
  private function workerThatThrows(\Throwable $toThrow): AiTranslatorWorker {
    // @phpstan-ignore classExtendsInternalClass.classExtendsInternalClass
    return new class(
      [],
      'ai_translator_worker',
      [],
      $this->container->get('logger.factory'),
      $this->container->get('queue'),
      $this->container->get('state'),
      $toThrow,
    ) extends AiTranslatorWorker {

      /**
       * The exception this test double will throw from doTranslate().
       */
      protected \Throwable $exception;

      /**
       * {@inheritdoc}
       */
      public function __construct(
        array $configuration,
        string $plugin_id,
        mixed $plugin_definition,
        $loggerFactory,
        $queueFactory,
        $state,
        \Throwable $exception,
      ) {
        parent::__construct($configuration, $plugin_id, $plugin_definition, $loggerFactory, $queueFactory, $state);
        $this->exception = $exception;
      }

      /**
       * {@inheritdoc}
       */
      protected function doTranslate(array $data, array &$context): void {
        throw $this->exception;
      }

    };
  }

  /**
   * A PHP error is counted as a failed attempt like any exception.
   */
  public function testProcessItemCountsErrorsAsFailedAttempts(): void {
    $job = tmgmt_job_create('en', 'de');
    $job->translator = 'test_translator';
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->active();
    $jobItem->save();

    $queue = \Drupal::service('queue')->get('ai_translator_worker');
    $worker = $this->workerThatThrows(new \TypeError('Unexpected error'));

    $worker->processItem($this->makeItemData($jobItem->id(), 0, 2));
    $this->assertEquals(1, $queue->numberOfItems());
    $retryItem = $queue->claimItem();
    $this->assertEquals(1, $retryItem->data['attempts']);
    $queue->deleteItem($retryItem);

    // The second attempt reaches max_attempts and aborts the job item.
    $worker->processItem($retryItem->data);
    $this->assertEquals(0, $queue->numberOfItems());
    $this->assertEquals(JobItemInterface::STATE_ABORTED, JobItem::load($jobItem->id())->getState());
  }

  /**
   * A rate-limit exception suspends the queue and records the State timestamp.
   *
   * DoTranslate() is overridden to inject AiRateLimitException without needing
   * a real provider that returns HTTP 429.
   */
  public function testProcessItemRateLimitExceptionSuspendsQueueAndSetsState(): void {
    $queue = \Drupal::service('queue')->get('ai_translator_worker');
    $sizeBefore = $queue->numberOfItems();

    $worker = $this->workerThatThrows(new AiRateLimitException('Rate limit hit'));

    try {
      $worker->processItem($this->makeItemData(999, 0, 3));
    }
    catch (SuspendQueueException $e) {
      $this->assertStringContainsString('Rate limit hit', $e->getMessage(),
        'SuspendQueueException message should contain the rate-limit reason.');
      $this->assertEquals($sizeBefore, $queue->numberOfItems(),
        'Rate limit must not add a retry item to the queue.');

      $suspendUntil = (int) \Drupal::state()->get(AiTranslatorWorker::RATE_LIMIT_SUSPEND_UNTIL_KEY, 0);
      $this->assertGreaterThan(time(), $suspendUntil,
        'State key should hold a future timestamp after a rate-limit exception.');
      return;
    }

    $this->fail('A SuspendQueueException should have been thrown for a rate-limit error.');
  }

  /**
   * Within a suspension window all items are skipped immediately.
   *
   * Once any item triggers a rate limit, subsequent cron runs must not even
   * attempt to contact the provider until the backoff window has elapsed.
   */
  public function testProcessItemSuspendsWhenWithinRateLimitWindow(): void {
    // Pre-set a suspension window that expires 10 minutes from now.
    \Drupal::state()->set(AiTranslatorWorker::RATE_LIMIT_SUSPEND_UNTIL_KEY, time() + 600);

    $worker = $this->getWorker();
    try {
      $worker->processItem($this->makeItemData(999, 0, 3));
    }
    catch (SuspendQueueException $e) {
      $this->assertStringContainsString('suspended', strtolower($e->getMessage()),
        'SuspendQueueException message should mention the suspension.');
      // State key must still be set (not cleared) since processing was skipped.
      $this->assertGreaterThan(
        time(),
        (int) \Drupal::state()->get(AiTranslatorWorker::RATE_LIMIT_SUSPEND_UNTIL_KEY, 0),
        'State key must not be cleared when queue is still suspended.',
      );
      return;
    }

    $this->fail('SuspendQueueException should have been thrown while within the rate-limit window.');
  }

  /**
   * A successful translation clears any stale rate-limit suspension state.
   */
  public function testProcessItemClearsSuspensionStateOnSuccess(): void {
    $aiTranslator = Translator::create([
      'name' => 'ai_clear_state_test',
      'label' => 'AI Clear State Test',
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
    $aiTranslator->save();

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $aiTranslator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->active();
    $jobItem->save();

    // Pre-set a past suspension window (already expired).
    \Drupal::state()->set(AiTranslatorWorker::RATE_LIMIT_SUSPEND_UNTIL_KEY, time() - 1);

    $this->getWorker()->processItem($this->makeItemData($jobItem->id(), 0, 3));

    $this->assertNull(
      \Drupal::state()->get(AiTranslatorWorker::RATE_LIMIT_SUSPEND_UNTIL_KEY),
      'Successful translation should delete the rate-limit suspension state key.',
    );
  }

  /**
   * ProcessItem() translates and saves data to the job item.
   */
  public function testProcessItemTranslatesAndSavesData(): void {
    $aiTranslator = Translator::create([
      'name' => 'ai_worker_test',
      'label' => 'AI Worker Test',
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
    $aiTranslator->save();

    $job = tmgmt_job_create('en', 'de');
    $job->translator = $aiTranslator->id();
    $job->save();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->active();
    $jobItem->save();

    $worker = $this->getWorker();
    $worker->processItem([
      'job_item_id' => $jobItem->id(),
      'translation' => [],
      'key' => 'dummy][deep_nesting',
      'keys_sequence' => ['dummy][deep_nesting'],
      'chunk' => 'Hello world',
    ]);

    $reloaded = JobItem::load($jobItem->id());
    $data = $reloaded->getData();
    $this->assertNotEmpty(
      $data['dummy']['deep_nesting']['#translation']['#text'] ?? '',
      'Translation data should have been saved to the job item.',
    );
  }

}
