<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\ExecutableResult;
use Drupal\tool\FailureCategory;

/**
 * Tests the ExecutableResult value object.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\ExecutableResult
 */
class ExecutableResultTest extends UnitTestCase {

  /**
   * Tests NULL context values normalize to an empty array (#3582962).
   *
   * The getter always returns an array so consumers can iterate without
   * null checks; a tool without outputs reports [].
   *
   * @covers ::__construct
   * @covers ::getContextValues
   */
  public function testNullContextValuesNormalizeToEmptyArray(): void {
    $message = new TranslatableMarkup('Done.');

    $this->assertSame([], (new ExecutableResult(TRUE, $message, NULL))->getContextValues());
    $this->assertSame([], ExecutableResult::success($message, NULL)->getContextValues());
    $this->assertSame([], ExecutableResult::failure($message, NULL)->getContextValues());
    $this->assertSame([], ExecutableResult::success($message)->getContextValues());
  }

  /**
   * Tests provided context values pass through unchanged.
   *
   * @covers ::getContextValues
   */
  public function testContextValuesPassThrough(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'), ['a' => 1]);
    $this->assertSame(['a' => 1], $result->getContextValues());
    $this->assertTrue($result->isSuccess());
  }

  /**
   * Tests a successful result never reports a failure category.
   *
   * @covers ::getFailureCategory
   */
  public function testSuccessHasNoFailureCategory(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'));
    $this->assertNull($result->getFailureCategory());
  }

  /**
   * Tests failure() defaults to the Input category.
   *
   * A tool that calls ExecutableResult::failure($message) directly, without
   * naming a category, keeps the behavior it had before #3582993: consumers
   * such as ToolPluginBase::getStructuredOutput() still attach the input
   * schema for it.
   *
   * @covers ::failure
   * @covers ::getFailureCategory
   */
  public function testFailureDefaultsToInputCategory(): void {
    $result = ExecutableResult::failure(new TranslatableMarkup('Failed.'));
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());
  }

  /**
   * Tests an explicit failure category comes back unchanged.
   *
   * @covers ::failure
   * @covers ::getFailureCategory
   */
  public function testFailureReportsExplicitCategory(): void {
    $result = ExecutableResult::failure(new TranslatableMarkup('Denied.'), NULL, FailureCategory::Access);
    $this->assertSame(FailureCategory::Access, $result->getFailureCategory());

    $result = ExecutableResult::failure(new TranslatableMarkup('Broke.'), NULL, FailureCategory::Runtime);
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

  /**
   * Tests a result that declares nothing is uncacheable (#3583095).
   *
   * @covers ::getCacheContexts
   * @covers ::getCacheTags
   * @covers ::getCacheMaxAge
   */
  public function testUndeclaredResultIsUncacheable(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'));
    $this->assertInstanceOf(CacheableDependencyInterface::class, $result);
    $this->assertSame([], $result->getCacheContexts());
    $this->assertSame([], $result->getCacheTags());
    $this->assertSame(0, $result->getCacheMaxAge());
  }

  /**
   * Tests a declared dependency makes the result cacheable.
   *
   * The dependency's permanent max-age must not be lowered by the
   * uncacheable default the result started from.
   *
   * @covers ::withCacheableDependency
   * @covers ::getCacheMaxAge
   */
  public function testDeclaredDependencyMakesResultCacheable(): void {
    $original = ExecutableResult::success(new TranslatableMarkup('Done.'), ['a' => 1]);
    $result = $original->withCacheableDependency((new CacheableMetadata())->setCacheTags(['node:1'])->setCacheContexts(['user.permissions']));

    $this->assertSame(['node:1'], $result->getCacheTags());
    $this->assertSame(['user.permissions'], $result->getCacheContexts());
    $this->assertSame(Cache::PERMANENT, $result->getCacheMaxAge());
    $this->assertSame(['a' => 1], $result->getContextValues());
    $this->assertSame(0, $original->getCacheMaxAge(), 'The original result is left unchanged.');
  }

  /**
   * Tests an empty CacheableMetadata declares a permanently cacheable result.
   *
   * @covers ::withCacheableDependency
   */
  public function testEmptyDependencyDeclaresPermanent(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'))->withCacheableDependency(new CacheableMetadata());
    $this->assertSame(Cache::PERMANENT, $result->getCacheMaxAge());
  }

  /**
   * Tests dependencies merge, with the lowest max-age winning.
   *
   * @covers ::withCacheableDependency
   */
  public function testDependenciesMerge(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'))
      ->withCacheableDependency((new CacheableMetadata())->setCacheTags(['node:1']))
      ->withCacheableDependency((new CacheableMetadata())->setCacheTags(['node:2'])->setCacheMaxAge(60));
    $this->assertSame(['node:1', 'node:2'], $result->getCacheTags());
    $this->assertSame(60, $result->getCacheMaxAge());
  }

  /**
   * Tests a dependency without cacheability keeps the result uncacheable.
   *
   * @covers ::withCacheableDependency
   */
  public function testUncacheableDependencyKeepsResultUncacheable(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'))->withCacheableDependency(new \stdClass());
    $this->assertSame(0, $result->getCacheMaxAge());
  }

  /**
   * Tests a failure is uncacheable even with a declared dependency.
   *
   * @covers ::getCacheMaxAge
   */
  public function testFailureIsUncacheable(): void {
    $result = ExecutableResult::failure(new TranslatableMarkup('Failed.'), NULL, FailureCategory::Runtime)
      ->withCacheableDependency((new CacheableMetadata())->setCacheTags(['node:1']));
    $this->assertSame(0, $result->getCacheMaxAge());
    $this->assertSame(['node:1'], $result->getCacheTags());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

}
