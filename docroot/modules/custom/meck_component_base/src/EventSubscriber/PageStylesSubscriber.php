<?php

declare(strict_types=1);

namespace Drupal\meck_component_base\EventSubscriber;

use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\meck_component_base\PageStyles;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Visitors' pages carry the styles they use (1.9.0; see PageStyles).
 *
 * The full style sheets load behind the page. Only for people who are not
 * signed in, so editors' tools are never affected. To turn it off, put
 * $settings['meck_page_styles'] = FALSE; in settings.php.
 */
final class PageStylesSubscriber implements EventSubscriberInterface {

  /**
   * Turns the full style sheets on together, once all are here and the browser
   * has a moment. One by one, each would lay out the whole page again.
   */
  public const SCRIPT = "(function(d,w){var l=[].slice.call(d.querySelectorAll('link[data-meck-later]')),n=0;function go(){l.forEach(function(e){e.media='all'})}function on(){if(!n++){w.requestIdleCallback?requestIdleCallback(go,{timeout:1000}):setTimeout(go,1)}}function one(){if(l.every(function(e){return e.sheet}))on()}l.forEach(function(e){e.addEventListener('load',one)});w.addEventListener('load',on);one()})(document,window)";

  public function __construct(
    protected AdminContext $adminContext,
    protected AccountInterface $currentUser,
    protected HttpKernelInterface $kernel,
    protected ThemeManagerInterface $themeManager,
    protected string $root,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After StandardsSubscriber.
    return [KernelEvents::RESPONSE => ['onResponse', -65]];
  }

  /**
   * Puts the styles in the page.
   */
  public function onResponse(ResponseEvent $event): void {
    $response = $event->getResponse();
    $request = $event->getRequest();
    if (!$event->isMainRequest() || !$response instanceof HtmlResponse || !Settings::get('meck_page_styles', TRUE)
      || !$this->currentUser->isAnonymous() || !$request->isMethodCacheable() || $this->adminContext->isAdminRoute()) {
      return;
    }
    $html = (string) $response->getContent();
    $read = function (string $address) use ($request): ?string {
      return $this->read($address, $request);
    };
    $new = self::styled($html, $read, $request->getBasePath());
    if ($new !== $html) {
      $response->setContent($new);
    }
  }

  /**
   * The page with its styles in it; unchanged when a style sheet is missing.
   *
   * @param string $html
   *   The page.
   * @param callable $read
   *   Gives the content of a file on this site by its address, or NULL.
   * @param string $base
   *   The site's base path, usually ''.
   */
  public static function styled(string $html, callable $read, string $base = ''): string {
    $head = strstr($html, '</head>', TRUE);
    if ($head === FALSE || !preg_match_all('~<link\b[^>]*>~i', $head, $m)) {
      return $html;
    }
    $get = static fn(string $tag, string $name): string => preg_match('/\s' . $name . '="([^"]*)"/i', $tag, $v) ? html_entity_decode($v[1], ENT_QUOTES) : '';
    $links = [];
    foreach (array_unique($m[0]) as $tag) {
      $href = $get($tag, 'href');
      if (strtolower($get($tag, 'rel')) === 'stylesheet' && in_array($get($tag, 'media'), ['all', ''], TRUE) && str_starts_with($href, $base . '/') && !str_starts_with($href, '//')) {
        $links[$tag] = $href;
      }
    }
    if (!$links) {
      return $html;
    }
    $tokens = PageStyles::tokens($html);
    preg_match_all('~<script\b([^>]*)>(.*?)</script>~is', $html, $scripts, PREG_SET_ORDER);
    foreach ($scripts as [, $attributes, $code]) {
      $src = $get($attributes, 'src');
      if ($src !== '' && str_starts_with($src, $base . '/') && !str_starts_with($src, '//')) {
        $code = (string) $read($src);
      }
      elseif (preg_match('/json/i', $get($attributes, 'type'))) {
        continue;
      }
      $tokens += PageStyles::scriptTokens($code);
    }
    $parts = [];
    foreach ($links as $href) {
      $css = $read($href);
      if ($css === NULL) {
        return $html;
      }
      array_push($parts, ...PageStyles::parse($css, dirname((string) parse_url($href, PHP_URL_PATH))));
    }
    $styles = PageStyles::choose($parts, $tokens, PageStyles::characters($html));
    if ($styles === '' || stripos($styles, '</style') !== FALSE) {
      return $html;
    }
    $first = TRUE;
    foreach ($links as $tag => $href) {
      $later = preg_match('/\smedia="[^"]*"/i', $tag)
        ? preg_replace('/\smedia="[^"]*"/i', ' media="print" data-meck-later', $tag, 1)
        : preg_replace('/^<link/i', '<link media="print" data-meck-later', $tag, 1);
      $html = substr_replace($html, ($first ? '<style id="meck-page-styles">' . $styles . '</style>' : '') . $later . '<noscript>' . $tag . '</noscript>', strpos($html, $tag), strlen($tag));
      $first = FALSE;
    }
    $html = preg_replace('~</head>~', '<script>' . self::SCRIPT . '</script></head>', $html, 1) ?? $html;
    // A very small script in the head costs a trip to the server before the
    // page can show. Put it in the page too.
    $head = (string) strstr($html, '</head>', TRUE);
    $small = preg_replace_callback('~<script\s+src="([^"]+)"\s*></script>~i', static function (array $m) use ($read, $base): string {
      $src = html_entity_decode($m[1], ENT_QUOTES);
      $code = str_starts_with($src, $base . '/') && !str_starts_with($src, '//') ? (string) $read($src) : '';
      return $code === '' || strlen($code) > 8192 || preg_match('~</script|<!--|currentScript|sourceMappingURL~i', $code) ? $m[0] : '<script>' . $code . '</script>';
    }, $head);
    return is_string($small) ? $small . substr($html, strlen($head)) : $html;
  }

  /**
   * The content of a style sheet or script of this site.
   */
  protected function read(string $address, Request $request): ?string {
    $path = rawurldecode((string) parse_url($address, PHP_URL_PATH));
    $path = substr($path, strlen($request->getBasePath()));
    if (str_contains($path, '..') || !preg_match('/\.(css|js)$/', $path)) {
      return NULL;
    }
    if (is_file($this->root . $path)) {
      return (string) file_get_contents($this->root . $path);
    }
    // Drupal makes its combined files, and a few modules their own scripts,
    // when a browser first asks. Ask now.
    $theme = $this->themeManager->getActiveTheme();
    try {
      $sub = Request::create($address, 'GET', [], [], [], array_diff_key($request->server->all(), ['HTTP_IF_NONE_MATCH' => 1, 'HTTP_IF_MODIFIED_SINCE' => 1, 'HTTP_RANGE' => 1, 'QUERY_STRING' => 1, 'REQUEST_URI' => 1]));
      if ($request->hasSession()) {
        $sub->setSession($request->getSession());
      }
      $response = $this->kernel->handle($sub, HttpKernelInterface::SUB_REQUEST, FALSE);
      $content = $response->isSuccessful() ? $response->getContent() : FALSE;
      if ($content === FALSE && $response->isSuccessful() && is_file($this->root . $path)) {
        $content = file_get_contents($this->root . $path);
      }
      return is_string($content) ? $content : NULL;
    }
    catch (\Throwable) {
      return NULL;
    }
    finally {
      $this->themeManager->setActiveTheme($theme);
    }
  }

}
