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
  id: 'string',
  label: new TranslatableMarkup('String'),
  description: new TranslatableMarkup('Textfield input for string data types.'),
)]
final class StringAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'string';
  }

  /**
   * {@inheritdoc}
   */
  public function buildElement(DataDefinitionInterface $definition, mixed $value, array $element = []): array {
    $element = $this->describeElement($definition, $element) + $this->lengthProperties($definition) + [
      '#type' => 'textfield',
    ];
    $element['#default_value'] = $value;
    return $element;
  }

}
