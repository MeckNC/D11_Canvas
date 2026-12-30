<?php

declare(strict_types=1);

namespace Drupal\meck_component_base\EventSubscriber;

use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Routing\AdminContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A content security policy, and fonts that do not hold up a page (1.8.0).
 *
 * The policy is a short one that is enforced: only this site may show its
 * pages in a frame, plug-in content comes only from the County, a page
 * cannot change its base address, and everything loads over HTTPS. It does
 * not limit scripts, so analytics and embeds keep working. A policy set in
 * Security Kit is used instead.
 */
final class StandardsSubscriber implements EventSubscriberInterface {

  public const POLICY = "frame-ancestors 'self'; base-uri 'self'; object-src 'self' https://*.mecknc.gov https://*.widen.net";

  public function __construct(protected AdminContext $adminContext) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After Drupal has put the page together (HtmlResponseSubscriber, 0) and
    // Security Kit has set its headers.
    return [KernelEvents::RESPONSE => ['onResponse', -60]];
  }

  /**
   * Adds the policy and frees the page from waiting for Google Fonts.
   */
  public function onResponse(ResponseEvent $event): void {
    $response = $event->getResponse();
    if (!$event->isMainRequest() || !$response instanceof HtmlResponse) {
      return;
    }
    if (!$response->headers->has('Content-Security-Policy')) {
      $response->headers->set('Content-Security-Policy', self::POLICY . ($event->getRequest()->isSecure() ? '; upgrade-insecure-requests' : ''));
    }
    if (!$this->adminContext->isAdminRoute()) {
      $html = (string) $response->getContent();
      $new = self::hero(self::fonts($html));
      if ($new !== $html) {
        $response->setContent($new);
      }
    }
  }

  /**
   * Tells the browser about the hero photo at the top of the page.
   *
   * The first image marked fetchpriority="high" is the hero's. It starts
   * loading before the style sheets and scripts, in the size it will use.
   */
  public static function hero(string $html): string {
    if (str_contains($html, 'as="image"') || !preg_match('~<img\b[^>]*\bfetchpriority="high"[^>]*>~i', $html, $m)) {
      return $html;
    }
    $get = static fn(string $name): string => preg_match('/\s' . $name . '="([^"]*)"/i', $m[0], $v) ? $v[1] : '';
    if ($get('src') === '' || str_starts_with($get('src'), 'data:')) {
      return $html;
    }
    $link = '<link rel="preload" as="image" href="' . $get('src') . '"'
      . ($get('srcset') !== '' ? ' imagesrcset="' . $get('srcset') . '" imagesizes="' . ($get('sizes') ?: '100vw') . '"' : '')
      // Only for the screens that show it (1.9.1).
      . ($get('data-meck-media') !== '' ? ' media="' . $get('data-meck-media') . '"' : '')
      . ' fetchpriority="high">';
    // After the viewport: above it, a phone takes the page for a desktop's and
    // loads the largest photo as well.
    $after = preg_match('~<meta name="viewport"[^>]*>~i', $html) ? '~<meta name="viewport"[^>]*>~i' : '~<meta charset="[^"]*"\s*/?>~i';
    return (string) preg_replace_callback($after, static fn(array $c): string => $c[0] . "\n" . $link, $html, 1);
  }

  /**
   * Loads Google Fonts style sheets without blocking the first paint.
   *
   * The text shows at once in the fallback font (the requests already ask
   * for display=swap). Without JavaScript they load as before.
   */
  public static function fonts(string $html): string {
    return (string) preg_replace_callback('~<link\b[^>]*\bhref="https://fonts\.googleapis\.com/css[^"]*"[^>]*>~i', static function (array $m): string {
      $tag = $m[0];
      if (!preg_match('/\brel="stylesheet"/i', $tag) || !preg_match('/\bmedia="all"/i', $tag)) {
        return $tag;
      }
      return preg_replace('/\bmedia="all"/i', 'media="print" onload="this.onload=null;this.media=\'all\'"', $tag, 1) . '<noscript>' . $tag . '</noscript>';
    }, $html) ?: $html;
  }

}
