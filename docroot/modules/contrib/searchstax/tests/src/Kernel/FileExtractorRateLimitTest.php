<?php

namespace Drupal\Tests\searchstax\Kernel;

use Composer\InstalledVersions;
use Drupal\Component\Datetime\Time;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api_attachments\Cache\Files;
use Drupal\search_api_test\Plugin\search_api\backend\TestBackend;
use Drupal\search_api_test\PluginTestTrait;
use Drupal\searchstax\Hook\UnindexedAttachmentsInfo;
use Drupal\searchstax\Plugin\search_api_attachments\SearchStaxExtractor;
use Drupal\Tests\file\Functional\FileFieldCreationTrait;
use Drupal\Tests\search_api\Kernel\TestLogger;
use Drupal\Tests\user\Traits\UserCreationTrait;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests that rate limiting for file extraction works correctly.
 *
 * @group searchstax
 */
#[RunTestsInSeparateProcesses]
#[Group('searchstax')]
#[CoversClass(SearchStaxExtractor::class)]
#[AllowMockObjectsWithoutExpectations]
class FileExtractorRateLimitTest extends KernelTestBase {

  use FileFieldCreationTrait;
  use PluginTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'node',
    'search_api',
    'search_api_attachments',
    'search_api_test',
    'searchstax',
    'system',
    'text',
    'user',
  ];

  /**
   * Whether indexing is currently expected to contain the extracted file data.
   *
   * @see static::indexItems()
   */
  protected static bool $expectExtractedContents = TRUE;

  /**
   * Whether the test item has been indexed.
   *
   * @see static::indexItems()
   */
  protected static bool $itemIndexed = FALSE;

  /**
   * The test index.
   */
  protected ?IndexInterface $index;

  /**
   * The test node.
   */
  protected ?NodeInterface $node;

  /**
   * The mock HTTP client.
   *
   * @var ClientInterface&\PHPUnit\Framework\MockObject\MockObject|null
   */
  protected ?ClientInterface $httpClient;

  /**
   * The mock flood control service.
   *
   * @var FloodInterface&\PHPUnit\Framework\MockObject\MockObject|null
   */
  protected ?FloodInterface $flood;

  /**
   * The test logger.
   */
  protected ?TestLogger $logger;

  /**
   * The current time simulated in the test, or NULL to use the actual time.
   */
  protected ?int $currentTime;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('search_api', ['search_api_item']);
    // @todo Remove once we depend on Drupal 10.3+.
    if (version_compare(\Drupal::VERSION, '10.2.0', '<')) {
      $this->installSchema('system', ['sequences']);
    }
    $this->installEntitySchema('file');
    $this->installEntitySchema('node');
    $this->installEntitySchema('search_api_task');
    $this->installEntitySchema('user');
    $this->installConfig(['search_api', 'search_api_attachments']);

    // Configure the Search API Attachments module to use our extractor plugin.
    \Drupal::configFactory()->getEditable('search_api_attachments.admin_config')
      ->set('extraction_method', 'searchstax')
      ->set('searchstax_configuration', [
        'endpoint' => 'https://example.com/extract-file',
        'token' => '123456',
        'timeout' => 10,
        'rate_limit' => 30,
      ])
      ->save();

    // Add the "article" content type and a file field to that type.
    NodeType::create([
      'type' => 'article',
      'name' => 'Article',
    ])->save();
    $this->createFileField('field_attachment', 'node', 'article');

    // Add a test file.
    $account = $this->createUser();
    $file = File::create([
      'uid' => $account->id(),
      'filename' => 'test.pdf',
      'uri' => 'public://test.pdf',
      'filemime' => 'application/pdf',
    ]);
    $file->setPermanent();
    file_put_contents($file->getFileUri(), $this->getTestPdfData());
    $file->save();

    // Add a node with the test file as attachment.
    $this->node = Node::create([
      'type' => 'article',
      'title' => 'Test',
      'field_attachment' => $file->id(),
    ]);
    $this->node->save();

    // Add a test index that indexes the attachment field.
    Server::create([
      'id' => 'test_server',
      'name' => 'test_server',
      'backend' => 'search_api_test',
    ])->save();
    $this->index = Index::create([
      'id' => 'test_index',
      'name' => 'test_index',
      'server' => 'test_server',
      'datasource_settings' => [
        'entity:node' => [],
      ],
      'field_settings' => [
        'saa_field_attachment' => [
          'property_path' => 'saa_field_attachment',
          'type' => 'string',
        ],
      ],
      'processor_settings' => [
        'file_attachments' => [
          'excluded_extensions' => '',
          'number_indexed' => 0,
          'number_first_bytes' => '1 MB',
          'max_filesize' => '0',
          'excluded_private' => 1,
          'excluded_mimes' => '',
        ],
      ],
    ]);
    $this->index->setOption('index_directly', FALSE);
    $this->index->save();
    \Drupal::getContainer()
      ->get('search_api.index_task_manager')
      ->addItemsAll($this->index);
    $this->setMethodOverride('backend', 'indexItems', [static::class, 'indexItems']);
  }

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);

    // Set mock HTTP client and flood controller services. (Methods will be
    // defined in the individual test methods.)
    $this->httpClient = $this->createMock(ClientInterface::class);
    $this->flood = $this->createMock(FloodInterface::class);
    $container->set('http_client', $this->httpClient);
    $container->set('flood', $this->flood);

    // For controlling queue worker garbage collection we also need a mock time
    // service.
    /* @see static::$currentTime */
    $mock_builder = $this->getMockBuilder(Time::class)
      ->setConstructorArgs([new RequestStack()]);
    // @todo Remove once we do not test using PHPUnit versions for which
    //   onlyMethods() is not available.
    if (method_exists($mock_builder, 'onlyMethods')) {
      $mock_builder->onlyMethods(['getCurrentTime', 'getRequestTime']);
    }
    else {
      $mock_builder->setMethods(['getCurrentTime', 'getRequestTime']);
    }
    $time = $mock_builder->getMock();
    $mock_time_callback = function (): int {
      return $this->currentTime ?? time();
    };
    $time->method('getCurrentTime')->willReturnCallback($mock_time_callback);
    $time->method('getRequestTime')->willReturnCallback($mock_time_callback);
    $container->set('datetime.time', $time);

    // If the TestLogger class exists (Search API 1.24+), set a logger that will
    // throw exceptions when warnings/errors are logged.
    if (class_exists(TestLogger::class)) {
      $this->logger = new TestLogger('');
      $container->set('logger.factory', $this->logger);
      $container->set('logger.channel.search_api', $this->logger);
      $container->set('logger.channel.search_api_db', $this->logger);
    }
  }

  /**
   * Tests normal indexing functionality.
   */
  public function testNormalIndexingFunctionality(): void {
    $this->flood->expects($this->exactly(1))->method('isAllowed')
      ->willReturnMap([
        ['searchstax_document_extractor', 30, 60, 'https://example.com/extract-file', TRUE],
      ]);
    $this->flood->expects($this->exactly(1))->method('register')
      ->willReturnMap([
        ['searchstax_document_extractor', 60, 'https://example.com/extract-file', NULL],
      ]);
    $this->httpClient->expects($this->exactly(1))->method('request')
      ->willReturnCallback(function (string $method, $uri, array $options = []) {
        $this->assertExpectedHttpRequest(func_get_args());
        return new Response(200, [], json_encode(['text' => 'Test text']));
      });

    $tracker = $this->index->getTrackerInstance();
    $this->assertEquals(1, $tracker->getRemainingItemsCount());
    $this->assertEquals(1, $this->index->indexItems());
    $this->assertEquals(0, $tracker->getRemainingItemsCount());
    $this->assertTrue(static::$itemIndexed);

    $this->assertIndexStatusWarningMessages([]);
  }

  /**
   * Tests indexing functionality when rate limit is reached.
   */
  public function testIndexingRateLimitReached(): void {
    // Fail for the first two calls to isAllowed(), then succeed for the third
    // one.
    $flood_calls_count = 0;
    $this->flood->expects($this->exactly(3))->method('isAllowed')
      ->willReturnCallback(function () use (&$flood_calls_count) {
        $this->assertEquals(
          ['searchstax_document_extractor', 30, 60, 'https://example.com/extract-file'],
          func_get_args(),
        );
        return ++$flood_calls_count > 2;
      });
    $this->flood->expects($this->exactly(1))->method('register')
      ->willReturnMap([
        ['searchstax_document_extractor', 60, 'https://example.com/extract-file', NULL],
      ]);

    // Make sure the file extraction queue is empty.
    /** @var \Drupal\Core\Queue\QueueInterface&\Drupal\Core\Queue\QueueGarbageCollectionInterface $queue */
    $queue = \Drupal::getContainer()->get('queue')->get('search_api_attachments');
    $this->assertEquals(0, $queue->numberOfItems());
    $cron = \Drupal::getContainer()->get('cron');

    // Fail extraction due to flood control. No error should be logged.
    static::$expectExtractedContents = FALSE;
    $tracker = $this->index->getTrackerInstance();
    $this->assertEquals(1, $tracker->getRemainingItemsCount());
    $this->assertEquals(1, $this->index->indexItems());
    $this->assertEquals(0, $tracker->getRemainingItemsCount());
    $this->assertTrue(static::$itemIndexed);
    static::$itemIndexed = FALSE;
    $this->assertEquals(1, $flood_calls_count);

    // File should now be in the queue and extraction should be tried again when
    // running cron. We reject it due to the rate limit again, which means the
    // item will stay in the queue (or be re-added).
    // However, in earlier version of the Search API Attachments module, this
    // functionality is broken, or at least buggy, since the item will be tried
    // again right away, potentially multiple times per cron run. Therefore,
    // in this test, when we execute a cron run it will just keep on trying to
    // extract the contents of our test file until it succeeds (at the third)
    // attempt. The proper behavior only happens in version 10.0.3 and later of
    // the Search API Attachments module (see #3372383).
    if ($this->doesSearchApiAttachmentsModuleHandleDelayedQueueItemsCorrectly()) {
      $this->assertEquals(1, $queue->numberOfItems());
      $cron->run();
      $this->assertEquals(1, $queue->numberOfItems());
      $this->assertEquals(2, $flood_calls_count);
      $this->assertEquals(0, $tracker->getRemainingItemsCount());
      $this->assertFalse(static::$itemIndexed);

      // When file extraction fails due to the rate limit within a queue worker
      // execution, the queue item should be delayed by a minute to make sure
      // that the rate limit has a chance to reset. Make sure that this works
      // correctly by running cron again and verifying that this did not trigger
      // our file extraction code.
      $queue->garbageCollection();
      $this->assertEquals(1, $queue->numberOfItems());
      $cron->run();
      $this->assertEquals(1, $queue->numberOfItems());
      $this->assertEquals(2, $flood_calls_count);
      $this->assertEquals(0, $tracker->getRemainingItemsCount());
      $this->assertFalse(static::$itemIndexed);

      // Simulate the passing of a little over a minute and trigger queue worker
      // garbage collection.
      $this->currentTime = time() + 61;
    }

    $this->assertIndexStatusWarningMessages([
      '1 file attachment on this site is still queued for text extraction. Search results might be incomplete for any words contained in this file attachment until it is processed, for instance, by running cron.',
    ]);

    // Only now do we actually expect a call to the HTTP client since flood
    // control will now pass.
    $this->httpClient->expects($this->exactly(1))->method('request')
      ->willReturnCallback(function (string $method, $uri, array $options = []) {
        $this->assertExpectedHttpRequest(func_get_args());
        return new Response(200, [], json_encode(['text' => 'Test text']));
      });

    static::$expectExtractedContents = TRUE;
    $queue->garbageCollection();
    $this->assertEquals(1, $queue->numberOfItems());
    $cron->run();
    $this->assertEquals(0, $queue->numberOfItems());
    $this->assertEquals(3, $flood_calls_count);
    $this->assertEquals(1, $tracker->getRemainingItemsCount());
    $this->assertEquals(1, $this->index->indexItems());
    $this->assertTrue(static::$itemIndexed);

    $this->assertIndexStatusWarningMessages([]);
  }

  /**
   * Indexes the specified items.
   *
   * @param TestBackend $backend
   *   The backend plugin on which the method was invoked.
   * @param IndexInterface $index
   *   The search index for which items should be indexed.
   * @param array<string, IndexInterface> $items
   *   An array of items to be indexed, keyed by their item IDs.
   *
   * @return list<string>
   *   The IDs of all items that were successfully indexed.
   *
   * @see IndexInterface::indexItems()
   */
  public static function indexItems(TestBackend $backend, IndexInterface $index, array $items): array {
    // We always expect our test node to be indexed.
    static::assertCount(1, $items);
    $item = reset($items);
    static::assertInstanceOf(ItemInterface::class, $item);
    static::assertEquals('entity:node/1:en', $item->getId());
    $field_values = $item->getField('saa_field_attachment')->getValues();
    if (static::$expectExtractedContents) {
      static::assertCount(1, $field_values);
      static::assertEquals(['Test text'], $field_values);
    }
    else {
      // Earlier versions of the FilesExtractor processor even added empty field
      // values, so make sure to allow for that, too.
      static::assertEmpty(array_filter($field_values));
    }
    static::assertFalse(static::$itemIndexed);
    static::$itemIndexed = TRUE;
    return array_keys($items);
  }

  /**
   * Asserts that an HTTP request equals the expected file extraction request.
   *
   * @param array $args
   *   The arguments passed to $this->httpClient->request().
   *
   * @see ClientInterface::request()
   */
  protected function assertExpectedHttpRequest(array $args): void {
    $contents = &$args[2]['multipart'][0]['contents'];
    $file_handle = $contents;
    $this->assertIsResource($file_handle);
    $contents = $this->readFile($file_handle);
    $this->assertEquals(
      [
        'POST',
        'https://example.com/extract-file',
        [
          'timeout' => 10,
          'multipart' => [
            [
              'name' => 'file',
              'contents' => $this->getTestPdfData(),
            ],
          ],
          'headers' => [
            'Authorization' => "Token 123456",
          ],
          'http_errors' => FALSE,
        ],
      ],
      $args,
    );
  }

  /**
   * Retrieves the contents of a test PDF file.
   *
   * @return string
   *   The binary PDF data.
   */
  protected static function getTestPdfData(): string {
    static $pdf_data;
    if (!$pdf_data) {
      $file_path = \Drupal::moduleHandler()->getModule('search_api_attachments')
        ->getPath() . '/data/search_api_attachments_test_extraction.pdf';
      static::assertFileExists($file_path);
      $pdf_data = file_get_contents($file_path);
      static::assertNotEmpty($pdf_data);
    }
    return $pdf_data;
  }

  /**
   * Retrieves the entire contents of a file.
   *
   * @param resource $file_handle
   *   The file handle.
   *
   * @return string
   *   The file contents.
   */
  protected function readFile($file_handle): string {
    $contents = '';
    while (!feof($file_handle)) {
      $contents .= fread($file_handle, 1024);
    }
    fclose($file_handle);
    return $contents;
  }

  /**
   * Checks if the SA Attachments module handles delayed queue items correctly.
   *
   * @return bool
   *   TRUE if the Search API Attachments module has version 10.0.3 or later,
   *   FALSE otherwise.
   *
   * @see https://www.drupal.org/node/3372383
   */
  protected function doesSearchApiAttachmentsModuleHandleDelayedQueueItemsCorrectly(): bool {
    try {
      if (class_exists(InstalledVersions::class)) {
        $saa_version = InstalledVersions::getVersion('drupal/search_api_attachments');
        return version_compare($saa_version, '10.0.3', '>=');
      }
    }
    catch (\OutOfBoundsException $ignored) {
    }
    // If the module was not installed via Composer, or if something else went
    // wrong, use the presence of a class constant that was removed between
    // 10.0.2 and 10.0.3, which is obviously not ideal but should work well
    // enough. (The class itself was added in 10.0.2, which makes the check a
    // bit trickier.)
    return class_exists(Files::class) && !defined(Files::class . "::DEFAULT_FOLDER");
  }

  /**
   * Asserts that the expected warnings are added to the index status form.
   *
   * @param list<string> $expected_messages
   *   The expected warning messages.
   *
   * @see \Drupal\searchstax\Hook\UnindexedAttachmentsInfo::alterIndexStatusForm()
   */
  protected function assertIndexStatusWarningMessages(array $expected_messages): void {
    $hook_service = \Drupal::service(UnindexedAttachmentsInfo::class);
    if (method_exists($this, 'createStub')) {
      $messenger = $this->createStub(MessengerInterface::class);
    }
    else {
      $messenger = $this->createMock(MessengerInterface::class);
    }
    $messages = [];
    $messenger->method('addWarning')
      ->willReturnCallback(function ($message) use ($messenger, &$messages) {
        $messages[] = "$message";
        return $messenger;
      });
    $hook_service->setMessenger($messenger);
    $form['#index'] = Index::load('test_index');
    $hook_service->alterIndexStatusForm($form, new FormState(), 'search_api_index_status');

    $this->assertEquals($expected_messages, $messages);
  }

}
