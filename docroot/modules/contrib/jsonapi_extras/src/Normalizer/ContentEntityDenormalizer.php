<?php

namespace Drupal\jsonapi_extras\Normalizer;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\jsonapi\ResourceType\ResourceType;
use Drupal\jsonapi_extras\ResourceType\ConfigurableResourceType;
use Shaper\Util\Context;

/**
 * Override ContentEntityNormalizer to prepare input.
 */
class ContentEntityDenormalizer extends JsonApiNormalizerDecoratorBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The entity field manager.
   *
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface
   */
  protected $entityFieldManager;

  /**
   * Instantiates a ContentEntityDenormalizer object.
   *
   * @param \Symfony\Component\Serializer\SerializerAwareInterface|\Symfony\Component\Serializer\Normalizer\NormalizerInterface|\Symfony\Component\Serializer\Normalizer\DenormalizerInterface $inner
   *   The decorated normalizer.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entity_field_manager
   *   The entity field manager.
   */
  public function __construct($inner, ?EntityTypeManagerInterface $entity_type_manager = NULL, ?EntityFieldManagerInterface $entity_field_manager = NULL) {
    parent::__construct($inner);

    if (!$entity_type_manager) {
      $entity_type_manager = \Drupal::entityTypeManager();
      @trigger_error('Calling ' . __METHOD__ . ' without the $entity_type_manager argument is deprecated in jsonapi_extras:8.x-3.27 and will be required in jsonapi_extras:8.x-4.0. See https://www.drupal.org/node/3435834', E_USER_DEPRECATED);
    }
    $this->entityTypeManager = $entity_type_manager;

    if (!$entity_field_manager) {
      $entity_field_manager = \Drupal::service('entity_field.manager');
      @trigger_error('Calling ' . __METHOD__ . ' without the $entity_field_manager argument is deprecated in jsonapi_extras:8.x-3.27 and will be required in jsonapi_extras:8.x-4.0. See https://www.drupal.org/node/3435834', E_USER_DEPRECATED);
    }
    $this->entityFieldManager = $entity_field_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function denormalize($data, $class, $format = NULL, array $context = []): mixed {
    return parent::denormalize($this->prepareInput($data, $context['resource_type']), $class, $format, $context);
  }

  /**
   * Prepares the input data to create the entity.
   *
   * @param array $data
   *   The input data to modify.
   * @param \Drupal\jsonapi\ResourceType\ResourceType $resource_type
   *   Contains the info about the resource type.
   *
   * @return array
   *   The modified input data.
   */
  protected function prepareInput(array $data, ResourceType $resource_type) {
    /** @var \Drupal\Core\Field\FieldStorageDefinitionInterface[] $field_storage_definitions */
    $field_storage_definitions = $this->entityFieldManager
      ->getFieldStorageDefinitions(
        $resource_type->getEntityTypeId()
      );
    $data_internal = [];
    // Translate the public fields into the entity fields.
    foreach ($data as $public_field_name => $field_value) {
      // Skip any disabled field.
      $internal_name = $resource_type->getInternalName($public_field_name);
      $entity_type_id = $resource_type->getEntityTypeId();
      $entity_type_definition = $this->entityTypeManager->getDefinition($entity_type_id);
      $uuid_key = $entity_type_definition->getKey('uuid');
      if (!$resource_type->isFieldEnabled($internal_name) && $uuid_key !== $internal_name) {
        continue;
      }
      $enhancer = $resource_type instanceof ConfigurableResourceType
        ? $resource_type->getFieldEnhancer($public_field_name, 'publicName')
        : NULL;
      // Build the enhancer context once. Every enhancer implements
      // ResourceFieldEnhancerInterface, whose transform() accepts an optional
      // context, so it can be passed unconditionally. On denormalize the entity
      // does not exist yet, so the field identity is provided explicitly.
      $enhancer_context = new Context([
        'entity_type' => $entity_type_id,
        'bundle' => $resource_type->getBundle(),
        'field_name' => $internal_name,
      ]);

      if (isset($field_storage_definitions[$internal_name])) {
        $field_storage_definition = $field_storage_definitions[$internal_name];
        if ($field_storage_definition->getCardinality() === 1) {
          try {
            $field_value = $enhancer ? $enhancer->transform($field_value, $enhancer_context) : $field_value;
          }
          catch (\TypeError $exception) {
            $field_value = NULL;
          }
        }
        elseif (is_array($field_value)) {
          foreach ($field_value as $key => $individual_field_value) {
            try {
              $field_value[$key] = $enhancer
                ? $enhancer->transform($individual_field_value, $enhancer_context)
                : $individual_field_value;
            }
            catch (\TypeError $exception) {
              $field_value[$key] = NULL;
            }
          }
        }
      }

      $data_internal[$public_field_name] = $field_value;
    }

    return $data_internal;
  }

}
