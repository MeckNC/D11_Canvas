<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolOperation;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests ToolDefinition behavior.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Tool\ToolDefinition
 */
#[RunTestsInSeparateProcesses]
class ToolDefinitionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * Tests get() returns NULL for uninitialized and unknown properties.
   *
   * Regression test: get() must use isset() semantics so declared-but-
   * uninitialized typed properties (e.g. a definition without a 'deriver')
   * return NULL as documented instead of throwing "Typed property must not
   * be accessed before initialization".
   *
   * @covers ::get
   */
  public function testGetReturnsNullForUninitializedProperties(): void {
    $definition = $this->container->get('plugin.manager.tool')->getDefinition('greeting_tool');
    $this->assertInstanceOf(ToolDefinition::class, $definition);

    // Set properties return their values.
    $this->assertSame('greeting_tool', $definition->get('id'));

    // greeting_tool declares no deriver; the typed property is uninitialized
    // and must read as NULL, not throw.
    $this->assertNull($definition->get('deriver'));

    // Unknown properties also return NULL.
    $this->assertNull($definition->get('does_not_exist'));
  }

  /**
   * Tests an undeclared destructive flag follows the operation.
   *
   * A tool that says nothing counts as destructive when its operation
   * modifies state and not otherwise, which is what an MCP client assumes of
   * a tool without a destructive hint; a declaration either way wins
   * (#3583086).
   */
  public function testDestructiveFollowsTheOperationWhenUndeclared(): void {
    $definition = static fn (ToolOperation $operation, ?bool $destructive = NULL): ToolDefinition => new ToolDefinition([
      'id' => 'probe',
      'label' => new TranslatableMarkup('Probe'),
      'description' => new TranslatableMarkup('A probe.'),
      'operation' => $operation,
      'destructive' => $destructive,
    ]);

    $this->assertFalse($definition(ToolOperation::Read)->isDestructive());
    $this->assertFalse($definition(ToolOperation::Explain)->isDestructive());
    $this->assertFalse($definition(ToolOperation::Transform)->isDestructive());
    $this->assertTrue($definition(ToolOperation::Write)->isDestructive());
    $this->assertTrue($definition(ToolOperation::Trigger)->isDestructive());

    $this->assertFalse($definition(ToolOperation::Write, FALSE)->isDestructive(), 'A write tool that only adds data says so.');
    $this->assertTrue($definition(ToolOperation::Read, TRUE)->isDestructive(), 'A declaration wins over the operation.');

    $declared = $definition(ToolOperation::Write, FALSE);
    $this->assertTrue($declared->setDestructive(NULL)->isDestructive(), 'Clearing the declaration hands the answer back to the operation.');
    $this->assertFalse($declared->setDestructive(FALSE)->isDestructive());
  }

  /**
   * Tests the #[Tool] attribute hands an undeclared flag through discovery.
   *
   * The attribute's default is NULL, and discovery keeps it, so a discovered
   * Write tool that says nothing is destructive, a Read one is not, and a
   * declaration still wins over the operation (#3583086).
   */
  public function testDiscoveredDestructiveFollowsTheOperationUnlessDeclared(): void {
    $manager = $this->container->get('plugin.manager.tool');

    $write = $manager->getDefinition('optional_map_tool');
    $this->assertSame(ToolOperation::Write, $write->getOperation());
    $this->assertNull($write->get('destructive'));
    $this->assertTrue($write->isDestructive());

    $read = $manager->getDefinition('no_requirements_tool');
    $this->assertNull($read->get('destructive'));
    $this->assertFalse($read->isDestructive());

    $declared = $manager->getDefinition('greeting_tool');
    $this->assertSame(ToolOperation::Transform, $declared->getOperation());
    $this->assertTrue($declared->get('destructive'));
    $this->assertTrue($declared->isDestructive(), 'A declaration wins over a non-modifying operation.');
  }

}
