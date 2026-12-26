<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Upkeep;
use Drupal\node\NodeInterface;

/**
 * Two pages that repeat each other, side by side (A08, 0.37.0).
 *
 * People do the merge: copy what is worth keeping into one page and
 * unpublish the other. Then this form sends the old page's visitors to the
 * page that was kept.
 */
final class MergeForm extends FormBase {

  public function getFormId(): string {
    return 'meck_canvas_merge';
  }

  /**
   * Both pages must be the person's to edit, and different.
   */
  public static function access(AccountInterface $account, NodeInterface $node, NodeInterface $other): AccessResultInterface {
    return AccessResult::allowedIf($node->id() !== $other->id())->andIf($other->access('update', $account, TRUE));
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL, ?NodeInterface $other = NULL): array {
    $form_state->set('nids', [(int) $node->id(), (int) $other->id()]);
    $form['#attached']['library'][] = 'meck_canvas/content_tools';
    $form['intro'] = ['#markup' => '<p>' . $this->t('Decide which page to keep. Copy anything worth saving into it, then unpublish the other page. After that, come back here to send its visitors to the page you kept.') . '</p>'];
    $note = Upkeep::pairs()[(int) $node->id()][(int) $other->id()]['note'] ?? '';
    if ($note !== '') {
      $form['note'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('How they differ, according to AI: @note', ['@note' => $note])];
    }
    $form['pages'] = ['#type' => 'container', '#attributes' => ['class' => ['meck-compare__side']]];
    foreach (['one' => $node, 'two' => $other] as $key => $page) {
      $form['pages'][$key] = [
        '#type' => 'container',
        'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $page->label()],
        'status' => ['#type' => 'html_tag', '#tag' => 'p', '#value' => $page->isPublished() ? $this->t('Published') : $this->t('Not published')],
        'links' => ['#theme' => 'item_list', '#items' => [
          ['#type' => 'link', '#title' => $this->t('View @title', ['@title' => $page->label()]), '#url' => $page->toUrl()],
          ['#type' => 'link', '#title' => $this->t('Edit @title', ['@title' => $page->label()]), '#url' => $page->toUrl('edit-form')],
        ]],
        'text' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['meck-merge__text'], 'tabindex' => '0', 'role' => 'region', 'aria-label' => $this->t('Text of @title', ['@title' => $page->label()])],
          '#value' => ContentHealth::text($page) ?: $this->t('The text of this page could not be read.'),
        ],
      ];
    }
    $from = $this->unpublished($node, $other);
    if ($from && \Drupal::moduleHandler()->moduleExists('redirect')) {
      $to = $from->id() === $node->id() ? $other : $node;
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['redirect'] = [
        '#type' => 'submit',
        '#value' => $this->t('Send visitors from "@from" to "@to"', ['@from' => $from->label(), '@to' => $to->label()]),
        '#button_type' => 'primary',
      ];
    }
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $nodes = \Drupal::entityTypeManager()->getStorage('node')->loadMultiple($form_state->get('nids'));
    [$node, $other] = array_values($nodes);
    $from = $this->unpublished($node, $other);
    if (!$from) {
      $this->messenger()->addError($this->t('Unpublish one of the pages first.'));
      return;
    }
    $to = $from->id() === $node->id() ? $other : $node;
    $alias = \Drupal::service('path_alias.manager')->getAliasByPath('/node/' . $from->id(), $from->language()->getId());
    $storage = \Drupal::entityTypeManager()->getStorage('redirect');
    foreach (array_unique([ltrim($alias, '/'), 'node/' . $from->id()]) as $source) {
      if (!\Drupal::service('redirect.repository')->findBySourcePath($source)) {
        $storage->create(['redirect_source' => ['path' => $source], 'redirect_redirect' => ['uri' => 'internal:/node/' . $to->id()], 'status_code' => 301, 'language' => 'und'])->save();
      }
    }
    $this->messenger()->addStatus($this->t('Visitors to "@from" now go to "@to".', ['@from' => $from->label(), '@to' => $to->label()]));
    $form_state->setRedirectUrl(Url::fromRoute('entity.node.canonical', ['node' => $to->id()]));
  }

  /**
   * The one page of the two that is not published, or NULL.
   */
  private function unpublished(NodeInterface $a, NodeInterface $b): ?NodeInterface {
    return $a->isPublished() === $b->isPublished() ? NULL : ($a->isPublished() ? $b : $a);
  }

}
