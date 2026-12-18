<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Form;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\tool\Form\ConfigureToolPluginForm;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool_test\Form\EmbeddedExecuteForm;

/**
 * Tests the plugin forms work wherever a host puts them (#3583052).
 *
 * The widgets are the inputs themselves, keyed by input name, and the values
 * are read from the complete form by the elements' own #parents, so a host
 * that embeds the plugin form under a container of its own changes nothing.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class PluginFormEmbeddingTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool', 'tool_test', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
  }

  /**
   * Tests the embedded execute form's widgets sit at the host's path.
   */
  public function testEmbeddedWidgetsSitAtTheHostsPath(): void {
    $form = $this->container->get('form_builder')->getForm(EmbeddedExecuteForm::class, 'refining_tool');

    $this->assertSame('select', $form['settings']['entity_type']['#type']);
    $this->assertSame(['settings', 'entity_type'], $form['settings']['entity_type']['#parents']);
    $this->assertSame(['settings', 'bundle'], $form['settings']['bundle']['#parents']);
    $this->assertArrayNotHasKey('value', $form['settings']['entity_type']);
    $this->assertArrayNotHasKey('value', $form['settings']['bundle']);
    $this->assertSame(['' => '- None -', 'node' => 'node', 'taxonomy_term' => 'taxonomy_term', 'user' => 'user'], array_map('strval', $form['settings']['entity_type']['#options']));
  }

  /**
   * Tests the embedded execute form reads its values by absolute path.
   */
  public function testEmbeddedSubmissionReachesTheTool(): void {
    $form_state = new FormState();
    $form_state->setValues([
      'settings' => [
        'entity_type' => 'node',
        'bundle' => 'article',
      ],
    ]);
    $this->container->get('form_builder')->submitForm(EmbeddedExecuteForm::class, $form_state, 'refining_tool');

    $this->assertSame([], $form_state->getErrors());
    $tool = $form_state->get('tool');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $this->assertSame('node', $tool->getInputValue('entity_type'));
    $this->assertSame('article', $tool->getInputValue('bundle'));
    $this->assertTrue($tool->hasExecuted());
  }

  /**
   * Tests the configure form builds the same widgets and reads them back.
   */
  public function testConfigureFormBuildsAndReadsTheSameWidgets(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('refining_tool');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $tool->setInputValue('entity_type', 'user');
    $form_object = ConfigureToolPluginForm::create($this->container);
    $form_object->setPlugin($tool);

    $form = $form_object->buildConfigurationForm([], new FormState());
    $this->assertSame('select', $form['entity_type']['#type']);
    $this->assertSame('user', $form['entity_type']['#default_value']);
    // Setting the entity type ran the refiner, so the bundle is a choice.
    $this->assertSame('select', $form['bundle']['#type']);
    $this->assertSame(['user' => 'user'], $form['bundle']['#options']);
    $this->assertArrayNotHasKey('value', $form['bundle']);

    $form_state = new FormState();
    $form_state->setValues(['entity_type' => 'user', 'bundle' => 'user']);
    $form_object->submitConfigurationForm($form, $form_state);
    $this->assertSame('user', $tool->getInputValue('entity_type'));
    $this->assertSame('user', $tool->getInputValue('bundle'));
  }

}
