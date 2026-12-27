<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_ordinance\DocumentType;
use Drupal\meck_ordinance\OrdinanceCrossRef;
use Drupal\meck_ordinance\OrdinanceMarkup;
use Drupal\meck_ordinance\OrdinancePlainWords;

/**
 * The one-page ordinance layout (approved Option 1).
 *
 * Title (H1, when the setting is on), summary, In plain words box, Official
 * version notice, sticky Contents with the current location, a phone
 * Contents bar pinned to the top that opens Contents as a panel, Filter
 * within this ordinance, Print, articles (H2), sections (H3) and subsections
 * (H4) with Copy link buttons, history notes and a Back to top link after
 * each article. References such as "Section 7.200" become links
 * (OrdinanceCrossRef).
 */
#[FieldFormatter(
  id: 'meck_ordinance_layout',
  label: new TranslatableMarkup('Ordinance page layout'),
  field_types: ['meck_ordinance_section'],
)]
final class OrdinanceLayoutFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public function view(FieldItemListInterface $items, $langcode = NULL): array {
    // Render even with no sections, so the summary and notice still show.
    $elements = $this->viewElements($items, $langcode ?? '');
    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $entity = $items->getEntity();
    $config = \Drupal::config('meck_ordinance.settings');
    $type = $entity->bundle();
    $title = (string) $entity->label();

    $get = static function (string $field) use ($entity): string {
      return ($entity->hasField($field) && !$entity->get($field)->isEmpty()) ? trim((string) $entity->get($field)->value) : '';
    };
    $note = $get('field_ord_official_note');
    if ($note === '') {
      $note = trim((string) $config->get(DocumentType::noteKey($type)));
    }

    // Build the article > section > subsection tree from the flat list.
    $flat = OrdinanceMarkup::flatten($items);
    $ids = array_fill_keys(array_column($flat, 'id'), TRUE);
    $self = (int) $entity->id();
    $xref = ['same' => 0, 'other' => 0];
    $tree = $attached = [];
    $cache = (new CacheableMetadata())->addCacheTags(['config:meck_ordinance.settings', 'node_list:ordinance', 'node_list:policy']);
    $a = $s = NULL;
    foreach ($flat as $row) {
      $level = $row['level'];
      $context = trim(OrdinanceMarkup::label($level, $row['number'], $type) . ' ' . $row['heading']);
      $body = OrdinanceCrossRef::link(OrdinanceMarkup::render($row['body'], $context, $self . ':' . $row['id'], $cache, $attached), $self, $ids, $title, $xref);
      $node = [
        'id' => $row['id'],
        'level' => $level,
        'number' => $row['number'],
        'label' => OrdinanceMarkup::label($level, $row['number'], $type),
        'heading' => $row['heading'],
        'body' => Markup::create($body),
        'history' => array_values(array_filter(array_map('trim', preg_split('/\R/', $row['history']) ?: []), 'strlen')),
        'children' => [],
      ];
      if ($level === 'article' || $a === NULL) {
        if ($level !== 'article') {
          // Content before the first article: a section at the top level.
          $node['level'] = 'article';
          $node['label'] = OrdinanceMarkup::label('article', $row['number'], $type);
        }
        $tree[] = $node;
        $a = array_key_last($tree);
        $s = NULL;
      }
      elseif ($level === 'subsection' && $s !== NULL) {
        $tree[$a]['children'][$s]['children'][] = $node;
      }
      else {
        $node['level'] = 'section';
        $tree[$a]['children'][] = $node;
        $s = array_key_last($tree[$a]['children']);
      }
    }
    // Section regions must have unique names (WCAG landmark-unique): when two
    // chapters both have "Part 1 Purpose", name those by their chapter too.
    $names = [];
    foreach ($tree as $art) {
      foreach ($art['children'] as $sec) {
        $key = mb_strtolower($sec['label'] . ' ' . $sec['heading']);
        $names[$key] = ($names[$key] ?? 0) + 1;
      }
    }
    foreach ($tree as $ai => $art) {
      foreach ($art['children'] as $si => $sec) {
        $tree[$ai]['children'][$si]['dup'] = $names[mb_strtolower($sec['label'] . ' ' . $sec['heading'])] > 1;
      }
    }
    $plain = $entity->hasField('field_ord_plain') ? OrdinancePlainWords::points((string) $entity->get('field_ord_plain')->value) : [];
    // Filter units: the smallest numbered parts (subsections, else
    // sections, else the article itself).
    $units = 0;
    $word = '';
    foreach ($tree as $art) {
      foreach ($art['children'] as $sec) {
        $units += $sec['children'] ? count($sec['children']) : 1;
      }
      $units += $art['children'] ? 0 : 1;
      // "12 sections in 4 articles", only when it has articles or chapters.
      $word = stripos($art['label'], 'chapter ') === 0 ? 'chapter' : ($word === '' && stripos($art['label'], 'article ') === 0 ? 'article' : $word);
    }

    $build = [
      '#theme' => 'meck_ordinance_page',
      '#words' => DocumentType::words($type),
      '#title' => $title,
      '#show_title' => (bool) $config->get('show_title'),
      '#summary' => $get('field_ord_summary'),
      '#reference' => $get('field_ord_number'),
      '#official_note' => $note,
      '#plain' => $plain,
      '#plain_grade' => ($plain && $self) ? [
        '#lazy_builder' => [OrdinancePlainWords::class . '::gradeNote', [$self]],
        '#create_placeholder' => TRUE,
      ] : [],
      '#xref_count' => $xref,
      '#articles' => $tree,
      '#unit_count' => $units,
      '#article_count' => count($tree),
      '#attached' => array_merge_recursive($attached, [
        'library' => ['meck_ordinance/ordinance'],
        'drupalSettings' => ['meckOrdinance' => ['units' => $units, 'articles' => count($tree), 'unitWord' => $word]],
      ]),
    ];
    // Cross-reference links depend on which documents are published.
    $cache->applyTo($build);
    return [$build];
  }

}
