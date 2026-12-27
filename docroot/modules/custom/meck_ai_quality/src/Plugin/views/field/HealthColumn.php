<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Plugin\views\field;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_quality\PageHealth;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\DependentWithRemovalPluginInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * The "Health" column on the Content page.
 *
 * A dot with Good, Fair, Poor or Not checked, linked to the details on the
 * page's Review tab, and what is wrong in words.
 */
#[ViewsField('meck_ai_quality_health')]
final class HealthColumn extends FieldPluginBase implements DependentWithRemovalPluginInterface {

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
  public function preRender(&$values) {
    $nids = array_filter(array_map(fn($row) => (int) $this->getEntity($row)?->id(), $values));
    $this->results = PageHealth::of(array_values($nids));
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $build = ['#cache' => ['max-age' => 0], '#attached' => ['library' => ['meck_ai_quality/speed']]];
    $nid = (int) $this->getEntity($values)?->id();
    ['level' => $level, 'why' => $why] = $this->results[$nid] ?? ['level' => PageHealth::UNKNOWN, 'why' => []];
    if ($level === PageHealth::UNKNOWN) {
      return $build + ['#plain_text' => PageHealth::label($level)];
    }
    $build['dot'] = ['#type' => 'html_tag', '#tag' => 'span', '#value' => '', '#attributes' => ['class' => ['meck-speed-dot', "meck-speed-dot--$level"], 'aria-hidden' => 'true']];
    $url = \Drupal::moduleHandler()->moduleExists('meck_canvas') ? Url::fromRoute('meck_canvas.review', ['node' => $nid], ['fragment' => 'page-health']) : NULL;
    $build['words'] = $url?->access() ? ['#type' => 'link', '#title' => PageHealth::label($level), '#url' => $url] : ['#plain_text' => PageHealth::label($level)];
    if ($why) {
      $build['why'] = ['#theme' => 'item_list', '#items' => $why, '#attributes' => ['class' => ['meck-health-why']]];
    }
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
    $id = 'meck_page_health';
    $display = &$view->getDisplay('default');
    $options = &$display['display_options'];
    if (isset($options['fields'][$id])) {
      return 'The Content page already has the Health column.';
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
      'admin_label' => '', 'entity_type' => 'node', 'plugin_id' => 'meck_ai_quality_health', 'label' => 'Health',
      'exclude' => FALSE, 'element_class' => '', 'element_default_classes' => TRUE, 'empty' => '', 'hide_empty' => FALSE,
      'empty_zero' => FALSE, 'hide_alter_empty' => TRUE,
    ]);
    if (($options['style']['type'] ?? '') === 'table') {
      $options['style']['options']['columns'] = $after($options['style']['options']['columns'] ?? [], $id);
      $options['style']['options']['info'][$id] = ['sortable' => FALSE, 'default_sort_order' => 'asc', 'align' => '', 'separator' => '', 'empty_column' => FALSE, 'responsive' => ''];
    }
    $view->save();
    return 'Added the Health column to the Content page.';
  }

}
