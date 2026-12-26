<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\views\field;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Drupal\node\NodeInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\DependentWithRemovalPluginInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * The "Page status" column on the Content page (0.37.0).
 *
 * A dot and words for the most urgent problem on Content review, linked to
 * the page's Review tab, or "Good". The words say what the color says.
 */
#[ViewsField('meck_canvas_page_status')]
final class PageStatus extends FieldPluginBase implements DependentWithRemovalPluginInterface {

  /**
   * Problems shown in red; the others are amber.
   */
  private const URGENT = ['overdue', 'broken', 'dated', 'duplicate', 'noowner'];

  /**
   * ContentHealth::pages(), read once per view.
   */
  private ?array $pages = NULL;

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
    // Nothing to add: the problems are read in render().
    $this->ensureMyTable();
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $build = ['#cache' => ['max-age' => 0], '#attached' => ['library' => ['meck_canvas/content_tools']]];
    $node = $this->getEntity($values);
    if (!$node instanceof NodeInterface) {
      return $build;
    }
    $this->pages ??= ContentHealth::pages();
    $page = $this->pages[(int) $node->id()] ?? NULL;
    if (!$page) {
      // Not published: nothing to keep up yet.
      return $build + ['#plain_text' => '–'];
    }
    $reason = $page['reasons'][0] ?? '';
    $level = match (TRUE) {
      $reason === '' => 'good',
      in_array($reason, self::URGENT, TRUE) => 'urgent',
      default => 'soon',
    };
    $labels = ContentHealth::reasonLabels($page);
    $words = $reason === '' ? $this->t('Good') : array_shift($labels);
    $build['dot'] = ['#type' => 'html_tag', '#tag' => 'span', '#value' => '', '#attributes' => ['class' => ['meck-status-dot', "meck-status-dot--$level"], 'aria-hidden' => 'true']];
    $url = Url::fromRoute('meck_canvas.review', ['node' => $node->id()]);
    $build['words'] = $reason !== '' && $url->access()
      ? ['#type' => 'link', '#title' => $words, '#url' => $url]
      : ['#plain_text' => (string) $words];
    if ($labels) {
      $build['more'] = ['#theme' => 'item_list', '#items' => array_values($labels), '#attributes' => ['class' => ['meck-review-why']]];
    }
    return $build;
  }

  /**
   * {@inheritdoc}
   *
   * The column goes, not the whole Content page, if this module does.
   */
  public function onDependencyRemoval(array $dependencies) {
    return in_array('meck_canvas', $dependencies['module'] ?? [], TRUE);
  }

  /**
   * Adds the column to this site's Content page. Safe to run again.
   */
  public static function addColumn(): string {
    $view = \Drupal::entityTypeManager()->hasDefinition('view') ? \Drupal::entityTypeManager()->getStorage('view')->load('content') : NULL;
    if (!$view) {
      return 'No Content view on this site; nothing added.';
    }
    $id = 'meck_page_status';
    $display = &$view->getDisplay('default');
    $options = &$display['display_options'];
    if (isset($options['fields'][$id])) {
      return 'The Content page already has the Page status column.';
    }
    $field = [
      'id' => $id, 'table' => 'node_field_data', 'field' => $id, 'relationship' => 'none', 'group_type' => 'group',
      'admin_label' => '', 'entity_type' => 'node', 'plugin_id' => 'meck_canvas_page_status', 'label' => 'Page status',
      'exclude' => FALSE, 'element_class' => '', 'element_default_classes' => TRUE, 'empty' => '', 'hide_empty' => FALSE,
      'empty_zero' => FALSE, 'hide_alter_empty' => TRUE,
    ];
    $after = static function (array $items, mixed $value) use ($id): array {
      $at = array_search('status', array_keys($items), TRUE);
      $at = $at === FALSE ? max(0, count($items) - 1) : $at + 1;
      return array_slice($items, 0, $at, TRUE) + [$id => $value] + array_slice($items, $at, NULL, TRUE);
    };
    $options['fields'] = $after($options['fields'] ?? [], $field);
    if (($options['style']['type'] ?? '') === 'table') {
      $options['style']['options']['columns'] = $after($options['style']['options']['columns'] ?? [], $id);
      $options['style']['options']['info'][$id] = ['sortable' => FALSE, 'default_sort_order' => 'asc', 'align' => '', 'separator' => '', 'empty_column' => FALSE, 'responsive' => ''];
    }
    $view->save();
    return 'Added the Page status column to the Content page.';
  }

}
