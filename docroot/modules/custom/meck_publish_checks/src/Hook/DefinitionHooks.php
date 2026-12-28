<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Canvas: the rule for its Publish button, and the note that explains it.
 */
final class DefinitionHooks {

  #[Hook('entity_type_alter')]
  public function constraint(array &$entity_types): void {
    if (isset($entity_types['node'])) {
      $entity_types['node']->addConstraint('MeckPublishChecks');
    }
  }

  #[Hook('library_info_alter')]
  public function libraries(array &$libraries, string $extension): void {
    if ($extension === 'canvas' && isset($libraries['canvas-ui'])) {
      $libraries['canvas-ui']['dependencies'][] = 'meck_publish_checks/canvas';
    }
  }

}
