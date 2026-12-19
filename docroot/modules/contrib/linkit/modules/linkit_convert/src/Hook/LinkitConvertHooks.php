<?php

declare(strict_types=1);

namespace Drupal\linkit_convert\Hook;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\linkit_convert\LinkConverterInterface;

/**
 * Hook implementations for linkit_convert.
 */
class LinkitConvertHooks {

  /**
   * Constructs a LinkitConvertHooks object.
   *
   * @param \Drupal\linkit_convert\LinkConverterInterface $linkConverter
   *   The link converter.
   */
  public function __construct(
    protected LinkConverterInterface $linkConverter,
  ) {}

  /**
   * Implements hook_entity_presave().
   *
   * Converts plain internal links into Linkit links, if enabled in the
   * settings.
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity): void {
    if ($entity instanceof ContentEntityInterface) {
      $this->linkConverter->convertOnSave($entity);
    }
  }

}
