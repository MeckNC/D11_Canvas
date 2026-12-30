<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter\Plugin\Block;

use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_component_base\Heading;
use Drupal\meck_listing_filter\IconMarkup;
use Drupal\meck_listing_filter\Pager;
use Drupal\meck_listing_filter\Query;
use Drupal\meck_listing_filter\Searcher;
use Drupal\meck_listing_filter\Sites;
use Drupal\meck_listing_filter\Snapshot;
use Drupal\meck_listing_filter\SourceManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Meck Listing Filter: the search page from the Figma designs.
 *
 * Filters on the left (Keyword box, facet groups with counts, Clear All and
 * Apply buttons), results on the right ("1 - 10 of 36 Results", Sort by,
 * cards, numbered pages). Nothing changes until Apply is pressed: the form
 * is a plain GET form, so each search is an ordinary page address that can
 * be bookmarked and shared.
 *
 * Results come from the source's saved copy of the index (Snapshot), so a
 * filter, Clear All, sort or page change never queries SearchStax.
 */
#[Block(
  id: 'meck_listing_filter',
  admin_label: new TranslatableMarkup('Meck Listing Filter'),
  category: new TranslatableMarkup('Mecklenburg Components'),
)]
class MeckListingFilterBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Saved settings and their defaults.
   */
  public const DEFAULTS = [
    'source' => '',
    'heading' => 'Filters',
    'per_page' => 10,
    // 0: the listing's own default (SHOW_MORE).
    'show_more' => 0,
    'collapsed' => [],
    // FALSE until the settings form is saved: groups whose facet says
    // 'closed' (for example Neighborhood) then start closed.
    'collapsed_saved' => FALSE,
    'labels' => [],
    // 1.8.0: filter groups this block leaves out (all shown by default).
    'hidden_groups' => [],
    'tone' => 'navy',
    // 1.7.0: the Filters heading's level and style, and the result card
    // titles' level and style ('' = the card's own size; no 'hidden').
    'heading_level' => '2',
    'heading_display' => '',
    'card_level' => '3',
    'card_display' => '',
    // 1.9.0: services from this site, all County sites or chosen ones;
    // '' until saved (Sites::choice()).
    'sites_from' => '',
    'sites' => [],
  ];

  /**
   * A heading level and style pair, cleaned (1.7.0).
   *
   * @param mixed $level
   *   Saved or submitted level ('1' to '6').
   * @param mixed $display
   *   Saved or submitted style ('', '1' to '6', or 'hidden' when allowed).
   * @param string $default
   *   The level to use when $level is not allowed.
   * @param bool $hidden
   *   FALSE for repeated titles (cards): no 'hidden' style.
   *
   * @return array{0: string, 1: string}
   *   The level and the style.
   */
  public static function headingValues(mixed $level, mixed $display, string $default, bool $hidden = TRUE): array {
    $level = is_scalar($level) ? (string) $level : '';
    $display = is_scalar($display) ? (string) $display : '';
    return [
      isset(Heading::levelOptions()[$level]) ? $level : $default,
      isset(static::displayOptions($hidden)[$display]) ? $display : '',
    ];
  }

  /**
   * Style options, without 'hidden' for repeated titles (1.7.0).
   */
  public static function displayOptions(bool $hidden = TRUE): array {
    $options = Heading::displayOptions();
    if (!$hidden) {
      unset($options[Heading::HIDDEN]);
    }
    return $options;
  }

  /**
   * The class a style adds ('' adds none; 1.7.0).
   */
  public static function headingClass(string $display): string {
    return match (TRUE) {
      $display === Heading::HIDDEN => 'visually-hidden',
      $display !== '' => 'meckco-heading-' . $display,
      default => '',
    };
  }

  /**
   * The "Heading level" and "Heading style" selects (1.7.0).
   *
   * @param string $level
   *   Current level.
   * @param string $display
   *   Current style.
   * @param bool $hidden
   *   FALSE for repeated titles (cards): no 'hidden' style.
   * @param array $extra
   *   Extra keys for both elements (for example '#states').
   *
   * @return array
   *   'level' and 'display' elements.
   */
  public static function headingElements(string $level, string $display, bool $hidden = TRUE, array $extra = []): array {
    return [
      'level' => [
        '#type' => 'select',
        '#title' => new TranslatableMarkup('Heading level'),
        '#options' => Heading::levelOptions(),
        '#default_value' => $level,
        '#description' => new TranslatableMarkup('Pick the level that fits where the block sits on the page: one H1 per page; H2 for a main section; H3 inside an H2 section.'),
      ] + $extra,
      'display' => [
        '#type' => 'select',
        '#title' => new TranslatableMarkup('Heading style'),
        '#options' => static::displayOptions($hidden),
        '#default_value' => $display,
        '#description' => new TranslatableMarkup('How big the heading looks. It does not change the heading level.'),
      ] + $extra,
    ];
  }

  /**
   * Group keys that start closed.
   *
   * The saved setting once the form has been saved; before that, the groups
   * the listings mark 'closed' (Historic properties: Neighborhood).
   *
   * @param array $config
   *   The block settings.
   * @param \Drupal\meck_listing_filter\ListingSourceInterface[] $sources
   *   The listings whose defaults apply.
   */
  public static function closedGroups(array $config, array $sources): array {
    if (!empty($config['collapsed_saved']) || !empty($config['collapsed'])) {
      return array_values((array) $config['collapsed']);
    }
    $closed = [];
    foreach ($sources as $source) {
      foreach ($source->facets() as $key => $facet) {
        if (!empty($facet['closed'])) {
          $closed[] = (string) $key;
        }
      }
    }
    return array_values(array_unique($closed));
  }

  /**
   * Options shown per group before "Show more", by listing (else 8).
   *
   * Parks list 20 of their 40 amenities first.
   */
  public const SHOW_MORE = ['parks' => 20];

  /**
   * Options shown per group before "Show more" for a listing.
   */
  public static function showMore(int $saved, string $source): int {
    return $saved >= 3 ? min(50, $saved) : (self::SHOW_MORE[$source] ?? 8);
  }

  /**
   * Meck Buttons tones offered for the Apply and Clear All buttons.
   */
  public const TONES = [
    'navy' => 'Navy (Services Search design)',
    'green' => 'Green (Park Search design)',
    'blue' => 'Blue',
    'teal' => 'Teal',
  ];

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected SourceManager $sources,
    protected Snapshot $snapshot,
    protected RequestStack $requestStack,
    protected ConfigFactoryInterface $configFactory,
  ) {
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
      $container->get('meck_listing_filter.sources'),
      $container->get('meck_listing_filter.snapshot'),
      $container->get('request_stack'),
      $container->get('config.factory'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return self::DEFAULTS;
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $config = $this->getConfiguration() + self::DEFAULTS;
    $options = $this->sources->options();
    if (!$options) {
      $form['none'] = [
        '#markup' => '<p>' . $this->t('Nothing can be listed on this site yet: turn on Meck Services Listing (services) or Meck Historic Property Cards (historic properties).') . '</p>',
      ];
      return $form;
    }
    $form['source'] = [
      '#type' => 'select',
      '#title' => $this->t('What to list'),
      '#options' => $options,
      '#default_value' => isset($options[$config['source']]) ? $config['source'] : array_key_first($options),
      '#required' => TRUE,
      '#description' => $this->t('Each kind of content has its own filters. Results come from a saved copy of the search index, refreshed on the schedule in Appearance > Meck Listing Filter.'),
    ];
    $form += Sites::formElements($config, $this->snapshot->peek('services'), $this->t('Which sites\' services are listed. If a Listing Explorer opens this page, choose the same there.'));
    $form['heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Filters heading'),
      '#default_value' => $config['heading'],
      '#maxlength' => 60,
    ];
    [$level, $display] = static::headingValues($config['heading_level'], $config['heading_display'], '2');
    $heading = static::headingElements($level, $display);
    $form['heading_level'] = $heading['level'];
    $form['heading_display'] = $heading['display'];
    [$level, $display] = static::headingValues($config['card_level'], $config['card_display'], '3', FALSE);
    $card = static::headingElements($level, $display, FALSE);
    $form['card_level'] = ['#title' => $this->t('Result title heading level')] + $card['level'];
    $form['card_display'] = ['#title' => $this->t('Result title style')] + $card['display'];
    $form['per_page'] = [
      '#type' => 'select',
      '#title' => $this->t('Results per page'),
      '#options' => [6 => 6, 8 => 8, 10 => 10, 12 => 12, 20 => 20],
      '#default_value' => (int) $config['per_page'],
    ];
    $form['show_more'] = [
      '#type' => 'number',
      '#title' => $this->t('Options shown in each group before "Show more"'),
      '#description' => $this->t('Leave empty for the default: 20 for Parks, 8 for the others.'),
      '#min' => 3,
      '#max' => 50,
      '#default_value' => (int) $config['show_more'] >= 3 ? (int) $config['show_more'] : NULL,
    ];
    $groups = [];
    foreach ($this->sources->all() as $source) {
      foreach ($source->facets() as $key => $facet) {
        $groups[$key] = $facet['label'] . ' (' . $source->label() . ')';
      }
    }
    $form['shown'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Filters shown'),
      '#options' => $groups,
      '#default_value' => array_values(array_diff(array_keys($groups), (array) $config['hidden_groups'])),
      '#description' => $this->t('Untick a filter to leave it out of this listing. A filter shows only when the listed items have options for it (Region and Amenities appear once facilities are tagged).'),
    ];
    $form['collapsed'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Groups that start closed'),
      '#options' => $groups,
      '#default_value' => static::closedGroups($config, $this->sources->all()),
      '#description' => $this->t('A group with a ticked option always starts open.'),
    ];
    $form['labels'] = [
      '#type' => 'details',
      '#title' => $this->t('Group labels'),
      '#description' => $this->t('Leave empty to use the standard label.'),
      '#tree' => TRUE,
    ];
    foreach ($groups as $key => $label) {
      $form['labels'][$key] = [
        '#type' => 'textfield',
        '#title' => $label,
        '#default_value' => (string) ($config['labels'][$key] ?? ''),
        '#maxlength' => 60,
      ];
    }
    $form['tone'] = [
      '#type' => 'select',
      '#title' => $this->t('Button tone'),
      '#options' => self::TONES,
      '#default_value' => isset(self::TONES[$config['tone']]) ? $config['tone'] : 'navy',
      '#description' => $this->t('Meck Buttons tone for the Apply and Clear All buttons and ticked boxes.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    Sites::validate($form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $this->configuration['source'] = (string) ($values['source'] ?? '');
    $this->configuration = Sites::submitted($values) + $this->configuration;
    $this->configuration['heading'] = trim((string) ($values['heading'] ?? ''));
    [$this->configuration['heading_level'], $this->configuration['heading_display']] = static::headingValues($values['heading_level'] ?? '2', $values['heading_display'] ?? '', '2');
    [$this->configuration['card_level'], $this->configuration['card_display']] = static::headingValues($values['card_level'] ?? '3', $values['card_display'] ?? '', '3', FALSE);
    $this->configuration['per_page'] = (int) ($values['per_page'] ?? 10);
    $show_more = (int) ($values['show_more'] ?? 0);
    $this->configuration['show_more'] = $show_more > 0 ? min(50, max(3, $show_more)) : 0;
    $this->configuration['collapsed'] = array_values(array_filter((array) ($values['collapsed'] ?? []), 'is_string'));
    $this->configuration['collapsed_saved'] = TRUE;
    $all = [];
    foreach ($this->sources->all() as $source) {
      $all = array_merge($all, array_keys($source->facets()));
    }
    $shown = array_values(array_filter((array) ($values['shown'] ?? []), 'is_string'));
    $this->configuration['hidden_groups'] = array_values(array_diff(array_unique($all), $shown));
    $this->configuration['labels'] = array_filter(array_map(static fn($v): string => trim((string) $v), (array) ($values['labels'] ?? [])));
    $tone = (string) ($values['tone'] ?? 'navy');
    $this->configuration['tone'] = isset(self::TONES[$tone]) ? $tone : 'navy';
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = $this->getConfiguration() + self::DEFAULTS;
    $source = $this->sources->get((string) $config['source']);
    if (!$source) {
      return [];
    }
    $request = $this->requestStack->getCurrentRequest();
    $query = Query::fromParameters($request ? $request->query->all() : []);
    $snapshot = $this->snapshot->get($source->id());
    $sites = Sites::fromConfig($config, $source->id());
    $synonyms = Searcher::parseSynonyms((string) $this->configFactory->get('meck_listing_filter.settings')->get('synonyms'));
    // 1.8.0: leave out the groups this block hides.
    $facets = array_diff_key($source->facets(), array_flip((array) $config['hidden_groups']));
    foreach ($facets as $key => $facet) {
      if (!empty($config['labels'][$key])) {
        $facets[$key]['label'] = (string) $config['labels'][$key];
      }
    }
    // 1.4.0 (Mike, Dec. 7, 2026): grid listings (parks, historic
    // properties) show 20, 50 or 100 a page (default 20) and have a grid or
    // list view; both stay in the address. Wide listings are unchanged.
    $grid = $source->cardLayout() === 'grid';
    $per_page = $grid ? ($query->per ?: Query::PER_PAGE[0]) : (int) $config['per_page'];
    $view = $grid && $query->view === 'list' ? 'list' : 'grid';
    // 1.5.0: "Most visited" (Google Analytics page views), when ranked.
    $rank = \Drupal::hasService('meck_listing_filter.popular') ? \Drupal::service('meck_listing_filter.popular')->rank($source->id()) : [];
    $result = Searcher::run(Sites::filter($snapshot['items'], $sites), $facets, $query, $per_page, $synonyms, $rank);
    $closed = static::closedGroups($config, [$source]);

    $groups = [];
    foreach ($result['facets'] as $key => $group) {
      if (!$group['options']) {
        continue;
      }
      $group['open'] = $group['selected'] > 0 || !in_array($key, $closed, TRUE);
      $group['icons'] = !empty($facets[$key]['icons']);
      if ($group['icons']) {
        $icons = (array) ($facets[$key]['option_icons'] ?? []);
        foreach ($group['options'] as &$option) {
          $option['icon'] = isset($icons[$option['key']]) ? IconMarkup::render((string) $icons[$option['key']]) : NULL;
        }
        unset($option);
      }
      $groups[] = $group;
    }

    $pager = [];
    // 1.5.3: the full pager, then the phone pager (one line); CSS shows one.
    foreach (array_merge(Pager::links($result['page'], $result['pages']), Pager::compact($result['page'], $result['pages'])) as $link) {
      if ($link['page'] !== NULL && !$link['disabled'] && !$link['current']) {
        $link['url'] = $this->url($query->parameters(['page' => $link['page']]));
      }
      $pager[] = $link;
    }

    $show_icons = (bool) array_filter(array_column($facets, 'icons'));
    $results = $result['items'];
    if ($show_icons) {
      foreach ($results as &$item) {
        foreach ($item['icons'] as &$icon) {
          $icon['markup'] = IconMarkup::render((string) ($icon['icon'] ?? ''));
        }
        unset($icon);
      }
      unset($item);
    }

    if ($grid) {
      $placeholder = static::placeholder($source->id());
      foreach ($results as &$item) {
        if (!empty($item['image']['src'])) {
          $item['image']['srcset'] = static::srcset((string) $item['image']['src']);
        }
        elseif ($placeholder) {
          $item['image'] = $placeholder;
        }
      }
      unset($item);
    }

    $sorts = [];
    foreach (Searcher::SORTS as $key => $label) {
      if (($key === 'relevance' && $query->keys === '') || ($key === 'popular' && !$rank)) {
        continue;
      }
      $sorts[$key] = $label;
    }

    $id = Html::getUniqueId('meck-listing-filter-' . $source->id());
    [$heading_level, $heading_display] = static::headingValues($config['heading_level'], $config['heading_display'], '2');
    [$card_level, $card_display] = static::headingValues($config['card_level'], $config['card_display'], '3', FALSE);
    return [
      '#theme' => 'meck_listing_filter',
      '#id' => $id,
      '#source' => $source->id(),
      '#layout' => $source->cardLayout(),
      '#heading' => (string) $config['heading'],
      '#heading_level' => (int) $heading_level,
      '#heading_class' => static::headingClass($heading_display),
      '#card_level' => (int) $card_level,
      '#card_class' => static::headingClass($card_display),
      '#action' => $this->url([]),
      '#keys' => $query->keys,
      '#groups' => $groups,
      '#show_more' => static::showMore((int) $config['show_more'], $source->id()),
      '#results' => $results,
      '#total' => $result['total'],
      '#from' => $result['from'],
      '#to' => $result['to'],
      '#sort' => $result['sort'],
      '#sorts' => $sorts,
      '#pager' => $pager,
      '#clear_url' => $this->url(array_intersect_key($query->parameters(), ['view' => 1, 'per' => 1])),
      '#view' => $grid ? $view : '',
      '#per' => $grid ? $per_page : 0,
      '#per_options' => $grid ? Query::PER_PAGE : [],
      '#searched' => !$query->isEmpty(),
      '#tone' => (string) $config['tone'],
      '#icons' => $show_icons,
      '#nouns' => array_values($source->nouns()) + ['item', 'items'],
      '#site_search_url' => $this->siteSearchUrl($query->keys),
      '#suggest_url' => Url::fromRoute('meck_listing_filter.suggestions', ['source' => $source->id()] + Sites::parameters($sites))->toString(),
      '#counts_url' => Url::fromRoute('meck_listing_filter.counts', ['source' => $source->id()] + Sites::parameters($sites))->toString(),
      '#attached' => [
        'library' => [
          'meck_listing_filter/search',
          'meck_component_base/heading',
          ...($show_icons ? IconMarkup::libraries() : []),
        ],
      ],
      '#cache' => [
        'contexts' => ['url.site', 'url.path', 'url.query_args'],
        'tags' => [Snapshot::cacheTag($source->id()), 'config:meck_listing_filter.settings'],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['url.path', 'url.query_args']);
  }

  /**
   * The whole-site search address for the keywords, or '' without them.
   *
   * Only followed when a visitor clicks "Search the whole site", so it is
   * the only place a listing leads to a SearchStax query.
   */
  protected function siteSearchUrl(string $keys): string {
    $settings = (array) $this->configFactory->get('meck_listing_filter.settings')->get('site_search');
    $path = (string) ($settings['path'] ?? '/search');
    $param = (string) ($settings['param'] ?? 'keyword');
    if ($keys === '' || !str_starts_with($path, '/') || !preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $param)) {
      return '';
    }
    try {
      return Url::fromUserInput($path, ['query' => [$param => $keys]])->toString();
    }
    catch (\Throwable) {
      return '';
    }
  }

  /**
   * 1.4.0: the stand-in photo for a listing's cards without one, or NULL.
   *
   * Parks: a park illustration (Mike, Dec. 7, 2026). Other listings show
   * a neutral block of the same size.
   */
  public static function placeholder(string $source): ?array {
    // 1.8.0: facilities (now a grid) use the park picture too.
    if (!in_array($source, ['parks', 'facilities'], TRUE)) {
      return NULL;
    }
    $base = \Drupal::service('extension.list.module')->getPath('meck_listing_filter') . '/images/park-placeholder-';
    $url = static fn(int $w): string => \Drupal::service('file_url_generator')->generateString($base . $w . '.webp');
    return [
      'src' => $url(800),
      'srcset' => $url(400) . ' 400w, ' . $url(800) . ' 800w, ' . $url(1200) . ' 1200w',
      'alt' => '',
      'width' => 1200,
      'height' => 675,
      'placeholder' => TRUE,
    ];
  }

  /**
   * 1.4.0: widths for 1 to 4 columns, for an Acquia DAM (Widen) image.
   *
   * Only a widen.net address sized by width alone ("w=", no "h=") is
   * resized; anything else gets no srcset and keeps its one src.
   */
  public static function srcset(string $src): string {
    $parts = parse_url($src);
    if (($parts['scheme'] ?? '') !== 'https' || !preg_match('/(^|\.)widen\.net$/', (string) ($parts['host'] ?? '')) || empty($parts['query'])) {
      return '';
    }
    parse_str($parts['query'], $query);
    if (!isset($query['w']) || isset($query['h'])) {
      return '';
    }
    $out = [];
    foreach ([400, 800, 1200] as $width) {
      $query['w'] = $width;
      $out[] = $parts['scheme'] . '://' . $parts['host'] . ($parts['path'] ?? '') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) . ' ' . $width . 'w';
    }
    return implode(', ', $out);
  }

  /**
   * This page's address with the given query parameters.
   */
  protected function url(array $parameters): string {
    return Url::fromRoute('<current>', [], ['query' => $parameters])->toString();
  }

}
