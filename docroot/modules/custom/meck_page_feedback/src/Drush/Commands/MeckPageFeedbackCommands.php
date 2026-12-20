<?php

declare(strict_types=1);

namespace Drupal\meck_page_feedback\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\meck_page_feedback\FeedbackStorage;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands for page feedback (Drush 12 and 13).
 */
final class MeckPageFeedbackCommands extends DrushCommands {

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeBundleInfoInterface $bundleInfo,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected StateInterface $state,
    protected FeedbackStorage $storage,
  ) {
    parent::__construct();
  }

  /**
   * Creates the commands.
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('config.factory'),
      $container->get('entity_type.bundle.info'),
      $container->get('entity_type.manager'),
      $container->get('state'),
      $container->get('meck_page_feedback.storage'),
    );
  }

  /**
   * Turns on automatic placement for content types (new pages included).
   */
  #[CLI\Command(name: 'meck-feedback:enable', aliases: ['mpf-enable'])]
  #[CLI\Option(name: 'types', description: 'Comma-separated content type machine names, for example page,landing_page. Leave out to keep the current list.')]
  #[CLI\Option(name: 'exclude', description: 'Paths to leave out, comma-separated (replaces the current list), for example "/user/*,/search*".')]
  #[CLI\Usage(name: 'drush meck-feedback:enable --types=page,landing_page', description: 'Show the widget at the bottom of every Basic page and Landing page, including new ones.')]
  public function enable(array $options = ['types' => '', 'exclude' => NULL]): int {
    $config = $this->configFactory->getEditable('meck_page_feedback.settings');
    $known = $this->bundleInfo->getBundleInfo('node');
    $types = array_values(array_filter(array_map('trim', explode(',', (string) $options['types']))));
    if (!$types) {
      $types = (array) $config->get('node_types');
    }
    $unknown = array_diff($types, array_keys($known));
    if ($unknown) {
      $this->logger()->error(dt('Unknown content type(s): @t. Known: @k', ['@t' => implode(', ', $unknown), '@k' => implode(', ', array_keys($known))]));
      return self::EXIT_FAILURE;
    }
    if (!$types) {
      $this->logger()->error(dt('Give at least one content type with --types=page,landing_page'));
      return self::EXIT_FAILURE;
    }
    $config->set('auto_enabled', TRUE)->set('node_types', $types);
    if ($options['exclude'] !== NULL) {
      $paths = array_filter(array_map('trim', explode(',', (string) $options['exclude'])));
      $config->set('exclude_paths', implode("\n", $paths));
    }
    $was_on = (bool) $this->configFactory->get('meck_page_feedback.settings')->get('auto_enabled');
    $config->save();
    if (!$was_on) {
      $this->state->set('meck_page_feedback.enabled_since', time());
    }
    Cache::invalidateTags(['meck_page_feedback:node']);
    $this->logger()->success(dt('Page feedback is on for: @t. New pages of these types get it automatically.', ['@t' => implode(', ', $types)]));
    return self::EXIT_SUCCESS;
  }

  /**
   * Turns off automatic placement (placed blocks and saved data stay).
   */
  #[CLI\Command(name: 'meck-feedback:disable', aliases: ['mpf-disable'])]
  #[CLI\Usage(name: 'drush meck-feedback:disable', description: 'Stop adding the widget automatically.')]
  public function disable(): int {
    $this->configFactory->getEditable('meck_page_feedback.settings')->set('auto_enabled', FALSE)->save();
    Cache::invalidateTags(['meck_page_feedback:node']);
    $this->logger()->success(dt('Automatic page feedback is off. Page feedback blocks placed by hand and saved responses are not changed.'));
    return self::EXIT_SUCCESS;
  }

  /**
   * Shows helpful rates: by page, or for one node.
   */
  #[CLI\Command(name: 'meck-feedback:stats', aliases: ['mpf-stats'])]
  #[CLI\Option(name: 'nid', description: 'Only this node.')]
  #[CLI\Option(name: 'days', description: 'Days to include (default 30).')]
  #[CLI\Option(name: 'limit', description: 'Most pages to list (default 25).')]
  #[CLI\FieldLabels(labels: ['page' => 'Page', 'nid' => 'Node', 'responses' => 'Responses', 'yes' => 'Yes', 'no' => 'No', 'helpful' => 'Helpful %', 'flag' => 'Flag'])]
  #[CLI\DefaultTableFields(fields: ['page', 'nid', 'responses', 'yes', 'no', 'helpful', 'flag'])]
  #[CLI\Usage(name: 'drush meck-feedback:stats', description: 'Pages with feedback in the last 30 days, least helpful first.')]
  #[CLI\Usage(name: 'drush meck-feedback:stats --nid=512 --days=90', description: 'One page, last 90 days.')]
  public function stats(array $options = ['nid' => NULL, 'days' => 30, 'limit' => 25, 'format' => 'table']): RowsOfFields {
    $settings = $this->configFactory->get('meck_page_feedback.settings');
    $threshold = (int) $settings->get('threshold');
    $min = (int) $settings->get('min_responses');
    $days = max(1, (int) $options['days']);
    $filters = ['from' => time() - $days * 86400];
    if ($options['nid'] !== NULL && $options['nid'] !== '') {
      $filters['page'] = (string) (int) $options['nid'];
    }
    $rows = [];
    foreach ($this->storage->summaryAll($filters, max(1, (int) $options['limit'])) as $r) {
      $rows[] = [
        'page' => $r['path'],
        'nid' => $r['entity_id'] ?: '',
        'responses' => $r['responses'],
        'yes' => $r['yes'],
        'no' => $r['no'],
        'helpful' => $r['percent'] . '%',
        'flag' => $r['responses'] >= $min && $r['percent'] < $threshold ? 'Needs review' : '',
      ];
    }
    $totals = $this->storage->totals($filters);
    $p = FeedbackStorage::percent($totals['yes'], $totals['responses']);
    $this->logger()->notice(dt('Last @d days: @n responses, @p helpful, @c comments.', [
      '@d' => $days,
      '@n' => $totals['responses'],
      '@p' => $p === NULL ? dt('no feedback') : $p . '%',
      '@c' => $totals['comments'],
    ]));
    return new RowsOfFields($rows);
  }

  /**
   * Deletes responses older than a number of days.
   */
  #[CLI\Command(name: 'meck-feedback:purge', aliases: ['mpf-purge'])]
  #[CLI\Option(name: 'older-than', description: 'Delete responses older than this many days (required, at least 1).')]
  #[CLI\Usage(name: 'drush meck-feedback:purge --older-than=365', description: 'Delete responses more than a year old.')]
  public function purge(array $options = ['older-than' => NULL]): int {
    $days = (int) $options['older-than'];
    if ($days < 1) {
      $this->logger()->error(dt('Give the age in days, for example --older-than=365'));
      return self::EXIT_FAILURE;
    }
    $cutoff = time() - $days * 86400;
    $count = (int) \Drupal::database()->select(FeedbackStorage::TABLE, 'f')->condition('created', $cutoff, '<')->countQuery()->execute()->fetchField();
    if ($count === 0) {
      $this->logger()->success(dt('No responses older than @d days.', ['@d' => $days]));
      return self::EXIT_SUCCESS;
    }
    if (!$this->io()->confirm((string) \Drupal::translation()->formatPlural($count, 'Delete 1 response older than @d days? This cannot be undone.', 'Delete @count responses older than @d days? This cannot be undone.', ['@d' => $days]))) {
      $this->logger()->warning(dt('Nothing deleted.'));
      return self::EXIT_SUCCESS;
    }
    $deleted = $this->storage->purge($days);
    $this->logger()->success((string) \Drupal::translation()->formatPlural($deleted, 'Deleted 1 response.', 'Deleted @count responses.'));
    return self::EXIT_SUCCESS;
  }

}
