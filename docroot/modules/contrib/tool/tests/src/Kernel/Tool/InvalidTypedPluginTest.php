<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use ColinODell\PsrTestLogger\TestLogger;
use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Cache\NullBackend;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool_invalid_test\Plugin\tool\Tool\EmptyOperationTool;
use Drupal\tool_invalid_test\Plugin\tool\Tool\EntityAccessOverrideTool;
use Drupal\tool_invalid_test\Plugin\tool\Tool\NothingToRunTool;
use Drupal\tool_invalid_test\Plugin\tool\Tool\UnknownInputTool;
use Drupal\tool_test\Method\UnmarkedSession;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests discovery when a typed plugin's signature cannot be described.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class InvalidTypedPluginTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'tool', 'tool_test', 'tool_invalid_test'];

  /**
   * The broken plugin is logged and left out; the other tools remain.
   */
  public function testInvalidTypedPluginIsSkippedAndLogged(): void {
    $logger = new TestLogger();

    $definitions = $this->createManager($logger)->getDefinitions();

    $this->assertArrayHasKey('typed_entity_tool', $definitions);
    $this->assertArrayNotHasKey('unmarked_return_tool', $definitions);
    $this->assertArrayNotHasKey('empty_operation_tool', $definitions);
    $this->assertArrayNotHasKey('entity_access_override_tool', $definitions);
    $this->assertArrayNotHasKey('nothing_to_run_tool', $definitions);
    $this->assertArrayNotHasKey('unknown_input_tool', $definitions);
    $messages = array_map(static fn(array $record): string => strtr($record['message'], array_filter($record['context'], 'is_scalar')), $logger->records);
    sort($messages);
    $this->assertSame([
      'Skipped the tool empty_operation_tool: An attribute on ' . EmptyOperationTool::class . '::__invoke() cannot be read: ToolEntityInput needs an entity access operation such as "view" or "update".',
      'Skipped the tool entity_access_override_tool: ' . EntityAccessOverrideTool::class . ' overrides access(), which would skip the entity operations its #[ToolEntityInput] parameters declare. Override checkAccess() instead.',
      'Skipped the tool nothing_to_run_tool: ' . NothingToRunTool::class . ' must either override doExecute() or declare a public __invoke() method.',
      'Skipped the tool unknown_input_tool: ' . UnknownInputTool::class . '::__invoke() declares an input "other" that is not one of its parameters.',
      'Skipped the tool unmarked_return_tool: ' . UnmarkedSession::class . ' has no member marked #[ToolProperty], so there is nothing to publish. Mark the members to publish, or return a documented array shape.',
    ], $messages);
  }

  /**
   * Without a logger, the broken plugin fails discovery.
   */
  public function testInvalidTypedPluginFailsWithoutLogger(): void {
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->createManager(NULL)->getDefinitions();
  }

  /**
   * Creates a tool manager that does not cache definitions.
   */
  private function createManager(?TestLogger $logger): ToolManager {
    return new ToolManager(
      $this->container->get('container.namespaces'),
      new NullBackend('tool'),
      $this->container->get('module_handler'),
      $this->container->get('entity_type.manager'),
      $this->container->get('config.typed'),
      $this->container->get('entity_type.bundle.info'),
      [],
      $logger,
    );
  }

}
