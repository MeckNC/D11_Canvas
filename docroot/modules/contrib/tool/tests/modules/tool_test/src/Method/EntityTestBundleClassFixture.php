<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\entity_test_bundle_class\Entity\EntityTestBundleClass;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes an entity by its bundle class. Not registered as a service.
 *
 * Needs the entity_test_bundle_class module, which registers the class for
 * the bundle_class bundle of entity_test once that bundle exists. Core ships
 * that module on Drupal 10 and 11 alike.
 */
final class EntityTestBundleClassFixture {

  /**
   * Renames a bundle class test entity.
   */
  #[ToolMethod(id: 'fixture.rename_bundle_class')]
  public function rename(#[ToolEntityInput(op: 'update')] EntityTestBundleClass $entity): void {
  }

}
