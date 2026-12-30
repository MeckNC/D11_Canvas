<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\meck_buttons\ButtonStyles;
use Drupal\meck_colors\Palette;
use Drupal\meck_component_base\GridColumns;
use Drupal\meck_component_base\ImageSizes;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_cta\CtaData;
use Drupal\meck_cta\CtaRenderer;
use Drupal\meck_icon_card\FontAwesome;
use Drupal\meck_icon_card\IconCardData;
use Drupal\meck_icon_card\IconCardRenderer;
use Drupal\meck_image_text\ImageTextData;
use Drupal\meck_image_text_card\ImageTextCardData;
use Drupal\meck_quick_links\QuickLinksData;
use Drupal\meck_quick_links\QuickLinksRenderer;
use Twig\Extension\AbstractExtension;
use Twig\Markup as TwigMarkup;
use Twig\TwigFunction;

/**
 * Shows the content components with the Layout Builder blocks' markup.
 *
 * Containers (Quick links, Image text, Image cards) get their items as ready
 * markup from a slot; each item is its own component, so it can be moved,
 * translated and edited on its own.
 */
final class ContentTwigExtension extends AbstractExtension {

  use StringTranslationTrait;

  public function __construct(
    private readonly BlockManagerInterface $blockManager,
    private readonly RouteMatchInterface $routeMatch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('meck_canvas_page_title', $this->pageTitle(...)),
      new TwigFunction('meck_canvas_page_part', $this->pagePart(...)),
      new TwigFunction('meck_canvas_heading', $this->heading(...)),
      new TwigFunction('meck_canvas_hero', $this->hero(...)),
      new TwigFunction('meck_canvas_gradient_hero', $this->gradientHero(...)),
      new TwigFunction('meck_canvas_buttons', $this->buttons(...)),
      new TwigFunction('meck_canvas_icon_cards', $this->iconCards(...)),
      new TwigFunction('meck_canvas_icon_card', $this->iconCard(...)),
      new TwigFunction('meck_canvas_extra_link', $this->extraLink(...)),
      new TwigFunction('meck_canvas_cta_cards', $this->ctaCards(...)),
      new TwigFunction('meck_canvas_cta_card', $this->ctaCard(...)),
      new TwigFunction('meck_canvas_quick_links', $this->quickLinks(...)),
      new TwigFunction('meck_canvas_quick_link', $this->quickLink(...)),
      new TwigFunction('meck_canvas_image_text', $this->imageText(...)),
      new TwigFunction('meck_canvas_image_text_item', $this->imageTextItem(...)),
      new TwigFunction('meck_canvas_image_cards', $this->imageCards(...)),
      new TwigFunction('meck_canvas_image_card', $this->imageCard(...)),
    ];
  }

  /**
   * A trimmed string setting.
   */
  private static function str(array $props, string $key): string {
    $value = $props[$key] ?? '';
    return is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';
  }

  /**
   * A choice without Canvas's word for "nothing" ("default" or "none").
   */
  private static function choice(array $props, string $key): string {
    $value = static::str($props, $key);
    return in_array($value, ['default', 'none'], TRUE) ? '' : $value;
  }

  /**
   * A link that is safe to print, or ''.
   */
  private static function link(array $props, string $key): string {
    $url = static::str($props, $key);
    return $url !== '' && UrlHelper::stripDangerousProtocols($url) === $url ? (string) LinkField::safe($url) : '';
  }

  /**
   * The photo Canvas passes, in the shape the templates use, or NULL.
   */
  public static function image(mixed $image, array $props = []): ?array {
    if (!is_array($image) || trim((string) ($image['src'] ?? '')) === '') {
      return NULL;
    }
    $width = (int) ($image['width'] ?? 0) ?: NULL;
    return [
      'src' => ImageSizes::clean((string) $image['src']),
      'srcset' => static::srcset((string) $image['src'], $width),
      'sizes' => '100vw',
      'width' => $width,
      'height' => (int) ($image['height'] ?? 0) ?: NULL,
      // 0.24.0: the photo's own alt text, decorative, or this block's.
      'alt' => PhotoAlt::resolve($image, $props),
    ];
  }

  /**
   * Smaller sizes of the photo.
   *
   * 0.41.4: a DAM photo comes in the County's sizes and quality. Canvas asks
   * for full quality JPEG, about five times as large.
   */
  public static function srcset(string $src, ?int $width): string {
    $dam = ImageSizes::widen($src, [320, 480, 640, 800, 1090, 1408, 1920], (int) $width);
    if ($dam !== '') {
      return ImageSizes::heroQuality($dam);
    }
    $service = 'Drupal\\canvas\\Twig\\CanvasTwigExtension';
    return $width && \Drupal::hasService($service) ? (string) \Drupal::service($service)->toSrcSet($src, $width) : '';
  }

  /**
   * The markup of a slot, and how many items with a class are in it.
   *
   * @return array{0: array, 1: int}
   *   A render array and the number of items.
   */
  private static function slot(mixed $slot, string $item_class): array {
    // Twig captured this from its own rendered output, so it is safe.
    $html = $slot instanceof MarkupInterface || $slot instanceof TwigMarkup ? (string) $slot : '';
    return [
      ['#markup' => Markup::create($html)],
      (int) preg_match_all('/class="' . preg_quote($item_class, '/') . '[ "]/', $html),
    ];
  }

  /**
   * Cacheability every palette color needs.
   */
  private static function cache(array $tags = []): array {
    return ['tags' => array_merge(Palette::TAGS, $tags)];
  }

  /**
   * Builds a block with its settings.
   */
  private function block(string $id, array $settings): array {
    return $this->blockManager->createInstance($id, $settings)->build();
  }

  /**
   * The title of the page being shown (or previewed in Canvas).
   *
   * Nothing when the theme's title band already shows it, so a page has one
   * main heading.
   */
  public function pageTitle(): array {
    $node = ShownPage::get($this->routeMatch);
    $title = $node ? (string) $node->label() : (string) $this->t('Page title');
    $build = ['#cache' => ['contexts' => ShownPage::CONTEXTS, 'tags' => $node?->getCacheTags() ?? []]];
    if ($this->routeMatch->getRouteName() === 'entity.node.canonical'
      && function_exists('_meck_uswds_has_node_title') && _meck_uswds_has_node_title($node)) {
      return $build;
    }
    return $build + [
      '#type' => 'component',
      '#component' => 'meck_layouts:meck_page_title',
      '#props' => ['title' => $title],
    ];
  }

  /**
   * Part of the page's own information, from its fields.
   */
  public function pagePart(?string $part): array {
    $node = ShownPage::get($this->routeMatch);
    $cache = (new CacheableMetadata())->addCacheContexts(ShownPage::CONTEXTS);
    $build = [];
    if ($node && isset(PagePart::BLOCKS[$part]) && $this->blockManager->hasDefinition(PagePart::BLOCKS[$part])) {
      $block = $this->blockManager->createInstance(PagePart::BLOCKS[$part]);
      if ($block instanceof ContextAwarePluginInterface) {
        $block->setContextValue('entity', $node);
      }
      $build = $block->build();
    }
    elseif ($node && isset(PagePart::FIELDS[$part]) && $node->hasField(PagePart::FIELDS[$part]['field'])) {
      $build = $node->get(PagePart::FIELDS[$part]['field'])->view(['label' => 'hidden'] + PagePart::FIELDS[$part]['formatter']);
    }
    $cache->addCacheableDependency($node ?? new CacheableMetadata())
      ->merge(CacheableMetadata::createFromRenderArray($build))
      ->applyTo($build);
    return $build;
  }

  /**
   * Heading.
   */
  public function heading(array $props): array {
    return $this->block('meck_heading', [
      'heading' => static::str($props, 'heading'),
      'heading_level' => static::str($props, 'heading_level'),
      'heading_display' => static::choice($props, 'heading_display'),
      'accent' => static::choice($props, 'accent'),
      'heading_center' => (bool) ($props['centered'] ?? FALSE),
      'anchor' => static::str($props, 'anchor'),
    ]);
  }

  /**
   * Hero.
   */
  public function hero(array $props): array {
    $build = $this->block('meck_hero', [
      'title' => static::str($props, 'title'),
      'heading_level' => static::str($props, 'heading_level'),
      'heading_display' => static::str($props, 'heading_display'),
      'text' => static::str($props, 'text'),
      'gradient' => static::choice($props, 'gradient'),
      'photo_layout' => static::str($props, 'photo_layout'),
      'primary_text' => static::str($props, 'primary_text'),
      'primary_url' => static::link($props, 'primary_url'),
      'secondary_text' => static::str($props, 'secondary_text'),
      'secondary_url' => static::link($props, 'secondary_url'),
    ]);
    if ($build !== []) {
      $build['#image'] = static::image($props['image'] ?? NULL, $props);
    }
    return $build;
  }

  /**
   * Gradient hero.
   */
  public function gradientHero(array $props): array {
    $settings = [
      'title' => static::str($props, 'title'),
      'heading_level' => static::str($props, 'heading_level'),
      'heading_display' => static::choice($props, 'heading_display'),
      'summary' => static::str($props, 'text'),
      'gradient' => static::str($props, 'gradient'),
      'gradient_side' => static::str($props, 'side'),
    ];
    foreach (['1' => '', '2' => '2'] as $n => $key) {
      $url = static::link($props, "button_{$n}_url");
      $settings["button{$key}_label"] = static::str($props, "button_{$n}_label");
      $settings["button{$key}_uri"] = $url === '' ? '' : LinkField::toUrl($url)->toUriString();
    }
    $build = $this->block('meck_gradient_hero', $settings);
    $build['#image'] = static::image($props['image'] ?? NULL, $props);
    return $build;
  }

  /**
   * One or two Meck Buttons.
   */
  public function buttons(array $props): array {
    $buttons = [];
    foreach ([1, 2] as $n) {
      [$style, $tone] = array_pad(explode('_', static::str($props, "button_{$n}_style"), 2), 2, '');
      $buttons[] = [
        'text' => static::str($props, "button_{$n}_label"),
        'link' => static::link($props, "button_{$n}_url"),
        'style' => $style,
        'tone' => $tone,
      ];
    }
    return $this->block('meck_button_block', ['buttons' => $buttons, 'align' => static::str($props, 'align')]);
  }

  /**
   * Icon cards: the heading, the grid around the cards, and extra links.
   */
  public function iconCards(array $props): array {
    [$cards, $count] = static::slot($props['cards_slot'] ?? '', 'mic__card');
    [$also] = static::slot($props['also_slot'] ?? '', 'mic__also-link');
    $data = IconCardData::normalize([
      'heading' => static::str($props, 'heading'),
      'heading_level' => static::str($props, 'heading_level'),
      'heading_display' => static::choice($props, 'heading_display'),
      'intro' => static::str($props, 'intro'),
      'show_all' => TRUE,
      'all_text' => static::str($props, 'all_text'),
      'all_link' => static::link($props, 'all_link'),
      'also_label' => static::str($props, 'also_label'),
      'cards' => [],
      'also_links' => [],
    ]);
    $build = IconCardRenderer::build($data, '');
    $build['#props']['id'] = Html::getUniqueId('meck-icon-card');
    $build['#props']['columns'] = IconCardRenderer::columns(static::str($props, 'columns') ?: 'auto', $count);
    $build['#slots'] = ['cards_slot' => $cards, 'also_slot' => $also];
    return $build;
  }

  /**
   * One icon card.
   */
  public function iconCard(array $props): array {
    [$icon, $style] = QuickLinksData::cleanIcon(static::str($props, 'icon'));
    $data = IconCardData::normalize([
      'heading' => '',
      'card_level' => static::str($props, 'heading_level'),
      'card_display' => static::choice($props, 'heading_display'),
      'cards' => [
        [
          'title' => static::str($props, 'title'),
          'description' => static::str($props, 'text'),
          'link' => static::link($props, 'url'),
          'icon' => $icon,
          'icon_style' => $style,
          'color' => static::str($props, 'color'),
        ],
      ],
    ]);
    $fa = FontAwesome::available();
    $item = IconCardRenderer::props($data, '', $fa);
    if ($item['cards'] === []) {
      return [];
    }
    return static::item('@meck_icon_card/icon-card-item.html.twig', [
      'card' => $item['cards'][0],
      'card_level' => $item['card_level'],
      'card_class' => $item['card_class'],
      'fa' => $fa,
    ], $fa, $item['card_class'] !== '');
  }

  /**
   * One plain link under the icon cards.
   */
  public function extraLink(array $props): array {
    $link = IconCardRenderer::link(static::link($props, 'url'));
    $label = static::str($props, 'label');
    return $link === NULL || $label === '' ? [] : static::item('@meck_icon_card/icon-card-also.html.twig', ['link' => ['text' => $label] + $link]);
  }

  /**
   * CTA cards: the grid around the cards.
   */
  public function ctaCards(array $props): array {
    [$cards, $count] = static::slot($props['cards_slot'] ?? '', 'meck-cta__item');
    return [
      '#type' => 'component',
      '#component' => 'meck_cta:cta',
      '#props' => [
        'id' => Html::getUniqueId('meck-cta'),
        'columns' => GridColumns::balanced((int) (static::str($props, 'columns') ?: 2), $count, 3),
        'heading_level' => 'h2',
        'heading_class' => '',
        'cards' => [],
        'has_icons' => FALSE,
      ],
      '#slots' => ['cards_slot' => $cards],
      '#attached' => ['library' => ['meck_buttons/buttons']],
      '#cache' => static::cache(),
    ];
  }

  /**
   * One CTA card.
   */
  public function ctaCard(array $props): array {
    [$icon, $style] = QuickLinksData::cleanIcon(static::str($props, 'icon'));
    $data = CtaData::normalize([
      'heading_level' => static::str($props, 'heading_level'),
      'heading_display' => static::choice($props, 'heading_display'),
      'cards' => [
        [
          'heading' => static::str($props, 'heading'),
          'text' => static::str($props, 'text'),
          'button_text' => static::str($props, 'button_text'),
          'link' => static::link($props, 'url'),
          'icon' => $icon,
          'icon_style' => $style,
          'bg_color' => static::str($props, 'bg_color'),
          'trim_color' => static::str($props, 'trim_color'),
          'button_color' => static::str($props, 'button_color'),
        ],
      ],
    ]);
    $item = CtaRenderer::props($data, '');
    if ($item['cards'] === []) {
      return [];
    }
    return static::item('@meck_cta/cta-card.html.twig', [
      'card' => $item['cards'][0],
      'heading_level' => $item['heading_level'],
      'heading_class' => $item['heading_class'],
    ], $item['has_icons'], $item['heading_class'] !== '');
  }

  /**
   * One item, from the template its Layout Builder block uses.
   */
  private static function item(string $template, array $context, bool $icon = FALSE, bool $heading = FALSE): array {
    $build = [
      '#type' => 'inline_template',
      '#template' => "{{ include('$template', _context, with_context = false) }}",
      '#context' => $context,
      '#cache' => static::cache(),
    ];
    if ($icon) {
      $build['#attached']['library'][] = 'meck_fontawesome/webfont';
    }
    if ($heading) {
      $build['#attached']['library'][] = 'meck_component_base/heading';
    }
    return $build;
  }

  /**
   * Quick links: the heading, the grid and the Browse all button.
   */
  public function quickLinks(array $props): array {
    [$slot, $count] = static::slot($props['slot'] ?? '', 'meck-quick-links__item');
    $browse = static::link($props, 'browse_link');
    $data = QuickLinksData::normalize([
      'heading' => static::str($props, 'heading'),
      'heading_level' => static::str($props, 'heading_level'),
      'heading_display' => static::choice($props, 'heading_display'),
      'intro' => static::str($props, 'intro'),
      'columns' => static::str($props, 'columns'),
      'trim_color' => static::str($props, 'trim_color'),
      'browse_enabled' => $browse !== '' && static::str($props, 'browse_label') !== '',
      'browse_label' => static::str($props, 'browse_label'),
      'browse_link' => $browse,
    ]);
    $values = QuickLinksRenderer::props($data, Html::getUniqueId('meck-quick-links'));
    $values['columns'] = QuickLinksRenderer::columns($data['columns'], max(1, $count));
    $values['tile_count'] = $count;
    return [
      '#type' => 'component',
      '#component' => 'meck_quick_links:quick-links',
      '#props' => $values,
      '#slots' => ['tiles_slot' => $slot],
      '#attached' => ['library' => ['meck_buttons/buttons', 'meck_component_base/heading']],
      '#cache' => static::cache(),
    ];
  }

  /**
   * One Quick link.
   */
  public function quickLink(array $props): array {
    $url = static::link($props, 'url');
    $label = static::str($props, 'label');
    if ($url === '' || $label === '') {
      return [];
    }
    $link = LinkField::attributes($url);
    [$icon, $style] = QuickLinksData::cleanIcon(static::str($props, 'icon'));
    $tile = [
      'icon' => $icon === '' ? NULL : QuickLinksRenderer::icon(['icon' => $icon, 'icon_style' => $style]),
      'label' => $label,
      'href' => $url,
      'attributes' => $link['attributes'],
      'suffix' => $link['suffix'],
    ];
    $build = [
      '#type' => 'inline_template',
      '#template' => "{{ include('@meck_quick_links/quick-link-tile.html.twig', { tile: tile }, with_context = false) }}",
      '#context' => ['tile' => $tile],
    ];
    if ($tile['icon'] !== NULL) {
      $build['#attached']['library'][] = 'meck_fontawesome/webfont';
    }
    return $build;
  }

  /**
   * Image text: the heading and the items.
   */
  public function imageText(array $props): array {
    [$slot] = static::slot($props['slot'] ?? '', 'mit__item');
    $split = static::str($props, 'split');
    $card = static::str($props, 'card');
    return [
      '#type' => 'component',
      '#component' => 'meck_image_text:meck_image_text',
      '#props' => [
        'heading' => static::str($props, 'heading'),
        'heading_level' => ImageTextData::level($props['heading_level'] ?? ''),
        'heading_display' => ImageTextData::display(static::choice($props, 'heading_display')),
        'heading_id' => Html::getUniqueId('mit-heading'),
        'item_level' => '3',
        'item_display' => '',
        'split' => in_array($split, ImageTextData::SPLITS, TRUE) ? $split : '50',
        'card' => in_array($card, ImageTextData::CARDS, TRUE) ? $card : 'rounded',
        'items' => [],
      ],
      '#slots' => ['items_slot' => $slot],
      '#attached' => [
        'library' => ['meck_image_text/image-text', 'meck_buttons/buttons', 'meck_component_base/heading'],
      ],
      '#cache' => static::cache([ButtonStyles::CACHE_TAG]),
    ];
  }

  /**
   * One Image text item.
   */
  public function imageTextItem(array $props): array {
    $title = static::str($props, 'title');
    if ($title === '') {
      return [];
    }
    $buttons = [];
    foreach ([1, 2] as $n) {
      $style = str_replace('_', ':', static::str($props, "button_{$n}_style"));
      $buttons[] = $this->button(static::link($props, "button_{$n}_url"), static::str($props, "button_{$n}_label"), ImageTextData::buttonStyle($style), $title);
    }
    $accent = static::choice($props, 'accent');
    $display = ImageTextData::display(static::choice($props, 'heading_display'), FALSE);
    return [
      '#type' => 'inline_template',
      '#template' => "{{ include('@meck_image_text/image-text-item.html.twig', { item: item, item_tag: tag, item_style: style }, with_context = false) }}",
      '#context' => [
        'tag' => 'h' . ImageTextData::level($props['heading_level'] ?? '', '3'),
        'style' => $display === '' ? '' : ' meckco-heading-' . $display,
        'item' => [
          'side' => static::str($props, 'side') === 'right' ? 'right' : 'left',
          'tag' => static::str($props, 'tag'),
          'image' => static::image($props['image'] ?? NULL, $props),
          'title' => $title,
          'accent' => $accent === '' ? '' : (string) ImageTextData::cssVar($accent),
          'paragraphs' => ImageTextData::paragraphs(static::str($props, 'text')),
          'buttons' => array_values(array_filter($buttons)),
        ],
      ],
      '#cache' => static::cache([ButtonStyles::CACHE_TAG]),
    ];
  }

  /**
   * Image cards: the heading, the grid and the See more link.
   */
  public function imageCards(array $props): array {
    [$slot, $count] = static::slot($props['slot'] ?? '', 'mitc__card');
    $columns = static::str($props, 'columns');
    $phone = static::str($props, 'phone');
    $phone = in_array($phone, ImageTextCardData::PHONE, TRUE) ? $phone : 'stack';
    $more = $this->textLink(static::link($props, 'more_link'), static::str($props, 'more_text'));
    $library = ['meck_image_text_card/card', 'meck_buttons/buttons', 'meck_component_base/heading'];
    if ($phone === 'carousel' && $count > 1) {
      $library[] = 'meck_image_text_card/carousel';
    }
    return [
      '#type' => 'component',
      '#component' => 'meck_image_text_card:meck_image_text_card',
      '#props' => [
        'heading' => static::str($props, 'heading'),
        'heading_level' => ImageTextCardData::level($props['heading_level'] ?? ''),
        'heading_display' => ImageTextCardData::display(static::choice($props, 'heading_display')),
        'heading_id' => Html::getUniqueId('mitc-heading'),
        'card_level' => '3',
        'card_display' => '',
        'intro' => static::str($props, 'intro'),
        'columns' => in_array($columns, ImageTextCardData::COLUMNS, TRUE) ? $columns : '3',
        'color' => ImageTextCardData::cssVar(static::str($props, 'color')) ?? ImageTextCardData::cssVar(ImageTextCardData::DEFAULT_COLOR) ?? '#337687',
        'cards' => [],
        'more' => $more,
        'phone' => $phone,
        'list_id' => Html::getUniqueId('mitc-list'),
      ],
      '#slots' => ['cards_slot' => $slot],
      '#attached' => ['library' => $library],
      '#cache' => static::cache([ButtonStyles::CACHE_TAG]),
    ];
  }

  /**
   * One Image card.
   */
  public function imageCard(array $props): array {
    $title = static::str($props, 'title');
    if ($title === '') {
      return [];
    }
    $card = [
      'tag' => static::str($props, 'tag'),
      'image' => static::image($props['image'] ?? NULL, $props),
      'title' => $title,
      'text' => static::str($props, 'text'),
      'link' => NULL,
      'link2' => NULL,
      'button' => NULL,
      'button2' => NULL,
    ];
    if ($card['image'] && $card['image']['width'] && $card['image']['height']) {
      $card['image']['crop'] = round(min(3, max(1, $card['image']['width'] / $card['image']['height'] / (16 / 9))), 2);
    }
    $style = ImageTextCardData::buttons(static::str($props, 'link_style'));
    foreach ([1 => '', 2 => '2'] as $n => $key) {
      $url = static::link($props, "link_{$n}_url");
      $text = static::str($props, "link_{$n}_label") ?: ($n === 1 ? (string) $this->t('Learn More') : '');
      $button = ImageTextCardData::buttonStyle($style, $n);
      if ($button === NULL) {
        $card["link$key"] = $this->textLink($url, $text);
      }
      else {
        $card["button$key"] = $this->button($url, $text, $button, $title);
      }
    }
    // The whole card is one link only with a single text link.
    $card['clickable'] = ($card['link'] === NULL) !== ($card['link2'] === NULL);
    $display = ImageTextCardData::display(static::choice($props, 'heading_display'), FALSE);
    return [
      '#type' => 'inline_template',
      '#template' => "{{ include('@meck_image_text_card/image-text-card-item.html.twig', { card: card, card_tag: tag, card_style: style, columns: '3', phone: 'stack' }, with_context = false) }}",
      '#context' => [
        'card' => $card,
        'tag' => 'h' . ImageTextCardData::level($props['heading_level'] ?? '', '3'),
        'style' => $display === '' ? '' : ' meckco-heading-' . $display,
      ],
      '#cache' => static::cache([ButtonStyles::CACHE_TAG]),
    ];
  }

  /**
   * A Meck Button that names what it belongs to, or NULL without a link.
   */
  private function button(string $url, string $label, string $style, string $title): ?array {
    if ($url === '' || $label === '') {
      return NULL;
    }
    $link = LinkField::attributes($url);
    [$look, $tone] = explode(':', $style, 2);
    return [
      '#type' => 'meck_button',
      '#label' => $label,
      '#url' => LinkField::toUrl($url),
      '#style' => $look,
      '#tone' => $tone,
      '#attributes' => $link['attributes'] + ['aria-label' => trim("$label: $title " . $link['suffix'])],
    ];
  }

  /**
   * A text link for the card templates, or NULL without a link.
   */
  private function textLink(string $url, string $text): ?array {
    if ($url === '' || $text === '') {
      return NULL;
    }
    $link = LinkField::attributes($url);
    return [
      'text' => $text,
      'url' => LinkField::toUrl($url)->toString(),
      'attributes' => $link['attributes'],
      'suffix' => $link['suffix'],
    ];
  }

}
