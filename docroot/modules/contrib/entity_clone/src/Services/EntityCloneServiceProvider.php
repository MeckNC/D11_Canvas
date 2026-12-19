<?php

namespace Drupal\entity_clone\Services;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Service Provider Class.
 */
class EntityCloneServiceProvider {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeInterface
   */
  protected $entityType;

  /**
   * Constructs a new ServiceProvider object.
   */
  public function __construct() {}

  /**
   * Checks if the given entity implements has owner trait.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entityType
   *   Entity to be tested.
   *
   * @return bool
   *   Returns boolean for the owner trait test.
   */
  public function entityTypeHasOwnerTrait(EntityTypeInterface $entityType) {
    // getDecoratedClasses() replaces getOriginalClass() since Drupal 11.4.
    if (method_exists($entityType, 'getDecoratedClasses')) {
      $class = $entityType->getDecoratedClasses()[0] ?? $entityType->getClass();
    }
    else {
      $class = $entityType->getOriginalClass();
    }
    try {
      $reflectionClass = new \ReflectionClass($class);
    }
    catch (\ReflectionException $e) {
      return FALSE;
    }
    return in_array(
      EntityOwnerTrait::class,
      array_keys($reflectionClass->getTraits())
    );
  }

}
