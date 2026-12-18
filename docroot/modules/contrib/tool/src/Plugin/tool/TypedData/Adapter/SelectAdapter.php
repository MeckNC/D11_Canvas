<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Core\Form\OptGroup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;
use Drupal\tool\Attribute\TypedDataAdapter;

/**
 * Plugin implementation of the data_type_adapter.
 *
 * @internal
 *   Adapter plugin; the adapter manager resolves it from a definition, and its
 *   element is reached through the adapter interface.
 */
#[TypedDataAdapter(
  id: 'select',
  label: new TranslatableMarkup('Select'),
  description: new TranslatableMarkup('Select input for choice data types.'),
  weight: -10,
)]
final class SelectAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    $constraints = $data_definition->getConstraints();
    if ($constraints) {
      return isset($constraints['Choice'])
        || isset($constraints['PluginExists']);
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   *
   * The empty option rule: a value the list does not offer is never put back
   * into it, and the select is never left without a selection, which a
   * browser answers by picking the first real option and submitting it
   * unasked. While nothing valid is held the empty option is selected:
   * "- None -" on an optional select, where it is an answer, and
   * "- Select -" on a required one, where it is the choice still to make. A
   * required select holding a valid choice has no empty option.
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array {
    $options = $this->getOptions($definition);
    $element = $this->describeElement($definition, $element) + [
      '#type' => 'select',
      '#options' => $options,
    ];
    $chosen = is_scalar($value) && $value !== '' && isset(OptGroup::flattenOptions($options)[$value]);
    if ($chosen && $definition->isRequired()) {
      $element['#default_value'] = $value;
      return $element;
    }
    $element['#default_value'] = $chosen ? $value : '';
    $element['#empty_value'] = '';
    $element['#empty_option'] = $definition->isRequired() ? $this->t('- Select -') : $this->t('- None -');
    return $element;
  }

  /**
   * Gets the options for the select element based on the data constraints.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition, carrying a Choice or PluginExists constraint.
   *
   * @return array
   *   The options, keyed by value.
   */
  public function getOptions(DataDefinitionInterface $definition): array {
    $options = [];
    $constraints = $definition->getConstraints();
    if (isset($constraints['Choice'])) {
      if (isset($constraints['Choice']['choices']) && is_array($constraints['Choice']['choices'])) {
        $options = array_combine($constraints['Choice']['choices'], $constraints['Choice']['choices']);
      }
      elseif (isset($constraints['Choice']['options']) && is_array($constraints['Choice']['options'])) {
        // If 'options' is provided, we assume it contains key-value pairs.
        $values = $constraints['Choice']['options'];
        if (is_array($values[0])) {
          $options = $values;
        }
        else {
          $options = array_combine($values, $values);
        }
      }
      elseif (isset($constraints['Choice']['callback']) && is_callable($constraints['Choice']['callback'])) {
        $values = call_user_func($constraints['Choice']['callback']);
        $options = array_combine($values, $values);
      }
      else {
        // If no choices or options are provided, we return an empty array.
        $options = [];
      }

    }
    elseif (isset($constraints['PluginExists'])) {
      // If the constraint is PluginExists, we assume it has a 'manager' and
      // 'interface' key.
      $manager = $constraints['PluginExists']['manager'] ?? NULL;
      $interface = $constraints['PluginExists']['interface'] ?? NULL;
      if ($manager) {
        // @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection
        $plugin_manager = \Drupal::service($manager);
        $definitions = $plugin_manager->getDefinitions();
        foreach ($definitions as $id => $plugin_definition) {
          if (is_object($plugin_definition)) {
            if ($interface && !is_subclass_of($plugin_definition->getClass(), $interface)) {
              continue;
            }
            $options[$id] = $plugin_definition->getLabel() ?? $id;
          }
          else {
            if ($interface && !is_subclass_of($plugin_definition['class'], $interface)) {
              continue;
            }
            $options[$id] = $plugin_definition['label'] ?? $id;
          }
        }
      }
    }
    return $options;
  }

}
