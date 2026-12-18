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
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tool plugin forms with nullable inputs (#3583106).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class NullableInputFormTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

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
   * Tests saving the configure form keeps an untouched nullable input unset.
   *
   * The form shows an input that was never set as an empty field. Storing
   * that empty field as NULL would clear a nullable input instead of leaving
   * it at its default.
   */
  public function testConfigureFormLeavesUntouchedNullableInputUnset(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_form_tool');
    $plugin_form = ConfigureToolPluginForm::create($this->container);
    $plugin_form->setPlugin($tool);

    $form_state = $this->submit($plugin_form, ['title' => 'Title']);

    $this->assertSame([], $form_state->getErrors());
    $this->assertFalse($tool->hasInputValue('summary'));
    $this->assertSame('keep', $tool->getInputValue('summary'));
    $this->assertSame('Title', $tool->getInputValue('title'));
  }

  /**
   * Tests the execute form reports a missing required nullable input.
   *
   * The element is not marked #required, since null is one of the input's
   * values, so the miss is reported on the element by the form itself.
   */
  public function testExecuteFormReportsMissingRequiredNullableInput(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('nullable_form_tool');
    $plugin_form = ExecuteToolPluginForm::create($this->container);
    $plugin_form->setPlugin($tool);

    $form_state = $this->submit($plugin_form, []);

    $errors = array_map('strval', $form_state->getErrors());
    $this->assertSame(['title' => 'This input is required.'], $errors);
    $this->assertFalse($tool->hasResult(), 'The tool does not run with an input missing.');
  }

  /**
   * Submits a plugin form through a host form.
   *
   * @param \Drupal\tool\Form\ToolPluginFormBase $plugin_form
   *   The plugin form, with its plugin set.
   * @param array $values
   *   The submitted values, as a browser sends them.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The form state after the submission.
   */
  private function submit(ToolPluginFormBase $plugin_form, array $values): FormStateInterface {
    $host = new class($plugin_form) implements FormInterface {

      public function __construct(private readonly ToolPluginFormBase $pluginForm) {
      }

      /**
       * {@inheritdoc}
       */
      public function getFormId(): string {
        return 'nullable_input_form_test';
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
    return $form_state;
  }

}
