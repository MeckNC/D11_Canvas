<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\node\NodeInterface;

/**
 * Compares the live page, as visitors saw it, with the new page.
 *
 * It reads both finished pages, not the import's own list, so that it finds
 * what the import missed.
 */
final class Checker {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * What the live page has and the new page lacks.
   *
   * @return string[]
   *   Sentences for the reviewer.
   */
  public function missing(Source $source, int $old_nid, NodeInterface $node): array {
    $old = $source->html($old_nid);
    if ($old === NULL) {
      return ['The live page was not copied, so it could not be compared'];
    }
    $old = Answers::typos($source->key, $old_nid, $old);
    $build = $this->entityTypeManager->getViewBuilder('node')->view($node, 'full');
    $new = '<h1>' . Html::escape((string) $node->label()) . '</h1>' . $this->renderer->renderInIsolation($build);
    return self::compare($source, $old, $new, (string) $node->label());
  }

  /**
   * Compares two pages.
   */
  public static function compare(Source $source, string $old, string $new, string $title): array {
    $out = [];
    $a = self::main($old);
    $b = new \DOMXPath(Html::load($new));
    if (str_contains($new, 'Oops, something went wrong')) {
      $out[] = 'A component shows an error';
    }
    $have = self::letters(self::text($b, $b->document->documentElement));
    $done = [];
    foreach ($a->query('//h1|//h2|//h3|//h4|//h5|//h6|//p|//li|//td|//th|//a|//dt|//dd|//blockquote|//figcaption|//label|//button|//div[not(.//div|.//p|.//ul|.//ol|.//table|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6)]') as $el) {
      if ($a->query('.//p|.//li|.//h2|.//h3|.//h4|.//table|.//div', $el)->length) {
        continue;
      }
      // The title band: the new page has its own title.
      $words = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', self::text($a, $el)));
      $key = self::letters($words);
      // On a Commissioner card these are icons. Their links are checked below.
      if (str_contains($new, 'meck-cc__icons') && ($key === 'followme' || filter_var($words, FILTER_VALIDATE_EMAIL))) {
        continue;
      }
      // Commissioner cards leave this out (Mike, Jan. 1, 2027).
      if (str_contains($new, 'meck-cc__card') && preg_match('/^firstelected(in)?\d{4}$/', $key)) {
        continue;
      }
      // The site's menu and office details are the site's, not the page's.
      if (in_array($key, ['sitemenu', 'businessoffice', 'businesshours', 'officeaddress'], TRUE)) {
        continue;
      }
      if ($key === '' || isset($done[$key]) || $el->nodeName === 'h1') {
        continue;
      }
      $done[$key] = TRUE;
      // The number of a section can stand apart from its words.
      $bare = self::letters((string) preg_replace('/^\d+\.\s*/', '', $words));
      if (!str_contains($have, $key) && ($bare === '' || !str_contains($have, $bare))) {
        $inside = FALSE;
        foreach ($done as $k => $_) {
          $inside = $inside || ($k !== $key && str_contains((string) $k, $key));
        }
        // A name and a role in one line may be in two places now.
        $pieces = array_filter(array_map(self::letters(...), preg_split('/,|\band\b/u', $words) ?: []));
        $inside = $inside || (count($pieces) > 1 && array_filter($pieces, static fn(string $p): bool => !str_contains($have, $p)) === []);
        if (!$inside) {
          $out[] = 'Words: "' . mb_substr($words, 0, 160) . '"';
        }
      }
    }
    $links = [];
    foreach ($b->query('//a[@href]') as $l) {
      $links[self::address($source, $l->getAttribute('href'))] = TRUE;
    }
    foreach ($b->query('//iframe[@src]') as $l) {
      $links[self::address($source, $l->getAttribute('src'))] = TRUE;
    }
    $seen = [];
    foreach ($a->query('//a[@href]') as $l) {
      [$href] = $source->link($l->getAttribute('href'));
      $key = self::address($source, $href);
      if ($href === '' || $href[0] === '#' || isset($seen[$key])) {
        continue;
      }
      $seen[$key] = TRUE;
      if (!isset($links[$key])) {
        $out[] = 'Link: ' . mb_substr($href, 0, 200);
      }
    }
    $pictures = static function (\DOMXPath $x): array {
      $found = [];
      foreach ($x->query('//img[@src]') as $img) {
        $src = $img->getAttribute('src');
        $found[preg_match('~widen\.net/content/([a-z0-9]+)/~i', $src, $m) ? strtolower($m[1]) : basename((string) parse_url($src, PHP_URL_PATH))] = trim($img->getAttribute('alt'));
      }
      return $found;
    };
    $was = $pictures($a);
    $is = $pictures($b);
    $lost = array_diff_key($was, $is);
    if (count($is) < count($was)) {
      $out[] = 'Pictures: ' . count($was) . ' on the live page, ' . count($is) . ' here. Look for: ' . implode('; ', array_slice(array_map(static fn($k, $v): string => $v !== '' ? $v : (string) $k, array_keys($lost), $lost), 0, 6));
    }
    foreach ($b->query('//*[@style and not(ancestor-or-self::*[starts-with(name(), "svg")])]|//style') as $el) {
      if ($el->nodeName === 'style' || !preg_match('/--|^\s*(object-position|white-space)\s*:/', $el->getAttribute('style'))) {
        $out[] = 'Old style left in the page: ' . mb_substr($el->nodeName === 'style' ? $el->textContent : $el->getAttribute('style'), 0, 80);
      }
    }
    foreach ($b->query('//*[contains(@class, "meckco-")]') as $el) {
      // The theme's own headings use meckco-heading-N too.
      if (!preg_match('/^(\S+__\S+\s+)meckco-heading-\d$/', trim($el->getAttribute('class')))) {
        $out[] = 'An old class is left in the page: ' . $el->getAttribute('class');
      }
    }
    return array_values(array_unique($out));
  }

  /**
   * The live page's own part, without listings that change each day.
   */
  private static function main(string $html): \DOMXPath {
    $previous = libxml_use_internal_errors(TRUE);
    $dom = new \DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xp = new \DOMXPath($dom);
    $main = $xp->query('//main')->item(0) ?? $dom->getElementsByTagName('body')->item(0);
    $clean = new \DOMDocument();
    $clean->appendChild($clean->importNode($main, TRUE));
    $xp = new \DOMXPath($clean);
    $has = static fn(string $c): string => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
    foreach (iterator_to_array($xp->query('//script|//style|//noscript|//nav|//*[' . $has('views-element-container') . ' or ' . $has('usa-breadcrumb') . ' or ' . $has('usa-sidenav') . ' or ' . $has('meckco-office-location-content') . ' or ' . $has('meckco-office-location-address') . ' or ' . $has('visually-hidden') . ' or ' . $has('usa-sr-only') . ']')) as $n) {
      $n->parentNode?->removeChild($n);
    }
    foreach (iterator_to_array($xp->query('//*[@style]')) as $n) {
      if (preg_match('/(?:^|;)\s*color\s*:\s*(#fff(?:fff)?\b|white\b|rgb\(\s*255\s*,\s*255\s*,\s*255\s*\))/i', $n->getAttribute('style')) && !preg_match('/background/i', $n->getAttribute('style'))) {
        $n->parentNode?->removeChild($n);
      }
    }
    return $xp;
  }

  private static function text(\DOMXPath $xp, \DOMNode $el): string {
    $t = '';
    foreach ($xp->query('.//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::svg)]', $el) as $n) {
      $t .= $n->nodeValue . ' ';
    }
    return $t;
  }

  private static function letters(string $t): string {
    return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(Cleaner::apDates($t)));
  }

  /**
   * An address without what makes no difference.
   */
  private static function address(Source $source, string $href): string {
    $href = strtolower(rawurldecode(html_entity_decode(trim($href))));
    $href = (string) preg_replace('~^https?://~', '//', $href);
    $own = '//' . strtolower((string) \Drupal::request()->getHttpHost());
    if (str_starts_with($href, "$own/")) {
      $href = substr($href, strlen($own));
    }
    if (str_starts_with($href, 'tel:')) {
      // 980-314-2000 and +19803142000 are one number.
      return 'tel:' . preg_replace('/^1(?=\d{10}$)/', '', (string) preg_replace('/\D/', '', $href));
    }
    return rtrim((string) preg_replace(['/^tel:/', '/\s+/', '~^//www\.youtube\.com/embed/([\w-]+).*~'], ['tel:', '', '//youtube/$1'], $href), '/');
  }

}
