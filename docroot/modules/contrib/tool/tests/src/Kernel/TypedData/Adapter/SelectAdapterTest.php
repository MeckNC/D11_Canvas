<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\TypedData\DataDefinition;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\tool\Plugin\tool\TypedData\Adapter\SelectAdapter;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterInterface;

/**
 * Tests the select adapter and its empty option rule (#3583052, #3583055).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class SelectAdapterTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool', 'tool_test', 'user'];

  /**
   * Builds a choice definition.
   */
  private function choice(bool $required): DataDefinition {
    return DataDefinition::create('string')
      ->setLabel('Color')
      ->setRequired($required)
      ->addConstraint('Choice', ['choices' => ['red', 'green']]);
  }

  /**
   * Tests the options come from the Choice constraint, under the label.
   */
  public function testOptionsComeFromTheChoice(): void {
    $definition = $this->choice(TRUE);
    $adapter = $this->adapterFor($definition);
    $this->assertInstanceOf(SelectAdapter::class, $adapter);
    $element = $adapter->buildElement($definition, 'green');

    $this->assertSame('select', $element['#type']);
    $this->assertSame(['red' => 'red', 'green' => 'green'], $element['#options']);
    $this->assertSame('Color', (string) $element['#title']);
    $this->assertArrayNotHasKey('value', $element);
  }

  /**
   * Tests an optional select offers "- None -", whatever it holds.
   */
  public function testOptionalSelectOffersNone(): void {
    $definition = $this->choice(FALSE);
    $adapter = $this->adapterFor($definition);

    $element = $adapter->buildElement($definition, NULL);
    $this->assertSame('', $element['#default_value']);
    $this->assertSame('', $element['#empty_value']);
    $this->assertSame('- None -', (string) $element['#empty_option']);
    $this->assertFalse($element['#required']);

    $element = $adapter->buildElement($definition, 'red');
    $this->assertSame('red', $element['#default_value']);
    $this->assertSame('- None -', (string) $element['#empty_option']);
  }

  /**
   * Tests a required select holding nothing valid offers "- Select -".
   */
  public function testRequiredSelectOffersSelectUntilOneIsHeld(): void {
    $definition = $this->choice(TRUE);
    $adapter = $this->adapterFor($definition);

    $element = $adapter->buildElement($definition, NULL);
    $this->assertSame('', $element['#default_value']);
    $this->assertSame('- Select -', (string) $element['#empty_option']);
    $this->assertTrue($element['#required']);

    // A value the list does not offer is never put back into it, and the
    // browser is not left to pick the first real option.
    $element = $adapter->buildElement($definition, 'blue');
    $this->assertSame('', $element['#default_value']);
    $this->assertSame('- Select -', (string) $element['#empty_option']);
    $this->assertSame(['red' => 'red', 'green' => 'green'], $element['#options']);

    $element = $adapter->buildElement($definition, 'green');
    $this->assertSame('green', $element['#default_value']);
    $this->assertArrayNotHasKey('#empty_option', $element);
    $this->assertArrayNotHasKey('#empty_value', $element);
  }

  /**
   * Tests the empty option is read as nothing and a choice as itself.
   */
  public function testEmptyReadsAsNothing(): void {
    $definition = $this->choice(FALSE);
    $adapter = $this->adapterFor($definition);
    $element = $adapter->buildElement($definition, NULL);

    $this->assertNull($adapter->extractValue($definition, $element, ''));
    $this->assertSame('red', $adapter->extractValue($definition, $element, 'red'));
  }

  /**
   * Tests the rule through a processed form: the empty option is rendered.
   */
  public function testHostedEmptyOption(): void {
    $element = $this->buildHosted($this->choice(FALSE), NULL);
    $this->assertSame(['' => '- None -', 'red' => 'red', 'green' => 'green'], array_map('strval', $element['#options']));

    $element = $this->buildHosted($this->choice(TRUE), 'blue');
    $this->assertSame(['' => '- Select -', 'red' => 'red', 'green' => 'green'], array_map('strval', $element['#options']));

    $element = $this->buildHosted($this->choice(TRUE), 'red');
    $this->assertSame(['red' => 'red', 'green' => 'green'], array_map('strval', $element['#options']));

    $form_state = $this->submitHosted($this->choice(FALSE), '');
    $this->assertSame([], $form_state->getErrors());
    $this->assertNull($form_state->get('extracted'));

    $form_state = $this->submitHosted($this->choice(TRUE), '');
    $this->assertNotSame([], $form_state->getErrors(), 'A required select refuses the empty option.');
  }

  /**
   * Tests a PluginExists constraint offers the manager's plugins.
   */
  public function testPluginExistsOffersThePlugins(): void {
    $definition = DataDefinition::create('string')->addConstraint('PluginExists', [
      'manager' => 'plugin.manager.tool',
      'interface' => ToolInterface::class,
    ]);
    $adapter = $this->adapterFor($definition);
    $this->assertInstanceOf(SelectAdapter::class, $adapter);
    $options = $adapter->getOptions($definition);

    $this->assertArrayHasKey('refining_tool', $options);
    $this->assertNotEmpty((string) $options['refining_tool']);
  }

  /**
   * Tests a manager whose definitions are arrays offers and filters too.
   *
   * The adapter manager's definitions are arrays, so this reaches the branch
   * that reads the class from the definition array.
   */
  public function testPluginExistsOffersArrayDefinitionPlugins(): void {
    $definition = DataDefinition::create('string')->addConstraint('PluginExists', [
      'manager' => 'plugin.manager.tool.typed_data_adapter',
      'interface' => TypedDataAdapterInterface::class,
    ]);
    $adapter = $this->adapterFor($definition);
    $this->assertInstanceOf(SelectAdapter::class, $adapter);
    $options = $adapter->getOptions($definition);
    $this->assertSame('List', (string) ($options['list'] ?? ''));
    $this->assertSame('Entity', (string) ($options['entity'] ?? ''));

    $definition = DataDefinition::create('string')->addConstraint('PluginExists', [
      'manager' => 'plugin.manager.tool.typed_data_adapter',
      'interface' => \Countable::class,
    ]);
    $this->assertSame([], $adapter->getOptions($definition), 'An interface no plugin implements filters every plugin out.');
  }

}
