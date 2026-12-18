<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool\Form\ConfigureToolPluginForm;
use Drupal\tool\Form\ExecuteToolPluginForm;
use Drupal\tool\Form\ToolPluginFormBase;
use Drupal\tool\Tool\ToolInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the values a tool receives when it runs from its forms.
 *
 * A browser submits numbers as strings, so the tool must still receive
 * typed values (#3583054).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class ToolPluginFormValuesTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // The first account is uid 1, which would pass every check.
    $this->createUser();
    $this->setCurrentUser($this->createUser());
  }

  /**
   * Submits a plugin form for the tool through a host form.
   *
   * @param \Drupal\tool\Form\ToolPluginFormBase $plugin_form
   *   The plugin form, with its plugin set.
   * @param array $values
   *   The submitted values, as a browser sends them.
   */
  private function submit(ToolPluginFormBase $plugin_form, array $values): void {
    $host = new class($plugin_form) implements FormInterface {

      public function __construct(private readonly ToolPluginFormBase $pluginForm) {
      }

      /**
       * {@inheritdoc}
       */
      public function getFormId(): string {
        return 'tool_plugin_form_values_test';
      }

      /**
       * {@inheritdoc}
       */
      public function buildForm(array $form, FormStateInterface $form_state): array {
        return $this->pluginForm->buildConfigurationForm($form, $form_state);
      }

      /**
       * {@inheritdoc}
       */
      public function validateForm(array &$form, FormStateInterface $form_state): void {
        $this->pluginForm->validateConfigurationForm($form, $form_state);
      }

      /**
       * {@inheritdoc}
       */
      public function submitForm(array &$form, FormStateInterface $form_state): void {
        $this->pluginForm->submitConfigurationForm($form, $form_state);
      }

    };
    $form_state = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm($host, $form_state);
    $this->assertSame([], $form_state->getErrors());
  }

  /**
   * Creates the tool with an optional configuration.
   *
   * @param array $configuration
   *   The plugin configuration.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   The tool.
   */
  private function createTool(array $configuration = []): ToolInterface {
    return $this->container->get('plugin.manager.tool')->createInstance('form_values_tool', $configuration);
  }

  /**
   * Tests submitted strings and checkbox values reach the tool typed.
   */
  public function testExecuteFormValuesAreTyped(): void {
    $tool = $this->createTool();
    $plugin_form = ExecuteToolPluginForm::create($this->container);
    $plugin_form->setPlugin($tool);

    $this->submit($plugin_form, [
      'count' => '5',
      'ratio' => '2.5',
      'enabled' => 1,
      'limit' => '10',
    ]);

    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResult()->getMessage());
    $this->assertSame([
      'count' => 5,
      'ratio' => 2.5,
      'enabled' => TRUE,
      'limit' => 10,
    ], $tool->getResult()->getContextValues()['received']);
  }

  /**
   * Tests an unchecked checkbox reaches the tool as FALSE.
   *
   * Configured as TRUE, so a skipped NULL would let that value win.
   */
  public function testUncheckedCheckboxIsFalse(): void {
    $tool = $this->createTool(['enabled' => TRUE]);
    $plugin_form = ExecuteToolPluginForm::create($this->container);
    $plugin_form->setPlugin($tool);

    // A browser leaves an unchecked box out of the submission; a
    // programmatic one reads any value given, even 0, as checked.
    $this->submit($plugin_form, [
      'count' => '5',
      'enabled' => NULL,
    ]);

    $this->assertFalse($tool->getResult()->getContextValues()['received']['enabled']);
  }

  /**
   * Tests an empty field leaves the configured value in place.
   */
  public function testEmptyExecuteFieldUsesConfiguration(): void {
    $tool = $this->createTool(['limit' => 9]);
    $plugin_form = ExecuteToolPluginForm::create($this->container);
    $plugin_form->setPlugin($tool);

    $this->submit($plugin_form, [
      'count' => '5',
      'ratio' => '',
      'limit' => '',
    ]);

    $received = $tool->getResult()->getContextValues()['received'];
    $this->assertSame(9, $received['limit']);
  }

  /**
   * Tests clearing a saved field on the configure form resets it.
   *
   * The configure form shows the stored inputs, so an empty field there must
   * still replace the stored value instead of keeping it.
   */
  public function testConfigureFormClearsStoredValue(): void {
    $tool = $this->createTool();
    $tool->setInputValue('limit', 10);
    $plugin_form = ConfigureToolPluginForm::create($this->container);
    $plugin_form->setPlugin($tool);

    $this->submit($plugin_form, [
      'count' => '5',
      'limit' => '',
    ]);

    $this->assertSame(3, $tool->getExecutableValue('limit'));
  }

}
