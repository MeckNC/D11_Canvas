<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks;

use Drupal\Core\Url;
use Drupal\meck_ai_core\Style;
use Drupal\meck_ai_quality\A11yChecker;
use Drupal\meck_ai_quality\LinkChecker;
use Drupal\meck_ai_quality\PageFetcher;
use Drupal\meck_canvas\ContentHealth;
use Drupal\node\NodeInterface;

/**
 * Decides whether a page passes. Code decides, AI never does.
 *
 * Accessibility: everything a program can tell for certain about WCAG 2.1 A
 * and AA in the page's content. Contrast, keyboard use and screen reader use
 * need a person, and nothing here says that a page meets WCAG as a whole.
 *
 * Editorial: placeholders, broken links, AP style that code can check, and
 * mistakes from the review that someone has put back.
 */
class Rules {

  /**
   * Found on a page without its header, menus and footer: not real there.
   */
  private const WHOLE_PAGE = ['page-h1', 'page-h1-multiple', 'html-lang', 'duplicate-id'];

  /**
   * Text that was never finished.
   */
  private const PLACEHOLDER = '~\[(?:Add|Insert|Enter|Your|TBD|TK|Placeholder|unclear)\b[^\[\]]{0,400}\]|\blorem ipsum\b|\bTKTK\b|\btest text\b~iu';

  /**
   * Text that comes with County templates and patterns, never replaced.
   *
   * A heading or paragraph that is only this. Keep in step with
   * \Drupal\meck_canvas\PatternBuilder and PageTemplates.
   */
  private const SAMPLE = '~^(?:replace this with .*|section heading|(?:left|right) heading|heading \d|page or program name|card \d title|question \d|action \d|link \d|main action|second action|the answer\.|ask visitors to act|a few sentences\.|a sentence about this item\.|one sentence about it\.|the main text of this section\.|the rest of the section\.|text for the (?:left|right) column\.|something visitors should know|closures, deadlines or changes\.|say what they get and what happens next, in a sentence or two\.|one or two sentences that say what visitors can do here\.|a short paragraph that stands out from the rest of the page\.)$~iu';

  private const MAX_LINKS = 100;

  public function __construct(
    private readonly PageFetcher $pages,
    private readonly A11yChecker $a11y,
    private readonly LinkChecker $links,
    private readonly Store $store,
  ) {}

  /**
   * The page as visitors would get it, also when it is not saved.
   */
  public function dom(NodeInterface $node): \DOMDocument {
    $copy = clone $node;
    // A version that is not the live one is never taken from the cache.
    $copy->isDefaultRevision(FALSE);
    return PageFetcher::dom($this->pages->render($copy));
  }

  /**
   * Checks a page.
   *
   * @param string $unreviewed
   *   Why the editorial review did not take place, or ''.
   * @param string[] $notes
   *   What the review asks the writer.
   *
   * @return array{accessibility: array, editorial: array}
   *   Each has "pass", "problems" (they stop the page) and "advice", as lists
   *   of [what, how].
   */
  public function check(NodeInterface $node, string $unreviewed = '', array $notes = []): array {
    $texts = Texts::of($node);
    $record = Style::isRecord($node->bundle());
    $english = str_starts_with($node->language()->getId(), 'en');
    $dom = $this->dom($node);
    $problems = ['accessibility' => [], 'editorial' => []];
    $advice = ['accessibility' => [], 'editorial' => []];

    $all = self::plain(implode(' ', array_column($texts, 'text')));
    $photos = Photos::find($node, $texts);
    foreach ($photos as $photo) {
      $media = \Drupal::entityTypeManager()->getStorage('media')->load($photo['media']);
      $problems['accessibility'][] = [
        'what' => sprintf('The photo "%s" has %s.', $media?->label() ?? $photo['media'], $photo['alt'] === '' ? 'no alt text' : 'alt text that ' . A11yChecker::poorAlt($photo['alt']) . ': "' . $photo['alt'] . '"'),
        'how' => 'Write alt text for this photo, or mark it decorative if the text next to it already says what it shows.',
      ];
    }
    foreach ($this->a11y->check($dom) as $f) {
      if (in_array($f['rule'], self::WHOLE_PAGE, TRUE)) {
        continue;
      }
      $severe = in_array($f['severity'], ['critical', 'serious'], TRUE);
      $line = ['what' => $f['evidence'], 'how' => ''];
      if ($f['rule'] === 'img-alt-poor') {
        // Photos of this page are above. Others come from lists of pages.
        if (!$photos) {
          $advice['accessibility'][] = $line;
        }
        continue;
      }
      // In official text, layout such as "(1)" belongs to the text.
      $own = !$record && self::own($f['target'], $all);
      if ($severe || ($f['severity'] === 'moderate' && $own)) {
        $problems['accessibility'][] = $line;
      }
      else {
        $advice['accessibility'][] = $line;
      }
    }

    foreach ($texts as $key => $row) {
      $plain = self::plain($row['text']);
      if (preg_match_all(self::PLACEHOLDER, $plain, $m)) {
        foreach (array_unique($m[0]) as $found) {
          $problems['editorial'][] = ['what' => 'Unfinished text: "' . mb_strimwidth($found, 0, 120, '…') . '"', 'how' => 'Replace it with the real text, or take it out.'];
        }
      }
      foreach (self::samples($row['text']) as $found) {
        $problems['editorial'][] = ['what' => 'Template text: "' . mb_strimwidth($found, 0, 120, '…') . '"', 'how' => 'Replace it with your own text, or take it out.'];
      }
      if ($record || !$english) {
        continue;
      }
      foreach (CodeFixes::ap($row['text'], static fn(): bool => TRUE)[1] as $fix) {
        $problems['editorial'][] = ['what' => 'Not AP style: "' . self::plain($fix['before']) . '"', 'how' => 'Write "' . self::plain($fix['after']) . '".'];
      }
      foreach ([...$this->store->putBack((int) $node->id(), $key, $row['text']), ...$this->store->reviewed($row['text'], $row['role']) ?? []] as $left) {
        $problems['editorial'][] = $left;
      }
    }
    if ($unreviewed !== '') {
      $problems['editorial'][] = ['what' => 'The spelling, grammar and style review could not be done: ' . $unreviewed, 'how' => 'There is nothing to correct on the page.'];
    }
    foreach ($this->broken($dom, $node) as $l) {
      $problems['editorial'][] = ['what' => sprintf('Broken link: "%s" (%s)', $l['text'] ?: $l['url'], $l['url']), 'how' => $l['replacement'] !== '' ? 'It moved to ' . $l['replacement'] . '.' : 'Correct the address or take the link out.'];
    }
    foreach ($notes as $note) {
      $advice['editorial'][] = ['what' => $note, 'how' => ''];
    }
    if (!$record && $english && class_exists(ContentHealth::class)) {
      $grade = ContentHealth::grade(self::plain(implode('. ', array_column(array_filter($texts, static fn(array $t): bool => $t['html']), 'text'))), 30);
      if ($grade !== NULL && $grade > 8) {
        $advice['editorial'][] = ['what' => sprintf('Reading grade %d. Aim for 8 or lower.', max(9, (int) round($grade))), 'how' => 'Shorter sentences help most.', 'grade' => max(9, (int) round($grade))];
      }
    }
    $out = [];
    foreach ($problems as $check => $lines) {
      $out[$check] = ['pass' => !$lines, 'problems' => self::unique($lines), 'advice' => self::unique($advice[$check])];
    }
    return $out;
  }

  /**
   * Headings and paragraphs that still say what the template said.
   *
   * @return string[]
   */
  public static function samples(string $text): array {
    $parts = preg_split('~</?(?:p|h[1-6]|li|td|th|div)\b[^>]*>|<br\s*/?>~i', $text) ?: [];
    return array_values(array_unique(array_filter(array_map(self::plain(...), $parts), static fn(string $part): bool => (bool) preg_match(self::SAMPLE, $part))));
  }

  /**
   * Links on the page that lead nowhere.
   */
  private function broken(\DOMDocument $dom, NodeInterface $node): array {
    $xpath = new \DOMXPath($dom);
    $page = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
    $out = [];
    $seen = [];
    foreach ($xpath->query('//main//a[@href]') as $a) {
      /** @var \DOMElement $a */
      $href = trim($a->getAttribute('href'));
      if (!LinkChecker::checkable($href) || isset($seen[$href])) {
        continue;
      }
      $seen[$href] = TRUE;
      if (count($seen) > self::MAX_LINKS) {
        break;
      }
      $r = $this->links->check($href, $page);
      // Only what is certainly gone. A site that is slow or keeps programs
      // out is not a broken link.
      if ($r['status'] === 'broken') {
        $out[] = ['url' => $r['url'], 'text' => mb_strimwidth(self::plain($a->textContent), 0, 80, '…'), 'replacement' => (string) $r['replacement']];
      }
    }
    return $out;
  }

  /**
   * Whether an element's words come from this page's own text.
   *
   * A list of other pages, or a component's fixed words, are not something
   * that this page's editor can change.
   */
  private static function own(string $target, string $all): bool {
    $words = rtrim(self::plain($target), "\u{2026}");
    return $words !== '' && mb_strpos($all, mb_substr($words, 0, 60)) !== FALSE;
  }

  public static function plain(string $html): string {
    // A tag cut off at the end is not text.
    $html = (string) preg_replace('~<[^<>]*$~', '', (string) preg_replace('~<(?=/?(?:p|li|ul|ol|h[1-6]|t[drh]|table|div|br|dt|dd)\b)~i', ' <', $html));
    return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
  }

  private static function unique(array $lines): array {
    return array_slice(array_values(array_combine(array_column($lines, 'what'), $lines)), 0, 40);
  }

}
