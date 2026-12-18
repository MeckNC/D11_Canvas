<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Entity\ContentTemplate;
use Drupal\canvas\ShapeMatcher\PropSourceSuggester;
use Drupal\canvas\TypedData\BetterEntityDataDefinition;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Theme\ComponentPluginManager;

/**
 * Creates the page templates Drupal Canvas shows content with.
 *
 * Templates are saved turned off. Turning one off again brings Layout
 * Builder straight back: its saved layouts are never changed.
 */
final class TemplateBuilder {

  /**
   * The field that holds a page's own sections.
   */
  public const FIELD = 'canvas_slot_content';

  /**
   * Content types whose pages are built from sections.
   */
  public const PAGES = [
    'meck_page',
    'meck_global',
    'meck_service',
    'meck_facility',
    'meck_historic_property',
    'meck_style_guide',
  ];

  /**
   * Content types with one standard layout, then sections of their own.
   *
   * The standard part comes from the site's Layout Builder display.
   */
  public const STANDARD = ['meck_event', 'meck_park'];

  /**
   * Content types shown from their fields.
   */
  public const FIELDS = ['meck_news'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PropSourceSuggester $suggester,
    private readonly ComponentPluginManager $components,
    private readonly LayoutConverter $converter,
  ) {}

  /**
   * Every content type that can have a template.
   */
  public static function types(): array {
    return [...self::PAGES, ...self::STANDARD, ...self::FIELDS];
  }

  /**
   * The template of a content type, or NULL.
   */
  public function load(string $bundle): ?ContentTemplate {
    $template = $this->entityTypeManager->getStorage('content_template')->load("node.$bundle.full");
    return $template instanceof ContentTemplate ? $template : NULL;
  }

  /**
   * Creates or replaces a content type's template, turned off.
   */
  public function build(string $bundle): ContentTemplate {
    $page = in_array($bundle, self::PAGES, TRUE);
    if (!in_array($bundle, self::types(), TRUE)) {
      throw new \InvalidArgumentException("There is no template for $bundle yet.");
    }
    $this->viewMode();
    if (!in_array($bundle, self::FIELDS, TRUE)) {
      $this->field($bundle);
    }
    $template = $this->load($bundle) ?? $this->entityTypeManager->getStorage('content_template')->create([
      'content_entity_type_id' => 'node',
      'content_entity_type_bundle' => $bundle,
      'content_entity_type_view_mode' => 'full',
      'component_tree' => [],
    ]);
    [$tree, $slots] = match (TRUE) {
      $page => $this->pageTree(),
      in_array($bundle, self::STANDARD, TRUE) => $this->standardTree($bundle),
      default => [$this->newsTree($bundle), []],
    };
    // Slots first: a saved slot must point at a component in the new tree.
    $template->set('exposed_slots', []);
    $template->set('component_tree', $tree);
    $template->set('exposed_slots', $slots);
    $template->setStatus(FALSE)->save();
    return $template;
  }

  /**
   * The "Full content" view mode, which templates need.
   */
  private function viewMode(): void {
    $storage = $this->entityTypeManager->getStorage('entity_view_mode');
    $storage->load('node.full') ?? $storage->create([
      'id' => 'node.full',
      'label' => 'Full content',
      'targetEntityType' => 'node',
    ])->save();
  }

  /**
   * The field for a page's own sections.
   */
  private function field(string $bundle): void {
    $storages = $this->entityTypeManager->getStorage('field_storage_config');
    $fields = $this->entityTypeManager->getStorage('field_config');
    $storage = $storages->load('node.' . self::FIELD);
    if (!$storage) {
      $storage = $storages->create([
        'field_name' => self::FIELD,
        'entity_type' => 'node',
        'type' => 'component_tree',
      ]);
      $storage->save();
    }
    if (!$fields->load("node.$bundle." . self::FIELD)) {
      $fields->create([
        'field_storage' => $storage,
        'bundle' => $bundle,
        'label' => 'Page content',
      ])->save();
    }
  }

  /**
   * One component for a template.
   */
  private function item(string $component_id, array $inputs, string $uuid, ?string $parent = NULL, ?string $slot = NULL): array {
    $component = $this->entityTypeManager->getStorage('component')->load($component_id)
      ?? throw new \RuntimeException("Canvas does not offer $component_id on this site.");
    return array_filter([
      'uuid' => $uuid,
      'component_id' => $component_id,
      'component_version' => $component->getActiveVersion(),
      'parent_uuid' => $parent,
      'slot' => $slot,
    ]) + ['inputs' => $inputs];
  }

  /**
   * Section pages: one area for the page's own sections.
   *
   * The title band above it comes from the theme.
   *
   * @return array{0: array, 1: array}
   *   The components and the exposed area.
   */
  private function pageTree(): array {
    $area = 'b0a3a8ce-7f3c-4a53-9d0b-6f6a52c0d001';
    return [
      [$this->item('sdc.meck_canvas.page_content', [], $area)],
      [
        self::FIELD => ['component_uuid' => $area, 'slot_name' => 'content', 'label' => 'Page content'],
      ],
    ];
  }

  /**
   * Events and parks: the standard layout, then the page's own sections.
   *
   * @return array{0: array, 1: array}
   *   The components and the exposed area.
   */
  private function standardTree(string $bundle): array {
    $result = $this->converter->convertSections($this->converter->standardSections($bundle));
    if ($result['problems'] || !$result['tree']) {
      throw new \RuntimeException("The standard $bundle layout can't be used: " . (implode('; ', $result['problems']) ?: 'it has no sections') . '.');
    }
    [$area, $slots] = $this->pageTree();
    $tree = array_map(static fn(array $item): array => ['inputs' => $item['inputs']] + array_filter($item), $result['tree']);
    return [[...$tree, ...$area], $slots];
  }

  /**
   * News: the title band and the story, filled from the story's fields.
   */
  private function newsTree(string $bundle): array {
    $fields = array_keys($this->entityTypeManager->getStorage('field_config')->loadByProperties([
      'entity_type' => 'node',
      'bundle' => $bundle,
    ]));
    $has = static fn(string $field): bool => in_array("node.$bundle.$field", $fields, TRUE);
    $link = static fn(string $path): array => [
      'sourceType' => 'entity-field',
      'expression' => "ℹ︎␜entity:node:{$bundle}␝{$path}",
    ];
    $title = ['title' => $link('title␞␟value')];
    $header = $title + ['show_share' => TRUE];
    $story = $title;
    if ($has('field_details')) {
      $story['body'] = $link('field_details␞␟processed');
    }
    foreach (['image_title', 'image_caption'] as $prop) {
      if ($has("field_$prop")) {
        $story[$prop] = $link("field_{$prop}␞␟value");
      }
    }
    if ($has('field_image') && ($image = $this->photoSource($bundle))) {
      $story['image'] = $image;
    }
    $band = 'b0a3a8ce-7f3c-4a53-9d0b-6f6a52c0d011';
    $body = 'b0a3a8ce-7f3c-4a53-9d0b-6f6a52c0d013';
    $flat = ['spacing_outer' => 'remove', 'spacing_inner' => 'remove'];
    return [
      $this->item('sdc.meck_layouts.meck_full_width', $flat, $band),
      $this->item('sdc.meck_canvas.news_header', $header, 'b0a3a8ce-7f3c-4a53-9d0b-6f6a52c0d012', $band, 'column_one'),
      $this->item('sdc.meck_layouts.meck_full_width', $flat, $body),
      $this->item('sdc.meck_canvas.news_story', $story, 'b0a3a8ce-7f3c-4a53-9d0b-6f6a52c0d014', $body, 'column_one'),
    ];
  }

  /**
   * A photo source that also reads the photo's alt text.
   *
   * Canvas suggests only the address of a DAM photo, so the story photo had
   * no alt text. The DAM field's alt is the County's alt text
   * (\Drupal\meck_canvas\DamImageItem).
   */
  public static function withAlt(array $source): array {
    $source['expression'] = preg_replace_callback('/␞␟\{([^{}]*)\}/u', static function (array $match): string {
      $parts = explode(',', $match[1]);
      if (!array_filter($parts, static fn(string $part): bool => str_starts_with($part, 'alt↠'))) {
        $parts[] = 'alt↠alt';
      }
      return '␞␟{' . implode(',', $parts) . '}';
    }, (string) $source['expression']);
    return $source;
  }

  /**
   * How Canvas reads the story photo, for every media type the field allows.
   */
  private function photoSource(string $bundle): ?array {
    $id = 'meck_canvas:news_story';
    $suggestions = $this->suggester->suggest($id, $this->components->find($id)->metadata, BetterEntityDataDefinition::create('node', $bundle));
    foreach ($suggestions as $prop => $suggestion) {
      if (!str_ends_with((string) $prop, '␟image')) {
        continue;
      }
      foreach ($suggestion['entity-field'] as $source) {
        $value = $source->toArray();
        if (str_contains($value['expression'], '␝field_image␞') && !str_contains($value['expression'], 'thumbnail')) {
          return static::withAlt($value);
        }
      }
    }
    return NULL;
  }

}
