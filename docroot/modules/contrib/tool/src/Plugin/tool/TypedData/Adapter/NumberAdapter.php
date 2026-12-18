<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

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
  id: 'number',
  label: new TranslatableMarkup('Number'),
  description: new TranslatableMarkup('Number input for number data types.'),
)]
final class NumberAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return in_array($data_definition->getDataType(), ['integer', 'decimal', 'float'], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array {
    $element = $this->describeElement($definition, $element) + $this->rangeProperties($definition) + [
      '#type' => 'number',
    ];
    // Set the step for floating point and decimal numbers.
    switch ($definition->getDataType()) {
      case 'decimal':
        $element += ['#step' => 0.1];
        break;

      case 'float':
        $element += ['#step' => 'any'];
        break;
    }
    $element['#default_value'] = $value;
    return $element;
  }

}
