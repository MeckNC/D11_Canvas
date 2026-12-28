<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_canvas\TranslationFixes;
use Drupal\node\NodeInterface;

/**
 * Quick edit, for phones (0.30.0, Mike, Dec. 20, 2026).
 *
 * The page's title and text, one box per heading, paragraph block or
 * button, with "Publish" (for people who may publish) and "Save as draft".
 * No layout, photos or settings: those need Canvas. Tags and links must
 * stay as they are. Not offered while the page has Canvas changes that are
 * not published, so nothing is overwritten.
 */
final class QuickEditForm extends FormBase {

  public function getFormId(): string {
    return 'meck_canvas_quick_edit';
  }

  public function title(NodeInterface $node): string {
    return (string) $this->t('Quick edit: @title', ['@title' => $node->label()]);
  }

  private function pending(NodeInterface $node): bool {
    try {
      return !\Drupal::service(AutoSaveManager::class)->getAutoSaveEntity($node)->isEmpty();
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    $form_state->set('nid', (int) $node->id());
    $form['#attached']['library'][] = 'meck_canvas/content_tools';
    $form['#attributes']['class'][] = 'meck-quick-edit';
    if ($this->pending($node)) {
      $form['pending'] = ['#markup' => '<p class="messages messages--warning">' . $this->t('This page has changes in Canvas that are not published yet. <a href=":url">Open it in Canvas</a> to publish or undo them first, so nothing is overwritten.', [':url' => Url::fromUserInput('/canvas/editor/node/' . $node->id())->toString()]) . '</p>'];
      return $form;
    }
    if (!\Drupal::hasService('ai_translate.text_extractor')) {
      $form['none'] = ['#markup' => '<p>' . $this->t('Quick edit needs AI Translate, which reads the page text.') . '</p>'];
      return $form;
    }
    $form['intro'] = ['#markup' => '<p>' . $this->t('Change the words only. For layout, photos or settings, use Canvas. Keep the tags as they are in boxes that show them.') . '</p>'];
    $form['title'] = ['#type' => 'textfield', '#title' => $this->t('Title'), '#default_value' => $node->label(), '#required' => TRUE, '#maxlength' => 255];
    $form['pieces'] = ['#tree' => TRUE];
    $n = 0;
    foreach (TranslationReviewForm::pieces($node) as $key => $piece) {
      if ($piece['piece']['field_name'] === 'title') {
        continue;
      }
      $n++;
      $form['pieces'][$key] = [
        '#type' => 'textarea',
        '#title' => $this->label($node, $piece['piece'], $n),
        '#description' => $piece['html'] ? $this->t('This text has formatting: keep the tags in angle brackets (such as &lt;p&gt; and &lt;a href=…&gt;) as they are and change only the words between them.') : '',
        '#default_value' => $piece['text'],
        '#rows' => max(2, min(12, (int) ceil(mb_strlen($piece['text']) / 45))),
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['draft'] = ['#type' => 'submit', '#value' => $this->t('Save as draft'), '#name' => 'draft'];
    if ($this->currentUser()->hasPermission('publish auto-saves') || $this->currentUser()->hasPermission('administer nodes')) {
      $form['actions']['publish'] = ['#type' => 'submit', '#value' => $this->t('Publish'), '#name' => 'publish', '#button_type' => 'primary'];
    }
    return $form;
  }

  /**
   * A box's label (0.33.0): the part of the page and what the text is, such
   * as "Hero: Alt text", instead of "Text 5".
   */
  private function label(NodeInterface $node, array $piece, int $n): string {
    $parents = (array) ($piece['parents'] ?? []);
    $field = (string) ($piece['field_name'] ?? '');
    $names = [
      'title' => $this->t('Title'), 'heading' => $this->t('Heading'), 'text' => $this->t('Text'),
      'summary' => $this->t('Summary'), 'image_alt' => $this->t('Alt text'), 'label' => $this->t('Label'),
      'button_label' => $this->t('Button label'), 'primary_text' => $this->t('Button label'),
      'secondary_text' => $this->t('Second button label'), 'caption' => $this->t('Caption'),
      'description' => $this->t('Description'), 'body' => $this->t('Text'),
    ];
    $what = static function (string $name) use ($names): string {
      return (string) ($names[$name] ?? ucfirst(str_replace(['_', 'block:'], [' ', ''], $name)));
    };
    try {
      if ($node->hasField($field) && $node->get($field)->getFieldDefinition()->getType() === 'component_tree' && isset($parents[1])) {
        $item = $node->get($field)->get((int) $parents[1]);
        $component = $item ? $item->getComponent() : NULL;
        $part = $component ? (string) $component->label() : (string) $this->t('Part @n', ['@n' => $n]);
        $name = (string) end($parents);
        return $part . ': ' . $what(basename($name));
      }
      if ($node->hasField($field)) {
        return (string) $node->get($field)->getFieldDefinition()->getLabel();
      }
    }
    catch (\Throwable) {
      // Fall back to a number.
    }
    return (string) $this->t('Text @n', ['@n' => $n]);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('nid'));
    if (!$node instanceof NodeInterface) {
      return;
    }
    $pieces = TranslationReviewForm::pieces($node);
    foreach ((array) $form_state->getValue('pieces') as $key => $text) {
      if (isset($pieces[$key]) && $pieces[$key]['html'] && TranslationFixes::skeleton((string) $text) !== TranslationFixes::skeleton($pieces[$key]['text'])) {
        $form_state->setErrorByName("pieces][$key", $this->t('Keep the tags and links as they were.'));
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('nid'));
    if (!$node instanceof NodeInterface || $this->pending($node)) {
      return;
    }
    $edits = [];
    foreach ((array) $form_state->getValue('pieces') as $key => $text) {
      $edits[$key] = (string) $text;
    }
    $all = [];
    foreach (\Drupal::service('ai_translate.text_extractor')->extractTextMetadata($node) as $piece) {
      $id = $piece['field_name'] . '|' . implode('/', array_map('strval', (array) ($piece['parents'] ?? [])));
      $piece['translated'] = [];
      foreach ((array) ($piece['_columns'] ?? []) as $column) {
        $piece['translated'][$column] = $edits[$id . '|' . $column] ?? (string) ($piece[$column] ?? '');
      }
      $all[] = $piece;
    }
    \Drupal::service('ai_translate.text_extractor')->insertTextMetadata($node, $all);
    if (!$this->currentUser()->hasPermission(\Drupal\meck_canvas\Locks::PERMISSION)) {
      $original = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged($node->id());
      $changed = \Drupal\meck_canvas\Locks::changed($node, $original);
      if ($changed) {
        $this->messenger()->addError($this->t('Not saved: @parts locked by an administrator.', ['@parts' => implode(', ', $changed)]));
        $form_state->setRebuild();
        return;
      }
    }
    $node->setTitle(trim((string) $form_state->getValue('title')));
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Quick edit.');
    $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $node->setRevisionUserId((int) $this->currentUser()->id());
    $publish = ($form_state->getTriggeringElement()['#name'] ?? '') === 'publish';
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', $publish ? 'published' : 'draft');
    }
    elseif ($publish) {
      $node->setPublished();
    }
    $node->save();
    if ($publish && !empty($node->meckHeldBack)) {
      // Saved as "Ready to publish": the publishing checks come first.
      $form_state->setRedirect('meck_publish_checks.page', ['node' => $node->id()]);
      return;
    }
    $this->messenger()->addStatus($publish ? $this->t('Published.') : $this->t('Saved as a draft.'));
    $form_state->setRedirectUrl($node->toUrl());
  }

}
