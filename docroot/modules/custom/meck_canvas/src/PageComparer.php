<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Entity\ContentTemplate;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Compares a page shown by Layout Builder with the same page in Canvas.
 *
 * Works on the finished pages, not on settings, so a mistake in the
 * conversion can't hide itself.
 */
final class PageComparer {

  public function __construct(
    private readonly RendererInterface $renderer,
    private readonly RequestStack $requestStack,
    private readonly RouteProviderInterface $routeProvider,
    private readonly AliasManagerInterface $aliasManager,
  ) {}

  /**
   * What the Canvas page lacks.
   *
   * @return string[]
   *   One line for each kind of missing content; empty when nothing is.
   */
  public function missing(NodeInterface $node, ContentTemplate $template): array {
    $request = Request::create('/node/' . $node->id());
    $current = $this->requestStack->getCurrentRequest();
    if ($current?->hasSession()) {
      $request->setSession($current->getSession());
    }
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'entity.node.canonical');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, $this->routeProvider->getRouteByName('entity.node.canonical'));
    $request->attributes->set('node', $node);
    $request->attributes->set('_raw_variables', new InputBag(['node' => $node->id()]));
    $this->requestStack->push($request);
    try {
      $build = EntityViewDisplay::collectRenderDisplay($node, 'full')->build($node);
      // The page template prints these itself, not as part of the content.
      unset($build['title'], $build['created'], $build['uid']);
      $old = $this->facts($build);
      $new = $this->facts($template->build($node));
    }
    finally {
      $this->requestStack->pop();
    }
    return static::difference($old, $new);
  }

  /**
   * The content in $old that $new lacks.
   */
  public static function difference(array $old, array $new): array {
    $missing = [];
    foreach (['words', 'links', 'link styles', 'photos', 'headings', 'embeds'] as $kind) {
      $lost = [];
      foreach (array_count_values($old[$kind]) as $value => $count) {
        if ($count > (array_count_values($new[$kind])[$value] ?? 0)) {
          $lost[] = $value;
        }
      }
      if ($lost !== []) {
        $missing[] = count($lost) . " $kind missing: " . implode(', ', array_slice($lost, 0, 6));
      }
    }
    // A photo that kept its place but lost its alt text.
    if ($new['photos without alt'] > $old['photos without alt']) {
      $missing[] = ($new['photos without alt'] - $old['photos without alt']) . ' photos without alt text';
    }
    if (str_contains($new['html'], 'Oops, something went wrong')) {
      $missing[] = 'a component shows an error';
    }
    return $missing;
  }

  /**
   * The words, links, photos, headings and embeds of a page.
   */
  private function facts(array $build): array {
    $facts = static::read((string) $this->renderer->renderInIsolation($build));
    // /node/12 and that page's friendly address are the same link.
    $facts['links'] = array_map(fn(string $link): string => preg_match('~^/(node|media|taxonomy/term)/\d+$~', $link) ? $this->aliasManager->getAliasByPath($link) : $link, $facts['links']);
    return $facts;
  }

  /**
   * How a photo is known on both pages.
   *
   * An Acquia DAM photo by its asset address: Layout Builder shows it with
   * its file name or no alt text, Canvas with the County's (the DAM
   * description), and the query differs. Other photos by their alt text.
   */
  public static function photo(string $src, string $alt): string {
    $host = (string) parse_url($src, PHP_URL_HOST);
    if (str_ends_with($host, '.widen.net')) {
      return 'DAM photo ' . rawurldecode((string) parse_url($src, PHP_URL_PATH));
    }
    return 'alt "' . $alt . '"';
  }

  /**
   * A link with the spaces in its query collapsed and trimmed.
   *
   * Share links carry the page title, and Canvas trims a title that ends in
   * a space; the link leads to the same place either way.
   */
  public static function spaces(string $href): string {
    $query = strpos($href, '?');
    if ($query === FALSE) {
      return $href;
    }
    $parts = [];
    foreach (explode('&', substr($href, $query + 1)) as $part) {
      [$key, $value] = array_pad(explode('=', $part, 2), 2, NULL);
      $parts[] = $value === NULL ? $key : $key . '=' . rawurlencode(trim((string) preg_replace('/\s+/u', ' ', rawurldecode($value))));
    }
    return substr($href, 0, $query + 1) . implode('&', $parts);
  }

  /**
   * Reads the facts from HTML.
   */
  public static function read(string $html): array {
    $facts = ['words' => [], 'links' => [], 'link styles' => [], 'photos' => [], 'photos without alt' => 0, 'headings' => [], 'embeds' => [], 'html' => $html];
    $dom = Html::load($html);
    $xpath = new \DOMXPath($dom);
    foreach ($xpath->query('//text()[not(ancestor::script) and not(ancestor::style)]') ?: [] as $text) {
      $facts['words'] = array_merge($facts['words'], preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text->nodeValue), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
    foreach ($xpath->query('//a[@href]') ?: [] as $link) {
      $href = $link->getAttribute('href');
      // A link that became a button, or a button of another color.
      $classes = preg_split('/\s+/', trim($link->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
      sort($classes);
      $facts['link styles'][] = implode(' ', $classes);
      if (str_starts_with($href, '#') && $href !== '#') {
        // Skip links: the ID is made up for each page, so only whether it leads
        // somewhere counts.
        $target = $dom->getElementById(substr($href, 1));
        $facts['links'][] = $target ? 'a link within the page' : "$href (leads nowhere)";
        continue;
      }
      // The same number, however it is punctuated (tel:311, tel:3-1-1).
      $facts['links'][] = str_starts_with($href, 'tel:') ? 'tel:' . preg_replace('/[\s().-]+/', '', substr($href, 4)) : static::spaces($href);
    }
    foreach ($xpath->query('//img') ?: [] as $image) {
      $alt = trim($image->getAttribute('alt'));
      $facts['photos'][] = static::photo($image->getAttribute('src'), $alt);
      if ($alt === '') {
        $facts['photos without alt']++;
      }
    }
    foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') ?: [] as $heading) {
      $facts['headings'][] = $heading->nodeName . ' ' . trim(preg_replace('/\s+/u', ' ', $heading->textContent));
    }
    foreach ($xpath->query('//iframe|//video|//script[@src]|//form') ?: [] as $embed) {
      $facts['embeds'][] = $embed->nodeName . ' ' . $embed->getAttribute('src');
    }
    return $facts;
  }

}
