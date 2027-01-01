<?php

declare(strict_types=1);

namespace Drupal\meck_events_listing\Plugin\Block;

use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_component_base\Heading;
use Drupal\meck_listings_date\ListingDateFormatter;
use Drupal\meck_listings_date\ListingSearch;
use Drupal\meck_component_base\HowtoVideo;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_events_listing\EventSource;
use Drupal\meck_events_listing\TermOptions;
use Drupal\meck_fontawesome\Icon;
use Drupal\meck_search\SiteScope;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Meck Events Listing: Figma event cards, List view and month Grid view.
 *
 * Settings match the Datum "Events component" (event_components_views_block)
 * and "Event listing" (events_views_block) blocks one for one; "Pagination"
 * picks which of the two Datum displays the List view uses.
 */
#[Block(
  id: 'meck_events_listing',
  admin_label: new TranslatableMarkup('Meck Events Listing'),
  category: new TranslatableMarkup('Meck Listings'),
)]
class MeckEventsListingBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Saved settings and their defaults (the Datum defaults).
   */
  public const DEFAULTS = [
    'display_title' => TRUE,
    'title' => '',
    // 1.5.0: the title's level ('' automatic: H2, or one below the tab
    // heading in Meck Tabbed; '1' to '6') and style ('', '1' to '6' or
    // 'hidden').
    'heading_level' => '',
    'heading_display' => '',
    'num_display' => 4,
    'event_categories' => [],
    'facilities' => [],
    // 1.3.0: Calendar events for these departments (empty: this site's).
    'departments' => [],
    'age_groups' => [],
    'program_types' => [],
    'display_images' => TRUE,
    'display_address' => TRUE,
    // 1.2.0: the "View all" link can be turned off (the home page tabs).
    'show_link' => TRUE,
    'link_title' => '',
    'link_url' => '',
    'pagination' => 'none',
    'columns' => 3,
    // 1.4.0: the Figma listing search row (keywords, Search, Sort by).
    'show_search' => FALSE,
    // 1.7.0: "Displaying 1 - 6 of 54" above the List view.
    'show_count' => FALSE,
    // 1.9.0: what the listing says when it has no events ('': EMPTY_TEXT).
    'empty_text' => '',
  ];

  /**
   * Shown when there are no events (Mike, Jan. 1, 2027).
   */
  public const EMPTY_TEXT = 'No Events Currently Scheduled';

  /**
   * Search row query parameters (keywords, Sort by).
   */
  public const PARAM_KEYS = 'event_search';
  public const PARAM_SORT = 'event_sort';

  /**
   * Card-grid column choices (wide screens; phones always get one).
   */
  public const COLUMNS = [2, 3, 4];

  /**
   * Taxonomy filters: setting => [vocabulary, label, description].
   *
   * The same vocabularies and the same order as the Datum forms.
   */
  public const VOCABULARY_FILTERS = [
    'event_categories' => ['events_category', 'Event Category', 'Select the event categories to show events for'],
    'age_groups' => ['age_group', 'Age groups', 'Select the age groups to show services for'],
    'program_types' => ['program_type', 'Program types', 'Select the program types to show services for'],
  ];

  /**
   * The most events the Grid view loads (upcoming, same filters and sort).
   */
  public const GRID_MAX = 300;

  /**
   * Datum's link when none is set (EventComponentsViewsBlock::build()).
   */
  public const DEFAULT_LINK_URL = '/events';

  /**
   * The placement's Layout Builder component UUID.
   */
  protected ?string $instanceId = NULL;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected EventSource $source, protected TermOptions $terms, protected ListingDateFormatter $dateFormatter) {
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
      $container->get('meck_events_listing.source'),
      $container->get('meck_events_listing.term_options'),
      $container->get('meck_listings_date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    // The component prints its own heading; hide the block title.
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
        is_int($default) => max(1, (int) $value),
        is_array($default) => array_values(array_unique(array_filter(array_map('strval', (array) $value), static fn(string $v): bool => (bool) preg_match('/^[0-9a-f-]{36}$/i', $v)))),
        default => trim((string) $value),
      };
    }
    if (!isset(Heading::levelOptions()[$out['heading_level']])) {
      $out['heading_level'] = '';
    }
    if (!isset(Heading::displayOptions()[$out['heading_display']])) {
      $out['heading_display'] = '';
    }
    $out['pagination'] = $out['pagination'] === 'pager' ? 'pager' : 'none';
    if (!in_array($out['columns'], self::COLUMNS, TRUE)) {
      $out['columns'] = self::DEFAULTS['columns'];
    }
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    // "Admin label (editors only)", and no core "Display title" checkbox.
    Heading::adminLabelField($form);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    HowtoVideo::addToForm($form, 'meck_events_listing', $this->t('Meck Events Listing'));
    $c = static::normalize($this->configuration);

    $form['display_title'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Display view title'),
      '#default_value' => $c['display_title'],
    ];
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Events component title'),
      '#default_value' => $c['title'],
      '#maxlength' => 255,
      '#description' => $this->t('Shown as a heading when "Display view title" is checked (its level and style are set below).'),
    ];
    $form['heading_level'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading level'),
      '#options' => ['' => $this->t('Automatic (H2, or one below the tab heading in Meck Tabbed)')] + Heading::levelOptions(),
      '#default_value' => $c['heading_level'],
      '#description' => $this->t('Pick the level that fits where the block sits on the page: one H1 per page; H2 for a main section; H3 inside an H2 section. The event headings go one level below the title.'),
    ];
    $form['heading_display'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading style'),
      '#options' => Heading::displayOptions(),
      '#default_value' => $c['heading_display'],
      '#description' => $this->t('How big the heading looks. It does not change the heading level.'),
    ];
    $form['num_display'] = [
      '#type' => 'number',
      '#title' => $this->t('Number to display'),
      '#default_value' => $c['num_display'],
      '#min' => 1,
      '#required' => TRUE,
      '#description' => $this->t('Events in the List view (per page when Pagination is "Pager").'),
    ];
    $form['pagination'] = [
      '#type' => 'radios',
      '#title' => $this->t('Pagination'),
      '#options' => [
        'none' => $this->t('No pager: the first events and the link below (Datum "Events component")'),
        'pager' => $this->t('Pager: "Number to display" per page (Datum "Event listing")'),
      ],
      '#default_value' => $c['pagination'],
    ];
    $form['show_search'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the search bar'),
      '#default_value' => $c['show_search'],
      '#description' => $this->t('A keyword search box, a Search button and Sort by (Relevance, Soonest first, Latest first) in one row above the events, with the number of results. Best with a pager.'),
    ];
    $form['show_count'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the number of events ("Displaying 1 - 6 of 54")'),
      '#default_value' => $c['show_count'],
      '#description' => $this->t('Above the List view. The search bar shows its own count, so this is for listings without it.'),
      '#states' => ['visible' => [':input[name="settings[show_search]"]' => ['checked' => FALSE]]],
    ];
    $form['empty_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Message when there are no events'),
      '#default_value' => $c['empty_text'],
      '#maxlength' => 255,
      '#placeholder' => $this->t('No Events Currently Scheduled'),
      '#description' => $this->t('Leave it empty for "No Events Currently Scheduled."'),
    ];
    $form['columns'] = [
      '#type' => 'select',
      '#title' => $this->t('Card-grid columns'),
      '#options' => array_combine(self::COLUMNS, self::COLUMNS),
      '#default_value' => $c['columns'],
      '#description' => $this->t('Cards per row in the List view on wide screens. Narrower screens use fewer, and phones always show one card per row.'),
    ];
    $this->vocabularyElement($form, 'event_categories', $c);
    // Dec. 5, 2026: County News / Calendar items for these departments.
    $department_options = class_exists(SiteScope::class) ? SiteScope::departmentOptions() : [];
    foreach ($c['departments'] as $uuid) {
      $department_options[$uuid] ??= (string) $this->t('Department @uuid', ['@uuid' => $uuid]);
    }
    if ($department_options) {
      $form['departments'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Departments'),
        '#description' => $this->t('Filters add up: an event with any ticked Event Category OR any ticked department is listed (programs are listed under their department). Ticking this site\'s own department lists all of this site\'s events. With no category ticked, Calendar events show only for these departments. Leave all unchecked for this site\'s own department.'),
        '#options' => $department_options,
        '#default_value' => array_values(array_intersect($c['departments'], array_keys($department_options))),
      ];
    }
    $facilities = $this->terms->nodesByUuid($c['facilities']);
    $form['facilities'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Facility'),
      '#description' => $this->t('Select the facilities to show events for. Separate several with commas.'),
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
    $this->vocabularyElement($form, 'age_groups', $c);
    $this->vocabularyElement($form, 'program_types', $c);
    $form['display_images'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Display images'),
      '#default_value' => $c['display_images'],
      '#description' => $this->t("Shows each event's Image (the picture in the event's Image field) at the top of its card. An event without an image gets no image area."),
    ];
    $form['display_address'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Display Address'),
      '#default_value' => $c['display_address'],
    ];
    $form['link'] = [
      '#type' => 'details',
      '#title' => $this->t('Link'),
      '#open' => $c['link_title'] !== '' || $c['link_url'] !== '',
      '#states' => ['visible' => [':input[name="settings[pagination]"]' => ['value' => 'none']]],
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
      '#description' => $this->t('Leave both blank for "View all Events" linking to /events.'),
    ];
    $form['link']['link_url'] = LinkField::element([
      '#title' => $this->t('Link'),
    ], $c['link_url']);
    return $form;
  }

  /**
   * Checkboxes for one vocabulary, read live (UUID values).
   */
  protected function vocabularyElement(array &$form, string $key, array $c): void {
    $vid = self::VOCABULARY_FILTERS[$key][0];
    [$label, $description] = match ($key) {
      'event_categories' => [$this->t('Event Category'), $this->t('Select the event categories to show events for')],
      'age_groups' => [$this->t('Age groups'), $this->t('Select the age groups to show services for')],
      default => [$this->t('Program types'), $this->t('Select the program types to show services for')],
    };
    $options = $this->terms->options($vid);
    // Keep saved terms that were since deleted out of the form (and the
    // query), the same as a removed autocomplete value.
    $form[$key] = [
      '#type' => 'checkboxes',
      '#title' => $label,
      '#description' => $options
        ? $description . ' ' . $this->t('Leave all unchecked for every term.')
        : $this->t('This site has no terms in this vocabulary yet.'),
      '#options' => $options,
      '#default_value' => array_values(array_intersect($c[$key], array_keys($options))),
      '#access' => $this->terms->hasVocabulary($vid),
    ];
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
    $values = [
      'display_title' => $form_state->getValue('display_title'),
      'title' => $form_state->getValue('title'),
      'heading_level' => $form_state->getValue('heading_level'),
      'heading_display' => $form_state->getValue('heading_display'),
      'num_display' => $form_state->getValue('num_display'),
      'pagination' => $form_state->getValue('pagination'),
      'columns' => $form_state->getValue('columns'),
      'show_search' => (bool) $form_state->getValue('show_search'),
      'show_count' => (bool) $form_state->getValue('show_count'),
      'empty_text' => $form_state->getValue('empty_text'),
      'facilities' => $this->terms->uuidsForNodeValues($form_state->getValue('facilities')),
      'departments' => array_keys(array_filter((array) $form_state->getValue('departments'))),
      'display_images' => $form_state->getValue('display_images'),
      'display_address' => $form_state->getValue('display_address'),
      'show_link' => (bool) $form_state->getValue(['link', 'show_link']),
      'link_title' => $form_state->getValue(['link', 'link_title']),
      'link_url' => $form_state->getValue(['link', 'link_url']),
    ];
    foreach (array_keys(self::VOCABULARY_FILTERS) as $key) {
      $values[$key] = array_keys(array_filter((array) $form_state->getValue($key)));
    }
    foreach (static::normalize($values) as $key => $value) {
      $this->configuration[$key] = $value;
    }
    $this->configuration['label_display'] = '0';
  }

  /**
   * The Datum view arguments: "uuid+uuid" per filter, or "all".
   *
   * @return string[]
   *   Event Category, Facility, Age Group, Program Type.
   */
  public static function viewArguments(array $c): array {
    $out = [];
    foreach (['event_categories', 'facilities', 'age_groups', 'program_types'] as $key) {
      $out[] = $c[$key] ? implode('+', $c[$key]) : 'all';
    }
    return $out;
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
      return 'meck-el-' . substr(hash('sha256', $this->instanceId), 0, 10);
    }
    return Html::getUniqueId('meck-el-' . substr(hash('sha256', serialize(static::normalize($this->configuration))), 0, 10));
  }

  /**
   * Decorative icon markup (Font Awesome webfont, meck_fontawesome).
   *
   * @return array<string, \Drupal\Component\Render\MarkupInterface|string>
   *   Icon key => markup ('' when the icon is not shipped).
   */
  public static function icons(): array {
    $map = [
      'calendar' => ['calendar', 'solid'],
      'clock' => ['clock', 'solid'],
      'location' => ['location-dot', 'solid'],
      'prev' => ['chevron-left', 'solid'],
      'next' => ['chevron-right', 'solid'],
      'arrow' => ['arrow-right', 'solid'],
      'search' => ['magnifying-glass', 'solid'],
      'clear' => ['xmark', 'solid'],
    ];
    $out = [];
    foreach ($map as $key => [$name, $style]) {
      $markup = Icon::markup($name, $style);
      if ($markup === '' && $style !== 'solid') {
        $markup = Icon::markup($name, 'solid');
      }
      $out[$key] = Markup::create($markup);
    }
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $c = static::normalize($this->configuration);
    $levels = static::levels($c['display_title'] && $c['title'] !== '', (int) ($this->configuration['meck_heading_base'] ?? 0), $c['heading_level']);
    $args = static::viewArguments($c);
    $preview = (bool) $this->inPreview;
    $images = $c['display_images'];
    $keys = $sort = '';
    if ($c['show_search']) {
      $keys = ListingSearch::keys(self::PARAM_KEYS);
      $sort = ListingSearch::sort(self::PARAM_SORT, EventSource::SORTS, 'relevance');
    }
    $page = $this->source->page($args, $c['num_display'], $c['pagination'] === 'pager', $preview, $images, $c['departments'], $keys, $sort);
    $grid = $this->source->upcoming($args, self::GRID_MAX, $preview, $images, $c['departments'], $keys);
    $tags = [
      ListingDateFormatter::CACHE_TAG,
      'node_list',
      'taxonomy_term_list',
      'search_api_list:content',
      'config:views.view.event_listing',
      // 1.7.1: invalidated when events change on any site (Meck Cache Policy).
      'meck_remote_events',
    ];
    if ($images) {
      $tags[] = 'media_list';
    }
    foreach (array_merge($page['items'], $grid) as $card) {
      $tags = array_merge($tags, $card['cache_tags'] ?? []);
    }
    $cache = [
      'contexts' => ['url.query_args:page', 'url.query_args:' . self::PARAM_KEYS, 'url.query_args:' . self::PARAM_SORT, 'url.path', 'timezone', 'languages:language_interface', 'meck_listings_year'],
      'tags' => array_values(array_unique($tags)),
      // "End date today or later" changes with the clock.
      'max-age' => 900,
    ];
    if ($c['display_address']) {
      $location_build = ['#cache' => $cache];
      $metadata = CacheableMetadata::createFromRenderArray($location_build);
      foreach (array_merge($page['items'], $grid) as $card) {
        $metadata = $metadata->merge($card['location_cache']);
      }
      $metadata->applyTo($location_build);
      $cache = $location_build['#cache'];
    }
    // With the search row, an empty result still shows the row (and says so).
    if (!$page['items'] && !$grid && !$c['show_search']) {
      // 1.9.0 (Mike, Jan. 1, 2027): say so instead of showing nothing.
      return [
        '#theme' => 'meck_events_listing',
        '#id' => $this->htmlId(),
        '#title' => $c['display_title'] ? $c['title'] : '',
        '#title_level' => $levels['title'],
        '#title_class' => Heading::props(['heading_display' => $c['heading_display'], 'text' => 'x'])['classes'],
        '#empty' => $c['empty_text'] !== '' ? $c['empty_text'] : (string) $this->t('No Events Currently Scheduled'),
        '#attached' => ['library' => ['meck_events_listing/listing', 'meck_component_base/heading']],
        '#cache' => $cache,
      ];
    }

    $id = $this->htmlId();
    $icons = static::icons();
    $cards = array_map(fn(array $card): array => $this->forDisplay($card, $c), $page['items']);
    $link = NULL;
    // 1.2.0: show_link off hides the "View all" link.
    if (!empty($c['show_link']) && $c['pagination'] === 'none') {
      $url = $c['link_url'] !== '' ? $c['link_url'] : self::DEFAULT_LINK_URL;
      $safe = LinkField::safe($url) ?? self::DEFAULT_LINK_URL;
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
        'text' => $c['link_title'] !== '' ? $c['link_title'] : (string) $this->t('View all Events'),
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
        '#quantity' => 9,
        '#tags' => [
          0 => $this->t('« First'),
          1 => $this->t('‹ Previous'),
          3 => $this->t('Next ›'),
          4 => $this->t('Last »'),
        ],
      ];
    }
    $grid_events = array_values(array_filter(array_map(fn(array $card): array => $this->forDisplay($card, $c), $grid), static fn(array $card): bool => $card['date'] !== ''));
    $tz = new \DateTimeZone(date_default_timezone_get());
    $settings = [
      'id' => $id,
      'today' => (new \DateTimeImmutable('now', $tz))->format('Y-m-d'),
      'events' => $grid_events,
      'calendarLabels' => $this->dateFormatter->calendarLabels(),
      // 1.0.10: grid cards one level below the week and month labels.
      'cardLevel' => min(6, $levels['label'] + 1),
      'icons' => array_map('strval', $icons),
      'displayAddress' => $c['display_address'],
      'displayImages' => $images,
    ];
    return [
      '#theme' => 'meck_events_listing',
      '#id' => $id,
      '#title' => $c['display_title'] ? $c['title'] : '',
      '#title_level' => $levels['title'],
      // 1.5.0: '' (no class), meckco-heading-N or visually-hidden.
      '#title_class' => Heading::props(['heading_display' => $c['heading_display'], 'text' => 'x'])['classes'],
      '#card_level' => $levels['card'],
      '#label_level' => $levels['label'],
      '#cards' => $cards,
      '#pager' => $pager,
      '#link' => $link,
      '#grid' => TRUE,
      '#columns' => $c['columns'],
      '#search' => $c['show_search'] ? $this->searchRow($keys, $sort, $page['range'] ?? NULL) : NULL,
      '#count' => $c['show_count'] && !$c['show_search'] && $cards ? ($page['range'] ?? NULL) : NULL,
      '#icons' => $icons,
      '#attached' => [
        'library' => array_merge([
          'meck_events_listing/listing',
          'meck_fontawesome/webfont',
          'meck_component_base/heading',
        ], $c['show_search'] ? ['meck_listings_date/search'] : []),
        'drupalSettings' => ['meckEventsListing' => [$id => $settings]],
      ],
      '#cache' => $cache,
    ];
  }

  /**
   * Heading levels, one sequence with no skips (1.0.10).
   *
   * The title starts at H2, or inside Meck Tabbed where the tabs say
   * (meck_heading_base). The week and month labels and the list cards are
   * one level below the title (at the start when the title is hidden); the
   * grid's cards are one level below the labels.
   *
   * 1.5.0: a Heading level picked in the block ('1' to '6') sets the title
   * level instead; '' keeps the automatic level.
   *
   * @return array{title: int, label: int, card: int}
   */
  public static function levels(bool $show_title, int $base = 0, string $level = ''): array {
    $top = $base >= 2 && $base <= 6 ? $base : 2;
    if (preg_match('/^[1-6]$/', $level)) {
      $top = (int) $level;
    }
    $inner = min(6, $show_title ? $top + 1 : $top);
    return ['title' => $top, 'label' => $inner, 'card' => $inner];
  }

  /**
   * Card data with the "Display Address" setting applied to the meta line.
   */
  protected function forDisplay(array $card, array $c): array {
    if (!$c['display_address']) {
      $card['facilities'] = [];
      $card['address'] = '';
    }
    if (!$c['display_images']) {
      $card['image'] = NULL;
    }
    unset($card['cache_tags'], $card['location_cache']);
    return $card;
  }

  /**
   * Template data for the search row (meck-listing-search.html.twig).
   */
  protected function searchRow(string $keys, string $sort, ?array $range): array {
    $options = [];
    foreach (EventSource::SORTS as $value => [$label]) {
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
      'label' => $this->t('Search events'),
      'placeholder' => $this->t('Title, place or keyword'),
      'range' => $range,
    ];
  }

}
