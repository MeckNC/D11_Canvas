<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\meck_accordion\AccordionData;
use Drupal\meck_accordion\AccordionRenderer;
use Drupal\meck_fontawesome\Icon;
use Twig\Extension\AbstractExtension;
use Twig\Markup as TwigMarkup;
use Twig\TwigFunction;

/**
 * The Canvas Accordion: an accordion with panels editors drop into it.
 *
 * Layout Builder's Accordion keeps every panel in one form (up to 25 rich
 * text editors), which is too heavy for Canvas's settings panel. In Canvas
 * each panel is its own component with a small form, like a card in a card
 * list. The markup, classes, colors and script are the Meck Accordion's, so
 * both look and work the same.
 */
final class AccordionTwigExtension extends AbstractExtension {

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('meck_canvas_accordion', $this->accordion(...)),
      new TwigFunction('meck_canvas_accordion_panel', $this->panel(...)),
    ];
  }

  /**
   * The accordion around its panels.
   *
   * @param array $props
   *   style, expand_all, header_color, panel_color and panels_slot.
   */
  public function accordion(array $props): array {
    $slot = $props['panels_slot'] ?? '';
    $panels = $slot instanceof MarkupInterface || $slot instanceof TwigMarkup ? (string) $slot : '';
    // The Meck Accordion's own settings, colors and libraries, worked out
    // with a stand-in panel (its panels come from the slot here). Colors are
    // palette refs, checked for contrast as in Layout Builder.
    $data = AccordionData::normalize([
      'style' => (string) ($props['style'] ?? 'divider'),
      'expand_all' => !empty($props['expand_all']),
      'header_color' => (string) ($props['header_color'] ?? ''),
      'panel_color' => (string) ($props['panel_color'] ?? ''),
      'panels' => [['title' => '-', 'body' => ['value' => '-', 'format' => NULL]]],
    ]);
    $meck = AccordionRenderer::build($data);
    $classes = ['meck-accordion', 'meck-accordion--' . $data['style'], 'meck-canvas-accordion'];
    if (!empty($meck['#header_color'])) {
      $classes[] = 'meck-accordion--header-color';
    }
    if (!empty($meck['#panel_color'])) {
      $classes[] = 'meck-accordion--panel-color';
    }
    $attached = $meck['#attached'] ?? [];
    $attached['library'][] = 'meck_canvas/accordion';
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="{{ classes }}" data-meck-accordion{% if color_style %} style="{{ color_style }}"{% endif %}>'
        . '{% if expand_all %}<div class="meck-accordion__toolbar" hidden><button type="button" class="meck-accordion__toggle-all">{{ "Expand all"|t }}</button></div>{% endif %}'
        . '{{ panels }}</div>',
      '#context' => [
        'classes' => implode(' ', $classes),
        'color_style' => (string) ($meck['#color_style'] ?? ''),
        'expand_all' => $data['expand_all'],
        'panels' => Markup::create($panels),
      ],
      '#attached' => $attached,
      '#cache' => $meck['#cache'] ?? [],
    ];
  }

  /**
   * One panel: its heading button and its text.
   *
   * @param array $props
   *   title, body (HTML), icon, heading_level, heading_display, open, anchor.
   */
  public function panel(array $props): array {
    $title = trim(strip_tags((string) ($props['title'] ?? '')));
    if ($title === '') {
      return [];
    }
    $level = preg_match('/^[2-6]$/', (string) ($props['heading_level'] ?? '')) ? (string) $props['heading_level'] : '3';
    $display = (string) ($props['heading_display'] ?? '');
    $display = preg_match('/^[1-6]$/', $display) ? $display : '';
    $anchor = Html::getClass((string) ($props['anchor'] ?? ''));
    $id = Html::getUniqueId($anchor !== '' ? $anchor : 'meck-accordion-' . substr(Html::getClass($title), 0, 40));
    $body = $props['body'] ?? '';
    $body = $body instanceof MarkupInterface || $body instanceof TwigMarkup ? (string) $body : CanvasTwigExtension::html($body);
    $icon = trim((string) ($props['icon'] ?? ''));
    $build = [
      '#type' => 'inline_template',
      '#template' => '<div class="meck-accordion__item" id="{{ id }}"><span class="meck-accordion__number" aria-hidden="true"></span>'
        . '<h{{ level }} class="meck-accordion__heading{% if display %} meckco-heading-{{ display }}{% endif %}">'
        . '<button type="button" class="meck-accordion__button" id="{{ id }}-button" aria-expanded="true" aria-controls="{{ id }}-panel"{% if open %} data-start-open{% endif %}>'
        . '{{ icon }}<span class="meck-accordion__title">{{ title }}</span>'
        . '<span class="meck-accordion__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" width="18" height="18"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>'
        . '</button></h{{ level }}>'
        . '<div class="meck-accordion__panel" id="{{ id }}-panel" role="region" aria-labelledby="{{ id }}-button"><div class="meck-accordion__body">{{ body }}</div></div></div>',
      '#context' => [
        'id' => $id,
        'level' => $level,
        'display' => $display,
        'open' => !empty($props['open']),
        'title' => $title,
        'icon' => $icon !== '' ? Icon::build($icon, 'solid') : [],
        'body' => Markup::create($body),
      ],
    ];
    if ($display !== '') {
      $build['#attached']['library'][] = 'meck_component_base/heading';
    }
    return $build;
  }

}
