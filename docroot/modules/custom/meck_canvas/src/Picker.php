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
    'block.meck_shared_block' => 'Office hours, a contact card or a notice you edit once for every page that shows it.',
    'block.meck_tabs' => 'Content split into tabs, such as for different audiences.',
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
    'block.meck_air_quality' => 'A map of air quality stations and their readings.',
  ];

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
          $items[] = ['id' => $id, 'name' => $on[$id], 'description' => self::USE_WHEN[$id] ?? self::description($id)];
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
        $more[] = ['id' => $id, 'name' => $label, 'description' => self::USE_WHEN[$id] ?? self::description($id)];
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
    return [
      'descriptions' => $descriptions,
      'mostUsed' => array_values(array_filter(self::MOST_USED, static fn($id) => isset($on[$id]))),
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
