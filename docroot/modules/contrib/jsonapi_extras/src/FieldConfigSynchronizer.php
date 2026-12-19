<?php

declare(strict_types=1);

namespace Drupal\jsonapi_extras;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\FieldConfigInterface;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;

/**
 * Keeps JSON:API Extras resource configuration in sync with field changes.
 *
 * When a resource has been overridden with a \Drupal\jsonapi_extras\Entity\
 * JsonapiResourceConfig entity, adding a new field to the bundle should not
 * silently leave that field not configured, since that causes configuration
 * integrity failures during config import.
 *
 * @see \Drupal\jsonapi_extras\EventSubscriber\FieldConfigIntegrityValidation
 */
class FieldConfigSynchronizer {

  /**
   * Constructs a new FieldConfigSynchronizer.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Reacts to a new field being added to a bundle.
   *
   * @param \Drupal\field\FieldConfigInterface $field_config
   *   The field config being created.
   */
  public function onFieldConfigInsert(FieldConfigInterface $field_config): void {
    $resource_config = $this->loadResourceConfig($field_config);
    if (!$resource_config) {
      // There is no override for this resource, so there is nothing to keep
      // in sync. The field will be picked up dynamically.
      return;
    }

    $field_name = $field_config->getName();
    $resource_fields = $resource_config->get('resourceFields') ?: [];
    if (isset($resource_fields[$field_name])) {
      // Already tracked, nothing to do.
      return;
    }

    $resource_fields[$field_name] = [
      'fieldName' => $field_name,
      'publicName' => $field_name,
      'enhancer' => ['id' => ''],
      'disabled' => FALSE,
    ];
    $resource_config->set('resourceFields', $resource_fields);
    $resource_config->save();
  }

  /**
   * Remove resource config when a field is deleted.
   *
   * @param \Drupal\field\FieldConfigInterface $field_config
   *   The field config being deleted.
   */
  public function onFieldConfigDelete(FieldConfigInterface $field_config): void {
    $resource_config = $this->loadResourceConfig($field_config);
    if (!$resource_config) {
      return;
    }

    $field_name = $field_config->getName();
    $resource_fields = $resource_config->get('resourceFields') ?: [];
    if (!isset($resource_fields[$field_name])) {
      // Nothing is tracked for this field, nothing to remove.
      return;
    }

    unset($resource_fields[$field_name]);
    $resource_config->set('resourceFields', $resource_fields);
    $resource_config->save();
  }

  /**
   * Loads the resource override affected by a field config change.
   *
   * @param \Drupal\field\FieldConfigInterface $field_config
   *   The field config being created or deleted.
   *
   * @return \Drupal\jsonapi_extras\Entity\JsonapiResourceConfig|null
   *   The resource override, or NULL when syncing or uninstalling.
   */
  protected function loadResourceConfig(FieldConfigInterface $field_config): ?JsonapiResourceConfig {
    if ($field_config->isSyncing() || $field_config->isUninstalling()) {
      return NULL;
    }

    $resource_config_id = sprintf(
      '%s--%s',
      $field_config->getTargetEntityTypeId(),
      $field_config->getTargetBundle()
    );
    return $this->entityTypeManager
      ->getStorage('jsonapi_resource_config')
      ->load($resource_config_id);
  }

}
