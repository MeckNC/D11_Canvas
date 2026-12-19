<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

/**
 * A05 deterministic accessibility checks on a page's HTML.
 *
 * Only what a machine can tell for certain (v3.1: no invented violations;
 * automated checks never mean the page complies). Contrast, keyboard
 * order, focus visibility and meaningful alt text need a person or a
 * browser-based scanner (Monsido, axe) and are not claimed here.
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
    // Leave out the County accessibility panel and admin toolbar markup.
    $skip = "ancestor-or-self::*[contains(concat(' ', normalize-space(@class), ' '), ' meck-a11y ') or @id='toolbar-administration' or contains(@class, 'contextual')]";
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
