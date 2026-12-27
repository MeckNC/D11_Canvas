<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\meck_component_base\Heading;

/**
 * Builds the card list of published ordinances or policies, A-Z.
 */
final class OrdinanceListBuilder {

  public const DEFAULTS = [
    'heading' => 'Code of Ordinances',
    'heading_level' => '2',
    'heading_display' => '',
    'heading_highlight' => '',
    'heading_center' => FALSE,
    'heading_none' => FALSE,
    'banner' => TRUE,
    'intro' => 'Find and read the County’s adopted ordinances, section by section.',
    'show_how' => TRUE,
    'how_text' => 'Each ordinance is split into articles, sections and subsections. For example, 7.000 is an article, 7.200 a section and 7.210 a subsection. Use Copy link next to any heading to share that exact section.',
    'show_official' => TRUE,
  ];

  /**
   * What replaces the defaults above in a list of policies.
   */
  public const POLICY_DEFAULTS = [
    'heading' => 'Policies',
    'intro' => 'Find and read County policies, section by section.',
    'how_text' => 'Each policy is split into numbered sections. Use Copy link next to any heading to share that exact section.',
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Render array for the list.
   *
   * @param array $conf
   *   Settings, see DEFAULTS.
   * @param string $list_id
   *   Unique HTML id for the list.
   */
  public function build(array $conf, string $list_id = 'meck-ord-list'): array {
    // Settings saved before 1.1.7 have "heading_style" (banner, plain or
    // hidden) instead of the "Banner" toggle and Display heading style.
    if (isset($conf['heading_style']) && !isset($conf['banner'])) {
      $conf['banner'] = $conf['heading_style'] === 'banner';
      if ($conf['heading_style'] === 'hidden') {
        $conf['heading_display'] = Heading::HIDDEN;
      }
      if (trim((string) ($conf['heading'] ?? '')) === '') {
        $conf['heading_none'] = TRUE;
      }
    }
    unset($conf['heading_style']);
    $conf += self::DEFAULTS;
    $type = ($conf['type'] ?? '') === DocumentType::POLICY ? DocumentType::POLICY : DocumentType::ORDINANCE;
    if ($type === DocumentType::POLICY) {
      foreach (self::POLICY_DEFAULTS as $key => $value) {
        $conf[$key] = $conf[$key] === self::DEFAULTS[$key] ? $value : $conf[$key];
      }
      if (($conf['text'] ?? '') === self::DEFAULTS['heading']) {
        $conf['text'] = self::POLICY_DEFAULTS['heading'];
      }
    }
    $level = ltrim((string) $conf['heading_level'], 'h');
    $conf['heading_level'] = $level;
    $heading = Heading::normalize($conf);
    $n = (int) $heading['heading_level'];
    // The resolved text ('' for "No heading"), set by the block.
    $text = array_key_exists('text', $conf) ? trim((string) $conf['text']) : ($heading['heading_none'] ? '' : trim((string) $conf['heading']));
    $props = Heading::props(['text' => $text] + $heading);
    $has_heading = $text !== '';
    $sub = $has_heading ? min(6, $n + 1) : $n;
    $hidden = $heading['heading_display'] === Heading::HIDDEN;
    $style = $hidden ? 'hidden' : (!empty($conf['banner']) ? 'banner' : 'plain');

    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $type)
      ->condition('status', 1)
      ->execute();
    $cards = [];
    $cache = new CacheableMetadata();
    $cache->addCacheTags(['node_list', 'config:meck_ordinance.settings']);
    foreach ($storage->loadMultiple($ids) as $node) {
      if (!$node->access('view')) {
        continue;
      }
      $cache->addCacheableDependency($node);
      $summary = $node->hasField('field_ord_summary') ? trim((string) $node->get('field_ord_summary')->value) : '';
      $topics = [];
      if ($node->hasField('field_ord_tags')) {
        foreach ($node->get('field_ord_tags')->referencedEntities() as $term) {
          $topics[] = $term->label();
        }
      }
      $cards[] = [
        'nid' => (int) $node->id(),
        'title' => (string) $node->label(),
        'summary' => $summary,
        'url' => $node->toUrl()->toString(),
        'search' => mb_strtolower(implode(' ', array_merge([(string) $node->label(), $summary], $topics))),
      ];
    }
    usort($cards, static fn (array $x, array $y): int => strnatcasecmp($x['title'], $y['title']));

    $build = [
      '#theme' => 'meck_ordinance_list',
      '#words' => DocumentType::words($type),
      '#heading' => $text,
      '#heading_level' => 'h' . $n,
      '#heading_style' => $style,
      '#heading_classes' => $props['classes'],
      '#card_level' => 'h' . $sub,
      '#box_level' => 'h' . $sub,
      '#intro' => trim((string) $conf['intro']),
      '#cards' => $cards,
      '#show_how' => (bool) $conf['show_how'],
      '#how_text' => trim((string) $conf['how_text']),
      '#show_official' => (bool) $conf['show_official'],
      '#official_note' => trim((string) $this->configFactory->get('meck_ordinance.settings')->get(DocumentType::noteKey($type))),
      '#list_id' => $list_id,
      // 1.1.10: '' for the default card top bar color (same HTML as before).
      '#bar_style' => CardBar::style($conf[CardBar::KEY] ?? ''),
      '#search_url' => Url::fromRoute($type === DocumentType::POLICY ? 'meck_ordinance.policy_search' : 'meck_ordinance.search')->toString(),
      '#attached' => ['library' => ['meck_ordinance/list', 'meck_component_base/heading']],
    ];
    $cache->applyTo($build);
    return $build;
  }

}
