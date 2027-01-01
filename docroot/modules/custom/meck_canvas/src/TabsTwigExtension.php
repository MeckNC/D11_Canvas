<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\Core\Template\Attribute;
use Drupal\meck_canvas\Plugin\Field\FieldWidget\ColorWidget;
use Drupal\meck_colors\Palette;
use Drupal\meck_tabs\TabsColors;
use Drupal\meck_tabs\TabsData;
use Drupal\meck_tabs\TabsRenderer;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\Markup as TwigMarkup;
use Twig\TwigFunction;

/**
 * The Canvas Tabs: tabs that editors drag content into (0.42.0).
 *
 * Layout Builder's Tabs keeps every tab in one form and shows shared
 * components picked from a list. In Canvas each tab is its own component with
 * a small form and a place to drop any content, like an Accordion panel. The
 * classes, colors and script are the Meck Tabs', so both look and work the
 * same.
 *
 * A tab renders before the Tabs around it, and doesn't know its place. It
 * leaves its settings on its panel (data-meck-tab); Tabs reads them there,
 * builds the row of tabs, and finishes the panels. Without JavaScript, each
 * tab is a link that opens the page on it.
 */
final class TabsTwigExtension extends AbstractExtension {

  /**
   * An unfinished panel, as tab() prints it.
   */
  private const PANEL = '~<div class="meck-tabs__panel" data-meck-tab="([^"]*)">~';

  public function __construct(private readonly RequestStack $requestStack) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('meck_canvas_tabs', $this->tabs(...)),
      new TwigFunction('meck_canvas_tab', $this->tab(...)),
    ];
  }

  /**
   * One tab's panel, for the Tabs around it to finish.
   *
   * @param array $props
   *   The tab's settings, content_slot and preview.
   */
  public function tab(array $props): array {
    $words = static fn(string $key): string => trim(strip_tags((string) ($props[$key] ?? '')));
    $settings = [
      'label' => $words('label') !== '' ? $words('label') : (string) t('Tab'),
      'slug' => Html::getClass($words('link_name')),
      'icon' => $words('icon'),
      'icon_style' => 'solid',
      'view_all_text' => $words('link_text'),
      'view_all_link' => $words('link_url'),
      'color' => self::color($words('color')),
      'open' => !empty($props['open']),
    ];
    $content = self::markup($props['content_slot'] ?? '');
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="meck-tabs__panel" data-meck-tab="{{ settings }}">'
        . '{% if preview %}<p class="meck-canvas-tabs__name">{{ label }}</p>{% endif %}'
        . '{% if intro %}<div class="meck-tabs__panelhead"><p class="meck-tabs__panelintro">{{ intro }}</p></div>{% endif %}'
        . '{% if content %}<div class="meck-tabs__items"><div class="meck-tabs__item">{{ content }}</div></div>'
        . '{% else %}<p class="meck-tabs__empty">{{ "Nothing to show here right now."|t }}</p>{% endif %}</div>',
      '#context' => [
        'settings' => Json::encode($settings),
        'label' => $settings['label'],
        'intro' => $words('intro'),
        'content' => trim($content) !== '' ? Markup::create($content) : '',
        'preview' => !empty($props['preview']),
      ],
    ];
  }

  /**
   * The heading, the row of tabs and the panels.
   *
   * @param array $props
   *   The settings of Tabs, tabs_slot and preview.
   */
  public function tabs(array $props): array {
    $panels = self::markup($props['tabs_slot'] ?? '');
    $preview = !empty($props['preview']);
    $level = preg_match('/^[2-6]$/', (string) ($props['heading_level'] ?? '')) ? (string) $props['heading_level'] : '2';
    $display = (string) ($props['heading_display'] ?? '');
    $data = TabsData::normalize([
      'heading' => strip_tags((string) ($props['heading'] ?? '')),
      'heading_level' => $level,
      'heading_display' => $display === 'default' ? '' : $display,
      'intro' => strip_tags((string) ($props['intro'] ?? '')),
      'phone_mode' => (string) ($props['phone_mode'] ?? 'swipe'),
      'selected_color' => self::color((string) ($props['heading_color'] ?? '')),
      'accent_color' => self::color((string) ($props['accent_color'] ?? '')),
    ]);

    // The tabs, in the order of their panels.
    $default = '';
    preg_match_all(self::PANEL, $panels, $found);
    $seen = [];
    foreach ($found[1] as $attribute) {
      $settings = (array) Json::decode(Html::decodeEntities($attribute));
      $tab = TabsData::normalize(['tabs' => [$settings]])['tabs'][0] ?? NULL;
      if ($tab === NULL) {
        $tab = ['label' => (string) t('Tab'), 'slug' => 'tab'] + TabsData::emptyTab();
      }
      $slug = $tab['slug'];
      for ($n = 2; isset($seen[$tab['slug']]); $n++) {
        $tab['slug'] = $slug . '-' . $n;
      }
      $seen[$tab['slug']] = TRUE;
      if ($default === '' && !empty($settings['open'])) {
        $default = $tab['slug'];
      }
      $data['tabs'][] = $tab;
    }
    $data['default_tab'] = $default !== '' ? $default : ($data['tabs'][0]['slug'] ?? '');

    $id = Html::getUniqueId(TabsRenderer::id($data));
    $requested = $this->requestStack->getCurrentRequest()?->query->all()[TabsRenderer::QUERY] ?? NULL;
    $open = TabsData::openSlug($data, is_string($requested) ? $requested : NULL);
    $tabs = [];
    foreach ($data['tabs'] as $tab) {
      $color = TabsColors::tabCss($tab['color']);
      $tabs[] = TabsRenderer::tabMetadata($tab, $id, $open, $color !== NULL ? '--mt-accent: ' . $color : '');
    }
    $single = count($tabs) === 1;

    // Finish the panels. In the editor every tab is open, one below the other,
    // so content can be dropped into each, and has its own link at the top.
    $n = 0;
    $panels = (string) preg_replace_callback(self::PANEL, static function () use ($tabs, &$n, $single, $preview): string {
      $tab = $tabs[$n++];
      $attributes = 'class="meck-tabs__panel" id="' . Html::escape($tab['panel_id']) . '"';
      if (!$single && !$preview) {
        $attributes .= ' role="tabpanel" aria-labelledby="' . Html::escape($tab['tab_id']) . '" tabindex="0"' . ($tab['selected'] ? '' : ' hidden');
      }
      return "<div $attributes>" . ($preview ? self::editorLink($tab) : '');
    }, $panels);

    $libraries = ['meck_tabs/tabs', 'meck_canvas/tabs'];
    if (array_filter(array_column($tabs, 'icon'), static fn(mixed $icon): bool => (string) $icon !== '')) {
      $libraries[] = 'meck_fontawesome/webfont';
    }
    if ($data['heading_display'] !== '') {
      $libraries[] = 'meck_component_base/heading';
    }
    $classes = ['meck-tabs', 'meck-tabs--' . $data['phone_mode'], 'meck-canvas-tabs'];
    if ($single) {
      $classes[] = 'meck-tabs--single';
    }
    if ($preview) {
      $classes[] = 'meck-canvas-tabs--editing';
    }
    return [
      '#type' => 'inline_template',
      '#template' => <<<'TWIG'
<section class="{{ classes }}" id="{{ id }}"{% if live %} data-meck-tabs{% endif %} data-phone="{{ phone_mode }}"{% if heading %} aria-labelledby="{{ id }}-heading"{% endif %}{% if style %} style="{{ style }}"{% endif %}>
{% if heading or intro %}<div class="meck-tabs__head">
{% if heading %}<h{{ level }} class="meck-tabs__heading{% if display %} {{ display }}{% endif %}" id="{{ id }}-heading">{{ heading }}</h{{ level }}>{% endif %}
{% if intro %}<p class="meck-tabs__intro">{{ intro }}</p>{% endif %}
</div>{% endif %}
{% if tabs %}<div class="meck-tabs__bar">
{% if not single %}<div class="meck-tabs__tablist"{% if editing %} aria-hidden="true"{% else %} role="tablist"{% if heading %} aria-labelledby="{{ id }}-heading"{% else %} aria-label="{{ 'Tabs'|t }}"{% endif %}{% endif %}>
{% for tab in tabs %}{% if editing %}<span class="meck-tabs__tab"{% if tab.selected %} aria-selected="true"{% endif %}{% if tab.accent_style %} style="{{ tab.accent_style }}"{% endif %}>{% else %}<a class="meck-tabs__tab" role="tab" id="{{ tab.tab_id }}" href="{{ tab.href }}" aria-controls="{{ tab.panel_id }}" aria-selected="{{ tab.selected ? 'true' : 'false' }}" tabindex="{{ tab.selected ? '0' : '-1' }}" data-slug="{{ tab.slug }}"{% if tab.accent_style %} style="{{ tab.accent_style }}"{% endif %}>{% endif %}{{ tab.icon }}<span class="meck-tabs__label" data-label="{{ tab.label }}">{{ tab.label }}</span>{{ editing ? '</span>'|raw : '</a>'|raw }}{% endfor %}
</div>{% endif %}
{% if not editing %}<div class="meck-tabs__more-wrap">{% for tab in tabs %}{% if tab.view_all %}<a{{ create_attribute(tab.view_all.attributes).addClass('meck-tabs__more').setAttribute('href', tab.view_all.href).setAttribute('data-for', tab.slug).setAttribute('style', tab.accent_style ?: false) }}{% if not tab.selected and not single %} hidden{% endif %}>{{ tab.view_all.text }}{% if tab.view_all.context %}<span class="visually-hidden"> {{ tab.view_all.context }}</span>{% endif %}{% if tab.view_all.suffix %}<span class="visually-hidden"> {{ tab.view_all.suffix }}</span>{% endif %}<span class="meck-tabs__arrow" aria-hidden="true"></span></a>{% endif %}{% endfor %}</div>{% endif %}
</div>{% endif %}
<div class="meck-tabs__panels">{{ panels }}</div>
</section>
TWIG,
      '#context' => [
        'classes' => implode(' ', $classes),
        'id' => $id,
        'live' => !$single && !$preview && $tabs !== [],
        'editing' => $preview,
        'phone_mode' => $data['phone_mode'],
        'style' => TabsRenderer::style($data),
        'heading' => $data['heading'],
        'level' => $level,
        'display' => $data['heading_display'] === 'hidden' ? 'visually-hidden' : ($data['heading_display'] !== '' ? 'meckco-heading-' . $data['heading_display'] : ''),
        'intro' => $data['intro'],
        'tabs' => $tabs,
        'single' => $single,
        'panels' => Markup::create($panels),
      ],
      '#attached' => ['library' => $libraries],
      '#cache' => [
        'contexts' => ['url.query_args:' . TabsRenderer::QUERY],
        'tags' => Palette::TAGS,
      ],
    ];
  }

  /**
   * A tab's link at the top of its own panel, in the editor.
   *
   * Visitors see the link of the open tab beside the tabs. In the editor every
   * tab is open, so each link stays with its tab.
   *
   * @param array $tab
   *   The tab, from TabsRenderer::tabMetadata().
   */
  private static function editorLink(array $tab): string {
    if (empty($tab['view_all'])) {
      return '';
    }
    $attributes = new Attribute(['class' => ['meck-tabs__more'], 'href' => $tab['view_all']['href']]);
    if (!empty($tab['accent_style'])) {
      $attributes->setAttribute('style', $tab['accent_style']);
    }
    return '<div class="meck-canvas-tabs__link"><a' . $attributes . '>' . Html::escape((string) $tab['view_all']['text'])
      . '<span class="meck-tabs__arrow" aria-hidden="true"></span></a></div>';
  }

  /**
   * A picked color, or '' for none.
   */
  private static function color(string $ref): string {
    return $ref === ColorWidget::EMPTY ? '' : $ref;
  }

  /**
   * A slot's markup.
   */
  private static function markup(mixed $slot): string {
    return $slot instanceof MarkupInterface || $slot instanceof TwigMarkup ? (string) $slot : '';
  }

}
