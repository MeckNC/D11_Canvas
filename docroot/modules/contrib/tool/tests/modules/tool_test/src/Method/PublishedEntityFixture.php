<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes an entity by an interface several entity types implement.
 *
 * Not registered as a service.
 */
final class PublishedEntityFixture {

  /**
   * Unpublishes any publishable entity.
   */
  #[ToolMethod(id: 'fixture.unpublish')]
  public function unpublish(#[ToolEntityInput(op: 'update')] EntityPublishedInterface $entity): void {
  }

}
