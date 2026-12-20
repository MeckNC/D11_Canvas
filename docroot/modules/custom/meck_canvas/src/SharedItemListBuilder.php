<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Seal › Shared content (0.31.0).
 */
class SharedItemListBuilder extends ConfigEntityListBuilder {

  public function buildHeader(): array {
    return ['label' => $this->t('Name'), 'type' => $this->t('Component')] + parent::buildHeader();
  }

  public function buildRow(EntityInterface $entity): array {
    $manager = \Drupal::service('plugin.manager.block');
    $plugin = $entity->plugin();
    $type = $manager->hasDefinition($plugin) ? (string) $manager->getDefinition($plugin)['admin_label'] : $plugin;
    return ['label' => $entity->label(), 'type' => $type] + parent::buildRow($entity);
  }

  public function render(): array {
    $build['intro'] = ['#markup' => '<p>' . $this->t('Components set up once and placed on many pages with the "Shared content" component in Canvas. Edit one here and every page that shows it changes. Reusable blocks under Blocks work the same way.') . '</p>'];
    return $build + parent::render();
  }

}
