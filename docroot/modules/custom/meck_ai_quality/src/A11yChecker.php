<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

/**
 * A05 deterministic accessibility checks on a page's HTML.
 *
 * Only what a machine can tell for certain (v3.1: no invented violations;
 * automated checks never mean the page complies). Contrast, keyboard
 * order and focus visibility need a person or a browser-based scanner
 * (Acquia Optimize, axe) and are not claimed here. Alt text is checked for
 * patterns that are never good (file names, "image of", generic words);
 * whether it describes the image well still needs a person.
 *
 * Severity: critical and serious are errors; moderate and minor are
 * warnings.
 */
final class A11yChecker {

  /**
   * Vague link text (lower case, trimmed).
   */
  private const VAGUE = ['click here', 'here', 'read more', 'more', 'learn more', 'link', 'this link', 'more info', 'more information', 'details', 'go', 'this page'];

  /**
   * Checks a page.
   *
   * @return array<int, array{rule: string, severity: string, wcag: string, target: string, evidence: string}>
   */
  public function check(\DOMDocument $dom): array {
    $xpath = new \DOMXPath($dom);
    // Leave out the County accessibility panel and admin toolbar markup. Only
    // the "contextual" links themselves: "contextual-region" is the page's
    // own content, for staff who have those links.
    $skip = "ancestor-or-self::*[contains(concat(' ', normalize-space(@class), ' '), ' meck-a11y ') or @id='toolbar-administration' or contains(concat(' ', normalize-space(@class), ' '), ' contextual ')]";
    $out = [];
    $add = static function (string $rule, string $severity, string $wcag, \DOMNode $node, string $evidence) use (&$out): void {
      $html = $node->ownerDocument->saveHTML($node);
      $out[] = [
        'rule' => $rule,
        'severity' => $severity,
        'wcag' => $wcag,
        'target' => mb_strimwidth(preg_replace('/\s+/', ' ', (string) $html), 0, 300, '…'),
        'evidence' => $evidence,
      ];
    };

    $html = $xpath->query('//html')->item(0);
    if ($html instanceof \DOMElement && trim($html->getAttribute('lang')) === '') {
      $add('html-lang', 'serious', '3.1.1', $html, 'The page has no lang attribute, so screen readers may use the wrong voice.');
    }

    foreach ($xpath->query("//img[not($skip)]") as $img) {
      /** @var \DOMElement $img */
      if (!$img->hasAttribute('alt') && $img->getAttribute('role') !== 'presentation' && $img->getAttribute('aria-hidden') !== 'true') {
        $add('img-alt-missing', 'critical', '1.1.1', $img, 'Image with no alt attribute (src ' . mb_strimwidth($img->getAttribute('src'), 0, 120, '…') . '). Add alt text, or alt="" if it is decorative.');
      }
      elseif ($img->hasAttribute('alt') && ($problem = self::poorAlt($img->getAttribute('alt'))) !== '') {
        $add('img-alt-poor', $problem === 'too long' ? 'minor' : 'moderate', '1.1.1', $img, 'Alt text "' . mb_strimwidth($img->getAttribute('alt'), 0, 120, '…') . '" ' . $problem . '. Describe what the image shows or why it is there.');
      }
    }

    foreach ($xpath->query("//a[@href][not($skip)]") as $a) {
      /** @var \DOMElement $a */
      $name = $this->accessibleName($a, $xpath);
      if ($name === '') {
        $add('link-name', 'serious', '2.4.4', $a, 'Link with no text a screen reader can read (href ' . mb_strimwidth($a->getAttribute('href'), 0, 120, '…') . ').');
      }
      elseif (in_array(mb_strtolower(trim($name, " .:!\u{2192}\u{00bb}")), self::VAGUE, TRUE)) {
        $add('link-vague', 'moderate', '2.4.4', $a, 'Link text "' . $name . '" does not say where it goes.');
      }
      elseif (preg_match('~^(https?://|www\.)\S{20,}$~i', $name)) {
        $add('link-url-text', 'moderate', '2.4.4', $a, 'The link text is a web address ("' . mb_strimwidth($name, 0, 80, '…') . '"). Use words that say where it goes; screen readers read addresses letter by letter.');
      }
    }

    foreach ($xpath->query("//button[not($skip)]") as $b) {
      if ($this->accessibleName($b, $xpath) === '') {
        $add('button-name', 'critical', '4.1.2', $b, 'Button with no name a screen reader can read.');
      }
    }

    $h1 = $xpath->query("//h1[not($skip)]");
    if ($h1->length === 0) {
      $add('page-h1', 'moderate', '1.3.1', $dom->documentElement, 'The page has no h1 heading.');
    }
    elseif ($h1->length > 1) {
      $add('page-h1-multiple', 'minor', '1.3.1', $h1->item(1), 'The page has ' . $h1->length . ' h1 headings.');
    }
    $previous = 0;
    foreach ($xpath->query("//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][not($skip)]") as $h) {
      $level = (int) substr($h->nodeName, 1);
      if ($previous && $level > $previous + 1) {
        $add('heading-order', 'moderate', '1.3.1', $h, sprintf('Heading level skips from h%d to h%d ("%s").', $previous, $level, mb_strimwidth(trim($h->textContent), 0, 80, '…')));
      }
      if (trim($h->textContent) === '' && $xpath->query('.//img[@alt!=""]', $h)->length === 0) {
        $add('heading-empty', 'serious', '1.3.1', $h, 'Empty heading.');
      }
      $previous = $level;
    }

    foreach ($xpath->query("//table[not($skip)]") as $table) {
      /** @var \DOMElement $table */
      if ($table->getAttribute('role') === 'presentation') {
        continue;
      }
      if ($xpath->query('.//th', $table)->length === 0) {
        $add('table-headers', 'serious', '1.3.1', $table, 'Data table with no header cells (th).');
      }
    }

    foreach ($xpath->query("//iframe[not($skip)]") as $frame) {
      /** @var \DOMElement $frame */
      if (trim($frame->getAttribute('title')) === '' && $frame->getAttribute('aria-hidden') !== 'true') {
        $add('frame-title', 'serious', '4.1.2', $frame, 'Embedded frame with no title (src ' . mb_strimwidth($frame->getAttribute('src'), 0, 120, '…') . ').');
      }
    }

    foreach ($xpath->query("//input[not(@type='hidden' or @type='submit' or @type='button' or @type='reset' or @type='image')][not($skip)] | //select[not($skip)] | //textarea[not($skip)]") as $field) {
      /** @var \DOMElement $field */
      $id = $field->getAttribute('id');
      $labelled = trim($field->getAttribute('aria-label')) !== '' || trim($field->getAttribute('aria-labelledby')) !== '' || trim($field->getAttribute('title')) !== ''
        || ($id !== '' && $xpath->query('//label[@for="' . addslashes($id) . '"]')->length > 0)
        || $xpath->query('ancestor::label', $field)->length > 0;
      if (!$labelled) {
        $add('form-label', 'critical', '1.3.1', $field, 'Form field with no label (name "' . $field->getAttribute('name') . '").');
      }
    }

    $this->contentChecks($dom, $xpath, $skip, $add);

    $ids = [];
    foreach ($xpath->query("//*[@id][not($skip)]") as $el) {
      /** @var \DOMElement $el */
      $ids[$el->getAttribute('id')][] = $el;
    }
    foreach ($ids as $id => $els) {
      if (count($els) > 1 && $id !== '') {
        // Only ids that labels or ARIA point to break things.
        if ($xpath->query("//*[@for='$id' or contains(concat(' ', @aria-labelledby, ' '), ' $id ') or contains(concat(' ', @aria-describedby, ' '), ' $id ') or contains(concat(' ', @aria-controls, ' '), ' $id ')]")->length) {
          $add('duplicate-id', 'serious', '4.1.1', $els[1], sprintf('id "%s" is used %d times and is referenced by a label or ARIA attribute.', $id, count($els)));
        }
      }
    }
    return $out;
  }

  /**
   * Whether link text says nothing, such as "click here".
   */
  public static function isVague(string $text): bool {
    return in_array(mb_strtolower(trim($text, " .:!\u{2192}\u{00bb}")), self::VAGUE, TRUE);
  }

  /**
   * Generic words that are not alt text.
   */
  private const GENERIC_ALT = ['image', 'photo', 'picture', 'graphic', 'img', 'icon', 'logo', 'banner', 'spacer', 'placeholder', 'untitled', 'decorative', 'alt', 'alt text', 'photograph', 'screenshot', 'thumbnail'];

  /**
   * Why alt text is poor, or '' when it looks fine (alt="" is fine).
   */
  public static function poorAlt(string $alt): string {
    $alt = trim($alt);
    if ($alt === '') {
      return '';
    }
    $lower = mb_strtolower(trim($alt, " .:"));
    return match (TRUE) {
      in_array($lower, self::GENERIC_ALT, TRUE) => 'is a generic word, not a description',
      (bool) preg_match('~\.(jpe?g|png|gif|webp|svg|tiff?|bmp|heic)$~i', $alt), (bool) preg_match('~^(img|dsc|dscn|pxl|photo|image|screen ?shot)[\s_-]*\d+~i', $alt), (bool) preg_match('~^[\w-]+$~', $alt) && preg_match('~[_-]~', $alt) && preg_match('~\d|_|-.*-~', $alt) => 'looks like a file name',
      (bool) preg_match('~^(an? )?(image|picture|photo|graphic|photograph) of\b~i', $alt) => 'starts with "image of" (screen readers already say it is an image)',
      mb_strlen($alt) > 150 => 'is too long (' . mb_strlen($alt) . ' characters; aim for under 125, and put long descriptions in the text)',
      default => '',
    };
  }

  /**
   * Checks on the editors' content (main): text alignment, lists,
   * headings that are only bold text, link names and file links, new
   * windows, underlines and empty paragraphs used for spacing.
   */
  private function contentChecks(\DOMDocument $dom, \DOMXPath $xpath, string $skip, callable $add): void {
    $main = $xpath->query('//main')->item(0) ?? $xpath->query('//body')->item(0);
    if (!$main) {
      return;
    }
    $q = static fn(string $expr) => $xpath->query($expr . "[not($skip)]", $main);
    $text = static fn(\DOMNode $n): string => trim(preg_replace('/\s+/u', ' ', $n->textContent));
    $short = static fn(string $t): string => mb_strimwidth($t, 0, 80, '…');

    // Alignment: justified text is not allowed; centered body text is a
    // warning (County rule: body text is never centered).
    foreach ($q('.//*[contains(translate(@style, "JUSTIFY", "justify"), "justify") or contains(@class, "text-align-justify")]') as $el) {
      $add('text-justified', 'serious', '1.4.8', $el, 'Justified text ("' . $short($text($el)) . '"). Uneven word spacing is hard to read, especially with dyslexia. Use left-aligned text; justified text is not allowed on County sites.');
    }
    foreach ($q('.//*[self::p or self::li or self::blockquote or self::td or self::dd or self::div][contains(translate(@style, " ", ""), "text-align:center") or contains(@class, "text-align-center")]') as $el) {
      if (mb_strlen($text($el)) >= 40) {
        $add('text-centered', 'moderate', '1.4.8', $el, 'Centered body text ("' . $short($text($el)) . '"). Centered paragraphs are harder to read; County body text is left-aligned. Center only short headings or captions.');
      }
    }

    // Lists.
    foreach ($q('.//ul | .//ol') as $list) {
      foreach ($list->childNodes as $child) {
        if ($child instanceof \DOMElement && !in_array($child->nodeName, ['li', 'script', 'template'], TRUE)) {
          $add('list-invalid', 'serious', '1.3.1', $list, 'A list contains a <' . $child->nodeName . '> directly instead of list items, so screen readers count it wrong.');
          break;
        }
      }
    }
    foreach ($q('.//li') as $li) {
      if ($text($li) === '' && $xpath->query('.//img|.//svg|.//input', $li)->length === 0) {
        $add('list-empty-item', 'minor', '1.3.1', $li, 'Empty list item (often left over from editing); screen readers announce it as a blank bullet.');
      }
    }
    $bullet = '~^\s*([\x{2022}\x{00B7}\x{25AA}\x{25CF}\x{2023}\x{25E6}\x{2013}*-]|\d{1,2}[.)]|[a-z][.)])\s+\S~u';
    $run = [];
    $flush = static function () use (&$run, $add, $short, $text): void {
      if (count($run) >= 2) {
        $add('list-fake', 'moderate', '1.3.1', $run[0], count($run) . ' paragraphs typed to look like a list ("' . $short($text($run[0])) . '"). Use the bulleted or numbered list button so screen readers announce a list.');
      }
      $run = [];
    };
    foreach ($q('.//p') as $p) {
      /** @var \DOMElement $p */
      // Lines split with <br> inside one paragraph.
      $lines = preg_split('~<br\s*/?>~i', $dom->saveHTML($p));
      if (count($lines) >= 3) {
        $bullets = count(array_filter($lines, static fn(string $l): bool => (bool) preg_match($bullet, html_entity_decode(strip_tags($l), ENT_QUOTES | ENT_HTML5))));
        if ($bullets >= 2) {
          $add('list-fake', 'moderate', '1.3.1', $p, 'Lines typed to look like a list inside one paragraph ("' . $short($text($p)) . '"). Use the bulleted or numbered list button.');
        }
      }
      if (preg_match($bullet, $text($p))) {
        $prev = $run ? end($run) : NULL;
        if ($prev && $prev->nextSibling !== $p && !($prev->nextSibling instanceof \DOMText && trim($prev->nextSibling->textContent) === '' && $prev->nextSibling->nextSibling === $p)) {
          $flush();
        }
        $run[] = $p;
      }
      else {
        $flush();
      }
    }
    $flush();

    // Headings.
    foreach ($q('.//p') as $p) {
      /** @var \DOMElement $p */
      $t = $text($p);
      if ($t === '' || mb_strlen($t) > 80 || preg_match('~[.:;,?!]$~u', $t)) {
        continue;
      }
      $bold = '';
      foreach ($xpath->query('./strong | ./b', $p) as $b) {
        $bold .= $b->textContent;
      }
      $next = $p->nextSibling;
      while ($next instanceof \DOMText && trim($next->textContent) === '') {
        $next = $next->nextSibling;
      }
      if (trim(preg_replace('/\s+/u', ' ', $bold)) === $t && $next instanceof \DOMElement && in_array($next->nodeName, ['p', 'ul', 'ol', 'table'], TRUE)) {
        $add('heading-fake', 'moderate', '1.3.1', $p, 'Bold text used as a heading ("' . $short($t) . '"). Use a real heading (Heading 2, 3…) so screen reader users can jump to it.');
      }
    }
    foreach ($q('.//*[self::h2 or self::h3 or self::h4 or self::h5 or self::h6]') as $h) {
      $t = $text($h);
      if (mb_strlen($t) > 120) {
        $add('heading-long', 'minor', '2.4.6', $h, 'Heading of ' . mb_strlen($t) . ' characters ("' . $short($t) . '"). Keep headings short; is this a paragraph styled as a heading?');
      }
    }
    foreach ($q('.//*[self::p or self::h2 or self::h3 or self::h4 or self::li]') as $el) {
      $t = $text($el);
      $letters = preg_replace('/[^\p{L}]/u', '', $t);
      if (mb_strlen($letters) >= 20 && $letters === mb_strtoupper($letters)) {
        $add('text-all-caps', 'minor', '1.4.8', $el, 'Text typed in all capital letters ("' . $short($t) . '"). It is harder to read, and some screen readers spell it out. Use normal capitals.');
      }
    }

    // Links in the content.
    $names = [];
    foreach ($q('.//a[@href]') as $a) {
      /** @var \DOMElement $a */
      $name = $this->accessibleName($a, $xpath);
      $href = trim($a->getAttribute('href'));
      if ($name !== '') {
        $names[mb_strtolower($name)][$href][] = $a;
      }
      if (preg_match('~\.(pdf|docx?|xlsx?|pptx?|csv|zip)(\?|#|$)~i', $href, $m) && !preg_match('~\b' . preg_quote(substr(strtolower($m[1]), 0, 3), '~') . '|\b(excel|word|powerpoint|spreadsheet)\b~i', $name . ' ' . mb_substr(trim((string) ($a->nextSibling instanceof \DOMText ? $a->nextSibling->textContent : '')), 0, 30))) {
        $add('link-file-type', 'minor', '2.4.4', $a, 'Link to a ' . strtoupper($m[1]) . ' file ("' . $short($name) . '") does not say it is a file. Add the type, for example "(PDF)".');
      }
      if (strtolower($a->getAttribute('target')) === '_blank' && !preg_match('~new (window|tab)~i', $name . ' ' . $a->getAttribute('aria-describedby'))) {
        $add('link-new-window', 'minor', '3.2.5', $a, 'Link opens in a new window or tab without saying so ("' . $short($name) . '"). Add "(opens in a new tab)" or open it in the same tab.');
      }
    }
    foreach ($names as $name => $hrefs) {
      if (count($hrefs) > 1 && !in_array(trim($name, " .:!"), self::VAGUE, TRUE)) {
        $first = reset($hrefs)[0];
        $add('link-same-name', 'minor', '2.4.4', $first, 'Links with the same text "' . $short($name) . '" go to ' . count($hrefs) . ' different places. Make each link text say where it goes.');
      }
    }

    // Underlines that are not links, and empty paragraphs used for space.
    foreach ($q('.//u | .//*[not(self::a)][contains(translate(@style, " ", ""), "text-decoration:underline")]') as $u) {
      if (!$xpath->query('ancestor::a', $u)->length) {
        $add('underline-not-link', 'minor', '1.3.3', $u, 'Underlined text that is not a link ("' . $short($text($u)) . '"). People expect underlined text to be a link; use bold for emphasis.');
      }
    }
    $empties = 0;
    foreach ($q('.//p') as $p) {
      $empty = trim(str_replace("\u{00A0}", '', $p->textContent)) === '' && $xpath->query('.//img|.//iframe|.//svg', $p)->length === 0;
      $empties = $empty ? $empties + 1 : 0;
      if ($empties === 2) {
        $add('empty-paragraphs', 'minor', '1.3.1', $p, 'Empty paragraphs used for spacing. Screen readers announce each one as "blank"; remove them.');
      }
    }
  }

  /**
   * Text a screen reader would read for an element (simplified).
   */
  private function accessibleName(\DOMElement $el, \DOMXPath $xpath): string {
    foreach (['aria-label', 'title'] as $attr) {
      if (trim($el->getAttribute($attr)) !== '') {
        return trim($el->getAttribute($attr));
      }
    }
    if (($ref = trim($el->getAttribute('aria-labelledby'))) !== '') {
      $text = '';
      foreach (preg_split('/\s+/', $ref) as $id) {
        $target = $xpath->query('//*[@id="' . addslashes($id) . '"]')->item(0);
        $text .= $target ? ' ' . $target->textContent : '';
      }
      if (trim($text) !== '') {
        return trim(preg_replace('/\s+/', ' ', $text));
      }
    }
    $text = '';
    foreach ($xpath->query('.//text()[not(ancestor::*[@aria-hidden="true"])] | .//img/@alt | .//svg/title | .//*[@aria-label]/@aria-label', $el) as $node) {
      $text .= ' ' . $node->nodeValue;
    }
    return trim(preg_replace('/\s+/', ' ', $text));
  }

}
