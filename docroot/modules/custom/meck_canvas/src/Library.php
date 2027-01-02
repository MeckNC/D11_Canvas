<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\ComponentIncompatibilityReasonRepository;
use Drupal\canvas\Entity\Component;
use Drupal\canvas\Entity\ComponentTreeEntityInterface;
use Drupal\canvas\Entity\Folder;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;

/**
 * Sorts the Canvas library the way Layout Builder's "Choose a block" was.
 *
 * Editors see folders (Sections, Text and content, Cards, Photos and video,
 * Listings, Forms) with plain names. Site parts editors never place by hand
 * (header, footer, menus, moderation and search blocks) are turned off,
 * unless a page or template already uses them.
 */
final class Library {

  /**
   * The folders, in order, and the components in each.
   */
  public const FOLDERS = [
    'Sections' => [
      'sdc.meck_layouts.meck_full_width',
      'sdc.meck_layouts.meck_one_column',
      'sdc.meck_layouts.meck_two_column',
      'sdc.meck_layouts.meck_three_column',
      'sdc.meck_layouts.meck_four_column',
      'sdc.meck_layouts.meck_card_container',
    ],
    'Text and content' => [
      'sdc.meck_canvas.text',
      'sdc.meck_canvas.heading',
      'sdc.meck_canvas.buttons',
      'sdc.meck_canvas.extra_link',
      'sdc.meck_canvas.quick_links',
      'sdc.meck_canvas.quick_link',
      'sdc.meck_canvas.accordion',
      'sdc.meck_canvas.accordion_panel',
      'sdc.meck_canvas.tabs',
      'sdc.meck_canvas.tab',
      'block.meck_shared_block',
      'block.faq_list',
      'block.step_by_step_guide',
      'block.responsive_table_builder',
      'block.meck_page_alert',
      'block.plain_language_summary',
      'block.pdf_alternative',
      'block.language_access_notice',
      'block.preparedness_checklist',
      'block.color_block',
      'block.data_stat_cards',
    ],
    'Cards' => [
      'sdc.meck_canvas.cta_cards',
      'sdc.meck_canvas.cta_card',
      'sdc.meck_canvas.icon_cards',
      'sdc.meck_canvas.icon_card',
      'sdc.meck_canvas.image_cards',
      'sdc.meck_canvas.image_card',
      'sdc.meck_canvas.image_text',
      'sdc.meck_canvas.image_text_item',
      'block.meck_icon_cta_card',
      'block.meck_banner_cta',
      'block.meck_director_card',
      'block.meck_commissioner_cards',
      'block.office_hours_card',
      'block.location_map_card',
      'block.meck_office_location',
      'block.meck_contact_info',
      'block.meck_park_contact',
    ],
    'Photos and video' => [
      'sdc.meck_canvas.hero',
      'sdc.meck_canvas.gradient_hero',
      'block.meck_hero_dept',
      'block.meck_hero_search',
      'block.meck_services_hero',
      'block.responsive_youtube',
      'block.responsive_youtube_gallery',
      'block.ravnur_live_stream',
      'block.responsive_photo_gallery',
      'block.responsive_photo_collection_grid',
      'block.image_long_description',
      'block.rammer_jammer_panorammer',
      'block.interactive_timeline',
      'block.responsive_google_map',
    ],
    'Listings' => [
      'block.meck_news_listing',
      'block.meck_events_listing',
      'block.meck_facility_cards',
      'block.meck_historic_property_cards',
      'block.meck_services_cards',
      'block.meck_department_listing',
      'block.meck_listing_explorer',
      'block.meck_listing_filter',
      'block.meck_popular_pages',
      'block.document_list',
      'block.staff_directory',
      'block.job_listings',
      'block.board_vacancies',
      'block.volunteer_opportunities',
      'block.fee_schedule',
      'block.holiday_schedule',
      'block.road_closures',
      'block.project_status_tracker',
      'block.budget_at_a_glance',
      'block.meck_budget_book',
      'block.meck_budget_book_department',
      'block.meck_budget_book_page',
      'block.meck_ordinance_list',
      'block.meck_ordinance_listing',
      'block.league_schedule_block',
      'block.tournament_bracket',
      'block.poll_recent_block',
      'block.due_date_reminder',
      'block.meck_waste_search',
      'block.property_map',
      'block.meck_air_quality',
      'block.maq_current',
      'block.maq_stations',
      'block.maq_recent',
      'block.maq_weather',
      'block.maq_camera',
      'block.maq_map',
    ],
    'Forms' => [
      'sdc.meck_canvas.county_form',
      'sdc.meck_canvas.web_frame',
      'block.contact_router',
    ],
    // Template parts: placed by the content type's template, not by hand.
    'Page parts (set by the template)' => [
      'sdc.meck_canvas.page_title',
      'sdc.meck_canvas.page_part',
      'sdc.meck_canvas.page_content',
      'sdc.meck_canvas.news_header',
      'sdc.meck_canvas.news_story',
      'marker.page_content',
    ],
  ];

  /**
   * The folder for every other component that stays on.
   */
  public const OTHER = 'More';

  /**
   * Components turned off, by ID pattern, unless a page or template uses one.
   *
   * Site parts, admin and search blocks, and components that duplicate one
   * in the folders (the older Datum listings, the Meck theme's own SDCs).
   */
  public const HIDDEN = [
    '/^block\.remote_county_/',
    '/^block\.system_/',
    '/^block\.views_block\./',
    '/^block\.views_exposed_filter_block\./',
    '/^block\.facet_block\./',
    '/^block\.language_block\./',
    '/^block\.moderation_dashboard_/',
    '/^block\.(footer_secondary|social_media_links_block|responsive_preview_block|meck_page_feedback|meck_not_found_feedback)$/',
    '/^block\.(news_views_block|latest_news_views_block|events_views_block|event_components_views_block|facilities_views_block|services_views_block)$/',
    '/^sdc\.meck_uswds\./',
    '/^sdc\.navigation\./',
    '/^sdc\.property_map\./',
    '/^sdc\.meck_layouts\.meck_page_title$/',
    '/^sdc\.meck_buttons\.meck_button$/',
    '/^sdc\.meck_gradient_hero\.meck_gradient_hero$/',
    '/^sdc\.meck_banner_cta\.banner-cta$/',
    '/^sdc\.meck_footer_blocks\./',
    // The library offers the block versions, which conversions use.
    '/^sdc\.meck_tabs\.meck_tabs$/',
    // The Accordion block keeps every panel in one heavy form; the library
    // offers the Canvas Accordion, whose panels are components (0.11.0).
    '/^block\.meck_accordion$/',
    '/^sdc\.meck_page_alert\.meck_page_alert$/',
  ];

  /**
   * Plain names for blocks in the library, by block plugin ID.
   *
   * The older Datum listings keep their place on pages that use them, marked
   * as older so they are not mistaken for the Meck listings.
   */
  public const BLOCK_LABELS = [
    'meck_accordion' => 'Accordion',
    'meck_shared_block' => 'Shared content',
    // Kept for tabs that can't become Canvas Tabs (0.42.0).
    'meck_tabs' => 'Tabs (older)',
    'meck_page_alert' => 'Page alert',
    'meck_contact_info' => 'Contact info',
    'meck_office_location' => 'Office location',
    'meck_services_hero' => 'Services hero',
    'meck_news_listing' => 'News listing',
    'meck_events_listing' => 'Events listing',
    'meck_facility_cards' => 'Facility listing',
    'meck_historic_property_cards' => 'Historic property cards',
    'meck_services_cards' => 'Services listing',
    'meck_department_listing' => 'Department listing',
    'meck_listing_explorer' => 'Listing explorer',
    'meck_listing_filter' => 'Listing filter',
    'meck_popular_pages' => 'Popular pages',
    'meck_waste_search' => 'Waste search (CheckMeck)',
    'responsive_google_map' => 'Google map',
    'responsive_photo_gallery' => 'Photo gallery',
    'responsive_youtube' => 'YouTube video',
    'responsive_youtube_gallery' => 'YouTube gallery',
    'news_views_block' => 'News listing (older)',
    'latest_news_views_block' => 'Latest news listing (older)',
    'events_views_block' => 'Event listing (older)',
    'event_components_views_block' => 'Events component (older)',
    'facilities_views_block' => 'Facilities listing (older)',
    'services_views_block' => 'Services listing (older)',
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly Connection $database,
    private readonly ComponentIncompatibilityReasonRepository $reasons,
  ) {}

  /**
   * Sorts the library.
   *
   * @return array{folders: array<string, int>, hidden: string[], kept: string[]}
   *   The number of components in each folder, the components turned off,
   *   and those that would be but are in use.
   */
  public function sort(bool $save): array {
    $components = $this->entityTypeManager->getStorage(Component::ENTITY_TYPE_ID)->loadMultiple();
    $used = $this->used();
    $report = ['folders' => [], 'hidden' => [], 'kept' => []];

    $plan = [];
    $placed = [];
    foreach (self::FOLDERS as $name => $ids) {
      $plan[$name] = array_values(array_filter($ids, static fn(string $id): bool => isset($components[$id])));
      $placed += array_flip($plan[$name]);
    }
    $plan[self::OTHER] = [];
    foreach ($components as $id => $component) {
      assert($component instanceof Component);
      if (isset($placed[$id])) {
        continue;
      }
      if (self::hidden((string) $id)) {
        if (isset($used[$id])) {
          $report['kept'][] = (string) $id;
        }
        else {
          if ($component->status()) {
            $report['hidden'][] = (string) $id;
            if ($save) {
              $component->disable()->save();
              $this->reasons->storeReasons($component->getComponentSource()->getPluginId(), (string) $id, [ComponentIncompatibilityReasonRepository::MANUALLY_DISABLED_REASON]);
            }
          }
          continue;
        }
      }
      if ($component->status()) {
        $plan[self::OTHER][] = (string) $id;
      }
    }

    foreach ($plan as $name => $ids) {
      $report['folders'][$name] = count($ids);
    }
    if ($save) {
      $off = [];
      foreach ($this->entityTypeManager->getStorage(Component::ENTITY_TYPE_ID)->loadMultiple() as $id => $component) {
        if (!$component->status()) {
          $off[] = (string) $id;
        }
      }
      $this->saveFolders($plan, $off);
    }
    return $report;
  }

  /**
   * Whether Canvas put one of our components in a folder of its own.
   *
   * It does so when a component is new (0.42.0).
   */
  public function unsorted(): bool {
    $ours = array_merge(...array_values(self::FOLDERS));
    foreach ($this->entityTypeManager->getStorage(Folder::ENTITY_TYPE_ID)->loadByProperties(['configEntityTypeId' => Component::ENTITY_TYPE_ID]) as $folder) {
      if (!isset(self::FOLDERS[(string) $folder->label()]) && array_intersect($folder->get('items'), $ours) !== []) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Whether a component is one editors don't place by hand.
   */
  public static function hidden(string $id): bool {
    foreach (self::HIDDEN as $pattern) {
      if (preg_match($pattern, $id)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Saves the component folders: ours replace any of the same name.
   *
   * @param array<string, string[]> $plan
   * @param string[] $off
   *   Components turned off: they leave every folder.
   */
  private function saveFolders(array $plan, array $off): void {
    $storage = $this->entityTypeManager->getStorage(Folder::ENTITY_TYPE_ID);
    $existing = $storage->loadByProperties(['configEntityTypeId' => Component::ENTITY_TYPE_ID]);
    $ours = array_merge($off, ...array_values($plan));
    $by_name = [];
    foreach ($existing as $folder) {
      assert($folder instanceof Folder);
      $name = (string) $folder->label();
      if (isset($plan[$name])) {
        $by_name[$name] = $folder;
        continue;
      }
      // A folder of the site's own keeps the components not in ours; one
      // left empty (Canvas makes one per block category) is removed.
      $items = array_values(array_diff($folder->get('items'), $ours));
      if ($items === []) {
        $folder->delete();
      }
      elseif ($items !== $folder->get('items')) {
        $folder->set('items', $items)->save();
      }
    }
    // Empty ours first, so no component is in two folders while saving.
    foreach ($by_name as $folder) {
      $folder->set('items', [])->save();
    }
    $weight = 0;
    foreach ($plan as $name => $ids) {
      if ($ids === []) {
        ($by_name[$name] ?? NULL)?->delete();
        continue;
      }
      $folder = $by_name[$name] ?? $storage->create([
        'name' => $name,
        'configEntityTypeId' => Component::ENTITY_TYPE_ID,
      ]);
      $folder->set('weight', $weight++);
      $folder->set('items', $ids);
      $folder->save();
    }
  }

  /**
   * The components that a template, pattern, region or page uses.
   *
   * @return array<string, true>
   */
  private function used(): array {
    $used = [];
    foreach (['content_template', 'pattern', 'page_region', 'page_variant'] as $type) {
      if (!$this->entityTypeManager->hasDefinition($type)) {
        continue;
      }
      foreach ($this->entityTypeManager->getStorage($type)->loadMultiple() as $entity) {
        if ($entity instanceof ComponentTreeEntityInterface) {
          foreach ($entity->getComponentTree() as $item) {
            $used[(string) $item->getComponentId()] = TRUE;
          }
        }
      }
    }
    // Pages: every component tree field, all revisions.
    foreach ($this->entityFieldManager->getFieldMapByFieldType('component_tree') as $entity_type => $fields) {
      $storage = $this->entityTypeManager->getStorage($entity_type);
      if (!$storage instanceof SqlEntityStorageInterface) {
        continue;
      }
      $mapping = $storage->getTableMapping();
      $definitions = $this->entityFieldManager->getFieldStorageDefinitions($entity_type);
      foreach (array_keys($fields) as $field) {
        if (!isset($definitions[$field])) {
          continue;
        }
        $definition = $definitions[$field];
        $tables = $mapping->requiresDedicatedTableStorage($definition)
          ? array_filter([$mapping->getDedicatedDataTableName($definition), $definition->isRevisionable() ? $mapping->getDedicatedRevisionTableName($definition) : NULL])
          : array_filter([$storage->getEntityType()->getDataTable() ?: $storage->getEntityType()->getBaseTable(), $storage->getEntityType()->getRevisionDataTable()]);
        $column = $mapping->getFieldColumnName($definition, 'component_id');
        foreach ($tables as $table) {
          if (!$this->database->schema()->fieldExists($table, $column)) {
            continue;
          }
          foreach ($this->database->select($table, 't')->fields('t', [$column])->distinct()->execute()->fetchCol() as $id) {
            $used[(string) $id] = TRUE;
          }
        }
      }
    }
    return $used;
  }

}
