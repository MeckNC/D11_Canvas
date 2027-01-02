<?php

declare(strict_types=1);

namespace Drupal\meck_page_title_color;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\meck_colors\Palette;
use Drupal\node\NodeInterface;

/**
 * Applies the title setting to the page's rendered main region.
 */
final class TitleBand implements TrustedCallbackInterface {

  public static function trustedCallbacks(): array {
    return ['prepare', 'apply'];
  }

  /**
   * Attaches title-band settings and cache metadata to supported pages.
   */
  public static function prepare(array $page): array {
    $route = \Drupal::routeMatch();
    $notFound = \Drupal::service('cache_context.meck_not_found');
    CacheableMetadata::createFromRenderArray($page)
      ->addCacheContexts(['meck_not_found'])
      ->applyTo($page);
    if ($notFound->getContext() === '404') {
      CacheableMetadata::createFromRenderArray($page)
        ->addCacheContexts(['route', 'languages:language_interface'])
        ->addCacheTags(Palette::TAGS)
        ->applyTo($page);
      $color = \Drupal::service('meck_page_title_color.colors')->resolve('county_2020/poppy_red_adjusted');
      if ($color) {
        $page['#meck_title_band'] = [
          'title' => (string) t('Page not found'),
          'summary' => (string) t('The page you requested could not be found.'),
          'default_404_message' => (string) t('The requested page could not be found.'),
          'color' => $color,
        ];
        $page['#post_render'][] = [self::class, 'apply'];
        $page['#attached']['library'][] = 'meck_page_title_color/title';
      }
      return $page;
    }

    $node = $route->getRouteName() === 'entity.node.canonical' ? $route->getParameter('node') : NULL;
    if (!$node instanceof NodeInterface || !$node->hasField(FieldSetup::FIELD)) {
      return $page;
    }

    $items = $node->get(FieldSetup::FIELD);
    $access = $items->access('view', NULL, TRUE);
    CacheableMetadata::createFromRenderArray($page)
      ->addCacheContexts(['route'])
      ->addCacheTags(Palette::TAGS)
      ->addCacheableDependency($node)
      ->addCacheableDependency($access)
      ->applyTo($page);
    if (!$access->isAllowed()) {
      return $page;
    }

    $item = $items->first();
    $hidden = (bool) ($item->hide_title ?? FALSE);
    $ref = (string) ($item->value ?? '');
    if ($ref === '' && in_array($node->bundle(), FieldSetup::PAGE_DEFAULT_BUNDLES, TRUE)) {
      $ref = SiteDefaults::titleColor();
      CacheableMetadata::createFromRenderArray($page)->addCacheTags(['config:' . SiteDefaults::CONFIG])->applyTo($page);
    }
    $color = $hidden ? NULL : \Drupal::service('meck_page_title_color.colors')->resolve($ref);
    // 1.3.0: people who can edit the page see a hidden title in place,
    // with the red stripes and "Hidden" label hidden Layout Builder blocks
    // get, so they know visitors do not see it.
    $editor = FALSE;
    if ($hidden) {
      $update = $node->access('update', NULL, TRUE);
      CacheableMetadata::createFromRenderArray($page)->addCacheableDependency($update)->applyTo($page);
      $editor = $update->isAllowed();
    }
    if ($hidden || $color) {
      $page['#meck_title_band'] = [
        'title' => (string) $node->label(),
        'hidden' => $hidden,
        'editor' => $editor,
        'color' => $color,
      ];
      if ($editor) {
        $page['#attached']['library'][] = \Drupal::moduleHandler()->moduleExists('meck_lb_hide') ? 'meck_lb_hide/preview' : 'meck_page_title_color/hidden_preview';
      }
      $page['#post_render'][] = [self::class, 'apply'];
      $page['#attached']['library'][] = 'meck_page_title_color/title';
    }
    return $page;
  }

  /**
   * Uses actual rendered headings, including heroes provided by other modules.
   */
  public static function apply($markup, array $element) {
    $settings = $element['#meck_title_band'];
    $document = Html::load((string) $markup);
    $xpath = new \DOMXPath($document);
    $main = $xpath->query('(//main | //*[@role="main"])[1]')->item(0);
    if (!$main instanceof \DOMElement) {
      return $markup;
    }
    if (isset($settings['default_404_message'])) {
      return self::applyNotFound($main, $xpath, $settings);
    }

    $titles = [];
    $heroes = [];
    $other = [];
    foreach ($xpath->query('.//h1', $main) as $heading) {
      $classes = preg_split('/\s+/', trim($heading->getAttribute('class')));
      if (array_intersect($classes, ['meck-page-title', 'page-title', 'meck-news-header__title'])
        || in_array($heading->getAttribute('id'), ['event-title', 'park-title'], TRUE)
        || $xpath->evaluate('boolean(ancestor::*[contains(concat(" ", normalize-space(@class), " "), " block-page-title-block ")])', $heading)) {
        $titles[] = $heading;
      }
      elseif (self::isHero($heading, $main)) {
        $heroes[] = $heading;
      }
      elseif (trim($heading->textContent) === $settings['title']) {
        $titles[] = $heading;
      }
      else {
        $other[] = $heading;
      }
    }

    if (!$settings['hidden']) {
      if (!$titles) {
        return $markup;
      }
      $heading = $titles[0];
      // 1.7.1: a news story's title sits in the news header's own light
      // band; it gets no color band of its own.
      if (self::hasClass($heading, 'meck-news-header__title')) {
        return $markup;
      }
      $band = self::nodeTitleHeader($heading) ?? $heading;
      // Preserve an explicit title band already rendered by the component.
      if (self::hasClass($band, 'meck-title-band')) {
        return $markup;
      }
      if ($band !== $heading && self::hasClass($heading, 'meck-title-band')) {
        $classes = preg_split('/\s+/', trim($heading->getAttribute('class')));
        $heading->setAttribute('class', implode(' ', array_diff($classes, ['meck-title-band'])));
        $style = trim(preg_replace(
          '/(^|;)\s*--meck-title-band-(?:background|foreground)\s*:[^;]*/',
          '',
          $heading->getAttribute('style'),
        ), '; ');
        if ($style === '') {
          $heading->removeAttribute('style');
        }
        else {
          $heading->setAttribute('style', $style);
        }
      }
      $color = $settings['color'];
      self::addClass($band, 'meck-title-band');
      $style = rtrim($band->getAttribute('style'), '; ');
      $band->setAttribute('style', ($style === '' ? '' : "$style; ")
        . '--meck-title-band-background: ' . $color['hex']
        . '; --meck-title-band-foreground: ' . $color['foreground']['text']);
      return Markup::create(Html::serialize($document));
    }

    // 1.7.0: with the title hidden under a hero, the breadcrumb moves from
    // the title header to just below the hero, for visitors and editors.
    if ($heroes) {
      self::moveBreadcrumb($xpath, $titles, $heroes[0], $main);
    }

    if (!empty($settings['editor'])) {
      return self::applyEditorPreview($document, $main, $titles, $heroes, $settings);
    }

    // A rendered hero already provides the primary heading. News, Event and
    // Park headers above are their bundles' existing page title surfaces.
    $primary = $heroes[0] ?? $titles[0] ?? NULL;
    foreach ($titles as $title) {
      $header = self::nodeTitleHeader($title);
      if ($header) {
        foreach ($xpath->query('./p[contains(concat(" ", normalize-space(@class), " "), " meck-node-title__summary ")]', $header) as $summary) {
          $header->removeChild($summary);
        }
      }
      if ($title !== $primary) {
        $title->parentNode->removeChild($title);
      }
      // A header left with nothing in it (its breadcrumb moved below the
      // hero) goes too.
      if ($header && $header->parentNode && !$xpath->query('./*', $header)->length && trim($header->textContent) === '') {
        $header->parentNode->removeChild($header);
      }
    }
    // Preserve secondary headlines and their IDs at the next heading level.
    foreach (array_merge(array_slice($heroes, 1), $other) as $heading) {
      self::demoteHeading($heading);
    }
    if (!$heroes) {
      if (!$primary) {
        $primary = $document->createElement('h1');
        $primary->appendChild($document->createTextNode($settings['title']));
        $main->insertBefore($primary, $main->firstChild);
      }
      self::addClass($primary, 'visually-hidden');
    }

    return Markup::create(Html::serialize($document));
  }

  /**
   * Moves the title header's breadcrumb to just below the hero (1.7.0).
   *
   * The breadcrumb goes after the layout section that holds the hero (or
   * after the hero's outermost box when it is not in a section), in a
   * div.meck-title-breadcrumb, so it keeps the page's content gutter.
   */
  private static function moveBreadcrumb(\DOMXPath $xpath, array $titles, \DOMElement $hero, \DOMElement $main): void {
    $crumb = NULL;
    foreach ($titles as $title) {
      $header = self::nodeTitleHeader($title);
      $crumb = $header ? $xpath->query('./div[contains(concat(" ", normalize-space(@class), " "), " meck-node-title__breadcrumb ")]', $header)->item(0) : NULL;
      if ($crumb) {
        break;
      }
    }
    if (!$crumb instanceof \DOMElement) {
      return;
    }
    // 1.7.6 (Mike, Dec. 26, 2026): a Meck Hero is the title band of its page,
    // so the breadcrumb goes inside it, above the H1, as on other pages.
    if ($hero->parentNode instanceof \DOMElement && self::hasClass($hero->parentNode, 'meck-hero__inner')) {
      $row = $hero->ownerDocument->createElement('div');
      $row->setAttribute('class', 'meck-hero__breadcrumb');
      foreach (iterator_to_array($crumb->childNodes) as $child) {
        $row->appendChild($child);
      }
      $crumb->parentNode->removeChild($crumb);
      $hero->parentNode->insertBefore($row, $hero);
      return;
    }
    // Jan. 1, 2027: the same for the department home hero, in place of its own
    // one-step breadcrumb, which only the site's home page needs.
    if ($hero->parentNode instanceof \DOMElement && self::hasClass($hero->parentNode, 'meck-hero-search__main')) {
      foreach (iterator_to_array($xpath->query('./nav', $hero->parentNode)) as $own) {
        $own->parentNode->removeChild($own);
      }
      foreach (iterator_to_array($crumb->childNodes) as $child) {
        if ($child instanceof \DOMElement) {
          self::addClass($child, 'meck-hero-search__breadcrumb');
        }
        $hero->parentNode->insertBefore($child, $hero);
      }
      $crumb->parentNode->removeChild($crumb);
      return;
    }
    $anchor = NULL;
    $outer = NULL;
    for ($element = $hero->parentNode; $element instanceof \DOMElement && $element !== $main; $element = $element->parentNode) {
      if (self::hasClass($element, 'meck-section')) {
        $anchor = $element;
        break;
      }
      if ($element->hasAttribute('data-meck-hero') || preg_match('/(?:^|[\s_-])hero(?:$|[\s_-])/i', $element->getAttribute('class') . ' ' . $element->getAttribute('id'))) {
        $outer = $element;
      }
    }
    $anchor ??= $outer;
    if (!$anchor || !$anchor->parentNode) {
      return;
    }
    $row = $hero->ownerDocument->createElement('div');
    $row->setAttribute('class', 'meck-title-breadcrumb');
    $row->appendChild($crumb);
    $anchor->parentNode->insertBefore($row, $anchor->nextSibling);
  }

  /**
   * A hidden title as page editors see it (1.3.0).
   *
   * The title (its header band when there is one) stays where it is, under
   * the hidden-block treatment: red diagonal stripes, a dashed outline and
   * a "Hidden" label (meck_lb_hide's preview styles). Visitors never get
   * this markup. When a hero already gives the page its H1, the preview
   * title is hidden from screen readers so the page keeps one H1.
   */
  private static function applyEditorPreview(\DOMDocument $document, \DOMElement $main, array $titles, array $heroes, array $settings): Markup {
    $title = $titles[0] ?? NULL;
    if (!$title) {
      $title = $document->createElement('h1');
      $title->setAttribute('class', 'meck-page-title');
      $title->appendChild($document->createTextNode($settings['title']));
      $main->insertBefore($title, $main->firstChild);
    }
    $box = self::nodeTitleHeader($title) ?? $title;
    if ($box === $title) {
      // Wrap a bare heading so the label sits above it.
      $wrap = $document->createElement('div');
      $title->parentNode->insertBefore($wrap, $title);
      $wrap->appendChild($title);
      $box = $wrap;
    }
    self::addClass($box, 'meck-lb-hide-preview');
    self::addClass($box, 'meck-title-hidden-preview');
    $badge = $document->createElement('span');
    $badge->setAttribute('class', 'meck-lb-hide-preview__badge');
    $badge->appendChild($document->createTextNode((string) t('Hidden')));
    $hint = $document->createElement('span');
    $hint->setAttribute('class', 'visually-hidden');
    $hint->appendChild($document->createTextNode(' ' . (string) t('page title: visitors do not see it. Change it under "Hide page title" when editing the page.')));
    $badge->appendChild($hint);
    $box->insertBefore($badge, $box->firstChild);
    if ($heroes) {
      $box->setAttribute('aria-hidden', 'true');
    }
    return Markup::create(Html::serialize($document));
  }

  /**
   * Replaces the rendered error title or inserts a band before the content.
   */
  private static function applyNotFound(\DOMElement $main, \DOMXPath $xpath, array $settings): Markup {
    $document = $main->ownerDocument;
    $band = $document->createElement('header');
    $band->setAttribute('class', 'meck-node-title meck-title-band');
    $color = $settings['color'];
    $band->setAttribute('style', '--meck-title-band-background: ' . $color['hex']
      . '; --meck-title-band-foreground: ' . $color['foreground']['text']);

    $title = $document->createElement('h1');
    $title->setAttribute('class', 'meck-page-title');
    $title->appendChild($document->createTextNode($settings['title']));
    $band->appendChild($title);

    $summary = $document->createElement('p');
    $summary->setAttribute('class', 'meck-node-title__summary');
    $summary->appendChild($document->createTextNode($settings['summary']));
    $band->appendChild($summary);

    foreach ($xpath->query('.//text()', $main) as $message) {
      if (trim($message->textContent) === $settings['default_404_message']) {
        $message->parentNode->removeChild($message);
      }
    }

    foreach ($xpath->query('.//h1', $main) as $heading) {
      $header = self::nodeTitleHeader($heading);
      if ($header || self::hasClass($heading, 'meck-page-title') || self::hasClass($heading, 'page-title')) {
        $oldTitle = $header ?? $heading;
        if (!$band->parentNode) {
          $oldTitle->parentNode->replaceChild($band, $oldTitle);
        }
        else {
          $oldTitle->parentNode->removeChild($oldTitle);
        }
      }
      else {
        self::demoteHeading($heading);
      }
    }
    if (!$band->parentNode) {
      $main->insertBefore($band, $main->firstChild);
    }

    return Markup::create(Html::serialize($document));
  }

  /**
   * Preserves secondary heading content and attributes at the next level.
   */
  private static function demoteHeading(\DOMElement $heading): void {
    $secondary = $heading->ownerDocument->createElement('h2');
    foreach ($heading->attributes as $attribute) {
      $secondary->setAttribute($attribute->name, $attribute->value);
    }
    while ($heading->firstChild) {
      $secondary->appendChild($heading->firstChild);
    }
    $heading->parentNode->replaceChild($secondary, $heading);
  }

  /**
   * Recognizes the shipped hero classes and other marked hero wrappers.
   */
  private static function isHero(\DOMElement $heading, \DOMElement $main): bool {
    for ($element = $heading; $element instanceof \DOMElement && $element !== $main; $element = $element->parentNode) {
      $marker = $element->getAttribute('class') . ' ' . $element->getAttribute('id');
      if ($element->hasAttribute('data-meck-hero') || preg_match('/(?:^|[\s_-])hero(?:$|[\s_-])/i', $marker)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Finds the theme wrapper that holds the heading and optional summary.
   */
  private static function nodeTitleHeader(\DOMElement $heading): ?\DOMElement {
    $parent = $heading->parentNode;
    return $parent instanceof \DOMElement && $parent->tagName === 'header' && self::hasClass($parent, 'meck-node-title')
      ? $parent
      : NULL;
  }

  private static function hasClass(\DOMElement $element, string $class): bool {
    return in_array($class, preg_split('/\s+/', $element->getAttribute('class')), TRUE);
  }

  private static function addClass(\DOMElement $element, string $class): void {
    $element->setAttribute('class', trim($element->getAttribute('class') . ' ' . $class));
  }

}
