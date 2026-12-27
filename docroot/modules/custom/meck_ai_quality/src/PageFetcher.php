<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The public HTML of a page, as an anonymous visitor gets it.
 *
 * Uses a sub-request inside Drupal, so it works on sites behind a sign-in
 * wall (the IDE) and makes no outside request. Falls back to rendering the
 * node alone when the sub-request fails.
 */
final class PageFetcher {

  public function __construct(
    private readonly HttpKernelInterface $kernel,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * HTML and status for a node's public page.
   *
   * @return array{html: string, status: int, path: string}
   */
  public function node(NodeInterface $node): array {
    $path = $node->toUrl()->toString();
    try {
      $request = Request::create($path, 'GET', [], [], [], ['HTTP_USER_AGENT' => 'MecklenburgCounty-QA/1.0']);
      $response = $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST, FALSE);
      $html = (string) $response->getContent();
      if ($response->getStatusCode() < 400 && $html !== '') {
        return ['html' => $html, 'status' => $response->getStatusCode(), 'path' => $path];
      }
    }
    catch (\Throwable) {
    }
    // Fallback: the node's own render (no header, menus or footer).
    return ['html' => $this->render($node), 'status' => 200, 'path' => $path];
  }

  /**
   * This revision of a node rendered alone (also drafts and unsaved
   * changes), wrapped in a minimal page with <main>.
   */
  public function render(NodeInterface $node): string {
    $build = $this->entityTypeManager->getViewBuilder('node')->view($node, 'full');
    $html = (string) $this->renderer->renderInIsolation($build);
    // Rendered alone, a page gets its title as a link to itself, which the
    // real page does not have (often empty, as its template hides the title).
    // It was called an empty heading and a link without text.
    if (!$node->isNew()) {
      $html = self::withoutOwnTitle($html, $node->toUrl()->toString());
    }
    $lang = $node->language()->getId();
    return '<!DOCTYPE html><html lang="' . htmlspecialchars($lang === 'und' || $lang === 'zxx' ? 'en' : $lang) . '"><body><main>' . $html . '</main></body></html>';
  }

  /**
   * Leaves out the heading that only links to the page itself.
   */
  public static function withoutOwnTitle(string $html, string $url): string {
    return (string) preg_replace('~<h2\b[^>]*>\s*<a\b[^>]*\bhref="' . preg_quote(htmlspecialchars($url), '~') . '"[^>]*\brel="bookmark"[^>]*>(?:(?!</a>).)*</a>\s*</h2>~s', '', $html, 1);
  }

  /**
   * A DOM for HTML (errors from HTML5 tags ignored).
   */
  public static function dom(string $html): \DOMDocument {
    $dom = new \DOMDocument();
    $previous = libxml_use_internal_errors(TRUE);
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return $dom;
  }

}
