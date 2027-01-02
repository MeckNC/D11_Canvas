<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Entity\Component;

/**
 * The "+ Add" picker in Canvas (0.29.0, Mike, Dec. 19, 2026).
 *
 * The library's folders (Library::FOLDERS), with each component's plain name
 * and a one-line "use this when", and the most used components pinned at
 * the top, the way Layout Builder Plus's "Choose a block" reads. Only
 * components that are on in the library are listed.
 */
final class Picker {

  /**
   * Pinned at the top of the picker.
   */
  public const MOST_USED = [
    'sdc.meck_canvas.text',
    'sdc.meck_canvas.heading',
    'sdc.meck_canvas.buttons',
    'sdc.meck_canvas.image_cards',
    'sdc.meck_layouts.meck_two_column',
  ];

  /**
   * Components that are sections: offered first between sections, and not
   * inside a column.
   */
  public const SECTIONS = [
    'sdc.meck_layouts.meck_full_width',
    'sdc.meck_layouts.meck_one_column',
    'sdc.meck_layouts.meck_two_column',
    'sdc.meck_layouts.meck_three_column',
    'sdc.meck_layouts.meck_four_column',
  ];

  /**
   * What goes inside a component: offered first there (0.42.0).
   */
  public const INSIDE = [
    'sdc.meck_canvas.tabs' => 'sdc.meck_canvas.tab',
    'sdc.meck_canvas.accordion' => 'sdc.meck_canvas.accordion_panel',
    'sdc.meck_canvas.quick_links' => 'sdc.meck_canvas.quick_link',
    'sdc.meck_canvas.cta_cards' => 'sdc.meck_canvas.cta_card',
    'sdc.meck_canvas.icon_cards' => 'sdc.meck_canvas.icon_card',
    'sdc.meck_canvas.image_cards' => 'sdc.meck_canvas.image_card',
    'sdc.meck_canvas.image_text' => 'sdc.meck_canvas.image_text_item',
  ];

  /**
   * "Use this when…", by component ID.
   */
  public const USE_WHEN = [
    'sdc.meck_layouts.meck_full_width' => 'A band that runs edge to edge, for a colored background or a wide photo.',
    'sdc.meck_layouts.meck_one_column' => 'One column of content at reading width. The usual start of a section.',
    'sdc.meck_layouts.meck_two_column' => 'Two columns side by side, such as text and a photo.',
    'sdc.meck_layouts.meck_three_column' => 'Three columns, such as three short cards or contact blocks.',
    'sdc.meck_layouts.meck_four_column' => 'Four narrow columns, such as icons with short labels.',
    'sdc.meck_layouts.meck_card_container' => 'A white card around other content, to set it apart.',
    'sdc.meck_canvas.text' => 'Paragraphs, lists and links: the body of most pages.',
    'sdc.meck_canvas.heading' => 'A section heading (H2 to H4) with the County accent bar.',
    'sdc.meck_canvas.buttons' => 'One or more buttons that send people to a next step.',
    'sdc.meck_canvas.extra_link' => 'A single "more" link at the end of a section.',
    'sdc.meck_canvas.quick_links' => 'A set of link tiles to the most-asked-for pages.',
    'sdc.meck_canvas.quick_link' => 'One tile inside Quick links.',
    'sdc.meck_canvas.accordion' => 'Questions or topics people open one at a time.',
    'sdc.meck_canvas.accordion_panel' => 'One panel inside an Accordion.',
    'sdc.meck_canvas.cta_cards' => 'Cards that each lead to an action, with a button.',
    'sdc.meck_canvas.cta_card' => 'One card inside CTA cards.',
    'sdc.meck_canvas.icon_cards' => 'Cards with an icon, a short title and a link.',
    'sdc.meck_canvas.icon_card' => 'One card inside Icon cards.',
    'sdc.meck_canvas.image_cards' => 'Cards with a photo, a title and a link.',
    'sdc.meck_canvas.image_card' => 'One card inside Image cards.',
    'sdc.meck_canvas.image_text' => 'A photo beside text, for a feature or story.',
    'sdc.meck_canvas.image_text_item' => 'One photo-and-text row inside Image and text.',
    'sdc.meck_canvas.hero' => 'The large photo and title at the top of a page.',
    'sdc.meck_canvas.gradient_hero' => 'A top-of-page title on a County color, without a photo.',
    'sdc.meck_canvas.county_form' => 'A County form, such as a request or sign-up.',
    'sdc.meck_canvas.web_frame' => 'A page of an approved County service, such as the Granicus boards directory.',
    'block.meck_shared_block' => 'Office hours, a contact card or a notice you edit once for every page that shows it.',
    'sdc.meck_canvas.tabs' => 'Content split into tabs, such as for different audiences.',
    'sdc.meck_canvas.tab' => 'One tab inside Tabs. Any content can go in it.',
    'block.meck_tabs' => 'Tabs that show shared components picked from a list (the older tabs; prefer Tabs for new pages).',
    'block.faq_list' => 'Frequently asked questions.',
    'block.step_by_step_guide' => 'Numbered steps people follow in order, such as how to apply.',
    'block.responsive_table_builder' => 'A data table that works on phones.',
    'block.meck_page_alert' => 'A notice at the top of a page, such as a closure.',
    'block.plain_language_summary' => 'A short "In plain language" summary of a long page.',
    'block.meck_contact_info' => 'Phone, email and address for this office.',
    'block.office_hours_card' => 'Opening hours, with holidays.',
    'block.location_map_card' => 'An address with a map.',
    'block.meck_news_listing' => 'The latest County news, picked by category.',
    'block.meck_events_listing' => 'Upcoming events, picked by category.',
    'block.document_list' => 'A list of documents to download.',
    'block.staff_directory' => 'Staff names, titles and contact details.',
    'block.responsive_youtube' => 'One YouTube video that fits any screen.',
    'block.responsive_photo_gallery' => 'Several photos people page through.',
    'block.responsive_google_map' => 'A Google map of one or more places.',
    // 0.33.0 (QA test 6): the rest of the library.
    'block.meck_accordion' => 'Questions or topics people open one at a time (the older accordion; prefer Accordion for new pages).',
    'block.color_block' => 'A short message on a County color, to make one point stand out.',
    'block.data_stat_cards' => 'A few key numbers, each with a short label, such as program results.',
    'block.pdf_alternative' => 'An accessible web version of a PDF, with a link to the file.',
    'block.meck_hero_search' => 'The large search box at the top of a home page.',
    'block.project_status_tracker' => 'Where a County project stands, step by step.',
    'block.meck_air_quality' => 'Air quality now, and the forecast for today and tomorrow.',
    'block.maq_current' => 'The Air Quality Index now, as a bar or a dial.',
    'block.maq_stations' => 'A table of the air quality readings at each monitoring station.',
    'block.maq_recent' => 'A calendar of the highest Air Quality Index of each day.',
    'block.maq_weather' => 'Weather readings from the Garinger air quality station.',
    'block.maq_camera' => 'The air quality camera, with a picture of a clear day to compare.',
    'block.maq_map' => 'A map of the air quality stations and their readings.',
  ];

  /**
   * Icon per component (0.35.0, like Layout Builder Plus's block icons).
   *
   * Keys of the icon set in js/editor-plus.js. Components not listed get
   * their folder's icon (FOLDER_ICONS).
   */
  public const ICONS = [
    'sdc.meck_layouts.meck_full_width' => 'full',
    'sdc.meck_layouts.meck_one_column' => 'col1',
    'sdc.meck_layouts.meck_two_column' => 'col2',
    'sdc.meck_layouts.meck_three_column' => 'col3',
    'sdc.meck_layouts.meck_four_column' => 'col4',
    'sdc.meck_layouts.meck_card_container' => 'card',
    'sdc.meck_canvas.text' => 'text',
    'sdc.meck_canvas.heading' => 'heading',
    'sdc.meck_canvas.buttons' => 'button',
    'sdc.meck_canvas.extra_link' => 'link',
    'sdc.meck_canvas.quick_links' => 'links',
    'sdc.meck_canvas.quick_link' => 'link',
    'sdc.meck_canvas.accordion' => 'accordion',
    'sdc.meck_canvas.accordion_panel' => 'accordion',
    'block.meck_accordion' => 'accordion',
    'block.faq_list' => 'accordion',
    'block.meck_shared_block' => 'shared',
    'sdc.meck_canvas.tabs' => 'tabs',
    'sdc.meck_canvas.tab' => 'tabs',
    'block.meck_tabs' => 'tabs',
    'block.step_by_step_guide' => 'steps',
    'block.preparedness_checklist' => 'steps',
    'block.responsive_table_builder' => 'table',
    'block.fee_schedule' => 'table',
    'block.meck_page_alert' => 'alert',
    'block.color_block' => 'alert',
    'block.language_access_notice' => 'alert',
    'block.data_stat_cards' => 'stats',
    'block.budget_at_a_glance' => 'stats',
    'block.pdf_alternative' => 'doc',
    'block.document_list' => 'doc',
    'block.meck_ordinance_list' => 'doc',
    'block.meck_ordinance_listing' => 'doc',
    'sdc.meck_canvas.hero' => 'hero',
    'sdc.meck_canvas.gradient_hero' => 'hero',
    'block.meck_hero_dept' => 'hero',
    'block.meck_services_hero' => 'hero',
    'block.meck_hero_search' => 'search',
    'block.meck_waste_search' => 'search',
    'block.responsive_youtube' => 'video',
    'block.responsive_youtube_gallery' => 'video',
    'block.ravnur_live_stream' => 'video',
    'block.responsive_photo_gallery' => 'gallery',
    'block.responsive_photo_collection_grid' => 'gallery',
    'sdc.meck_canvas.image_text' => 'image',
    'sdc.meck_canvas.image_text_item' => 'image',
    'block.image_long_description' => 'image',
    'block.rammer_jammer_panorammer' => 'image',
    'block.responsive_google_map' => 'map',
    'block.location_map_card' => 'map',
    'block.property_map' => 'map',
    'block.meck_air_quality' => 'stats',
    'block.maq_current' => 'stats',
    'block.maq_stations' => 'stats',
    'block.maq_recent' => 'calendar',
    'block.maq_weather' => 'stats',
    'block.maq_camera' => 'image',
    'block.maq_map' => 'map',
    'block.meck_office_location' => 'map',
    'block.meck_news_listing' => 'news',
    'block.meck_events_listing' => 'calendar',
    'block.holiday_schedule' => 'calendar',
    'block.league_schedule_block' => 'calendar',
    'block.due_date_reminder' => 'calendar',
    'block.interactive_timeline' => 'steps',
    'block.project_status_tracker' => 'steps',
    'block.staff_directory' => 'people',
    'block.meck_director_card' => 'people',
    'block.meck_commissioner_cards' => 'people',
    'block.board_vacancies' => 'people',
    'block.volunteer_opportunities' => 'people',
    'block.job_listings' => 'people',
    'block.office_hours_card' => 'clock',
    'block.meck_contact_info' => 'phone',
    'block.meck_park_contact' => 'phone',
    'block.contact_router' => 'phone',
    'sdc.meck_canvas.county_form' => 'form',
    'sdc.meck_canvas.web_frame' => 'form',
    'block.poll_recent_block' => 'form',
    'sdc.meck_canvas.cta_cards' => 'cards',
    'sdc.meck_canvas.cta_card' => 'card',
    'sdc.meck_canvas.icon_cards' => 'cards',
    'sdc.meck_canvas.icon_card' => 'card',
    'sdc.meck_canvas.image_cards' => 'cards',
    'sdc.meck_canvas.image_card' => 'card',
    'block.meck_budget_book' => 'stats',
    'block.meck_budget_book_department' => 'stats',
    'block.meck_budget_book_page' => 'stats',
    'block.road_closures' => 'alert',
  ];

  /**
   * Icon per library folder, for components without their own.
   */
  public const FOLDER_ICONS = [
    'Sections' => 'col1',
    'Text and content' => 'text',
    'Cards' => 'cards',
    'Photos and video' => 'image',
    'Listings' => 'list',
    'Forms' => 'form',
    Library::OTHER => 'block',
  ];

  /**
   * A component's icon key.
   */
  public static function icon(string $id): string {
    if (isset(self::ICONS[$id])) {
      return self::ICONS[$id];
    }
    foreach (Library::FOLDERS as $folder => $ids) {
      if (in_array($id, $ids, TRUE)) {
        return self::FOLDER_ICONS[$folder] ?? 'block';
      }
    }
    return 'block';
  }

  /**
   * The picker's data.
   *
   * @return array{mostUsed: string[], sections: string[], folders: array<int, array{name: string, items: array<int, array{id: string, name: string, description: string}>}>}
   */
  public static function data(): array {
    $components = \Drupal::entityTypeManager()->getStorage(Component::ENTITY_TYPE_ID)->loadMultiple();
    $on = [];
    foreach ($components as $id => $component) {
      if ($component->status()) {
        $on[$id] = (string) $component->label();
      }
    }
    $folders = [];
    $placed = [];
    foreach (Library::FOLDERS as $folder => $ids) {
      if (str_starts_with($folder, 'Page parts')) {
        continue;
      }
      $items = [];
      foreach ($ids as $id) {
        if (isset($on[$id])) {
          $items[] = ['id' => $id, 'name' => $on[$id], 'description' => self::USE_WHEN[$id] ?? self::description($id), 'icon' => self::icon($id)];
          $placed[$id] = TRUE;
        }
      }
      if ($items) {
        $folders[] = ['name' => $folder, 'items' => $items];
      }
    }
    $more = [];
    foreach ($on as $id => $label) {
      if (!isset($placed[$id]) && !Library::hidden($id) && !str_starts_with($id, 'marker.') && !in_array($id, Library::FOLDERS['Page parts (set by the template)'] ?? [], TRUE)) {
        $more[] = ['id' => $id, 'name' => $label, 'description' => self::USE_WHEN[$id] ?? self::description($id), 'icon' => self::icon($id)];
      }
    }
    if ($more) {
      usort($more, static fn($a, $b) => strcasecmp($a['name'], $b['name']));
      $folders[] = ['name' => Library::OTHER, 'items' => $more];
    }
    // Every enabled component's line, for the "use this when" lines in
    // Canvas's own library (also components the picker leaves out).
    $descriptions = [];
    foreach (array_keys($on) as $id) {
      $line = self::USE_WHEN[$id] ?? self::description($id);
      if ($line !== '') {
        $descriptions[$id] = $line;
      }
    }
    // 0.35.0: icons for every enabled component (picker and library), and
    // whether this user gets the simpler editor (no Pages or Extensions).
    $icons = [];
    foreach (array_keys($on) as $id) {
      $icons[$id] = self::icon($id);
    }
    return [
      'descriptions' => $descriptions,
      'icons' => $icons,
      'simple' => !\Drupal::currentUser()->hasPermission('administer components'),
      'mostUsed' => array_values(array_filter(self::MOST_USED, static fn($id) => isset($on[$id]))),
      'inside' => self::INSIDE,
      'sections' => self::SECTIONS,
      'folders' => $folders,
    ];
  }

  /**
   * A single-directory component's own description, first sentence only.
   */
  private static function description(string $id): string {
    if (!str_starts_with($id, 'sdc.')) {
      return '';
    }
    $plugin = str_replace('.', ':', substr($id, 4));
    try {
      $definition = \Drupal::service('plugin.manager.sdc')->getDefinition($plugin, FALSE);
    }
    catch (\Throwable) {
      return '';
    }
    $text = trim((string) ($definition['description'] ?? ''));
    if ($text === '') {
      return '';
    }
    $first = preg_split('/(?<=[.!?])\s/', $text)[0] ?? $text;
    return mb_strlen($first) > 120 ? mb_substr($first, 0, 117) . '…' : $first;
  }

}
