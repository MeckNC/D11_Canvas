<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

/**
 * The copied live page, safe to show beside the new one.
 */
final class LivePage {

  /**
   * The page with no scripts, and with the copied stylesheets.
   *
   * @param string $html
   *   The page as a visitor got it.
   * @param string $host
   *   The live site's host, for its pictures.
   * @param \Closure $css
   *   Gives the address here of a stylesheet by its path.
   */
  public static function html(string $html, string $host, \Closure $css): string {
    $previous = libxml_use_internal_errors(TRUE);
    $dom = new \DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xp = new \DOMXPath($dom);
    foreach (iterator_to_array($xp->query('//script|//noscript|//base|//meta[@http-equiv]|//link[not(@rel="stylesheet")]|//processing-instruction()')) as $n) {
      $n->parentNode?->removeChild($n);
    }
    foreach (iterator_to_array($xp->query('//@*[starts-with(translate(name(), "ON", "on"), "on")]')) as $a) {
      $a->ownerElement->removeAttribute($a->name);
    }
    foreach ($xp->query('//link[@rel="stylesheet"]') as $l) {
      $href = $l->getAttribute('href');
      if (str_starts_with($href, '/') && !str_starts_with($href, '//')) {
        $l->setAttribute('href', $css($href));
      }
    }
    foreach (iterator_to_array($xp->query('//iframe')) as $f) {
      $src = $f->getAttribute('src') ?: $f->getAttribute('data-src');
      $box = $dom->createElement('div');
      $box->setAttribute('style', 'box-sizing:border-box;width:100%;aspect-ratio:16/9;max-height:28rem;background:#dfe1e2;color:#1b1b1b;display:flex;align-items:center;justify-content:center;padding:1rem;text-align:center;');
      $box->appendChild($dom->createTextNode((str_contains($src, 'youtu') ? 'Video: ' : (str_contains($src, '/maps') ? 'Map: ' : 'Embedded page: ')) . $src));
      $f->parentNode->replaceChild($box, $f);
    }
    $head = $dom->getElementsByTagName('head')->item(0);
    if ($head) {
      $base = $dom->createElement('base');
      $base->setAttribute('href', "https://$host/");
      $base->setAttribute('target', '_blank');
      $head->insertBefore($base, $head->firstChild);
    }
    return "<!DOCTYPE html>\n" . $dom->saveHTML($dom->documentElement);
  }

  /**
   * A stylesheet whose pictures and fonts come from the live site.
   */
  public static function css(string $css, string $path, string $host): string {
    $folder = rtrim(dirname((string) parse_url($path, PHP_URL_PATH)), '/');
    return (string) preg_replace_callback('~url\(\s*(["\']?)(?!data:|https?:|//|#)([^"\')]+)\1\s*\)~i', static function (array $m) use ($folder, $host): string {
      $p = str_starts_with($m[2], '/') ? $m[2] : "$folder/$m[2]";
      while (preg_match('~/[^/.]+/\.\./~', $p)) {
        $p = (string) preg_replace('~/[^/.]+/\.\./~', '/', $p, 1);
      }
      return "url(\"https://$host$p\")";
    }, $css);
  }

}
