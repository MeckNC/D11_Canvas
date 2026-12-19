<?php

namespace Drupal\Tests\acquia_purge\Kernel\Plugin\Purge\Purger;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\acquia_purge\Plugin\Purge\Purger\AcquiaCloudPurger;
use Drupal\acquia_purge\Plugin\Purge\TagsHeader\AcquiaCloudTagsHeader;
use Drupal\purge\Logger\LoggerChannelPart;
use Drupal\purge\Plugin\Purge\Invalidation\InvalidationInterface;
use Drupal\Tests\acquia_purge\Kernel\AcquiaPurgeKernelTestBase;
use Psr\Log\NullLogger;

/**
 * Tests the AcquiaCloudPurger plugin.
 *
 * @group acquia_purge
 */
#[CoversClass(AcquiaCloudPurger::class)]
#[Group('acquia_purge')]
#[RunTestsInSeparateProcesses]
class AcquiaCloudPurgerTest extends AcquiaPurgeKernelTestBase {

  /**
   * The purger plugin under test.
   */
  protected AcquiaCloudPurger $purger;

  /**
   * Creates an AcquiaCloudPurger instance with mocked dependencies.
   *
   * @param array $responses
   *   Mock HTTP responses.
   * @param array $platformOverrides
   *   Platform info overrides.
   *
   * @return \Drupal\acquia_purge\Plugin\Purge\Purger\AcquiaCloudPurger
   *   The configured purger.
   */
  protected function createPurger(array $responses = [], array $platformOverrides = []): AcquiaCloudPurger {
    $httpClient = $this->createMockHttpClient($responses);
    $platformInfo = $this->createMockPlatformInfo($platformOverrides);

    $purger = new AcquiaCloudPurger(
      $platformInfo,
      $httpClient,
      ['id' => 'acquia_purge_test'],
      'acquia_purge',
      [
        'id' => 'acquia_purge',
        'label' => 'Acquia Cloud',
        'description' => 'Invalidate content from Acquia Cloud.',
        'types' => ['url', 'wildcardurl', 'tag', 'everything'],
        'cooldown_time' => 0.2,
        'multi_instance' => FALSE,
        'configform' => '',
      ]
    );

    $logger = new LoggerChannelPart(new NullLogger(), 0, []);
    $purger->setLogger($logger);

    return $purger;
  }

  /**
   * Creates a mock invalidation object.
   *
   * @param string $type
   *   The invalidation type.
   * @param string $expression
   *   The expression value.
   *
   * @return \Drupal\purge\Plugin\Purge\Invalidation\InvalidationInterface
   *   The mock invalidation.
   */
  protected function createMockInvalidation(string $type, string $expression): InvalidationInterface {
    $invalidation = $this->createStub(InvalidationInterface::class);
    $invalidation->method('getType')->willReturn($type);
    $invalidation->method('getExpression')->willReturn($expression);
    $invalidation->method('getId')->willReturn(uniqid());

    $state = InvalidationInterface::FRESH;
    $invalidation->method('getState')->willReturnCallback(function () use (&$state) {
      return $state;
    });
    $invalidation->method('setState')->willReturnCallback(function ($newState) use (&$state) {
      $state = $newState;
    });

    return $invalidation;
  }

  /**
   * Tests successful tag invalidation.
   */
  public function testInvalidateTagsSuccess(): void {
    $responses = [
      $this->createVarnishBanTagsResponse(),
      $this->createVarnishBanTagsResponse(),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('tag', 'node:1');
    $purger->invalidateTags([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Tests that tags containing whitespace are purged rather than failed.
   *
   * Only hashes go over the wire, so the BAN must carry the same hash the
   * response header emitted for the tag. A FAILED state would make purge
   * requeue the item and retry it forever.
   */
  public function testInvalidateTagsWithWhitespaceSucceeds(): void {
    $responses = [
      $this->createVarnishBanTagsResponse(),
      $this->createVarnishBanTagsResponse(),
    ];
    $purger = $this->createPurger($responses);

    $tag = 'redirect_path:example ';
    $invalidation = $this->createMockInvalidation('tag', $tag);
    $purger->invalidateTags([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
    $expected_header = (string) (new AcquiaCloudTagsHeader([], 'acquiapurgecloudtagsheader', []))->getValue([$tag]);
    $this->assertEquals($expected_header, $this->mockHandler->getLastRequest()->getHeaderLine('X-Acquia-Purge-Tags'));
  }

  /**
   * Tests that tags are batched into groups.
   */
  public function testInvalidateTagsBatching(): void {
    $tags = [];
    for ($i = 0; $i < 20; $i++) {
      $tags[] = $this->createMockInvalidation('tag', "node:$i");
    }

    $responses = array_fill(0, 8, $this->createVarnishBanTagsResponse());
    $purger = $this->createPurger($responses);
    $purger->invalidateTags($tags);

    foreach ($tags as $tag) {
      $this->assertEquals(InvalidationInterface::SUCCEEDED, $tag->getState());
    }
  }

  /**
   * Tests that partial balancer failure fails all tags in group.
   */
  public function testInvalidateTagsPartialFailure(): void {
    $responses = [
      $this->createVarnishBanTagsResponse(),
      $this->createVarnishErrorResponse(403),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('tag', 'node:1');
    $purger->invalidateTags([$invalidation]);

    $this->assertEquals(InvalidationInterface::FAILED, $invalidation->getState());
  }

  /**
   * Tests successful URL invalidation.
   */
  public function testInvalidateUrlsSuccess(): void {
    $responses = [
      $this->createVarnishPurgeResponse(),
      $this->createVarnishPurgeResponse(),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('url', 'https://example.com/page');
    $purger->invalidateUrls([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Tests that 404 is a valid response for URL PURGE.
   */
  public function testInvalidateUrlsAccepts404(): void {
    $responses = [
      $this->createVarnishNotFoundResponse(),
      $this->createVarnishNotFoundResponse(),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('url', 'https://example.com/notfound');
    $purger->invalidateUrls([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Tests URL invalidation with partial failure.
   */
  public function testInvalidateUrlsPartialFailure(): void {
    $responses = [
      $this->createVarnishPurgeResponse(),
      $this->createVarnishErrorResponse(403),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('url', 'https://example.com/page');
    $purger->invalidateUrls([$invalidation]);

    $this->assertEquals(InvalidationInterface::FAILED, $invalidation->getState());
  }

  /**
   * Tests successful wildcard URL invalidation.
   */
  public function testInvalidateWildcardUrlsSuccess(): void {
    $responses = [
      $this->createVarnishBanUrlResponse(TRUE),
      $this->createVarnishBanUrlResponse(TRUE),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('wildcardurl', 'https://example.com/path/*');
    $purger->invalidateWildcardUrls([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Tests successful everything invalidation.
   */
  public function testInvalidateEverythingSuccess(): void {
    $responses = [
      $this->createVarnishBanSiteResponse(),
      $this->createVarnishBanSiteResponse(),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('everything', '');
    $purger->invalidateEverything([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Tests everything invalidation with partial failure.
   */
  public function testInvalidateEverythingPartialFailure(): void {
    $responses = [
      $this->createVarnishBanSiteResponse(),
      $this->createVarnishErrorResponse(500),
    ];
    $purger = $this->createPurger($responses);

    $invalidation = $this->createMockInvalidation('everything', '');
    $purger->invalidateEverything([$invalidation]);

    $this->assertEquals(InvalidationInterface::FAILED, $invalidation->getState());
  }

  /**
   * Tests that ideal conditions limit scales with balancer count.
   */
  public function testGetIdealConditionsLimit(): void {
    $purger = $this->createPurger([], ['balancerAddresses' => ['10.0.0.1', '10.0.0.2']]);
    $this->assertEquals(100, $purger->getIdealConditionsLimit());

    $purger = $this->createPurger([], ['balancerAddresses' => ['10.0.0.1']]);
    $this->assertEquals(200, $purger->getIdealConditionsLimit());

    $purger = $this->createPurger([], ['balancerAddresses' => []]);
    $this->assertEquals(100, $purger->getIdealConditionsLimit());
  }

  /**
   * Tests that routeTypeToMethod returns correct mappings.
   */
  public function testRouteTypeToMethod(): void {
    $purger = $this->createPurger([]);

    $this->assertEquals('invalidateTags', $purger->routeTypeToMethod('tag'));
    $this->assertEquals('invalidateUrls', $purger->routeTypeToMethod('url'));
    $this->assertEquals('invalidateWildcardUrls', $purger->routeTypeToMethod('wildcardurl'));
    $this->assertEquals('invalidateEverything', $purger->routeTypeToMethod('everything'));
    $this->assertEquals('invalidate', $purger->routeTypeToMethod('unknown'));
  }

  /**
   * Tests that hasRuntimeMeasurement returns TRUE.
   */
  public function testHasRuntimeMeasurement(): void {
    $purger = $this->createPurger([]);
    $this->assertTrue($purger->hasRuntimeMeasurement());
  }

  /**
   * Tests multiple tags in a single request batch.
   */
  public function testMultipleTagsInSingleBatch(): void {
    $responses = [
      $this->createVarnishBanTagsResponse(),
      $this->createVarnishBanTagsResponse(),
    ];
    $purger = $this->createPurger($responses);

    $invalidations = [
      $this->createMockInvalidation('tag', 'node:1'),
      $this->createMockInvalidation('tag', 'node:2'),
      $this->createMockInvalidation('tag', 'node:3'),
    ];
    $purger->invalidateTags($invalidations);

    foreach ($invalidations as $inv) {
      $this->assertEquals(InvalidationInterface::SUCCEEDED, $inv->getState());
    }
  }

  /**
   * Tests multiple URLs are purged independently.
   */
  public function testMultipleUrlsIndependent(): void {
    $responses = [
      $this->createVarnishPurgeResponse(),
      $this->createVarnishPurgeResponse(),
      $this->createVarnishPurgeResponse(),
      $this->createVarnishErrorResponse(403),
    ];
    $purger = $this->createPurger($responses);

    $inv1 = $this->createMockInvalidation('url', 'https://example.com/page1');
    $inv2 = $this->createMockInvalidation('url', 'https://example.com/page2');

    $purger->invalidateUrls([$inv1, $inv2]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $inv1->getState());
    $this->assertEquals(InvalidationInterface::FAILED, $inv2->getState());
  }

  /**
   * Tests empty invalidation array does not cause errors.
   */
  public function testEmptyInvalidationArray(): void {
    $purger = $this->createPurger([]);
    $purger->invalidateTags([]);
    $this->assertTrue(TRUE);
  }

  /**
   * Tests single balancer configuration.
   */
  public function testSingleBalancer(): void {
    $responses = [
      $this->createVarnishBanTagsResponse(),
    ];
    $purger = $this->createPurger($responses, ['balancerAddresses' => ['10.0.0.1']]);

    $invalidation = $this->createMockInvalidation('tag', 'node:1');
    $purger->invalidateTags([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Tests that invalidate() throws an exception.
   */
  public function testInvalidateThrowsException(): void {
    $purger = $this->createPurger([]);

    $this->expectException(\Exception::class);
    $purger->invalidate([]);
  }

  /**
   * Tests that 421 responses are caught and don't crash the process.
   *
   * When a balancer returns 421 (Misdirected Request) due to VCL ACL
   * misconfiguration, the exception should be caught and logged rather
   * than terminating the PHP process.
   */
  public function testInvalidateTagsCatches421Exception(): void {
    $responses = [
      $this->createVarnishErrorResponse(421),
      $this->createVarnishBanTagsResponse(),
    ];
    $purger = $this->createPurger($responses, ['balancerAddresses' => ['10.0.0.1', '10.0.0.2']]);

    $invalidation = $this->createMockInvalidation('tag', 'node:1');
    $purger->invalidateTags([$invalidation]);

    // The invalidation should fail due to partial failure, but importantly
    // no exception should have been thrown to crash the process.
    $this->assertEquals(InvalidationInterface::FAILED, $invalidation->getState());
  }

  /**
   * Tests URL invalidation only rewrites the host, not the whole URL.
   *
   * When the URL path or query contains the same string as the hostname
   * (e.g. a multisite files path such as /sites/example.com/files/), only
   * the actual host should be replaced with the balancer IP.
   *
   * @see https://www.drupal.org/project/acquia_purge/issues/3527018
   */
  public function testInvalidateUrlsPreservesHostnameInPath(): void {
    $purger = $this->createPurger(
      [$this->createVarnishPurgeResponse()],
      ['balancerAddresses' => ['10.0.0.1']]
    );

    $invalidation = $this->createMockInvalidation(
      'url',
      'https://example.com/sites/example.com/files/test.json?next=https://example.com/'
    );
    $purger->invalidateUrls([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
    $request = $this->mockHandler->getLastRequest();
    $this->assertEquals(
      'https://10.0.0.1/sites/example.com/files/test.json?next=https://example.com/',
      (string) $request->getUri()
    );
    $this->assertEquals('example.com', $request->getHeaderLine('Host'));
  }

  /**
   * Tests wildcard URL invalidation only rewrites the host, not the path.
   *
   * @see https://www.drupal.org/project/acquia_purge/issues/3527018
   */
  public function testInvalidateWildcardUrlsPreservesHostnameInPath(): void {
    $purger = $this->createPurger(
      [$this->createVarnishBanUrlResponse(TRUE)],
      ['balancerAddresses' => ['10.0.0.1']]
    );

    $invalidation = $this->createMockInvalidation(
      'wildcardurl',
      'https://example.com/sites/example.com/files/*'
    );
    $purger->invalidateWildcardUrls([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
    $request = $this->mockHandler->getLastRequest();
    // Wildcard BANs are always sent over plain HTTP.
    $this->assertEquals(
      'http://10.0.0.1/sites/example.com/files/*',
      (string) $request->getUri()
    );
    $this->assertEquals('example.com', $request->getHeaderLine('Host'));
  }

  /**
   * Tests that invalidations succeed as no-ops outside Acquia Cloud.
   *
   * Outside Acquia Cloud there are no balancers, so no requests are sent. The
   * invalidations must be marked SUCCEEDED rather than FAILED, otherwise Purge
   * releases them back to the queue and retries them forever.
   *
   * @dataProvider providerNonAcquiaCloud
   */
  #[DataProvider('providerNonAcquiaCloud')]
  public function testNonAcquiaCloudIsNoop(string $method, string $type, string $expression): void {
    // The empty mock response queue makes any HTTP request throw, so a
    // SUCCEEDED state also proves that no request was attempted.
    $purger = $this->createPurger([], [
      'balancerAddresses' => [],
      'balancerToken' => '',
      'siteIdentifier' => '',
      'siteName' => '',
      'siteGroup' => '',
      'siteEnvironment' => '',
      'isAcquiaCloud' => FALSE,
    ]);

    $invalidation = $this->createMockInvalidation($type, $expression);
    $purger->$method([$invalidation]);

    $this->assertEquals(InvalidationInterface::SUCCEEDED, $invalidation->getState());
  }

  /**
   * Data provider for testNonAcquiaCloudIsNoop().
   */
  public static function providerNonAcquiaCloud(): array {
    return [
      ['invalidateTags', 'tag', 'node:1'],
      ['invalidateUrls', 'url', 'https://example.com/page'],
      ['invalidateWildcardUrls', 'wildcardurl', 'https://example.com/path/*'],
      ['invalidateEverything', 'everything', ''],
    ];
  }

}
