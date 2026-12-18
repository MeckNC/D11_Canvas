<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterInterface;
use Drupal\tool_test\Form\AdapterHostForm;

/**
 * Resolves adapters and drives the adapter host form.
 */
trait AdapterTestTrait {

  /**
   * Returns the adapter the manager picks for a definition.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   *
   * @return \Drupal\tool\TypedData\Adapter\TypedDataAdapterInterface
   *   The adapter.
   */
  protected function adapterFor(DataDefinitionInterface $definition): TypedDataAdapterInterface {
    $manager = $this->container->get('plugin.manager.tool.typed_data_adapter');
    $adapter = $manager->createInstance($manager->getDefinitionFromDataDefinition($definition)['id']);
    $this->assertInstanceOf(TypedDataAdapterInterface::class, $adapter);
    return $adapter;
  }

  /**
   * Builds the host form around a definition, as a page load would.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   * @param mixed $value
   *   The value to render.
   * @param \Drupal\Core\Form\FormStateInterface|null $form_state
   *   The form state to build with, if the test wants to keep it.
   *
   * @return array
   *   The processed element at $form['settings']['input'].
   */
  protected function buildHosted(DataDefinitionInterface $definition, mixed $value = NULL, ?FormStateInterface $form_state = NULL): array {
    $form_state ??= new FormState();
    $form_state->addBuildInfo('args', [$definition, $value]);
    $form = $this->container->get('form_builder')->buildForm(AdapterHostForm::class, $form_state);
    return $form['settings']['input'];
  }

  /**
   * Rebuilds the host form after a button's submit, as the AJAX request would.
   *
   * A programmed submission never rebuilds on its own, so the rebuild the
   * button asked for is run here, against the input its submit left.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state a submission left.
   *
   * @return array
   *   The processed element at $form['settings']['input'] of the rebuilt form.
   */
  protected function rebuildHosted(FormStateInterface $form_state): array {
    $this->assertTrue($form_state->isRebuilding(), 'The button asked for a rebuild.');
    // A rebuild caches the form, which only a POST may do.
    $form_state->setRequestMethod('POST');
    $form = $this->container->get('form_builder')->rebuildForm('tool_test_adapter_host_form', $form_state);
    return $form['settings']['input'];
  }

  /**
   * Submits the host form with values, as a POST would.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   * @param mixed $submitted
   *   What is posted for the element.
   * @param string|null $trigger
   *   The #name of the button pressed; the form's own submit when NULL.
   * @param mixed $value
   *   The value the form was built with.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The form state after submission.
   */
  protected function submitHosted(DataDefinitionInterface $definition, mixed $submitted, ?string $trigger = NULL, mixed $value = NULL): FormStateInterface {
    $form_state = new FormState();
    $values = ['settings' => ['input' => $submitted]];
    if ($trigger !== NULL) {
      $values['_triggering_element_name'] = $trigger;
    }
    $form_state->setValues($values);
    $this->container->get('form_builder')->submitForm(AdapterHostForm::class, $form_state, $definition, $value);
    return $form_state;
  }

}
