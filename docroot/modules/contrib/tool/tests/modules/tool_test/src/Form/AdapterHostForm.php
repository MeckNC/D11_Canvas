<?php

declare(strict_types=1);

namespace Drupal\tool_test\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Hosts one adapter's element under a container, for the adapter tests.
 *
 * The element sits at $form['settings']['input'], so an adapter that read
 * values anywhere but at its own #parents would read nothing.
 */
final class AdapterHostForm extends FormBase {

  public function __construct(
    protected TypedDataAdapterManager $adapterManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('plugin.manager.tool.typed_data_adapter'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'tool_test_adapter_host_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?DataDefinitionInterface $definition = NULL, mixed $value = NULL): array {
    assert($definition instanceof DataDefinitionInterface);
    $form['settings'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];
    $form['settings']['input'] = $this->adapterFor($definition)->buildElement($definition, $value);
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $definition = $form_state->getBuildInfo()['args'][0];
    $adapter = $this->adapterFor($definition);
    $element = $form['settings']['input'];
    $form_state->set('extracted', $adapter->extractValue($definition, $element, $form_state->getValue($element['#parents'])));
  }

  /**
   * Returns the adapter for a definition.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   *
   * @return \Drupal\tool\TypedData\Adapter\TypedDataAdapterInterface
   *   The adapter.
   */
  private function adapterFor(DataDefinitionInterface $definition): TypedDataAdapterInterface {
    $adapter = $this->adapterManager->createInstance($this->adapterManager->getDefinitionFromDataDefinition($definition)['id']);
    assert($adapter instanceof TypedDataAdapterInterface);
    return $adapter;
  }

}
