<?php

namespace Drupal\jsonapi_extras\Normalizer;

use Drupal\jsonapi\ResourceType\ResourceType;
use Drupal\jsonapi_extras\ResourceType\ConfigurableResourceType;
use Shaper\Util\Context;

/**
 * Override ConfigEntityNormalizer to prepare input.
 */
class ConfigEntityDenormalizer extends JsonApiNormalizerDecoratorBase {

  /**
   * {@inheritdoc}
   */
  public function denormalize($data, $class, $format = NULL, array $context = []): mixed {
    return parent::denormalize($this->prepareInput($data, $context['resource_type']), $class, $format, $context);
  }

  /**
   * {@inheritdoc}
   */
  protected function prepareInput(array $data, ResourceType $resource_type) {
    foreach ($data as $public_field_name => &$field_value) {
      /** @var \Drupal\jsonapi_extras\Plugin\ResourceFieldEnhancerInterface $enhancer */
      $enhancer = $resource_type instanceof ConfigurableResourceType
        ? $resource_type->getFieldEnhancer($public_field_name)
        : NULL;
      if (!$enhancer) {
        continue;
      }
      // Build the enhancer context so config field enhancers receive the same
      // field identity as content field enhancers on denormalize. The entity
      // does not exist yet, so the identity is provided explicitly.
      $enhancer_context = new Context([
        'entity_type' => $resource_type->getEntityTypeId(),
        'bundle' => $resource_type->getBundle(),
        'field_name' => $resource_type->getInternalName($public_field_name),
      ]);
      $field_value = $enhancer->transform($field_value, $enhancer_context);
    }

    return $data;
  }

}
