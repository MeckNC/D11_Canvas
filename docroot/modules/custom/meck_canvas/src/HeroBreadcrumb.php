<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;

/**
 * Puts the breadcrumb inside the banner that opens a page (0.38.2).
 *
 * On standard pages the breadcrumb sits in the title band, above the title
 * (meck_uswds 1.0.93). On a page that starts with a Meck Hero, the hero is
 * the title band, but the theme printed the breadcrumb in a white strip above
 * it, in Canvas and wherever the page has no title band of its own.
 */
final class HeroBreadcrumb implements TrustedCallbackInterface {

  public static function trustedCallbacks(): array {
    return ['apply'];
  }

  /**
   * Moves a breadcrumb printed above the page content into the hero.
   *
   * Works on the text, not a parsed document, so Canvas's own markers in the
   * page are left exactly as they are.
   */
  public static function apply(mixed $markup, array $element): mixed {
    $html = (string) $markup;
    $main = strpos($html, '<main');
    if ($main === FALSE || !preg_match('~\s*<nav class="usa-breadcrumb meck-breadcrumb".*?</nav>~s', substr($html, 0, $main), $crumb, PREG_OFFSET_CAPTURE)) {
      return $markup;
    }
    // Only the hero that gives the page its H1, with nothing titled before it.
    if (!preg_match('~<div class="meck-hero(?:__inner|-search__main)">~', $html, $inner, PREG_OFFSET_CAPTURE, $main)) {
      return $markup;
    }
    $at = $inner[0][1] + strlen($inner[0][0]);
    // The department hero prints its own breadcrumb on a department site. On
    // any page but the home page the page's own, fuller one takes its place.
    if (preg_match('~\G\s*<nav class="[^"]*meck-hero-search__breadcrumb.*?</nav>~s', $html, $own, 0, $at)) {
      $html = substr_replace($html, '', $at, strlen($own[0]));
    }
    if (preg_match('~<h[1-6][\s>]~i', substr($html, $main, $at - $main)) || !preg_match('~\G(?:\s|<!--.*?-->)*<h1[\s>]~s', $html, $m, 0, $at)) {
      return $markup;
    }
    $nav = trim($crumb[0][0]);
    $nav = str_contains($inner[0][0], 'search')
      ? str_replace('class="usa-breadcrumb meck-breadcrumb', 'class="usa-breadcrumb meck-breadcrumb meck-hero-search__breadcrumb', $nav)
      : '<div class="meck-hero__breadcrumb">' . $nav . '</div>';
    $html = substr($html, 0, $at) . $nav . substr($html, $at);
    return Markup::create(substr_replace($html, '', $crumb[0][1], strlen($crumb[0][0])));
  }

}
