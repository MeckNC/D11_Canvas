<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_canvas\Form\SharedItemForm;
use Drupal\meck_canvas\SharedItemListBuilder;

/**
 * A shared component (meck_canvas 0.31.0, Mike, Dec. 20, 2026).
 *
 * One of the Meck components (office hours, contact info, office location,
 * a page alert…) set up once and placed on many pages with "Shared
 * content". Edit it once under Seal › Shared content and every page that
 * shows it changes.
 */
#[ConfigEntityType(
  id: 'meck_shared_item',
  label: new TranslatableMarkup('Shared component'),
  label_collection: new TranslatableMarkup('Shared content'),
  config_prefix: 'shared_item',
  entity_keys: ['id' => 'id', 'label' => 'label'],
  handlers: [
    'list_builder' => SharedItemListBuilder::class,
    'form' => [
      'add' => SharedItemForm::class,
      'edit' => SharedItemForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'collection' => '/admin/content/shared',
    'add-form' => '/admin/content/shared/add',
    'edit-form' => '/admin/content/shared/{meck_shared_item}',
    'delete-form' => '/admin/content/shared/{meck_shared_item}/delete',
  ],
  admin_permission: 'manage shared content',
  label_count: [
    'singular' => '@count shared component',
    'plural' => '@count shared components',
  ],
  config_export: ['id', 'label', 'plugin', 'settings'],
)]
class SharedItem extends ConfigEntityBase {

  /**
   * Meck components that can be shared.
   */
  /**
   * The name editors know a block by (0.33.0): its Canvas library name when
   * Canvas has one ("Office hours card"), else the block's admin label.
   */
  public static function pluginLabel(string $plugin): string {
    $component = \Drupal::entityTypeManager()->getStorage('component')->load('block.' . $plugin);
    if ($component) {
      return (string) $component->label();
    }
    $manager = \Drupal::service('plugin.manager.block');
    return $manager->hasDefinition($plugin) ? (string) $manager->getDefinition($plugin)['admin_label'] : $plugin;
  }

  public const PLUGINS = [
    'office_hours_card',
    'meck_contact_info',
    'meck_office_location',
    'location_map_card',
    'meck_park_contact',
    'meck_page_alert',
    'meck_banner_cta',
    'meck_icon_cta_card',
    'meck_director_card',
    'language_access_notice',
    'faq_list',
    'preparedness_checklist',
    'plain_language_summary',
  ];

  protected string $id = '';
  protected string $label = '';
  protected string $plugin = '';
  protected array $settings = [];

  public function plugin(): string {
    return $this->plugin;
  }

  public function settings(): array {
    return $this->settings;
  }

  /**
   * The block plugin, set up with this item's settings, or NULL.
   */
  public function block(): ?\Drupal\Core\Block\BlockPluginInterface {
    $manager = \Drupal::service('plugin.manager.block');
    if ($this->plugin === '' || !$manager->hasDefinition($this->plugin)) {
      return NULL;
    }
    return $manager->createInstance($this->plugin, $this->settings);
  }

  public function calculateDependencies() {
    parent::calculateDependencies();
    $manager = \Drupal::service('plugin.manager.block');
    if ($this->plugin !== '' && $manager->hasDefinition($this->plugin)) {
      $this->addDependency('module', $manager->getDefinition($this->plugin)['provider']);
    }
    return $this;
  }

}
