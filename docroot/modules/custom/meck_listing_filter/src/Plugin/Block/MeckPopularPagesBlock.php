<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter\Plugin\Block;

use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_listing_filter\PopularPages;
use Drupal\meck_listing_filter\Sites;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Meck Popular Pages: links to the most visited pages.
 */
#[Block(
  id: 'meck_popular_pages',
  admin_label: new TranslatableMarkup('Meck Popular Pages'),
  category: new TranslatableMarkup('Meck Listings'),
)]
class MeckPopularPagesBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Saved settings and their defaults.
   */
  public const DEFAULTS = [
    'heading' => '',
    'heading_level' => '2',
    'heading_display' => '',
    'sites_from' => Sites::AUTO,
    'sites' => [],
    'days' => 30,
    'count' => 6,
    'columns' => 3,
    'pins' => [],
    'hides' => [],
  ];

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected PopularPages $popular,
    protected ContainerInterface $container,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('meck_listing_filter.popular_pages'), $container);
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
    $form['heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading'),
      '#default_value' => $config['heading'],
      '#placeholder' => $this->t('Popular pages'),
      '#maxlength' => 80,
    ];
    [$level, $display] = MeckListingFilterBlock::headingValues($config['heading_level'], $config['heading_display'], '2');
    $heading = MeckListingFilterBlock::headingElements($level, $display);
    $form['heading_level'] = $heading['level'];
    $form['heading_display'] = $heading['display'];
    $form['sites_from'] = [
      '#type' => 'radios',
      '#title' => $this->t('Pages from'),
      '#options' => [
        Sites::AUTO => $this->t('Automatic: this site only'),
        Sites::ALL => $this->t('All County sites'),
        Sites::CHOSEN => $this->t('Chosen sites'),
      ],
      '#default_value' => $config['sites_from'],
    ];
    $form['sites'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Sites'),
      '#options' => Sites::labels($this->popular->sites(), (array) $config['sites']),
      '#default_value' => (array) $config['sites'],
      '#states' => ['visible' => [':input[name="settings[sites_from]"]' => ['value' => Sites::CHOSEN]]],
    ];
    $form['days'] = [
      '#type' => 'select',
      '#title' => $this->t('Most visited over'),
      '#options' => [
        7 => $this->t('the last 7 days'),
        30 => $this->t('the last 30 days'),
        90 => $this->t('the last 90 days'),
        365 => $this->t('the last year'),
      ],
      '#default_value' => (int) $config['days'],
      '#description' => $this->t('From Google Analytics, updated once a day. Home pages, search pages, translated pages and pages visitors can no longer open are left out.'),
    ];
    $form['count'] = [
      '#type' => 'number',
      '#title' => $this->t('How many to show'),
      '#min' => 1,
      '#max' => 24,
      '#default_value' => (int) $config['count'],
    ];
    $form['columns'] = [
      '#type' => 'select',
      '#title' => $this->t('Columns'),
      '#options' => [1 => '1', 2 => '2', 3 => '3', 4 => '4'],
      '#default_value' => (int) $config['columns'],
      '#description' => $this->t('Phones show one column.'),
    ];
    $form['pins'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Always show first'),
      '#target_type' => 'node',
      '#tags' => TRUE,
      '#default_value' => $this->nodes((array) $config['pins']) ?: NULL,
      '#maxlength' => 4096,
      '#description' => $this->t('Optional. Pages on this site: start typing a title and pick it from the list. Separate several with commas.'),
    ];
    $form['hides'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Never show'),
      '#rows' => 3,
      '#default_value' => implode("\n", (array) $config['hides']),
      '#description' => $this->t('Optional. One page address on each line, for example /contact-us or https://health.mecknc.gov/contact-us.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    if ($form_state->getValue('sites_from') === Sites::CHOSEN && !Sites::clean(array_filter((array) $form_state->getValue('sites')))) {
      $form_state->setErrorByName('sites', $this->t('Choose at least one site, or pick another choice under Pages from.'));
    }
    foreach (self::lines((string) $form_state->getValue('hides')) as $line) {
      if (!preg_match('~^(?:/|https?://)\S+$~', $line)) {
        $form_state->setErrorByName('hides', $this->t('"@line" is not a page address. Start it with / or https://.', ['@line' => $line]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $this->configuration = Sites::submitted($values) + $this->configuration;
    $this->configuration['heading'] = trim((string) ($values['heading'] ?? ''));
    [$this->configuration['heading_level'], $this->configuration['heading_display']] = MeckListingFilterBlock::headingValues($values['heading_level'] ?? '2', $values['heading_display'] ?? '', '2');
    $days = (int) ($values['days'] ?? 30);
    $this->configuration['days'] = in_array($days, PopularPages::DAY_CHOICES, TRUE) ? $days : 30;
    $this->configuration['count'] = min(24, max(1, (int) ($values['count'] ?? 6)));
    $this->configuration['columns'] = min(4, max(1, (int) ($values['columns'] ?? 3)));
    $this->configuration['pins'] = array_values(array_unique(array_map('intval', array_column((array) ($values['pins'] ?? []), 'target_id'))));
    $this->configuration['hides'] = self::lines((string) ($values['hides'] ?? ''));
    // The first block for a period: read it now, so the list shows at once.
    $this->popular->used($this->configuration['days']);
    if (!$this->popular->status($this->configuration['days'])['checked']) {
      $this->popular->refresh($this->configuration['days']);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = $this->getConfiguration() + self::DEFAULTS;
    $own = Sites::current(\Drupal::request()->getHost());
    $sites = match ($config['sites_from']) {
      Sites::ALL => NULL,
      Sites::CHOSEN => Sites::clean($config['sites']),
      default => $own,
    };
    $count = min(24, max(1, (int) $config['count']));
    $cache = [
      'contexts' => ['url.site'],
      'tags' => [PopularPages::CACHE_TAG],
      'max-age' => PopularPages::INTERVAL,
    ];
    $items = [];
    foreach ($this->nodes((array) $config['pins']) as $node) {
      $cache['tags'] = [...$cache['tags'], ...$node->getCacheTags()];
      if (count($items) < $count && ($item = PopularPages::nodeItem($node))) {
        $items[] = $item;
      }
    }
    $pinned = array_map('intval', (array) $config['pins']);
    $found = $this->popular->items($count, (int) $config['days'], $sites, $own, (array) $config['hides'], $pinned);
    $items = array_slice([...$items, ...$found], 0, $count);
    $names = Sites::names();
    foreach ($items as &$item) {
      $cache['tags'] = [...$cache['tags'], ...$item['tags']];
      $item['site'] = $item['site'] !== '' ? ($names[$item['site']] ?? $item['site']) : '';
      unset($item['tags'], $item['id']);
    }
    unset($item);
    if (!$items) {
      return [
        '#cache' => $cache,
        '#markup' => $this->inPreview ? '<p>' . $this->t('Popular pages: nothing to show yet. The list comes from Google Analytics and updates once a day.') . '</p>' : '',
      ];
    }
    [$level, $display] = MeckListingFilterBlock::headingValues($config['heading_level'], $config['heading_display'], '2');
    return [
      '#theme' => 'meck_popular_pages',
      '#id' => Html::getUniqueId('meck-popular-pages'),
      '#heading' => (string) ($config['heading'] ?: $this->t('Popular pages')),
      '#heading_level' => (int) $level,
      '#heading_class' => MeckListingFilterBlock::headingClass($display),
      '#items' => $items,
      '#columns' => min(4, max(1, (int) $config['columns'])),
      '#attached' => ['library' => ['meck_listing_filter/search', 'meck_component_base/heading']],
      '#cache' => $cache,
    ];
  }

  /**
   * Content by ID, in the order given.
   *
   * @return \Drupal\node\NodeInterface[]
   *   The content that still exists.
   */
  protected function nodes(array $ids): array {
    $nodes = $ids ? $this->container->get('entity_type.manager')->getStorage('node')->loadMultiple($ids) : [];
    return array_values(array_filter(array_map(static fn($id) => $nodes[$id] ?? NULL, $ids)));
  }

  /**
   * The filled lines of a text box.
   */
  protected static function lines(string $text): array {
    return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []))));
  }

}
