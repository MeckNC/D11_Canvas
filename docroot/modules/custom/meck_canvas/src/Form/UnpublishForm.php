<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Drupal\node\NodeInterface;

/**
 * Takes a published page down, in every language (0.38.0).
 */
final class UnpublishForm extends ConfirmFormBase {

  private ?NodeInterface $node = NULL;

  public function getFormId(): string {
    return 'meck_canvas_unpublish';
  }

  public static function access(AccountInterface $account, NodeInterface $node): AccessResultInterface {
    return AccessResult::allowedIf(\Drupal::service('meck_canvas.unpublisher')->allowed($node, $account))
      ->addCacheableDependency($node)->cachePerPermissions()->cachePerUser();
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    $this->node = $node?->getUntranslated();
    $form = parent::buildForm($form, $form_state);
    $links = ContentHealth::linksTo($this->node);
    $count = count($links['pages']) + count($links['menus']);
    if ($count) {
      $form['links'] = [
        '#markup' => '<p>' . $this->formatPlural($count, '1 page or menu link on this site points here and will stop working. The Review tab lists it.', '@count pages or menu links on this site point here and will stop working. The Review tab lists them.') . '</p>',
        '#weight' => 1,
      ];
    }
    $form['actions']['#weight'] = 10;
    return $form;
  }

  public function getQuestion(): TranslatableMarkup {
    return $this->t('Unpublish "@title"?', ['@title' => $this->node?->label()]);
  }

  public function getDescription(): TranslatableMarkup {
    return $this->t('Visitors will no longer see this page (now live in: @languages). Nothing is deleted. To bring it back, edit the page and change it to Published.', [
      '@languages' => implode(', ', \Drupal::service('meck_canvas.unpublisher')->live($this->node)),
    ]);
  }

  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Unpublish');
  }

  public function getCancelUrl(): Url {
    return $this->node->toUrl();
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $done = \Drupal::service('meck_canvas.unpublisher')->unpublish($this->node);
    $this->messenger()->addStatus($this->t('"@title" is unpublished (@languages).', ['@title' => $this->node->label(), '@languages' => implode(', ', $done)]));
    $form_state->setRedirectUrl($this->node->toUrl());
  }

}
