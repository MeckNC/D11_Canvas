<?php

namespace Drupal\tool\Form;

use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterTrait;
use Drupal\tool\TypedData\EffectiveDataDefinition;

/**
 * Form for configuring tool plugins.
 *
 * @internal
 *   Plugin form the Tool Explorer embeds; not a public API.
 */
class ConfigureToolPluginForm extends ToolPluginFormBase implements ContainerInjectionInterface {
  use TypedDataAdapterTrait;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['#tree'] = TRUE;
    $values = $this->plugin->getInputValues();
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $effective = EffectiveDataDefinition::createFrom($definition);
      $form[$name] = $this->getAdapterInstance($effective, $name)->buildElement($effective, $values[$name] ?? NULL);
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $effective = EffectiveDataDefinition::createFrom($definition);
      $value = $this->getAdapterInstance($effective, $name)
        ->extractValue($effective, $form[$name], $this->getSubmittedValue($name, $form[$name], $form_state));
      // An empty field on a nullable input that was never set leaves it
      // unset, so it keeps reading as its default: storing the NULL would
      // clear it, since null is a value there (#3583106).
      if ($value === NULL && $definition->isNullable() && !$this->plugin->hasInputValue($name)) {
        continue;
      }
      $this->plugin->setInputValue($name, $value);
    }
  }

}
