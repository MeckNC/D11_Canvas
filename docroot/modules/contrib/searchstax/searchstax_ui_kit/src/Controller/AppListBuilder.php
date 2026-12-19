<?php

namespace Drupal\searchstax_ui_kit\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Builds a listing of search app entities.
 */
class AppListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function load(): array {
    /** @var \Drupal\searchstax_ui_kit\AppInterface[] $apps */
    $apps = parent::load();
    uasort($apps, function (ConfigEntityInterface $a, ConfigEntityInterface $b) {
      if ($a->status() == $b->status()) {
        return strnatcasecmp($a->label(), $b->label());
      }
      else {
        return $a->status() ? -1 : 1;
      }
    });
    return $apps;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'title' => $this->t('Name'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface $entity */
    $row = parent::buildRow($entity);

    $status = $entity->status();
    $url = $entity->toUrl('canonical');
    $entity_type_id = $entity->getEntityTypeId();
    return [
      'data' => [
        'title' => [
          'data' => [
            '#type' => 'link',
            '#title' => $entity->label(),
            '#url' => $url,
            '#options' => $url->getOptions(),
          ],
        ],
        'status' => $status ? $this->t('Enabled') : $this->t('Disabled'),
        'operations' => $row['operations'],
      ],
      'title' => $this->t('ID: @name', ['@name' => $entity->id()]),
      'class' => [
        Html::cleanCssIdentifier("$entity_type_id-{$entity->id()}"),
        Html::cleanCssIdentifier($entity_type_id),
        'searchstax-ui-kit-list-' . ($status ? 'enabled' : 'disabled'),
      ],
    ];
  }

}
