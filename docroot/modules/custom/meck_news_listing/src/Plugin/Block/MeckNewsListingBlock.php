<?php

declare(strict_types=1);

namespace Drupal\meck_news_listing\Plugin\Block;

use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_component_base\GridColumns;
use Drupal\meck_component_base\Heading;
use Drupal\meck_component_base\HowtoVideo;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_fontawesome\Icon;
use Drupal\meck_listings_date\ListingDateFormatter;
use Drupal\meck_listings_date\ListingSearch;
use Drupal\meck_news_listing\NewsSource;
use Drupal\meck_news_listing\TermOptions;
use Drupal\meck_search\SiteScope;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Meck News Listing: Figma news cards (node 15:751).
 *
 * Settings match the Datum "Latest News listing" (latest_news_views_block)
 * one for one; its "Layout" also offers the Datum "News listing"
 * (news_views_block) display: 10 per page with a pager.
 */
#[Block(
  id: 'meck_news_listing',
  admin_label: new TranslatableMarkup('Meck News Listing'),
  category: new TranslatableMarkup('Meck Listings'),
)]
class MeckNewsListingBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Saved settings and their defaults (the Datum defaults).
   */
  public const DEFAULTS = [
    'display_title' => TRUE,
    'title' => '',
    'title_tag' => '2',
    'title_tag_style' => '2',
    'layout' => 'block_2',
    'news_categories' => [],
    'facilities' => [],
    // 1.3.0: County News stories for these departments (empty: this site's).
    'departments' => [],
    'display_images' => FALSE,
    // 1.2.0: the "View all" link can be turned off (the home page tabs).
    'show_link' => TRUE,
    'link_title' => '',
    'link_url' => '',
    'teaser_title_tag' => '4',
    'teaser_title_tag_style' => '4',
    'columns' => 3,
    'card_style' => 'county_2027/white',
    // 1.4.0: the Figma listing search row (keywords, Search, Sort by).
    'show_search' => FALSE,
    // 1.4.0: 'grid' (cards in columns) or 'list' (Figma News Listing:
    // full-width cards, image on the left, summary).
    'card_layout' => 'grid',
    // 1.5.0 (Meck Tabbed listings): stories per page with a pager, 0 for
    // the Layout's own number; and the "Displaying 1 - 6 of 54" line.
    'per_page' => 0,
    'show_count' => FALSE,
  ];

  /**
   * 1.5.0: the stories-per-page choices (per_page).
   */
  public const PER_PAGE = [3, 6, 9, 12];

  /**
   * Card layouts.
   */
  public const CARD_LAYOUTS = ['grid', 'list'];

  /**
   * Search row query parameters (keywords, Sort by).
   */
  public const PARAM_KEYS = 'news_search';
  public const PARAM_SORT = 'news_sort';

  /**
   * Card-grid column choices (wide screens; phones always get one).
   */
  public const COLUMNS = [2, 3, 4];

  /**
   * Palette refs offered for the two card styles.
   */
  public const CARD_STYLES = ['county_2027/white', 'county_2027/county_blue'];

  /**
   * Decorative icons: key => [Font Awesome name, style] (meck_fontawesome).
   */
  public const ICONS = [
    'calendar' => ['calendar', 'regular'],
    'arrow' => ['arrow-right', 'solid'],
    'search' => ['magnifying-glass', 'solid'],
    'clear' => ['xmark', 'solid'],
  ];

  /**
   * Datum's link when none is set (_latest-news-views.twig).
   */
  public const DEFAULT_LINK_URL = '/news';

  /**
   * The placement's Layout Builder component UUID.
   */
  protected ?string $instanceId = NULL;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected NewsSource $source, protected TermOptions $terms) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('meck_news_listing.source'),
      $container->get('meck_news_listing.term_options'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['label_display' => '0'] + self::DEFAULTS + parent::defaultConfiguration();
  }

  /**
   * Saved settings with defaults and types applied.
   */
  public static function normalize(array $c): array {
    $out = [];
    foreach (self::DEFAULTS as $key => $default) {
      $value = $c[$key] ?? $default;
      $out[$key] = match (TRUE) {
        is_bool($default) => (bool) $value,
        is_int($default) => (int) $value,
        is_array($default) => array_values(array_unique(array_filter(array_map('strval', (array) $value), static fn(string $v): bool => (bool) preg_match('/^[0-9a-f-]{36}$/i', $v)))),
        default => trim((string) $value),
      };
    }
    foreach (['title_tag', 'title_tag_style', 'teaser_title_tag', 'teaser_title_tag_style'] as $key) {
      if (!preg_match('/^[1-6]$/', $out[$key])) {
        $out[$key] = self::DEFAULTS[$key];
      }
    }
    if (!isset(NewsSource::DISPLAYS[$out['layout']])) {
      $out['layout'] = 'block_2';
    }
    if (!in_array($out['columns'], self::COLUMNS, TRUE)) {
      $out['columns'] = self::DEFAULTS['columns'];
    }
    if (!in_array($out['card_style'], self::CARD_STYLES, TRUE)) {
      $out['card_style'] = self::DEFAULTS['card_style'];
    }
    if (!in_array($out['card_layout'], self::CARD_LAYOUTS, TRUE)) {
      $out['card_layout'] = self::DEFAULTS['card_layout'];
    }
    if (!in_array($out['per_page'], self::PER_PAGE, TRUE)) {
      $out['per_page'] = 0;
    }
    return $out;
  }

  /**
   * H1-H6 options ('1' => 'H1').
   */
  protected static function headingOptions(): array {
    $out = [];
    foreach (range(1, 6) as $n) {
      $out[(string) $n] = 'H' . $n;
    }
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    Heading::adminLabelField($form);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    HowtoVideo::addToForm($form, 'meck_news_listing', $this->t('Meck News Listing'));
    $c = static::normalize($this->configuration);
    $form['display_title'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Display view title'),
      '#default_value' => $c['display_title'],
    ];
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('News component title'),
      '#default_value' => $c['title'],
      '#maxlength' => 255,
    ];
    $form['title_tag'] = [
      '#type' => 'select',
      '#title' => $this->t('News component title tag'),
      '#options' => static::headingOptions(),
      '#default_value' => $c['title_tag'],
    ];
    $form['title_tag_style'] = [
      '#type' => 'select',
      '#title' => $this->t('News component title tag style'),
      '#options' => static::headingOptions(),
      '#default_value' => $c['title_tag_style'],
    ];
    $form['layout'] = [
      '#type' => 'select',
      '#title' => $this->t('Layout'),
      '#options' => [
        'block_2' => $this->t('2x2'),
        'block_3' => $this->t('3x2'),
        'grid_3x3' => $this->t('3x3'),
        'block_1' => $this->t('Paged: 10 per page (Datum "News listing")'),
      ],
      '#default_value' => $c['layout'],
      '#description' => $this->t('2x2 shows the 4 newest items, 3x2 the 6 newest, 3x3 the 9 newest, Paged 10 per page with a pager.'),
    ];
    $form['show_search'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the search bar'),
      '#default_value' => $c['show_search'],
      '#description' => $this->t('A keyword search box, a Search button and Sort by (Relevance, Newest first, Oldest first) in one row above the cards, with the number of results. Best with the Paged layout.'),
    ];
    $form['show_count'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the number of stories ("Displaying 1 - 6 of 54")'),
      '#default_value' => $c['show_count'],
      '#description' => $this->t('Above the cards. The search bar shows its own count, so this is for listings without it.'),
      '#states' => ['visible' => [':input[name="settings[show_search]"]' => ['checked' => FALSE]]],
    ];
    $form['card_layout'] = [
      '#type' => 'radios',
      '#title' => $this->t('Card layout'),
      '#options' => [
        'grid' => $this->t('Grid: cards in columns'),
        'list' => $this->t('List: full-width cards with the image on the left and the summary (Figma News Listing)'),
      ],
      '#default_value' => $c['card_layout'],
    ];
    $form['columns'] = [
      '#type' => 'select',
      '#title' => $this->t('Card-grid columns'),
      '#options' => array_combine(self::COLUMNS, self::COLUMNS),
      '#default_value' => $c['columns'],
      '#description' => $this->t('Cards per row on wide screens. Narrower screens use fewer, and phones always show one card per row.'),
      '#states' => ['visible' => [':input[name="settings[card_layout]"]' => ['value' => 'grid']]],
    ];
    // 1.1.1: news is published on the county news site, so most sites have
    // no News Category terms of their own. Offer the news site's categories
    // too (RemoteCategories, cached), by the same UUIDs the stories carry.
    $options = $this->terms->options('news_category');
    if (\Drupal::hasService('meck_news_listing.remote_categories')) {
      $remote = \Drupal::service('meck_news_listing.remote_categories')->map();
      $remote = array_diff_key($remote, $options);
      natcasesort($remote);
      $options += $remote;
    }
    // Keep saved categories that neither list knows (shown by UUID).
    foreach ($c['news_categories'] as $uuid) {
      $options[$uuid] ??= (string) $this->t('Category @uuid', ['@uuid' => $uuid]);
    }
    $form['news_categories'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('News Category'),
      '#description' => $options
        ? $this->t('Select the news categories to show news for') . ' ' . $this->t('Leave all unchecked for every term.')
        : $this->t('No news categories could be loaded from this site or the county news site.'),
      '#options' => $options,
      '#default_value' => array_values(array_intersect($c['news_categories'], array_keys($options))),
    ];
    // Dec. 5, 2026: County News / Calendar items for these departments.
    $department_options = class_exists(SiteScope::class) ? SiteScope::departmentOptions() : [];
    foreach ($c['departments'] as $uuid) {
      $department_options[$uuid] ??= (string) $this->t('Department @uuid', ['@uuid' => $uuid]);
    }
    if ($department_options) {
      $form['departments'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Departments'),
        '#description' => $this->t('Filters add up: a story with any ticked News Category OR any ticked department is listed (programs are listed under their department). Ticking this site\'s own department lists all of this site\'s stories. Leave all unchecked for this site\'s own department.'),
        '#options' => $department_options,
        '#default_value' => array_values(array_intersect($c['departments'], array_keys($department_options))),
      ];
    }
    $facilities = $this->terms->nodesByUuid($c['facilities']);
    $form['facilities'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Facility'),
      '#description' => $this->t('Select the facilities to show news for. Separate several with commas.'),
      '#target_type' => 'node',
      '#tags' => TRUE,
      '#selection_handler' => 'default',
      '#selection_settings' => [
        'target_bundles' => ['facility'],
        'sort' => ['field' => '_none', 'direction' => 'ASC'],
      ],
      '#default_value' => $facilities ?: NULL,
      '#maxlength' => 4096,
    ];
    $form['card_style'] = [
      '#type' => 'meck_color_picker',
      '#title' => $this->t('Card style'),
      '#groups' => ['county_2027'],
      '#refs' => self::CARD_STYLES,
      '#shades' => FALSE,
      '#required' => TRUE,
      '#default_value' => $c['card_style'],
    ];
    $form['display_images'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Display images'),
      '#default_value' => $c['display_images'],
      '#description' => $this->t("Shows each news item's Image (the picture in its Image field) at the top of its card. An item without an image gets no image area."),
    ];
    $form['link'] = [
      '#type' => 'details',
      '#title' => $this->t('Link'),
      '#open' => $c['link_title'] !== '' || $c['link_url'] !== '',
    ];
    $form['link']['show_link'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the "View all" link'),
      '#default_value' => $c['show_link'],
    ];
    $form['link']['link_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link text'),
      '#default_value' => $c['link_title'],
      '#maxlength' => 255,
      '#description' => $this->t('Leave both blank for "View All News" linking to /news. Not shown with the Paged layout (as in Datum).'),
    ];
    $form['link']['link_url'] = LinkField::element(['#title' => $this->t('Link')], $c['link_url']);
    $form['teaser_title_tag'] = [
      '#type' => 'select',
      '#title' => $this->t('Teaser title tag'),
      '#options' => static::headingOptions(),
      '#default_value' => $c['teaser_title_tag'],
    ];
    $form['teaser_title_tag_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Teaser title tag style'),
      '#options' => static::headingOptions(),
      '#default_value' => $c['teaser_title_tag_style'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $text = trim((string) $form_state->getValue(['link', 'link_title']));
    $url = trim((string) $form_state->getValue(['link', 'link_url']));
    if ($url !== '' && LinkField::safe($url) === NULL) {
      $form_state->setErrorByName('link][link_url', $this->t('Enter a page, a /path or a full https:// address.'));
    }
    if (($text === '') !== ($url === '')) {
      $form_state->setErrorByName($text === '' ? 'link][link_title' : 'link][link_url', $this->t('Enter both the link text and the link, or neither.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $values = [];
    $keys = [
      'display_title', 'title', 'title_tag', 'title_tag_style', 'layout',
      'display_images', 'teaser_title_tag', 'teaser_title_tag_style', 'columns',
      'card_style', 'show_search', 'card_layout', 'show_count',
    ];
    foreach ($keys as $key) {
      $values[$key] = $form_state->getValue($key);
    }
    $values['news_categories'] = array_keys(array_filter((array) $form_state->getValue('news_categories')));
    $values['facilities'] = $this->terms->uuidsForNodeValues($form_state->getValue('facilities'));
    $values['departments'] = array_keys(array_filter((array) $form_state->getValue('departments')));
    $values['show_link'] = (bool) $form_state->getValue(['link', 'show_link']);
    $values['link_title'] = $form_state->getValue(['link', 'link_title']);
    $values['link_url'] = $form_state->getValue(['link', 'link_url']);
    // per_page is set by Meck Tabbed only; the form keeps a saved value.
    $values['per_page'] = $this->configuration['per_page'] ?? 0;
    foreach (static::normalize($values) as $key => $value) {
      $this->configuration[$key] = $value;
    }
    $this->configuration['label_display'] = '0';
  }

  /**
   * The Datum view arguments: News Category, Facility ("uuid+uuid" or "all").
   */
  public static function viewArguments(array $c): array {
    return [
      $c['news_categories'] ? implode('+', $c['news_categories']) : 'all',
      $c['facilities'] ? implode('+', $c['facilities']) : 'all',
    ];
  }

  /**
   * Sets the per-placement id seed (Layout Builder component UUID).
   */
  public function setInstanceId(string $instance_id): void {
    $this->instanceId = $instance_id;
  }

  /**
   * The HTML id for this placement.
   */
  public function htmlId(): string {
    if ($this->instanceId) {
      return 'meck-nl-' . substr(hash('sha256', $this->instanceId), 0, 10);
    }
    return Html::getUniqueId('meck-nl-' . substr(hash('sha256', serialize(static::normalize($this->configuration))), 0, 10));
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $c = static::normalize($this->configuration);
    $preview = (bool) $this->inPreview;
    $keys = $sort = '';
    if ($c['show_search']) {
      $keys = ListingSearch::keys(self::PARAM_KEYS);
      $sort = ListingSearch::sort(self::PARAM_SORT, NewsSource::SORTS, 'relevance');
    }
    $page = $this->source->page($c['layout'], static::viewArguments($c), $preview, $c['display_images'], $c['departments'], $keys, $sort, $c['per_page']);
    $tags = [
      ListingDateFormatter::CACHE_TAG,
      'node_list',
      'taxonomy_term_list',
      'search_api_list:content',
      'config:views.view.news_listing',
      // 1.5.2: invalidated when news changes on any site (Meck Cache Policy).
      'meck_remote_news',
    ];
    if ($c['display_images']) {
      $tags[] = 'media_list';
    }
    $cards = [];
    foreach ($page['items'] as $card) {
      $tags = array_merge($tags, $card['cache_tags'] ?? []);
      unset($card['cache_tags']);
      if (!$c['display_images']) {
        $card['image'] = NULL;
      }
      $cards[] = $card;
    }
    $cache = [
      'contexts' => ['url.query_args:page', 'url.query_args:' . self::PARAM_KEYS, 'url.query_args:' . self::PARAM_SORT, 'url.path', 'timezone', 'languages:language_interface', 'meck_listings_year'],
      'tags' => array_values(array_unique($tags)),
      // 1.5.1: stories from County News and other sites do not purge this
      // page, so it refreshes every 15 minutes (Meck Cache Policy).
      'max-age' => 900,
    ];
    // With the search row, an empty result still shows the row (and says so).
    if (!$cards && !$c['show_search']) {
      if ($preview) {
        return [
          '#markup' => '<div>' . $this->t('Meck News Listing placeholder. There are currently no results to show for this block. This message will not show on the published page.') . '</div>',
          '#cache' => $cache,
        ];
      }
      return ['#cache' => $cache];
    }
    $icons = [];
    foreach (static::ICONS as $key => [$name, $style]) {
      $icons[$key] = Markup::create(Icon::markup($name, $style) ?: Icon::markup($name, 'solid'));
    }
    $link = NULL;
    // 1.2.0: show_link off hides the "View all" link.
    if (!empty($c['show_link']) && $c['layout'] !== 'block_1' && !$c['per_page']) {
      $safe = LinkField::safe($c['link_url'] !== '' ? $c['link_url'] : self::DEFAULT_LINK_URL) ?? self::DEFAULT_LINK_URL;
      $href = $safe;
      if (str_starts_with($safe, '/')) {
        try {
          $href = Url::fromUserInput($safe)->toString();
        }
        catch (\Throwable) {
          $href = $safe;
        }
      }
      $extra = LinkField::attributes($safe);
      $link = [
        'url' => $href,
        'text' => $c['link_title'] !== '' ? $c['link_title'] : (string) $this->t('View All News'),
        'target' => $extra['attributes']['target'] ?? NULL,
        'rel' => $extra['attributes']['rel'] ?? NULL,
        'suffix' => $extra['suffix'],
      ];
    }
    $pager = [];
    if ($page['pager']) {
      $pager = [
        '#type' => 'pager',
        '#element' => 0,
        '#quantity' => 3,
        '#tags' => [
          0 => $this->t('« First'),
          1 => $this->t('‹ Previous'),
          3 => $this->t('Next ›'),
          4 => $this->t('Last »'),
        ],
      ];
    }
    $show_title = $c['display_title'] && $c['title'] !== '';
    $title_level = (int) $c['title_tag'];
    $card_level = (int) $c['teaser_title_tag'];
    // 1.0.8: inside Meck Tabbed, the tabs set where headings start
    // (meck_heading_base): the title there and the cards one below it (the
    // cards there when the title is hidden). The visual styles stay as set.
    $base = (int) ($this->configuration['meck_heading_base'] ?? 0);
    if ($base >= 2 && $base <= 6) {
      $title_level = $base;
      $card_level = min(6, $show_title ? $base + 1 : $base);
    }
    // 1.4.2: under a shown title the cards are at most one level below it
    // (an H2 title with H4 cards skipped H3). The style class stays, so the
    // cards look the same.
    if ($show_title && $card_level > $title_level + 1) {
      $card_level = min(6, $title_level + 1);
    }
    // 1.7.4: with a hidden title, cards that would skip a level take the
    // title's (the default H4 cards right under the page's H1). H3 cards stay
    // for a listing under a heading of its own.
    if (!$show_title && $card_level > $title_level + 1) {
      $card_level = $title_level;
    }
    return [
      '#theme' => 'meck_news_listing',
      '#id' => $this->htmlId(),
      '#title' => $show_title ? $c['title'] : '',
      '#title_level' => $title_level,
      '#title_style' => 'meckco-heading-' . $c['title_tag_style'],
      '#card_level' => $card_level,
      '#card_style' => 'meckco-heading-' . $c['teaser_title_tag_style'],
      '#dark_cards' => $c['card_style'] === 'county_2027/county_blue',
      '#cards' => $cards,
      // 1.4.6 (#988): no lone card on the last row (4 cards as 2 + 2).
      '#columns' => GridColumns::balanced((int) $c['columns'], count($cards)),
      '#card_layout' => $c['card_layout'],
      '#search' => $c['show_search'] ? $this->searchRow($keys, $sort, $page['range'] ?? NULL) : NULL,
      '#count' => $c['show_count'] && !$c['show_search'] && $cards ? ($page['range'] ?? NULL) : NULL,
      '#pager' => $pager,
      '#link' => $link,
      '#icons' => $icons,
      '#attached' => ['library' => array_merge(['meck_news_listing/listing'], $c['show_search'] ? ['meck_listings_date/search'] : [])],
      '#cache' => $cache,
    ];
  }

  /**
   * Template data for the search row (meck-listing-search.html.twig).
   */
  protected function searchRow(string $keys, string $sort, ?array $range): array {
    $options = [];
    foreach (NewsSource::SORTS as $value => [$label]) {
      $options[] = ['value' => $value, 'label' => $this->t($label)];
    }
    try {
      $action = Url::fromRoute('<current>')->toString();
    }
    catch (\Throwable) {
      $action = '';
    }
    return [
      'action' => $action,
      'keys_name' => self::PARAM_KEYS,
      'keys' => $keys,
      'sort_name' => self::PARAM_SORT,
      'sort' => $sort,
      'options' => $options,
      'label' => $this->t('Search news'),
      'placeholder' => $this->t('Title or keyword'),
      'range' => $range,
    ];
  }

}
