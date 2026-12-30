<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter\Plugin\Block;

use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_listing_filter\IconMarkup;
use Drupal\meck_listing_filter\PopularItems;
use Drupal\meck_listing_filter\Query;
use Drupal\meck_listing_filter\Searcher;
use Drupal\meck_listing_filter\Sites;
use Drupal\meck_listing_filter\Snapshot;
use Drupal\meck_listing_filter\SourceManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Meck Listing Explorer: the compact "Park Explorer" box (Figma).
 *
 * Keyword (with suggestions), one dropdown per chosen filter (Region as a
 * single choice; Amenities as a type-to-search list of boxes) and Apply,
 * which opens the full filter page with those filters ticked. Below it, the
 * Popular list (Google Analytics page views, editors' pins). Nothing here
 * queries SearchStax.
 */
#[Block(
  id: 'meck_listing_explorer',
  admin_label: new TranslatableMarkup('Meck Listing Explorer'),
  category: new TranslatableMarkup('Meck Listings'),
)]
class MeckListingExplorerBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Saved settings and their defaults.
   */
  public const DEFAULTS = [
    'source' => '',
    'heading' => '',
    // 1.7.0: level and style of the heading and of the Popular heading.
    'heading_level' => '2',
    'heading_display' => '',
    'target' => '',
    'groups' => [],
    'button' => 'Apply',
    'popular' => TRUE,
    'popular_heading' => '',
    'popular_heading_level' => '3',
    'popular_heading_display' => '',
    // 1.3.0: the Popular list is set up here, in the component.
    'popular_count' => 9,
    'popular_columns' => 3,
    'popular_days' => 30,
    'popular_override' => FALSE,
    'popular_items' => [],
    // 1.9.0: services from this site, all County sites or chosen ones;
    // '' until saved (Sites::choice()).
    'sites_from' => '',
    'sites' => [],
    'tone' => 'navy',
  ];

  /**
   * How a filter shows: not at all, one choice, or several.
   */
  public const DISPLAYS = [
    'none' => 'Not shown',
    'select' => 'Dropdown (one choice)',
    'multi' => 'Type-to-search list (several choices)',
  ];

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected SourceManager $sources,
    protected Snapshot $snapshot,
    protected PopularItems $popular,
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
      $container->get('meck_listing_filter.popular'),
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
      $form['none'] = ['#markup' => '<p>' . $this->t('Nothing can be listed on this site yet.') . '</p>'];
      return $form;
    }
    $form['source'] = [
      '#type' => 'select',
      '#title' => $this->t('What to explore'),
      '#options' => $options,
      '#default_value' => isset($options[$config['source']]) ? $config['source'] : array_key_first($options),
      '#required' => TRUE,
    ];
    $form += Sites::formElements($config, $this->snapshot->peek('services'), $this->t('Which sites\' services the filters, the keyword suggestions and the Popular list use. Choose the same on the filter page, so its results match.'));
    $form['heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading'),
      '#default_value' => $config['heading'],
      '#placeholder' => $this->t('Park Explorer'),
      '#maxlength' => 80,
    ];
    [$level, $display] = MeckListingFilterBlock::headingValues($config['heading_level'], $config['heading_display'], '2');
    $heading = MeckListingFilterBlock::headingElements($level, $display);
    $form['heading_level'] = $heading['level'];
    $form['heading_display'] = $heading['display'];
    $form['target'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Filter page'),
      '#default_value' => $config['target'],
      '#placeholder' => '/park-search',
      '#required' => TRUE,
      '#description' => $this->t('The page with the Meck Listing Filter block for the same list. Apply opens it with the chosen filters.'),
    ];
    $form['groups'] = ['#type' => 'details', '#title' => $this->t('Filters shown'), '#open' => TRUE, '#tree' => TRUE];
    foreach ($this->sources->all() as $source) {
      $first = TRUE;
      foreach ($source->facets() as $key => $facet) {
        $form['groups'][$key] = [
          '#type' => 'select',
          '#title' => $facet['label'] . ' (' . $source->label() . ')',
          '#options' => self::DISPLAYS,
          '#default_value' => $config['groups'][$key] ?? ($first ? 'select' : 'multi'),
        ];
        $first = FALSE;
      }
    }
    $form['button'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button label'),
      '#default_value' => $config['button'],
      '#maxlength' => 30,
    ];
    $form['popular'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the Popular list'),
      '#default_value' => (bool) $config['popular'],
      '#description' => $this->t('The most viewed pages of this content type only (for parks: Park pages, contentType meck_park from the Meck dataLayer) in this site\'s Google Analytics, read once a day. Other pages are never counted.'),
    ];
    $shown = ['visible' => [':input[name="settings[popular]"]' => ['checked' => TRUE]]];
    $form['popular_settings'] = [
      '#type' => 'container',
      '#states' => $shown,
    ];
    $form['popular_settings']['popular_heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Popular heading'),
      '#default_value' => $config['popular_heading'],
      '#placeholder' => $this->t('Popular Parks'),
      '#maxlength' => 80,
      '#parents' => ['settings', 'popular_heading'],
    ];
    [$level, $display] = MeckListingFilterBlock::headingValues($config['popular_heading_level'], $config['popular_heading_display'], '3');
    $heading = MeckListingFilterBlock::headingElements($level, $display);
    $form['popular_settings']['popular_heading_level'] = [
      '#title' => $this->t('Popular heading level'),
      '#parents' => ['settings', 'popular_heading_level'],
    ] + $heading['level'];
    $form['popular_settings']['popular_heading_display'] = [
      '#title' => $this->t('Popular heading style'),
      '#parents' => ['settings', 'popular_heading_display'],
    ] + $heading['display'];
    $form['popular_settings']['popular_count'] = [
      '#type' => 'number',
      '#title' => $this->t('How many to show'),
      '#default_value' => (int) $config['popular_count'],
      '#min' => 1,
      '#max' => 24,
      '#parents' => ['settings', 'popular_count'],
    ];
    $form['popular_settings']['popular_columns'] = [
      '#type' => 'select',
      '#title' => $this->t('Columns'),
      '#options' => [1 => '1', 2 => '2', 3 => '3', 4 => '4'],
      '#default_value' => (int) $config['popular_columns'],
      '#description' => $this->t('The list is split evenly across the columns, top to bottom (9 in 3 columns: 3 each). Phones show one column.'),
      '#parents' => ['settings', 'popular_columns'],
    ];
    $form['popular_settings']['popular_days'] = [
      '#type' => 'select',
      '#title' => $this->t('Most viewed over'),
      '#options' => [7 => $this->t('the last 7 days'), 30 => $this->t('the last 30 days'), 90 => $this->t('the last 90 days')],
      '#default_value' => (int) $config['popular_days'],
      '#parents' => ['settings', 'popular_days'],
      '#states' => ['visible' => [':input[name="settings[popular_override]"]' => ['checked' => FALSE]]],
    ];
    $form['popular_settings']['popular_override'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Override analytics'),
      '#default_value' => (bool) $config['popular_override'],
      '#description' => $this->t('Choose the items yourself instead of the most viewed.'),
      '#parents' => ['settings', 'popular_override'],
    ];
    $picked = $config['popular_items'] ? $this->entityTypeManager()->getStorage('node')->loadMultiple($config['popular_items']) : [];
    $picked = array_values(array_filter(array_map(static fn($id) => $picked[$id] ?? NULL, $config['popular_items'])));
    $form['popular_settings']['popular_items'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Items to show'),
      '#target_type' => 'node',
      '#tags' => TRUE,
      '#selection_handler' => 'default',
      '#selection_settings' => [
        'target_bundles' => $this->localBundles(),
        'sort' => ['field' => 'title', 'direction' => 'ASC'],
      ],
      '#default_value' => $picked ?: NULL,
      '#maxlength' => 4096,
      '#description' => $this->t('Start typing a name and pick it from the list; separate several with commas. They show in this order.'),
      '#parents' => ['settings', 'popular_items'],
      '#states' => ['visible' => [':input[name="settings[popular_override]"]' => ['checked' => TRUE]]],
    ];
    $form['tone'] = [
      '#type' => 'select',
      '#title' => $this->t('Button tone'),
      '#options' => MeckListingFilterBlock::TONES,
      '#default_value' => isset(MeckListingFilterBlock::TONES[$config['tone']]) ? $config['tone'] : 'navy',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    Sites::validate($form_state);
    $target = trim((string) $form_state->getValue('target'));
    // 1.5.2: "~" delimiters; with "#" the "#" inside the pattern ended it,
    // so every value failed and the block could not be saved.
    if ($target !== '' && !preg_match('~^/[^\s?#]*$~', $target)) {
      $form_state->setErrorByName('target', $this->t('The filter page is a path on this site, for example /park-search.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $this->configuration['source'] = (string) ($values['source'] ?? '');
    $this->configuration = Sites::submitted($values) + $this->configuration;
    $this->configuration['heading'] = trim((string) ($values['heading'] ?? ''));
    [$this->configuration['heading_level'], $this->configuration['heading_display']] = MeckListingFilterBlock::headingValues($values['heading_level'] ?? '2', $values['heading_display'] ?? '', '2');
    [$this->configuration['popular_heading_level'], $this->configuration['popular_heading_display']] = MeckListingFilterBlock::headingValues($values['popular_heading_level'] ?? '3', $values['popular_heading_display'] ?? '', '3');
    $this->configuration['target'] = trim((string) ($values['target'] ?? ''));
    $this->configuration['groups'] = array_filter(
      array_map('strval', (array) ($values['groups'] ?? [])),
      static fn(string $v): bool => isset(self::DISPLAYS[$v]),
    );
    $this->configuration['button'] = trim((string) ($values['button'] ?? '')) ?: 'Apply';
    $this->configuration['popular'] = (bool) ($values['popular'] ?? FALSE);
    $this->configuration['popular_heading'] = trim((string) ($values['popular_heading'] ?? ''));
    $this->configuration['popular_count'] = min(24, max(1, (int) ($values['popular_count'] ?? 9)));
    $this->configuration['popular_columns'] = min(4, max(1, (int) ($values['popular_columns'] ?? 3)));
    $days = (int) ($values['popular_days'] ?? 30);
    $this->configuration['popular_days'] = in_array($days, PopularItems::DAY_CHOICES, TRUE) ? $days : 30;
    $this->configuration['popular_override'] = (bool) ($values['popular_override'] ?? FALSE);
    $this->configuration['popular_items'] = array_values(array_unique(array_map('intval', array_column((array) ($values['popular_items'] ?? []), 'target_id'))));
    $tone = (string) ($values['tone'] ?? 'navy');
    $this->configuration['tone'] = isset(MeckListingFilterBlock::TONES[$tone]) ? $tone : 'navy';
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = $this->getConfiguration() + self::DEFAULTS;
    $source = $this->sources->get((string) $config['source']);
    if (!$source || !preg_match('#^/#', (string) $config['target'])) {
      return [];
    }
    try {
      $action = Url::fromUserInput((string) $config['target'])->toString();
    }
    catch (\Throwable) {
      return [];
    }
    $facets = $source->facets();
    // Every option once, with how many items have it, as on the filter page.
    $sites = Sites::fromConfig($config, $source->id());
    $result = Searcher::run(Sites::filter($this->snapshot->get($source->id())['items'], $sites), $facets, new Query(), 1);
    $groups = [];
    $first = TRUE;
    foreach ($facets as $key => $facet) {
      $display = (string) ($config['groups'][$key] ?? ($first ? 'select' : 'multi'));
      $first = FALSE;
      $options = $result['facets'][$key]['options'] ?? [];
      if ($display === 'none' || !$options) {
        continue;
      }
      $icons = (array) ($facet['option_icons'] ?? []);
      foreach ($options as &$option) {
        $option['icon'] = !empty($facet['icons']) && isset($icons[$option['key']]) ? IconMarkup::render((string) $icons[$option['key']]) : NULL;
      }
      unset($option);
      $groups[] = [
        'key' => $key,
        'label' => (string) $facet['label'],
        'display' => $display,
        'options' => $options,
      ];
    }
    $popular = [];
    $tags = [];
    if ($config['popular'] && $config['popular_override']) {
      // Chosen in the component: published pages the visitor may see.
      $nodes = $config['popular_items'] ? $this->entityTypeManager()->getStorage('node')->loadMultiple($config['popular_items']) : [];
      foreach ($config['popular_items'] as $nid) {
        $node = $nodes[$nid] ?? NULL;
        if (!$node || !$node->isPublished() || !$node->access('view')) {
          continue;
        }
        $popular[] = ['title' => $node->label(), 'url' => $node->toUrl()->toString()];
        $tags = [...$tags, ...$node->getCacheTags()];
        if (count($popular) >= (int) $config['popular_count']) {
          break;
        }
      }
      $tags[] = 'node_list';
    }
    elseif ($config['popular']) {
      foreach ($this->popular->items($source->id(), (int) $config['popular_count'], (int) $config['popular_days'], $sites) as $item) {
        $popular[] = ['title' => $item['title'], 'url' => $item['url']];
      }
    }
    $nouns = array_values($source->nouns()) + ['item', 'items'];
    [$heading_level, $heading_display] = MeckListingFilterBlock::headingValues($config['heading_level'], $config['heading_display'], '2');
    [$popular_level, $popular_display] = MeckListingFilterBlock::headingValues($config['popular_heading_level'], $config['popular_heading_display'], '3');
    return [
      '#theme' => 'meck_listing_explorer',
      '#id' => Html::getUniqueId('meck-listing-explorer-' . $source->id()),
      '#heading' => (string) ($config['heading'] ?: $this->t('@Things Explorer', ['@Things' => ucwords($nouns[0])])),
      '#heading_level' => (int) $heading_level,
      '#heading_class' => MeckListingFilterBlock::headingClass($heading_display),
      '#action' => $action,
      '#groups' => $groups,
      '#button' => (string) $config['button'],
      '#tone' => (string) $config['tone'],
      '#suggest_url' => Url::fromRoute('meck_listing_filter.suggestions', ['source' => $source->id()] + Sites::parameters($sites))->toString(),
      '#popular_heading' => (string) ($config['popular_heading'] ?: $this->t('Popular @things', ['@things' => ucwords($nouns[1])])),
      '#popular_heading_level' => (int) $popular_level,
      '#popular_heading_class' => MeckListingFilterBlock::headingClass($popular_display),
      '#popular' => $popular,
      '#popular_columns' => min(4, max(1, (int) $config['popular_columns'])),
      '#nouns' => $nouns,
      '#attached' => [
        'library' => ['meck_listing_filter/search', 'meck_component_base/heading', ...IconMarkup::libraries()],
      ],
      '#cache' => [
        // Automatic is the site being visited.
        'contexts' => ['url.site'],
        'tags' => [Snapshot::cacheTag($source->id()), 'config:meck_listing_filter.settings', ...$tags],
      ],
    ];
  }


  /**
   * The entity type manager.
   */
  protected function entityTypeManager() {
    return \Drupal::entityTypeManager();
  }

  /**
   * Content types on this site the Popular list can pick from (1.3.0).
   *
   * @return string[]
   *   Bundle => bundle, for the autocomplete.
   */
  protected function localBundles(): array {
    $existing = \Drupal::service('entity_type.bundle.info')->getBundleInfo('node');
    $out = [];
    foreach (PopularItems::CONTENT_TYPES as $bundle) {
      if (isset($existing[$bundle])) {
        $out[$bundle] = $bundle;
      }
    }
    return $out ?: ['meck_park' => 'meck_park'];
  }

}
