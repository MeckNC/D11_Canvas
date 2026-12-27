<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * A04: County rules for components written in Canvas.
 */
final class ComponentHooks {

  /**
   * Every coded component is checked, whoever wrote it.
   */
  #[Hook('entity_type_alter')]
  public function constraint(array &$entity_types): void {
    if (isset($entity_types['js_component'])) {
      $entity_types['js_component']->addConstraint('MeckComponentRules');
    }
  }

  /**
   * The Brand Kit follows the palette.
   */
  #[Hook('meck_color_insert')]
  #[Hook('meck_color_update')]
  public function palette(EntityInterface $color): void {
    if (\Drupal::isConfigSyncing()) {
      return;
    }
    \Drupal::service('meck_colors.palette')->reset();
    \Drupal::service('meck_ai_canvas.brand_kit')->sync();
  }

}
