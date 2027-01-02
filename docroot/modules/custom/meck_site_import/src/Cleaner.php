<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\Component\Utility\Html;

/**
 * Turns the HTML of an old text block into plain, clean parts.
 *
 * No old classes, styles or scripts (Mike's rule, Jan. 1, 2027). Videos, maps,
 * tables, forms and pictures become parts of their own.
 */
final class Cleaner {

  private const KEEP = ['p', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'a', 'strong', 'em', 'br', 'blockquote', 'sup', 'sub', 'hr', 'dl', 'dt', 'dd', 'abbr', 'cite', 'code', 'pre', 'drupal-media', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'];
  private const RENAME = ['b' => 'strong', 'i' => 'em', 'h1' => 'h2'];
  private const BLOCKS = ['p', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'hr', 'dl', 'pre', 'table', 'drupal-media'];
  private const ATTRIBUTES = [
    'a' => ['href', 'target', 'aria-label'],
    'ol' => ['start', 'type'],
    'th' => ['colspan', 'rowspan', 'scope'],
    'td' => ['colspan', 'rowspan'],
    'abbr' => ['title'],
    'drupal-media' => ['data-entity-type', 'data-entity-uuid', 'alt'],
  ];

  /**
   * What a person should know about.
   *
   * @var string[]
   */
  public array $notes = [];

  /**
   * Places that links go to, found in empty spots.
   *
   * @var string[]
   */
  public array $loose = [];

  /**
   * Whether headings made from bold lines are marked with data-made.
   */
  public bool $mark = FALSE;

  /**
   * Whether a bold line right above a list is a heading.
   */
  public bool $labels = FALSE;

  /**
   * What the words are about, such as an accordion panel's title.
   */
  public string $about = '';

  /**
   * Whether wording can change: AP dates, and bold lines that are headings.
   *
   * Never in official text.
   */
  public bool $plain = FALSE;

  public function __construct(private readonly Source $source) {}

  /**
   * The parts of a text block, in order.
   *
   * @return array<int, array{type: string}>
   *   "html" (html), "video" (url, title), "map" (src, title), "form" (id),
   *   "table" (data), "frame" (src), "script" (code).
   */
  public function parts(string $html, bool $tables_apart = TRUE): array {
    $this->loose = [];
    $dom = Html::load($html);
    $xp = new \DOMXPath($dom);
    foreach (iterator_to_array($xp->query('//comment()|//style|//noscript|//svg|//link|//meta')) as $n) {
      $n->parentNode?->removeChild($n);
    }
    // The live pages' old CSS puts the dollar sign in front of these numbers.
    foreach ($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " dollars ")]') as $n) {
      if (preg_match('/^[\s\x{00A0}]*\d[\d,.]*/u', $n->textContent)) {
        // The pattern above says that there is one with a digit.
        $texts = iterator_to_array($xp->query('.//text()', $n));
        $first = array_values(array_filter($texts, static fn(\DOMNode $t): bool => (bool) preg_match('/\d/', $t->nodeValue)))[0];
        $first->nodeValue = '$' . preg_replace('/^[\s\x{00A0}]+/u', '', $first->nodeValue);
      }
    }
    $apart = [];
    foreach (iterator_to_array($xp->query('//iframe|//script')) as $n) {
      $part = $n->nodeName === 'iframe' ? $this->frame($n) : $this->script($n);
      if ($part === NULL) {
        $n->parentNode->removeChild($n);
        continue;
      }
      $apart[] = $part;
      $this->liftOut($dom, $n, 'x-part', (string) array_key_last($apart));
    }
    // White words on a white page only hold a place for a link to land on.
    foreach (iterator_to_array($xp->query('//*[@style]')) as $n) {
      if (preg_match('/(?:^|;)\s*color\s*:\s*(#fff(?:fff)?\b|white\b|rgb\(\s*255\s*,\s*255\s*,\s*255\s*\)|hsl\(\s*0\s*,\s*0%\s*,\s*100%\s*\))/i', $n->getAttribute('style')) && !preg_match('/background/i', $n->getAttribute('style'))) {
        $words = trim((string) preg_replace('/\s+/u', ' ', $n->textContent));
        if (preg_match('/[\p{L}\p{N}]/u', $words)) {
          $this->notes[] = "White words that visitors could not see were left out: \"$words\"";
        }
        while ($n->firstChild) {
          $n->removeChild($n->firstChild);
        }
      }
    }
    foreach (iterator_to_array($xp->query('//img')) as $n) {
      $this->picture($dom, $n);
    }
    foreach (iterator_to_array($xp->query('//drupal-media|//drupal-entity')) as $n) {
      if ($this->source->media($n->getAttribute('data-entity-uuid'))) {
        $this->liftOut($dom, $n, 'drupal-media');
      }
    }
    $body = $dom->getElementsByTagName('body')->item(0);
    $this->clean($dom, $body);
    $this->paragraphs($dom, $body);
    $this->typedBullets($dom, $xp);
    $this->lists($xp);
    if ($this->labels) {
      $this->labels($dom, $xp);
    }
    if ($this->plain) {
      $this->boldLines($dom, $xp);
      foreach ($xp->query('//body//text()') as $n) {
        $n->nodeValue = self::apDates($n->nodeValue);
      }
    }
    $out = [];
    $buffer = '';
    $flush = static function () use (&$out, &$buffer): void {
      $buffer = trim((string) preg_replace('/[ \t\r\n]+/', ' ', $buffer));
      $buffer = (string) preg_replace('~> <(/?(?:p|h[2-6]|ul|ol|li|blockquote|hr|dl|dt|dd|table|thead|tbody|tr|td|th)\b)~', '><$1', $buffer);
      // Bold that stops and starts again is one run of bold.
      $buffer = (string) preg_replace('~</strong>((?:\s|&nbsp;|\x{00A0})*)<strong>~u', '$1', $buffer);
      if ($buffer !== '') {
        $out[] = ['type' => 'html', 'html' => $buffer];
      }
      $buffer = '';
    };
    foreach (iterator_to_array($body->childNodes) as $n) {
      if ($n->nodeName === 'x-part') {
        $flush();
        $out[] = $apart[(int) $n->getAttribute('n')];
      }
      elseif ($n->nodeName === 'table' && $tables_apart) {
        $title = $this->titleRow($xp, $n);
        $data = $this->table($xp, $n);
        if (!$data) {
          $buffer .= ($title !== '' ? "<h3>$title</h3>" : '') . $dom->saveHTML($n);
          continue;
        }
        $flush();
        $out[] = ['type' => 'table', 'data' => $data, 'title' => $title];
      }
      else {
        $buffer .= $dom->saveHTML($n);
      }
    }
    $flush();
    return $out;
  }

  /**
   * Makes lines that start with a typed "o" or "•" a list.
   */
  private function typedBullets(\DOMDocument $dom, \DOMXPath $xp): void {
    $is = static fn(?\DOMElement $n): bool => $n?->nodeName === 'p' && $n->firstChild instanceof \DOMText && preg_match('/^[\s\x{00A0}]*(?:o[\s\x{00A0}]|[•·▪])/u', $n->firstChild->nodeValue) === 1;
    // Lines of one paragraph, with a line break before each bullet.
    foreach (iterator_to_array($xp->query('//body/p[br]')) as $p) {
      foreach (iterator_to_array($xp->query('./br', $p)) as $br) {
        $after = $br->nextSibling;
        if (!$after instanceof \DOMText || !preg_match('/^[\s\x{00A0}]*[•·▪]/u', $after->nodeValue)) {
          continue;
        }
        $line = $dom->createElement('p');
        while ($br->nextSibling) {
          $line->appendChild($br->nextSibling);
        }
        $br->parentNode->insertBefore($line, NULL);
        $owner = $br->parentNode;
        $owner->removeChild($br);
        $owner->parentNode->insertBefore($line, $owner->nextSibling);
      }
    }
    foreach (iterator_to_array($xp->query('//body/p')) as $p) {
      if (!$p->parentNode || !$is($p) || !$is($this->following($p))) {
        continue;
      }
      $ul = $dom->createElement('ul');
      $p->parentNode->insertBefore($ul, $p);
      while ($is($p)) {
        $next = $this->following($p);
        $p->firstChild->nodeValue = (string) preg_replace('/^[\s\x{00A0}]*(?:o[\s\x{00A0}]+|[•·▪][\s\x{00A0}]*)/u', '', $p->firstChild->nodeValue);
        $li = $dom->createElement('li');
        while ($p->firstChild) {
          $li->appendChild($p->firstChild);
        }
        $ul->appendChild($li);
        $p->parentNode->removeChild($p);
        $p = $next;
      }
    }
  }

  /**
   * One list instead of several in a row, and bullets with no extra space.
   *
   * Mike, Jan. 1, 2027.
   */
  private function lists(\DOMXPath $xp): void {
    foreach (iterator_to_array($xp->query('//ul|//ol')) as $list) {
      while ($list->parentNode && ($next = $this->following($list)) && $next->nodeName === $list->nodeName && $next->getAttribute('type') === $list->getAttribute('type')) {
        // A numbered list goes on only when its numbers do.
        $items = $xp->query('./li', $list)->length;
        if ($list->nodeName === 'ol' && (int) $next->getAttribute('start') !== (int) ($list->getAttribute('start') ?: 1) + $items) {
          break;
        }
        while ($next->firstChild) {
          $list->appendChild($next->firstChild);
        }
        $next->parentNode->removeChild($next);
      }
    }
    // A paragraph alone in a bullet adds space around it.
    foreach (iterator_to_array($xp->query('//li[count(p) = 1]')) as $li) {
      $p = $xp->query('./p', $li)->item(0);
      $alone = TRUE;
      foreach ($li->childNodes as $c) {
        $alone = $alone && ($c === $p || in_array($c->nodeName, ['ul', 'ol'], TRUE) || trim($c->textContent) === '' && $c->nodeName === '#text');
      }
      if (!$alone || ($p->hasAttribute('id') && $li->hasAttribute('id'))) {
        continue;
      }
      if ($p->hasAttribute('id')) {
        $li->setAttribute('id', $p->getAttribute('id'));
      }
      while ($p->firstChild) {
        $li->insertBefore($p->firstChild, $p);
      }
      $li->removeChild($p);
    }
  }

  /**
   * "January 9, 2008" and "1/9/2008" as "Jan. 9, 2008".
   */
  public static function apDates(string $text): string {
    $day = '(?<![\d\/.-])(0?[1-9]|1[0-2])\/(0?[1-9]|[12]\d|3[01])\/((?:19|20)\d\d|[0-3]\d)(?![\d\/])';
    $text = (string) preg_replace('~(\d/\d{1,2}/\d{2,4})\s?[-–]\s?(?=\d{1,2}/\d{1,2}/\d{2})~u', '$1 to ', $text);
    $text = (string) preg_replace_callback("~$day~", static fn(array $m): string => ['Jan.', 'Feb.', 'March', 'April', 'May', 'June', 'July', 'Aug.', 'Sept.', 'Oct.', 'Nov.', 'Dec.'][(int) $m[1] - 1] . ' ' . (int) $m[2] . ', ' . (strlen($m[3]) === 2 ? "20$m[3]" : $m[3]), $text);
    return (string) preg_replace_callback('/\b(January|February|August|September|October|November|December)(\s+\d{1,2})(?:st|nd|rd|th)?\b(?!\d)/', static fn(array $m): string => ($m[1] === 'September' ? 'Sept' : substr($m[1], 0, 3)) . ".$m[2]", $text);
  }

  /**
   * A paragraph that is one bold line is a heading. A bold address is not bold.
   */
  private function boldLines(\DOMDocument $dom, \DOMXPath $xp): void {
    foreach (iterator_to_array($xp->query('//body/p[strong]')) as $p) {
      $words = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $p->textContent));
      $bold = '';
      foreach ($xp->query('./strong', $p) as $strong) {
        $bold .= $strong->textContent;
      }
      $same = preg_replace('/[\s\x{00A0}]+/u', '', $p->textContent) === preg_replace('/[\s\x{00A0}]+/u', '', $bold);
      if (!$same || $words === '' || $xp->query('.//a|.//drupal-media', $p)->length) {
        continue;
      }
      if ($xp->query('./br', $p)->length) {
        foreach (iterator_to_array($xp->query('./strong', $p)) as $strong) {
          while ($strong->firstChild) {
            $p->insertBefore($strong->firstChild, $strong);
          }
          $p->removeChild($strong);
        }
        continue;
      }
      $next = $this->following($p);
      if (preg_match('/\d{3}-\d{4}/', $words) && $xp->query('.//em', $p)->length) {
        // "Not sure who to call? Start with our main number": only the
        // question stays bold.
        foreach (iterator_to_array($xp->query('./strong', $p)) as $strong) {
          foreach (iterator_to_array($strong->childNodes) as $c) {
            if ($c->nodeName === 'em') {
              $b = $dom->createElement('strong');
              $b->appendChild($dom->createTextNode($c->textContent));
              $c = $b;
            }
            $p->insertBefore($c, $strong);
          }
          $p->removeChild($strong);
        }
        continue;
      }
      if (mb_strlen($words) > 60 || preg_match('/[.!]$/', $words) || !$next || preg_match('/^h[2-6]$/', $next->nodeName)) {
        continue;
      }
      $h = $dom->createElement('h3');
      if ($this->mark) {
        $h->setAttribute('data-made', '1');
      }
      $h->appendChild($dom->createTextNode(rtrim($words, ': ')));
      $p->parentNode->replaceChild($h, $p);
    }
  }

  /**
   * Makes "Members:" in bold, right above a list, a heading.
   */
  private function labels(\DOMDocument $dom, \DOMXPath $xp): void {
    foreach (iterator_to_array($xp->query('//body/ul|//body/ol')) as $list) {
      $p = $xp->query('preceding-sibling::*[1][self::p]', $list)->item(0);
      if (!$p || $this->following($p) !== $list) {
        continue;
      }
      // The last line of the paragraph.
      $line = [];
      for ($n = $p->lastChild; $n && $n->nodeName !== 'br'; $n = $n->previousSibling) {
        array_unshift($line, $n);
      }
      $bold = $other = '';
      foreach ($line as $n) {
        $n->nodeName === 'strong' ? $bold .= $n->textContent : $other .= $n->textContent;
      }
      $words = self::words(htmlspecialchars(rtrim(self::words(htmlspecialchars($bold)), ': ')));
      if ($words === '' || mb_strlen($words) > 60 || trim($other, " :\t\r\n\u{00A0}") !== '') {
        continue;
      }
      foreach ($line as $n) {
        $p->removeChild($n);
      }
      while (($n = $p->lastChild) && ($n->nodeName === 'br' || trim($n->textContent, " \t\r\n\u{00A0}") === '')) {
        $p->removeChild($n);
      }
      $h = $dom->createElement('h2');
      $h->appendChild($dom->createTextNode($words));
      $list->parentNode->insertBefore($h, $list);
      if (!$p->hasChildNodes()) {
        $p->parentNode->removeChild($p);
      }
    }
  }

  /**
   * The element right after this one, when only spaces are between them.
   */
  private function following(\DOMElement $n): ?\DOMElement {
    $next = $n->nextSibling;
    while ($next instanceof \DOMText && trim($next->textContent, " \t\r\n\u{00A0}") === '') {
      $next = $next->nextSibling;
    }
    return $next instanceof \DOMElement ? $next : NULL;
  }

  /**
   * One line of plain words.
   */
  public static function words(string $html): string {
    $html = (string) preg_replace('~<(style|script)\b.*?</\1>|<!--.*?-->~is', '', $html);
    $html = (string) preg_replace('~<(br|/p|/li|/h\d|/div)\b[^>]*>~i', ' ', $html);
    return trim((string) preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', Html::decodeEntities(strip_tags($html))));
  }

  /**
   * Moves a node out to the top level, so that it stands by itself.
   */
  private function liftOut(\DOMDocument $dom, \DOMElement $n, string $tag, ?string $number = NULL): void {
    $new = $dom->createElement($tag);
    if ($number !== NULL) {
      $new->setAttribute('n', $number);
    }
    else {
      foreach (['data-entity-type', 'data-entity-uuid', 'alt'] as $a) {
        if ($n->hasAttribute($a)) {
          $new->setAttribute($a, $n->getAttribute($a));
        }
      }
      $new->setAttribute('data-entity-type', 'media');
    }
    $top = $n;
    while ($top->parentNode && $top->parentNode->nodeName !== 'body') {
      if (in_array($top->parentNode->nodeName, ['td', 'th', 'li'], TRUE)) {
        // Inside a list or a table it stays where it is.
        $n->parentNode->replaceChild($new, $n);
        if ($number !== NULL) {
          $this->notes[] = 'A video, map or form inside a list or table needs a look';
        }
        return;
      }
      $top = $top->parentNode;
    }
    // Words before it stay before it, and words after it after it.
    if ($top !== $n) {
      $at = $n;
      $chain = [];
      for ($p = $n->parentNode; $p && $p !== $top->parentNode; $p = $p->parentNode) {
        $chain[] = $p;
      }
      $rest = NULL;
      foreach ($chain as $p) {
        $copy = $p->cloneNode(FALSE);
        if ($copy instanceof \DOMElement) {
          $copy->removeAttribute('id');
        }
        if ($rest) {
          $copy->appendChild($rest);
        }
        while ($at->nextSibling) {
          $copy->appendChild($at->nextSibling);
        }
        $rest = $copy;
        $at = $p;
      }
      $n->parentNode->removeChild($n);
      $top->parentNode->insertBefore($rest, $top->nextSibling);
      $top->parentNode->insertBefore($new, $rest);
      return;
    }
    $n->parentNode->replaceChild($new, $n);
  }

  /**
   * What an embedded frame becomes.
   */
  private function frame(\DOMElement $n): ?array {
    $src = trim($n->getAttribute('src') ?: $n->getAttribute('data-src'));
    $src = str_starts_with($src, '//') ? "https:$src" : $src;
    $title = trim($n->getAttribute('title'));
    $host = strtolower((string) parse_url($src, PHP_URL_HOST));
    if ($src === '' || $src === 'about:blank') {
      return NULL;
    }
    if (preg_match('~(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com)$~', $host)) {
      return ['type' => 'video', 'url' => $src, 'title' => $title];
    }
    if (preg_match('~(^|\.)google\.com$~', $host) && str_contains($src, '/maps')) {
      return ['type' => 'map', 'src' => $src, 'title' => $title];
    }
    $height = (int) $n->getAttribute('height') ?: (preg_match('/height\s*:\s*(\d+)px/i', $n->getAttribute('style'), $m) ? (int) $m[1] : 600);
    return ['type' => 'frame', 'src' => $src, 'title' => $title, 'height' => max(200, min(2000, $height))];
  }

  /**
   * What a script becomes.
   */
  private function script(\DOMElement $n): ?array {
    $src = $n->getAttribute('src');
    if (preg_match('~^(?:https?:)?//go\.mecknc\.gov/form/generate\.js\?id=(\d+)$~i', trim($src), $m)) {
      return ['type' => 'form', 'id' => (int) $m[1]];
    }
    $code = trim($src . ' ' . $n->textContent);
    return $code === '' ? NULL : ['type' => 'script', 'code' => $code];
  }

  /**
   * A picture in text: a County media item when it is one.
   */
  private function picture(\DOMDocument $dom, \DOMElement $n): void {
    $uuid = $n->getAttribute('data-entity-uuid');
    if (preg_match('~\.widen\.net/content/([a-z0-9]+)/[^/]+/([^?\#]+)~i', $n->getAttribute('src'), $m)) {
      // A picture from the DAM by its address.
      $uuid = 'dam:' . strtolower($m[1]) . ':' . pathinfo(rawurldecode($m[2]), PATHINFO_FILENAME);
      $n->setAttribute('data-entity-uuid', $uuid);
    }
    if ($uuid !== '' && (str_starts_with($uuid, 'dam:') || $this->source->media($uuid))) {
      $this->liftOut($dom, $n, 'drupal-media');
      return;
    }
    $this->notes[] = 'A picture in the text is not in the media library: ' . mb_substr($n->getAttribute('src'), 0, 200);
    $n->parentNode->removeChild($n);
  }

  /**
   * Keeps only plain tags and the attributes they need.
   */
  private function clean(\DOMDocument $dom, \DOMElement $parent): void {
    foreach (iterator_to_array($parent->childNodes) as $n) {
      if (!$n instanceof \DOMElement) {
        continue;
      }
      if ($n->nodeName === 'x-part') {
        continue;
      }
      $button = $n->nodeName === 'a' && preg_match('/\b(usa-button|button|btn|meckco-button)\b/', $n->getAttribute('class'));
      $outline = $button && str_contains($n->getAttribute('class'), 'outline');
      $id = trim($n->getAttribute('id') ?: ($n->nodeName === 'a' ? $n->getAttribute('name') : ''));
      $this->clean($dom, $n);
      $tag = self::RENAME[$n->nodeName] ?? $n->nodeName;
      if ($tag === 'a' && trim(str_replace("\u{00A0}", ' ', $n->textContent)) === '' && !$n->getElementsByTagName('drupal-media')->length && preg_match('~^(https?:)?//~i', $n->getAttribute('href'))) {
        // A link that was only an icon gets words, so that everyone can use it.
        while ($n->firstChild) {
          $n->removeChild($n->firstChild);
        }
        $n->appendChild($dom->createTextNode($this->linkName($n)));
        $n->removeAttribute('aria-label');
        if ($n->nextSibling) {
          $n->parentNode->insertBefore($dom->createTextNode(' '), $n->nextSibling);
        }
      }
      $empty = trim(str_replace("\u{00A0}", ' ', $n->textContent)) === '' && !$n->getElementsByTagName('drupal-media')->length && !$n->getElementsByTagName('x-part')->length;
      if ($empty && !in_array($tag, ['br', 'hr', 'td', 'th', 'drupal-media'], TRUE)) {
        // A space between words stays.
        if ($n->textContent !== '' && $n->parentNode->nodeName !== 'body' && !in_array($tag, self::BLOCKS, TRUE)) {
          $n->parentNode->insertBefore($dom->createTextNode(' '), $n);
        }
        if ($id !== '' && $this->source->isAnchor($id)) {
          $next = $n->nextSibling;
          while ($next && !$next instanceof \DOMElement) {
            $next = $next->nextSibling;
          }
          if ($next && !$next->hasAttribute('id')) {
            $next->setAttribute('id', $id);
          }
          else {
            $this->loose[] = $id;
          }
        }
        $n->parentNode->removeChild($n);
        continue;
      }
      if (!in_array($tag, self::KEEP, TRUE)) {
        // A box around words is a paragraph, unless it holds paragraphs.
        $holds = FALSE;
        foreach ($n->childNodes as $c) {
          $holds = $holds || in_array($c->nodeName, self::BLOCKS, TRUE) || $c->nodeName === 'x-part';
        }
        if (in_array($n->nodeName, ['div', 'section', 'article', 'address', 'figcaption', 'center'], TRUE) && !$holds && !in_array($n->parentNode->nodeName, ['li', 'td', 'th', 'p', 'a', 'dd', 'dt'], TRUE)) {
          $tag = 'p';
        }
        else {
          $first = $n->firstChild;
          while ($n->firstChild) {
            $n->parentNode->insertBefore($n->firstChild, $n);
          }
          if ($id !== '' && $this->source->isAnchor($id)) {
            if ($first instanceof \DOMElement && !$first->hasAttribute('id')) {
              $first->setAttribute('id', $id);
            }
            else {
              $this->loose[] = $id;
            }
          }
          $n->parentNode->removeChild($n);
          continue;
        }
      }
      if ($tag !== $n->nodeName) {
        $new = $dom->createElement($tag);
        while ($n->firstChild) {
          $new->appendChild($n->firstChild);
        }
        foreach ($n->attributes as $a) {
          $new->setAttribute($a->name, $a->value);
        }
        $n->parentNode->replaceChild($new, $n);
        $n = $new;
      }
      if ($tag === 'ol' && preg_match('/list-style(?:-type)?\s*:[^;]*?\b(upper|lower)-(alpha|latin|roman)\b/i', $n->getAttribute('style'), $m)) {
        // A, B, C and i, ii, iii are part of the text: other lines cite them.
        $letter = strtolower($m[2]) === 'roman' ? 'i' : 'a';
        $n->setAttribute('type', strtolower($m[1]) === 'upper' ? strtoupper($letter) : $letter);
      }
      foreach (iterator_to_array($n->attributes) as $a) {
        if (!in_array($a->name, self::ATTRIBUTES[$tag] ?? [], TRUE)) {
          $n->removeAttribute($a->name);
        }
      }
      if ($id !== '' && $this->source->isAnchor($id)) {
        $n->setAttribute('id', $id);
      }
      if ($tag === 'a') {
        $this->vague($dom, $n);
        [$href, $note] = $this->source->link($n->getAttribute('href'));
        if (!$n->hasAttribute('href') || $href === '') {
          while ($n->firstChild) {
            $n->parentNode->insertBefore($n->firstChild, $n);
          }
          $n->parentNode->removeChild($n);
          continue;
        }
        $n->setAttribute('href', $href);
        if ($note !== '') {
          $this->notes[] = "$note: $href";
        }
        if ($n->getAttribute('target') !== '_blank') {
          $n->removeAttribute('target');
        }
        if ($button) {
          $n->setAttribute('class', 'meck-button ' . ($outline ? 'meck-button--white' : 'meck-button--solid') . ' meck-button--orange');
        }
      }
    }
  }

  /**
   * Better words for a link that says only "here", "Learn More" or an address.
   */
  private function vague(\DOMDocument $dom, \DOMElement $a): void {
    $words = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $a->textContent));
    if (!preg_match('~^(?:(?:click |found )?here|this page|this link|learn more|read more|more|https?://\S+)\.?$~i', $words)) {
      return;
    }
    $new = Answers::linkWords($this->source->key, $a->getAttribute('href'));
    if ($new === '' && $this->about !== '' && preg_match('/^(learn|read) more/i', $words)) {
      $new = "Learn more about $this->about";
    }
    if ($new === '') {
      return;
    }
    // Spaces typed inside the link move outside it.
    $old = (string) preg_replace('/\x{00A0}/u', ' ', $a->textContent);
    while ($a->firstChild) {
      $a->removeChild($a->firstChild);
    }
    $a->appendChild($dom->createTextNode($new));
    if (preg_match('/^\s/', $old)) {
      $a->parentNode->insertBefore($dom->createTextNode(' '), $a);
    }
    if (preg_match('/\s$/', $old)) {
      $a->parentNode->insertBefore($dom->createTextNode(' '), $a->nextSibling);
    }
    if (str_ends_with($words, '.')) {
      $a->parentNode->insertBefore($dom->createTextNode('.'), $a->nextSibling);
    }
  }

  /**
   * Words for a link that had only an icon.
   */
  private function linkName(\DOMElement $a): string {
    $host = (string) preg_replace('/^(www|m)\./', '', strtolower((string) parse_url($a->getAttribute('href'), PHP_URL_HOST)));
    $sites = ['facebook.com' => 'Facebook', 'twitter.com' => 'X', 'x.com' => 'X', 'linkedin.com' => 'LinkedIn', 'instagram.com' => 'Instagram', 'youtube.com' => 'YouTube', 'threads.net' => 'Threads', 'threads.com' => 'Threads', 'nextdoor.com' => 'Nextdoor', 'tiktok.com' => 'TikTok'];
    $name = $sites[$host] ?? (trim($a->getAttribute('aria-label')) ?: trim($a->getAttribute('title')) ?: $host);
    $this->notes[] = "A link that was only an icon now says \"$name\"";
    return $name;
  }

  /**
   * Loose words at the top level become paragraphs.
   */
  private function paragraphs(\DOMDocument $dom, \DOMElement $body): void {
    $p = NULL;
    foreach (iterator_to_array($body->childNodes) as $n) {
      if ($n->nodeName === 'x-part' || in_array($n->nodeName, self::BLOCKS, TRUE)) {
        $p = NULL;
        continue;
      }
      if (!$p && $n->nodeType === XML_TEXT_NODE && trim(str_replace("\u{00A0}", ' ', $n->nodeValue)) === '') {
        $body->removeChild($n);
        continue;
      }
      if (!$p) {
        $p = $dom->createElement('p');
        $body->insertBefore($p, $n);
      }
      $p->appendChild($n);
    }
    // Line breaks at the start or end of a paragraph only made space.
    $xp = new \DOMXPath($dom);
    foreach ($xp->query('//p|//li|//h2|//h3|//h4|//h5|//h6') as $el) {
      foreach (['firstChild', 'lastChild'] as $side) {
        while (($c = $el->$side) && ($c->nodeName === 'br' || ($c->nodeType === XML_TEXT_NODE && trim(str_replace("\u{00A0}", ' ', $c->nodeValue)) === ''))) {
          $el->removeChild($c);
        }
      }
    }
    foreach (iterator_to_array($xp->query('//p[not(node())]')) as $el) {
      $el->parentNode->removeChild($el);
    }
  }

  /**
   * Takes off a first row that is one cell across the table: its title.
   */
  private function titleRow(\DOMXPath $xp, \DOMElement $table): string {
    $rows = $xp->query('./tr|./thead/tr|./tbody/tr', $table);
    $cells = $rows->length > 1 ? $xp->query('./th|./td', $rows->item(0)) : NULL;
    if (!$cells || $cells->length !== 1 || (int) $cells->item(0)->getAttribute('colspan') < 2) {
      return '';
    }
    $title = self::words($cells->item(0)->textContent);
    if ($title !== '') {
      $rows->item(0)->parentNode->removeChild($rows->item(0));
    }
    return $title;
  }

  /**
   * Gives each place in a table a cell of its own.
   *
   * What was one cell over several rows is in each of them, so that every row
   * says all of it by itself. One over several columns is in the first. Two rows
   * of headings become one: "Group: heading".
   */
  private function unmerge(\DOMXPath $xp, \DOMElement $table): void {
    if ($xp->query('.//table', $table)->length || !$xp->query('.//*[(@colspan and @colspan > 1) or (@rowspan and @rowspan > 1)]', $table)->length) {
      return;
    }
    $rows = iterator_to_array($xp->query('./tr|./thead/tr|./tbody/tr|./tfoot/tr', $table));
    $grid = $first = [];
    foreach ($rows as $r => $tr) {
      $c = 0;
      foreach (iterator_to_array($xp->query('./th|./td', $tr)) as $cell) {
        while (isset($grid[$r][$c])) {
          $c++;
        }
        $down = max(1, (int) $cell->getAttribute('rowspan'));
        $across = max(1, (int) $cell->getAttribute('colspan'));
        if (!isset($rows[$r + $down - 1]) || $across > 30) {
          return;
        }
        for ($y = 0; $y < $down; $y++) {
          for ($x = 0; $x < $across; $x++) {
            $grid[$r + $y][$c + $x] = $cell;
            $first[$r + $y][$c + $x] = $x === 0;
          }
        }
        $c += $across;
      }
    }
    $width = max(array_map('count', $grid));
    foreach ($grid as $cells) {
      if (count($cells) !== $width) {
        return;
      }
    }
    $heads = count(array_filter($rows, static fn(\DOMElement $tr): bool => $tr->parentNode->nodeName === 'thead'));
    foreach ($rows as $r => $tr) {
      if ($r < $heads - 1) {
        continue;
      }
      ksort($grid[$r]);
      $new = [];
      foreach ($grid[$r] as $c => $cell) {
        $copy = $cell->cloneNode($first[$r][$c] || $r < $heads);
        $copy->removeAttribute('rowspan');
        $copy->removeAttribute('colspan');
        if ($r === $heads - 1 && $heads > 1) {
          $names = [];
          for ($h = 0; $h < $heads; $h++) {
            $names[] = self::words($table->ownerDocument->saveHTML($grid[$h][$c]));
          }
          $copy->textContent = implode(': ', array_unique(array_filter($names, static fn(string $n): bool => $n !== '')));
        }
        $new[] = $copy;
      }
      while ($tr->firstChild) {
        $tr->removeChild($tr->firstChild);
      }
      foreach ($new as $copy) {
        $tr->appendChild($copy);
      }
    }
    for ($r = 0; $r < $heads - 1; $r++) {
      $rows[$r]->parentNode->removeChild($rows[$r]);
    }
  }

  /**
   * A cell's text. A cell takes no paragraphs, lists or headings: each one
   * becomes a line of its own, and a heading is bold.
   */
  private static function lines(string $html): string {
    $html = (string) preg_replace('~<h([2-6])\b[^>]*>(.*?)</h\1>~s', '<p><strong>$2</strong></p>', $html);
    $html = (string) preg_replace('~<p\b[^>]*>(?:\s|&nbsp;|\x{00A0})*</p>~u', '', $html);
    // A blank line only between groups of lines.
    $gap = preg_match('~<p\b[^>]*>(?:(?!</p>).)*<br\b~s', $html) && substr_count($html, '</p>') > 1 ? '<br><br>' : '<br>';
    $html = (string) preg_replace('~</p>~', $gap, $html);
    $html = (string) preg_replace('~</(?:li|div|ul|ol)>~', '<br>', $html);
    $html = (string) preg_replace('~<(?:p|li|div|ul|ol)\b[^>]*>~', '', $html);
    $html = (string) preg_replace('~(?:\s*<br\s*/?>\s*){3,}~', '<br><br>', $html);
    return (string) preg_replace('~^(?:\s|<br\s*/?>)+|(?:\s|<br\s*/?>)+$~', '', $html);
  }

  /**
   * A table for the County responsive table component.
   */
  private function table(\DOMXPath $xp, \DOMElement $table): ?array {
    $this->unmerge($xp, $table);
    if ($xp->query('.//*[(@colspan and @colspan > 1) or (@rowspan and @rowspan > 1)]|.//table', $table)->length) {
      $this->notes[] = 'A table with merged cells stayed in the text and needs to be made by hand';
      return NULL;
    }
    $rows = [];
    foreach ($xp->query('./tr|./thead/tr|./tbody/tr|./tfoot/tr', $table) as $r => $tr) {
      $head = $tr->parentNode->nodeName === 'thead';
      foreach ($xp->query('./th|./td', $tr) as $c => $cell) {
        $html = '';
        foreach ($cell->childNodes as $child) {
          $html .= $table->ownerDocument->saveHTML($child);
        }
        $html = (string) preg_replace('/[ \t\r\n]+/', ' ', $html);
        $html = self::lines($html);
        $html = (string) preg_replace('/^(?:\x{00A0}|&nbsp;|\s)+|(?:\x{00A0}|&nbsp;|\s)+$/u', '', $html);
        $th = ($head || $cell->nodeName === 'th') && self::words($html) !== '';
        $rows[$r][$c] = ['text' => $html, 'type' => $th ? 'th' : 'td', 'scope' => $th ? ($r === 0 ? 'col' : 'row') : 'auto'];
      }
    }
    $rows = array_values(array_filter($rows));
    if ($rows === []) {
      return NULL;
    }
    // Bold in every cell is not bold.
    $bold = static fn(string $t): bool => (bool) preg_match('~^<strong>(?:(?!</?strong>).)*</strong>$~s', $t);
    $cells = array_filter(array_merge(...$rows), static fn(array $c): bool => $c['type'] === 'td' && self::words($c['text']) !== '');
    if (count($cells) > 1 && array_filter($cells, static fn(array $c): bool => !$bold($c['text'])) === []) {
      foreach ($rows as &$row) {
        foreach ($row as &$cell) {
          if ($cell['type'] === 'td' && $bold($cell['text'])) {
            $cell['text'] = trim(substr($cell['text'], 8, -9));
          }
        }
      }
      unset($row, $cell);
    }
    $caption = self::words((string) $xp->query('./caption', $table)->item(0)?->textContent);
    $shown = $caption !== '';
    if (!$shown) {
      for ($b = $table->previousSibling; $b; $b = $b->previousSibling) {
        if (preg_match('/^h[2-6]$/', $b->nodeName)) {
          $caption = self::words($b->textContent);
          break;
        }
      }
    }
    return [
      'caption' => $caption,
      'caption_display' => $shown ? 'visible' : 'hidden',
      'header_row' => count(array_filter($rows[0], static fn(array $c): bool => $c['type'] === 'th')) > 0,
      'header_col' => FALSE,
      'rows' => $rows,
    ];
  }

}
