<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Plugin\views\field;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_quality\Speed;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\DependentWithRemovalPluginInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * The "Speed" column on the Content page (A12).
 *
 * A dot with Good, Fair, Slow or No data, linked to the numbers and likely
 * causes on the page's Review tab. Sorting puts the slowest pages first and
 * pages without data last.
 */
#[ViewsField('meck_ai_quality_speed')]
final class PageSpeed extends FieldPluginBase implements DependentWithRemovalPluginInterface {

  /**
   * Results by node ID for this page of the list.
   */
  private array $results = [];

  /**
   * {@inheritdoc}
   */
  public function access(AccountInterface $account) {
    return $account->hasPermission('access content overview');
  }

  /**
   * {@inheritdoc}
   */
  public function usesGroupBy() {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function query() {
    $this->ensureMyTable();
  }

  /**
   * {@inheritdoc}
   */
  public function clickSort($order) {
    $this->ensureMyTable();
    $value = '(SELECT %s FROM {' . Speed::TABLE . '} mspd WHERE mspd.level > 0 AND mspd.nid = ' . $this->tableAlias . '.nid)';
    $level = sprintf($value, 'mspd.level');
    $this->query->addOrderBy(NULL, "CASE WHEN $level IS NULL THEN 1 ELSE 0 END", 'ASC', $this->tableAlias . '_mspd_none');
    $this->query->addOrderBy(NULL, $level, $order, $this->tableAlias . '_mspd_level');
    $this->query->addOrderBy(NULL, sprintf($value, 'mspd.score'), $order, $this->tableAlias . '_mspd_score');
  }

  /**
   * {@inheritdoc}
   */
  public function preRender(&$values) {
    $nids = array_filter(array_map(fn($row) => (int) $this->getEntity($row)?->id(), $values));
    $this->results = \Drupal::service('meck_ai_quality.speed')->results($nids);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $build = ['#cache' => ['max-age' => 0], '#attached' => ['library' => ['meck_ai_quality/speed']]];
    $nid = (int) $this->getEntity($values)?->id();
    $level = $this->results[$nid]['level'] ?? Speed::NONE;
    if ($level === Speed::NONE) {
      return $build + ['#plain_text' => Speed::label($level)];
    }
    $build['dot'] = ['#type' => 'html_tag', '#tag' => 'span', '#value' => '', '#attributes' => ['class' => ['meck-speed-dot', "meck-speed-dot--$level"], 'aria-hidden' => 'true']];
    $url = \Drupal::moduleHandler()->moduleExists('meck_canvas') ? Url::fromRoute('meck_canvas.review', ['node' => $nid], ['fragment' => 'page-speed']) : NULL;
    $build['words'] = $url?->access() ? ['#type' => 'link', '#title' => Speed::label($level), '#url' => $url] : ['#plain_text' => Speed::label($level)];
    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function onDependencyRemoval(array $dependencies) {
    return in_array('meck_ai_quality', $dependencies['module'] ?? [], TRUE);
  }

  /**
   * Adds the column to this site's Content page. Safe to run again.
   */
  public static function addColumn(): string {
    $view = \Drupal::entityTypeManager()->hasDefinition('view') ? \Drupal::entityTypeManager()->getStorage('view')->load('content') : NULL;
    if (!$view) {
      return 'No Content view on this site; nothing added.';
    }
    $id = 'meck_page_speed';
    $display = &$view->getDisplay('default');
    $options = &$display['display_options'];
    if (isset($options['fields'][$id])) {
      return 'The Content page already has the Speed column.';
    }
    $after = static function (array $items, mixed $value) use ($id): array {
      $keys = array_keys($items);
      $at = array_search('meck_page_status', $keys, TRUE);
      $at = $at === FALSE ? array_search('status', $keys, TRUE) : $at;
      $at = $at === FALSE ? max(0, count($items) - 1) : $at + 1;
      return array_slice($items, 0, $at, TRUE) + [$id => $value] + array_slice($items, $at, NULL, TRUE);
    };
    $options['fields'] = $after($options['fields'] ?? [], [
      'id' => $id, 'table' => 'node_field_data', 'field' => $id, 'relationship' => 'none', 'group_type' => 'group',
      'admin_label' => '', 'entity_type' => 'node', 'plugin_id' => 'meck_ai_quality_speed', 'label' => 'Speed',
      'exclude' => FALSE, 'element_class' => '', 'element_default_classes' => TRUE, 'empty' => '', 'hide_empty' => FALSE,
      'empty_zero' => FALSE, 'hide_alter_empty' => TRUE,
    ]);
    if (($options['style']['type'] ?? '') === 'table') {
      $options['style']['options']['columns'] = $after($options['style']['options']['columns'] ?? [], $id);
      $options['style']['options']['info'][$id] = ['sortable' => TRUE, 'default_sort_order' => 'asc', 'align' => '', 'separator' => '', 'empty_column' => FALSE, 'responsive' => ''];
    }
    $view->save();
    return 'Added the Speed column to the Content page.';
  }

}
