<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Block;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Shared content (meck_canvas 0.30.0, Mike, Dec. 20, 2026).
 *
 * Places a shared component (Seal › Shared content, 0.31.0: office hours,
 * contact info, office location and other Meck components set up once) or
 * a reusable custom block (Seal › Blocks). Edit it once and every page that shows
 * it changes; Meck Global Content's shared blocks work the same way on
 * every site. Shown in the page's language when the block is translated.
 */
#[Block(
  id: 'meck_shared_block',
  admin_label: new TranslatableMarkup('Shared content'),
  category: new TranslatableMarkup('Mecklenburg Components'),
)]
class SharedBlock extends BlockBase {

  public function defaultConfiguration(): array {
    return ['item' => ''];
  }

  /**
   * The reusable blocks: uuid => label.
   *
   * @return array<string, string>
   */
  private function options(): array {
    $out = [];
    // 0.31.0: shared components (Seal › Shared content) first.
    foreach (\Drupal::entityTypeManager()->getStorage('meck_shared_item')->loadMultiple() as $item) {
      $out['item:' . $item->id()] = (string) $item->label();
    }
    asort($out);
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('reusable', TRUE)->sort('info')->execute();
    foreach ($storage->loadMultiple($ids) as $block) {
      $out[$block->uuid()] = (string) $block->label() . ' (' . $block->bundle() . ')';
    }
    return $out;
  }

  private function item(): ?BlockContentInterface {
    $uuid = (string) ($this->configuration['item'] ?? '');
    if ($uuid === '' || str_starts_with($uuid, 'item:')) {
      return NULL;
    }
    $found = \Drupal::entityTypeManager()->getStorage('block_content')->loadByProperties(['uuid' => $uuid]);
    $block = reset($found);
    return $block instanceof BlockContentInterface ? $block : NULL;
  }

  public function blockForm($form, FormStateInterface $form_state): array {
    $options = $this->options();
    $form['item'] = [
      '#type' => 'select',
      '#title' => $this->t('Shared item'),
      '#options' => $options,
      '#empty_option' => $this->t('- Choose -'),
      '#default_value' => $this->configuration['item'],
      '#description' => $this->t('Changes to a shared item show on every page that uses it.') . ' '
        . $this->t('Manage <a href=":shared" target="_blank">shared components</a> or <a href=":url" target="_blank">reusable blocks</a> (each opens in a new tab).', [':shared' => Url::fromRoute('entity.meck_shared_item.collection')->toString(), ':url' => Url::fromRoute('entity.block_content.collection')->toString()]),
    ];
    if (!$options) {
      $form['item']['#description'] = $this->t('No shared items yet. <a href=":shared" target="_blank">Add a shared component</a> (opens in a new tab), then come back.', [':shared' => Url::fromRoute('entity.meck_shared_item.add_form')->toString()]);
    }
    return $form;
  }

  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['item'] = (string) $form_state->getValue('item');
  }

  protected function blockAccess(AccountInterface $account): AccessResult {
    return AccessResult::allowed();
  }

  /**
   * The shared component (0.31.0), or NULL.
   */
  private function shared(): ?\Drupal\meck_canvas\Entity\SharedItem {
    $value = (string) ($this->configuration['item'] ?? '');
    if (!str_starts_with($value, 'item:')) {
      return NULL;
    }
    $item = \Drupal::entityTypeManager()->getStorage('meck_shared_item')->load(substr($value, 5));
    return $item instanceof \Drupal\meck_canvas\Entity\SharedItem ? $item : NULL;
  }

  public function build(): array {
    if ($shared = $this->shared()) {
      $plugin = $shared->block();
      if (!$plugin || !$plugin->access(\Drupal::currentUser())) {
        return [];
      }
      $build = $plugin->build();
      \Drupal\Core\Cache\CacheableMetadata::createFromRenderArray($build)
        ->addCacheableDependency($shared)
        ->addCacheableDependency($plugin)
        ->applyTo($build);
      return $build;
    }
    $block = $this->item();
    if (!$block) {
      return [];
    }
    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();
    if ($block->isTranslatable() && $block->hasTranslation($langcode)) {
      $block = $block->getTranslation($langcode);
    }
    return \Drupal::entityTypeManager()->getViewBuilder('block_content')->view($block, 'full');
  }

  public function getCacheTags(): array {
    if ($shared = $this->shared()) {
      return Cache::mergeTags(parent::getCacheTags(), $shared->getCacheTags());
    }
    $block = $this->item();
    return Cache::mergeTags(parent::getCacheTags(), $block ? $block->getCacheTags() : ['block_content_list']);
  }

  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['languages:language_interface']);
  }

}
