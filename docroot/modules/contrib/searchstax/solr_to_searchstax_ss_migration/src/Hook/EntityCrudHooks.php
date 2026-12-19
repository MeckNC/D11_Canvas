<?php

namespace Drupal\solr_to_searchstax_ss_migration\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\solr_to_searchstax_ss_migration\UtilityServiceInterface;

/**
 * Hook implementations for the Solr to SearchStax Site Search Migration module.
 */
class EntityCrudHooks {

  /**
   * The migration utility service.
   */
  protected UtilityServiceInterface $utility;

  public function __construct(UtilityServiceInterface $utility) {
    $this->utility = $utility;
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for type "search_api_server".
   */
  #[Hook('search_api_server_delete')]
  public function searchApiServerDelete(EntityInterface $entity): void {
    $this->utility->onServerDelete($entity);
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for type "search_api_index".
   */
  #[Hook('search_api_index_delete')]
  public function searchApiIndexDelete(EntityInterface $entity): void {
    $this->utility->onIndexDelete($entity);
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for type "view".
   */
  #[Hook('view_delete')]
  public function viewDelete(EntityInterface $entity): void {
    $this->utility->onViewDelete($entity);
  }

}
