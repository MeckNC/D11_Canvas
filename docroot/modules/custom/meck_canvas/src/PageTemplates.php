<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Page templates for "New page from a template" (0.34.0, Mike, Dec. 20, 2026).
 *
 * Each template is a County page layout made from the library's patterns, so
 * a new page opens in Canvas with its sections in place and placeholder text
 * to replace, instead of an empty page. Facility pages keep their type's
 * standard layout (CanvasHooks::startingSections()).
 */
final class PageTemplates {

  /**
   * Opening paragraph placeholder.
   */
  private const INTRO = '<p>Replace this with one or two sentences that say what this page is for and who it helps.</p>';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PatternBuilder $patterns,
  ) {}

  /**
   * The templates: ID => label, description, content type and parts.
   *
   * Parts are pattern IDs, or "intro" for an opening heading and paragraph.
   * An empty list means the content type's own standard layout.
   *
   * @return array<string, array{label: string, description: string, bundle: string, parts: string[], intro?: string}>
   */
  public function definitions(): array {
    return [
      'service' => [
        'label' => 'Service page',
        'description' => 'One service residents use: what it is, what to know, how to get it and common questions.',
        'bundle' => 'meck_service',
        'intro' => 'About this service',
        'parts' => ['intro', 'meck_alert_text', 'meck_text_quick_links', 'meck_faq_accordion', 'meck_call_to_action'],
      ],
      'department' => [
        'label' => 'Department or division home',
        'description' => 'The front door of a department or division: its services, actions, news and events.',
        'bundle' => 'meck_page',
        'parts' => ['meck_hero_buttons', 'meck_services', 'meck_cta_cards', 'meck_latest_news', 'meck_upcoming_events'],
      ],
      'landing' => [
        'label' => 'Program or campaign page',
        'description' => 'A program, initiative or campaign with a banner, actions and quick links.',
        'bundle' => 'meck_page',
        'parts' => ['meck_hero_buttons', 'meck_cta_cards', 'meck_text_quick_links', 'meck_call_to_action'],
      ],
      'information' => [
        'label' => 'Information page',
        'description' => 'Plain information on one topic: an opening, details in two columns and common questions.',
        'bundle' => 'meck_page',
        'intro' => 'Overview',
        'parts' => ['intro', 'meck_two_columns_text', 'meck_faq_accordion'],
      ],
      'facility' => [
        'label' => 'Facility page',
        'description' => 'A building or location, with the standard facility layout: address, hours and services.',
        'bundle' => 'meck_facility',
        'parts' => [],
      ],
      // 0.35.1: every page type in the Create menu opens these layouts.
      'historic' => [
        'label' => 'Historic property page',
        'description' => 'A historic site, with the standard historic property layout.',
        'bundle' => 'meck_historic_property',
        'parts' => [],
      ],
      'global' => [
        'label' => 'Global page',
        'description' => 'A page every County site links to, such as a policy or notice. On www only. A heading and a paragraph to start.',
        'bundle' => 'meck_global',
        'intro' => 'Section heading',
        'parts' => ['intro'],
      ],
      'blank' => [
        'label' => 'Blank page',
        'description' => 'A heading and a paragraph. Add sections from the library yourself.',
        'bundle' => 'meck_page',
        'intro' => 'Section heading',
        'parts' => ['intro'],
      ],
    ];
  }

  /**
   * The templates this user may start, on this site.
   *
   * A template needs its content type, the user's permission to create it
   * and the type's Canvas template turned on.
   *
   * @return array<string, array>
   */
  public function available(AccountInterface $account): array {
    $types = $this->entityTypeManager->getStorage('node_type')->loadMultiple();
    $templates = $this->entityTypeManager->getStorage('content_template');
    $handler = $this->entityTypeManager->getAccessControlHandler('node');
    $out = [];
    foreach ($this->definitions() as $id => $definition) {
      $bundle = $definition['bundle'];
      if (!isset($types[$bundle]) || !$handler->createAccess($bundle, $account)) {
        continue;
      }
      if (!$templates->load("node.$bundle.full")?->status()) {
        continue;
      }
      $out[$id] = $definition;
    }
    return $out;
  }

  /**
   * The templates this user may start for one content type (0.35.1).
   *
   * @return array<string, array>
   */
  public function forBundle(AccountInterface $account, string $bundle): array {
    return array_filter($this->available($account), static fn(array $d): bool => $d['bundle'] === $bundle);
  }

  /**
   * Plain names of a template's parts, top to bottom.
   *
   * @return string[]
   */
  public function partLabels(string $id): array {
    $definition = $this->definitions()[$id] ?? NULL;
    if (!$definition) {
      return [];
    }
    if ($definition['parts'] === []) {
      return [$definition['bundle'] === 'meck_historic_property' ? 'Standard historic property layout' : 'Standard facility layout'];
    }
    return array_map(fn(string $part): string => $part === 'intro' ? 'Heading and opening paragraph' : $this->patterns->label($part), $definition['parts']);
  }

  /**
   * The Canvas component tree of a template; [] for a standard layout.
   *
   * @throws \RuntimeException
   *   When a part cannot be built.
   */
  public function tree(string $id): array {
    $definition = $this->definitions()[$id] ?? NULL;
    if (!$definition) {
      throw new \RuntimeException("No page template $id.");
    }
    if ($definition['parts'] === []) {
      return [];
    }
    $sections = [];
    foreach ($definition['parts'] as $part) {
      $sections = [...$sections, ...($part === 'intro'
        ? [$this->patterns->intro($definition['intro'] ?? 'Section heading', self::INTRO)]
        : $this->patterns->sections($part))];
    }
    $result = \Drupal::service('meck_canvas.layout_converter')->convertSections($sections);
    if ($result['problems'] !== []) {
      throw new \RuntimeException('Template ' . $definition['label'] . ': ' . implode('; ', $result['problems']));
    }
    return $result['tree'];
  }

}
