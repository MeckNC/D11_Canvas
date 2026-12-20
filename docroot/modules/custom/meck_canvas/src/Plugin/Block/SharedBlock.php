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
 * Places a reusable custom block (Seal › Blocks), such as office hours, a
 * contact card or a holiday notice. Edit it once and every page that shows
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
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('reusable', TRUE)->sort('info')->execute();
    $out = [];
    foreach ($storage->loadMultiple($ids) as $block) {
      $out[$block->uuid()] = (string) $block->label() . ' (' . $block->bundle() . ')';
    }
    return $out;
  }

  private function item(): ?BlockContentInterface {
    $uuid = (string) ($this->configuration['item'] ?? '');
    if ($uuid === '') {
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
        . $this->t('<a href=":url" target="_blank">Manage shared items</a> (opens in a new tab).', [':url' => Url::fromRoute('entity.block_content.collection')->toString()]),
    ];
    if (!$options) {
      $form['item']['#description'] = $this->t('No shared items yet. <a href=":url" target="_blank">Add one under Blocks</a> (opens in a new tab), then come back.', [':url' => Url::fromRoute('entity.block_content.collection')->toString()]);
    }
    return $form;
  }

  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['item'] = (string) $form_state->getValue('item');
  }

  protected function blockAccess(AccountInterface $account): AccessResult {
    return AccessResult::allowed();
  }

  public function build(): array {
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
    $block = $this->item();
    return Cache::mergeTags(parent::getCacheTags(), $block ? $block->getCacheTags() : ['block_content_list']);
  }

  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['languages:language_interface']);
  }

}
