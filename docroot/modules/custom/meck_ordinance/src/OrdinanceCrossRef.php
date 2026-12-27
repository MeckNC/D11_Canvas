<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance;

use Drupal\Component\Utility\Html;

/**
 * Turns plain-text references in section bodies into links, at render time.
 *
 * - "Section 7.200", "Sec. 7.200", "§ 7.200", "Sections 6.800 or 6.900",
 *   "Section 7.200.8" (links to 7.200) and "Article 7" link to the anchor on
 *   the same ordinance when that anchor exists.
 * - "Section 12.105 of the zoning ordinance" links to the published Ordinance
 *   with that title (at the anchor when it exists, else the page).
 *   "of this ordinance" and the ordinance's own title stay on the page.
 *   "of the General Statutes" and other unknown codes are left alone.
 * Policies work the same way.
 * - Another published ordinance's title written in Title Case, e.g.
 *   "Zoning Ordinance", links to that ordinance.
 * Text inside links, headings and table header cells is never changed.
 */
final class OrdinanceCrossRef {

  /**
   * Words allowed between "of the" and an ordinance title.
   */
  private const FILLER = '(?:(?:mecklenburg|county|charlotte-mecklenburg|applicable|current)\s+){0,3}';

  /**
   * Published ordinances: nid => [title, url, ids (anchor => TRUE)].
   */
  public static function index(): array {
    $idx = &drupal_static(__METHOD__);
    if ($idx === NULL) {
      $idx = [];
      $storage = \Drupal::entityTypeManager()->getStorage('node');
      $ids = $storage->getQuery()->accessCheck(FALSE)
        ->condition('type', DocumentType::ALL, 'IN')->condition('status', 1)->execute();
      foreach ($storage->loadMultiple($ids) as $node) {
        $idx[(int) $node->id()] = [
          'title' => trim((string) $node->label()),
          'url' => $node->toUrl()->toString(),
          'ids' => $node->hasField('field_ord_sections')
            ? array_fill_keys(array_column(OrdinanceMarkup::flatten($node->get('field_ord_sections')), 'id'), TRUE)
            : [],
        ];
      }
    }
    return $idx;
  }

  /**
   * Adds links to one body.
   *
   * @param string $html
   *   Filtered body HTML.
   * @param int $self
   *   The ordinance's own nid (0 when unsaved).
   * @param array $self_ids
   *   Anchor ids on this ordinance (id => TRUE).
   * @param string $self_title
   *   This ordinance's title.
   * @param array $count
   *   Counters, keys "same" and "other", incremented.
   */
  public static function link(string $html, int $self, array $self_ids, string $self_title, array &$count): string {
    if ($html === '' || !preg_match('/(Sec|Article|§|Ordinance|[A-Z][a-z]+ [A-Z])/u', $html)) {
      return $html;
    }
    $others = [];
    foreach (self::index() as $nid => $o) {
      if ($nid !== $self && $o['title'] !== '' && strcasecmp($o['title'], $self_title) !== 0) {
        $others[$nid] = $o;
      }
    }
    // Longest titles first so "Solid Waste Fee" beats "Solid Waste".
    uasort($others, static fn ($a, $b) => mb_strlen($b['title']) <=> mb_strlen($a['title']));

    $dom = Html::load($html);
    $xp = new \DOMXPath($dom);
    $nodes = $xp->query('//body//text()[not(ancestor::a or ancestor::caption or ancestor::th or ancestor::h1 or ancestor::h2 or ancestor::h3 or ancestor::h4 or ancestor::h5 or ancestor::h6)]');
    $changed = FALSE;
    foreach (iterator_to_array($nodes) as $text) {
      $t = $text->nodeValue;
      $spans = self::spans($t, $self, $self_ids, $self_title, $others);
      if (!$spans) {
        continue;
      }
      $frag = $dom->createDocumentFragment();
      $pos = 0;
      foreach ($spans as [$start, $len, $href, $kind]) {
        if ($start > $pos) {
          $frag->appendChild($dom->createTextNode(substr($t, $pos, $start - $pos)));
        }
        $a = $dom->createElement('a');
        $a->setAttribute('href', $href);
        $a->setAttribute('class', 'meck-ord__xref');
        $a->setAttribute('data-xref', $kind);
        $a->appendChild($dom->createTextNode(substr($t, $start, $len)));
        $frag->appendChild($a);
        $count[$kind] = ($count[$kind] ?? 0) + 1;
        $pos = $start + $len;
      }
      if ($pos < strlen($t)) {
        $frag->appendChild($dom->createTextNode(substr($t, $pos)));
      }
      $text->parentNode->replaceChild($frag, $text);
      $changed = TRUE;
    }
    return $changed ? Html::serialize($dom) : $html;
  }

  /**
   * Link spans in one text node: [byte start, byte length, href, kind].
   */
  private static function spans(string $t, int $self, array $self_ids, string $self_title, array $others): array {
    $spans = [];
    $re = '/(?<![\w.])(?:(?<kw>Sections?|Secs?\.|Articles?)\s+|(?<sym>§§?)\s*)(?<list>\d+(?:\.\d+){0,2}(?:\s*(?:,|;|\band\b|\bor\b|\bthrough\b|\bto\b|–)\s*(?:(?:Sections?|Secs?\.|§)\s*)?\d+(?:\.\d+){0,2})*)(?![\w-])/u';
    if (preg_match_all($re, $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
      foreach ($all as $m) {
        $mstart = $m[0][1];
        $mend = $mstart + strlen($m[0][0]);
        $article = isset($m['kw']) && $m['kw'][1] >= 0 && stripos($m['kw'][0], 'art') === 0;
        $target = self::target(substr($t, $mend, 160), $self, $self_title, $others);
        if ($target === FALSE) {
          continue;
        }
        preg_match_all('/\d+(?:\.\d+){0,2}/', $m['list'][0], $nums, PREG_OFFSET_CAPTURE);
        foreach ($nums[0] as $k => [$num, $off]) {
          $parts = explode('.', $num);
          // The exact number first ("Section 2" or "Section 2.1.3"), then the
          // section that it is in.
          $exact = $target === 0 ? array_values(array_filter([OrdinanceMarkup::anchor($num, ''), $article ? 'article-' . $num : ''], static fn($i) => isset($self_ids[$i]))) : [];
          if (count($parts) === 1 && !$article && !$exact) {
            continue;
          }
          $key = count($parts) === 1 ? $parts[0] . '.000' : $parts[0] . '.' . $parts[1];
          $id = $exact[0] ?? OrdinanceMarkup::anchor($key, '');
          $start = $k === 0 ? $mstart : $m['list'][1] + $off;
          $len = $m['list'][1] + $off + strlen($num) - $start;
          if ($target === 0) {
            if (isset($self_ids[$id])) {
              $spans[] = [$start, $len, '#' . $id, 'same'];
            }
          }
          else {
            $o = $others[$target];
            $spans[] = [$start, $len, $o['url'] . (isset($o['ids'][$id]) ? '#' . $id : ''), 'other'];
          }
        }
      }
    }
    // "Section IX", when this page has that section.
    if (preg_match_all('/\b(?:Sections?|Secs?\.?)\s+([IVXLC]{1,6})\b/iu', $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
      foreach ($all as $m) {
        $id = 'sec-' . strtolower($m[1][0]);
        if ($m[1][0] === strtoupper($m[1][0]) && isset($self_ids[$id]) && self::target(substr($t, $m[0][1] + strlen($m[0][0]), 160), $self, $self_title, $others) === 0) {
          $spans[] = [$m[0][1], strlen($m[0][0]), '#' . $id, 'same'];
        }
      }
    }
    // Other ordinances named in Title Case, outside the spans above.
    $names = [];
    foreach ($others as $nid => $o) {
      if (str_word_count($o['title']) >= 2) {
        $names[] = preg_quote($o['title'], '/');
      }
    }
    if ($names && preg_match_all('/(?<![\w])(?:Mecklenburg\s+County\s+|Mecklenburg\s+)?(' . implode('|', $names) . ')(?![\w])/u', $t, $tm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
      foreach ($tm as $m) {
        $start = $m[0][1];
        $len = strlen($m[0][0]);
        foreach ($spans as $s) {
          if ($start < $s[0] + $s[1] && $s[0] < $start + $len) {
            continue 2;
          }
        }
        foreach ($others as $o) {
          if ($o['title'] === $m[1][0]) {
            $spans[] = [$start, $len, $o['url'], 'other'];
            break;
          }
        }
      }
    }
    usort($spans, static fn ($a, $b) => $a[0] <=> $b[0]);
    return $spans;
  }

  /**
   * Which ordinance a reference points at, from the text after it.
   *
   * @return int|false
   *   0 for this ordinance, a nid for another one, FALSE for an unknown code.
   */
  private static function target(string $after, int $self, string $self_title, array $others): int|false {
    if (!preg_match('/^\s*,?\s*of\s+(?:the\s+)?/iu', $after, $of)) {
      return 0;
    }
    $rest = substr($after, strlen($of[0]));
    if (preg_match('/^(this|these|said)\b/iu', $rest)) {
      return 0;
    }
    $rest = (string) preg_replace('/^' . self::FILLER . '/iu', '', $rest);
    if ($self_title !== '' && stripos($rest, $self_title) === 0) {
      return 0;
    }
    foreach ($others as $nid => $o) {
      if (stripos($rest, $o['title']) === 0) {
        return $nid;
      }
    }
    // "of the General Statutes", "of the county zoning ordinance" with no
    // such ordinance published, etc.: not ours, leave it alone.
    if (preg_match('/^(?:[\w&\'-]+\s+){0,6}?(Statutes?|Code|Act|Ordinance|Regulations|Rules|Policy|Manual|Standards|Law|Constitution)\b/iu', $rest)) {
      return FALSE;
    }
    return 0;
  }

}
