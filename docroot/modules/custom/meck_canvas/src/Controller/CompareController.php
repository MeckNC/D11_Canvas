<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Url;
use Drupal\meck_canvas\Form\TranslationReviewForm;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Compare two versions of a page (0.30.0, Mike, Dec. 20, 2026).
 *
 * Pick any two saved versions: the text that changed is listed (added,
 * removed, changed), and both versions are shown side by side.
 */
final class CompareController {

  public function title(NodeInterface $node): string {
    return (string) t('Compare versions: @title', ['@title' => $node->label()]);
  }

  public function page(NodeInterface $node, Request $request): array {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $langcode = $node->language()->getId();
    $ids = $storage->getQuery()->allRevisions()->accessCheck(FALSE)->condition('nid', $node->id())->sort('vid', 'DESC')->range(0, 60)->execute();
    $vids = array_keys($ids);
    if (count($vids) < 2) {
      return ['#markup' => '<p>' . t('This page has only one version so far.') . '</p>'];
    }
    $formatter = \Drupal::service('date.formatter');
    $options = [];
    foreach ($storage->loadMultipleRevisions($vids) as $vid => $revision) {
      $revision = $revision->hasTranslation($langcode) ? $revision->getTranslation($langcode) : $revision;
      $who = $revision->getRevisionUser() ? $revision->getRevisionUser()->getDisplayName() : '';
      $state = $revision->hasField('moderation_state') ? (string) $revision->get('moderation_state')->value : '';
      $options[$vid] = trim($formatter->format((int) $revision->getRevisionCreationTime(), 'custom', 'M j, Y g:i a') . ' · ' . $who . ($state !== '' ? ' · ' . $state : '') . ($revision->isDefaultRevision() ? ' · ' . t('live') : ''));
    }
    $left = (int) $request->query->get('left', $vids[1]);
    $right = (int) $request->query->get('right', $vids[0]);
    if (!isset($options[$left]) || !isset($options[$right])) {
      [$left, $right] = [$vids[1], $vids[0]];
    }

    $select = static function (string $name, int $value) use ($options): string {
      $html = '<select name="' . $name . '" id="meck-compare-' . $name . '">';
      foreach ($options as $vid => $label) {
        $html .= '<option value="' . $vid . '"' . ($vid === $value ? ' selected' : '') . '>' . Html::escape($label) . '</option>';
      }
      return $html . '</select>';
    };
    $build['pick'] = [
      '#markup' => '<form method="get" class="meck-compare__pick"><label for="meck-compare-left">' . t('Older') . '</label> ' . $select('left', $left)
        . ' <label for="meck-compare-right">' . t('Newer') . '</label> ' . $select('right', $right)
        . ' <button type="submit" class="button button--primary">' . t('Compare') . '</button></form>',
      '#allowed_tags' => ['form', 'label', 'select', 'option', 'button'],
    ];

    $a = $storage->loadRevision($left);
    $b = $storage->loadRevision($right);
    $a = $a->hasTranslation($langcode) ? $a->getTranslation($langcode) : $a;
    $b = $b->hasTranslation($langcode) ? $b->getTranslation($langcode) : $b;
    $rows = [];
    if (\Drupal::hasService('ai_translate.text_extractor')) {
      $pa = TranslationReviewForm::pieces($a);
      $pb = TranslationReviewForm::pieces($b);
      // 0.33.0: a tag between two words becomes a space ("one</p><p>two"
      // was "onetwo").
      $plain = static fn(string $s): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#</?(p|div|li|br|h[1-6]|tr|td|th|ul|ol|table|blockquote)\b[^>]*>#i', '$0 ', $s)), ENT_QUOTES | ENT_HTML5)));
      foreach (array_unique(array_merge(array_keys($pa), array_keys($pb))) as $key) {
        $old = isset($pa[$key]) ? $plain($pa[$key]['text']) : NULL;
        $new = isset($pb[$key]) ? $plain($pb[$key]['text']) : NULL;
        if ($old === $new) {
          continue;
        }
        $what = $old === NULL ? t('Added') : ($new === NULL ? t('Removed') : t('Changed'));
        $rows[] = [(string) $what, ['data' => ['#markup' => Html::escape((string) $old)]], ['data' => ['#markup' => Html::escape((string) $new)]]];
      }
    }
    if ($a->label() !== $b->label()) {
      array_unshift($rows, [(string) t('Title changed'), $a->label(), $b->label()]);
    }
    $build['changes'] = [
      '#type' => 'table',
      '#caption' => t('Text that changed'),
      '#header' => [t('Change'), t('Older'), t('Newer')],
      '#rows' => $rows,
      '#empty' => t('No text changed. Photos, layout or settings may have.'),
      '#attributes' => ['class' => ['meck-compare__changes']],
    ];
    $url = static fn(int $vid): string => Url::fromRoute('entity.node.revision', ['node' => $node->id(), 'node_revision' => $vid])->toString();
    $build['side'] = [
      '#markup' => '<div class="meck-compare__side"><figure><figcaption>' . t('Older') . ': ' . Html::escape($options[$left]) . '</figcaption><iframe title="' . t('Older version') . '" src="' . $url($left) . '" loading="lazy"></iframe></figure>'
        . '<figure><figcaption>' . t('Newer') . ': ' . Html::escape($options[$right]) . '</figcaption><iframe title="' . t('Newer version') . '" src="' . $url($right) . '" loading="lazy"></iframe></figure></div>',
      '#allowed_tags' => ['div', 'figure', 'figcaption', 'iframe'],
    ];
    $build['#attached']['library'][] = 'meck_canvas/content_tools';
    $build['#cache']['max-age'] = 0;
    return $build;
  }

}
