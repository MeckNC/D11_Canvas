<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\tool\ExecutableResult;
use Drupal\tool\FormattedExecutableResult;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the cacheability a tool result and its formatted result carry.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class ToolResultCacheabilityTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
    'tool',
    'tool_test',
    'node',
    'field',
    'text',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installSchema('node', ['node_access']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
  }

  /**
   * Tests the node a tool declared reaches the result and the formatted one.
   *
   * Without an invoker that asks for handles nothing is transformed, so the
   * formatted result is exactly as cacheable as the raw one.
   */
  public function testDeclaredDependencyMakesTheResultCacheable(): void {
    $node = $this->createNode();
    $tool = $this->executeTool($node, NULL);

    $result = $tool->getResult();
    $this->assertSame(Cache::PERMANENT, $result->getCacheMaxAge());
    $this->assertSame($node->getCacheTags(), $result->getCacheTags());

    $formatted = $tool->getFormattedResult();
    $this->assertSame(Cache::PERMANENT, $formatted->getCacheMaxAge());
    $this->assertSame($node->getCacheTags(), $formatted->getCacheTags());
  }

  /**
   * Tests a handle in the formatted result keeps it out of every cache.
   *
   * The handle is stored in the user's private tempstore while formatting,
   * so a cached copy would skip that. The raw result stays cacheable.
   */
  public function testHandleMakesTheFormattedResultUncacheable(): void {
    $node = $this->createNode();
    $tool = $this->executeTool($node, new Invoker('tool_test', InvokerCapability::EntitiesAsHandles));

    $formatted = $tool->getFormattedResult();
    $this->assertStringStartsWith('handle:', $formatted->getContextValues()['node']);
    $this->assertSame(0, $formatted->getCacheMaxAge());
    $this->assertSame($node->getCacheTags(), $formatted->getCacheTags());
    $this->assertSame(Cache::PERMANENT, $tool->getResult()->getCacheMaxAge());
  }

  /**
   * Tests entities returned through any outputs cannot cache user handles.
   */
  public function testAnyOutputHandlesAreUncacheable(): void {
    $node = $this->createNode();
    $any = new OutputDefinition('any', 'Value', 'Any value.');
    $cases = [
      'top-level' => [$any, $node, []],
      'list item' => [
        new ListOutputDefinition('Values', 'Any values.', item_definition: $any),
        [$node],
        [0],
      ],
      'map property' => [
        new MapOutputDefinition('Values', 'Any values.', property_definitions: ['entity' => $any]),
        ['entity' => $node],
        ['entity'],
      ],
    ];

    foreach ($cases as $name => [$output_definition, $value, $path]) {
      $definition = new ToolDefinition([
        'id' => 'cacheable_any_tool',
        'output_definitions' => ['value' => $output_definition],
      ]);
      $result = ExecutableResult::success(new TranslatableMarkup('Read the node.'), ['value' => $value])
        ->withCacheableDependency($node);

      foreach ([FALSE, TRUE] as $handles) {
        $tool = $this->getMockBuilder(ToolBase::class)
          ->setConstructorArgs([
            [],
            'cacheable_any_tool',
            $definition,
            $this->container->get('current_user'),
            $this->container->get('event_dispatcher'),
            $this->container->get('logger.channel.tool'),
          ])
          ->onlyMethods(['doExecute'])
          ->getMock();
        $tool->method('doExecute')->willReturn($result);
        if ($handles) {
          $tool->setInvoker(new Invoker('tool_test', InvokerCapability::EntitiesAsHandles));
        }
        $tool->execute();
        $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());

        $formatted = $tool->getFormattedResult();
        $formatted_value = $formatted->getContextValues()['value'];
        foreach ($path as $key) {
          $formatted_value = $formatted_value[$key];
        }
        if ($handles) {
          $this->assertStringStartsWith('handle:', $formatted_value, $name);
        }
        else {
          $this->assertSame($node, $formatted_value, $name);
        }
        $this->assertSame($handles ? 0 : Cache::PERMANENT, $formatted->getCacheMaxAge(), $name);
        $this->assertSame($node->getCacheTags(), $formatted->getCacheTags(), $name);
        $this->assertSame(Cache::PERMANENT, $tool->getResult()->getCacheMaxAge(), $name);
      }
    }
  }

  /**
   * Tests only a content entity swapped out for a handle lowers the max-age.
   */
  public function testSwappedEntityMakesTheFormattedResultUncacheable(): void {
    $node = $this->createNode();
    $original = ExecutableResult::success(new TranslatableMarkup('Read the node.'), ['nodes' => [$node]])
      ->withCacheableDependency($node);

    $passed_through = new FormattedExecutableResult($original, ['nodes' => [$node]]);
    $this->assertInstanceOf(CacheableDependencyInterface::class, $passed_through);
    $this->assertSame(Cache::PERMANENT, $passed_through->getCacheMaxAge());
    $this->assertSame($node->getCacheTags(), $passed_through->getCacheTags());

    $swapped = new FormattedExecutableResult($original, ['nodes' => ['handle:abc']]);
    $this->assertSame(0, $swapped->getCacheMaxAge());
    $this->assertSame($node->getCacheTags(), $swapped->getCacheTags());
  }

  /**
   * Creates and saves an article.
   */
  private function createNode(): NodeInterface {
    $node = Node::create(['type' => 'article', 'title' => 'Cached']);
    $node->save();
    return $node;
  }

  /**
   * Executes cacheable_node_tool for the given node and invoker.
   */
  private function executeTool(NodeInterface $node, ?Invoker $invoker): ToolInterface {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('cacheable_node_tool', [], $invoker);
    $tool->setInputValue('node', $node);
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    return $tool;
  }

}
