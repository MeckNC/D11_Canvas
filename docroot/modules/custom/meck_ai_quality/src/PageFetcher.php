<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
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
    return $this->inSiteTheme(fn() => $this->fetchNode($node));
  }

  /**
   * An inner request for a page, at the same secure address as the visitor's.
   *
   * Without that, the site's HTTPS rule (Acquia CMS) answered every page read
   * in a browser with a redirect, taken for a page without links (seen Dec.
   * 28, 2026). The command line was not affected.
   */
  public static function request(string $path): Request {
    $server = ['HTTP_USER_AGENT' => 'MecklenburgCounty-QA/1.0'];
    $current = \Drupal::requestStack()->getCurrentRequest();
    if (!$current) {
      return Request::create($path, 'GET', [], [], [], $server);
    }
    if ($current->isSecure() || strtolower((string) $current->server->get('HTTP_X_FORWARDED_PROTO')) === 'https') {
      $server['HTTP_X_FORWARDED_PROTO'] = 'https';
    }
    if ($current->server->get('REMOTE_ADDR')) {
      $server['REMOTE_ADDR'] = $current->server->get('REMOTE_ADDR');
    }
    return Request::create($current->getSchemeAndHttpHost() . $path, 'GET', [], [], [], $server);
  }

  private function fetchNode(NodeInterface $node): array {
    $path = $node->toUrl()->toString();
    try {
      $request = self::request($path);
      $response = $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST, FALSE);
      $html = (string) $response->getContent();
      // Any other redirect is not the page either: then it is rendered below.
      if ($response->getStatusCode() < 300 && $html !== '') {
        return ['html' => $html, 'status' => $response->getStatusCode(), 'path' => $path];
      }
    }
    catch (\Throwable) {
    }
    // Fallback: the node's own render (no header, menus or footer).
    return ['html' => $this->renderNode($node), 'status' => 200, 'path' => $path];
  }

  /**
   * Runs something in the theme that visitors see.
   *
   * A form or batch in the admin pages has the admin theme active, and a page
   * read there came out in it: without the content of Canvas pages, so its
   * links were not found (seen Dec. 28, 2026, with "Fix and publish").
   */
  private function inSiteTheme(callable $do): mixed {
    $manager = \Drupal::theme();
    $default = (string) \Drupal::config('system.theme')->get('default');
    if ($default === '' || $manager->getActiveTheme()->getName() === $default) {
      return $do();
    }
    $before = $manager->getActiveTheme();
    $manager->setActiveTheme(\Drupal::service('theme.initialization')->getActiveThemeByName($default));
    try {
      return $do();
    }
    finally {
      $manager->setActiveTheme($before);
    }
  }

  /**
   * This revision of a node rendered alone (also drafts and unsaved
   * changes), wrapped in a minimal page with <main>.
   */
  public function render(NodeInterface $node): string {
    // As if it were live: Layout Builder shows its own blocks only to people
    // who may see the page, so a draft came out without them.
    $live = clone $node;
    $live->setPublished();
    $access = $this->entityTypeManager->getAccessControlHandler('node');
    $access->resetCache();
    try {
      return $this->inSiteTheme(fn() => $this->asVisitor(fn() => $this->renderNode($live)));
    }
    finally {
      $access->resetCache();
    }
  }

  /**
   * Runs something signed out, in a request with a session of its own.
   *
   * Content Moderation adds a form to drafts for people who may publish. The
   * form is not part of the page, and it opens the session, which fails once
   * the response has been sent: link checks after saving a draft stopped there
   * (seen Dec. 28, 2026).
   */
  private function asVisitor(callable $do): mixed {
    $stack = \Drupal::requestStack();
    $request = $stack->getCurrentRequest()?->duplicate() ?? Request::create('/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $switcher = \Drupal::service('account_switcher');
    $stack->push($request);
    $switcher->switchTo(new AnonymousUserSession());
    try {
      return $do();
    }
    finally {
      $switcher->switchBack();
      $stack->pop();
    }
  }

  private function renderNode(NodeInterface $node): string {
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
