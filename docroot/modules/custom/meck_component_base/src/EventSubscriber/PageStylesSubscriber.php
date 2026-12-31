<?php

declare(strict_types=1);

namespace Drupal\meck_component_base\EventSubscriber;

use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\meck_component_base\HeroPhoto;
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
 * signed in, so editors' tools are never affected. The hero photo comes first
 * and from this site (1.10.0; see HeroPhoto). To turn it all off, put
 * $settings['meck_page_styles'] = FALSE; in settings.php.
 */
final class PageStylesSubscriber implements EventSubscriberInterface {

  /**
   * Lets the hero photo load first, then the rest (1.10.0).
   *
   * On a slow phone everything on a page shares one narrow connection and one
   * slow processor. When the page has a hero photo, the scripts (Tag Manager
   * too), the full style sheets and the photos lower on the page
   * (loading="lazy") start once it shows: at the latest after four seconds, or
   * at once when someone taps or types. Without JavaScript nothing is held
   * back.
   *
   * To the scripts the page is still loading until the last of them is in, as
   * on any page: document.readyState says so, and what they do at
   * DOMContentLoaded (Drupal's behaviors) or load runs then, in order.
   *
   * The full style sheets are then turned on together, once all are here and
   * the browser has a moment. One by one, each would lay out the whole page
   * again.
   */
  public const SCRIPT = <<<'JS'
!function(t,e){var r,n,a=[].slice.call(t.querySelectorAll("link[data-meck-later]")),i=0,c=0,o=0,s=[],u=0,d=0,l=["pointerdown","keydown","touchstart"];function f(){a.forEach(function(t){t.media="all"})}function h(){c++||(e.requestIdleCallback?requestIdleCallback(f,{timeout:1e3}):setTimeout(f,1))}function m(){++i>=a.length&&h()}function b(t){var e=t.getAttribute("src"),r=t.getAttribute("width"),n=t.getAttribute("height");"lazy"==t.getAttribute("loading")&&e&&"data:"!=e.slice(0,5)&&!t.hasAttribute("data-src")&&"PICTURE"!=t.parentNode.nodeName&&(t.setAttribute("data-src",e),t.hasAttribute("srcset")&&(t.setAttribute("data-srcset",t.getAttribute("srcset")),t.removeAttribute("srcset")),r&&n?t.src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='"+parseInt(r,10)+"' height='"+parseInt(n,10)+"'/%3E":t.removeAttribute("src"),s.push(t))}function v(){if(u){var r=[].slice.call(t.querySelectorAll("script[data-meck-src]")),n=1,a=[],i=[];r.length&&(c(t),c(e),Object.defineProperty(t,"readyState",{configurable:!0,get:function(){return"loading"}}),r.filter(function(t){return!t.hasAttribute("defer")}).concat(r.filter(function(t){return t.hasAttribute("defer")})).forEach(function(e){var r=t.createElement("script");[].forEach.call(e.attributes,function(t){"type"!=t.name&&"data-meck-type"!=t.name&&"data-meck-src"!=t.name&&r.setAttribute(t.name,t.value)}),e.hasAttribute("data-meck-type")&&(r.type=e.getAttribute("data-meck-type")),r.async=e.hasAttribute("async"),r.async||(n++,r.addEventListener("load",o),r.addEventListener("error",o)),r.src=e.getAttribute("data-meck-src"),e.parentNode.replaceChild(r,e)}),o())}function c(t){var r=t.addEventListener;t.addEventListener=function(n,c){c&&"DOMContentLoaded"==n?a.push([t,n,c]):c&&"load"==n&&t==e&&d?i.push([t,n,c]):r.apply(t,arguments)}}function o(){--n||(delete t.addEventListener,delete e.addEventListener,delete t.readyState,a.concat(i).forEach(function(t){setTimeout(function(){var e=new Event(t[1]);t[2].handleEvent?t[2].handleEvent(e):t[2].call(t[0],e)},0)}))}}function E(){o++||(r&&r.disconnect(),l.forEach(function(t){e.removeEventListener(t,E,!0)}),v(),s.forEach(function(t){t.hasAttribute("data-srcset")&&(t.setAttribute("srcset",t.getAttribute("data-srcset")),t.removeAttribute("data-srcset")),t.hasAttribute("data-src")&&(t.setAttribute("src",t.getAttribute("data-src")),t.removeAttribute("data-src"))}),a.forEach(function(t){!function(t){t.sheet?m():(t.addEventListener("load",m),t.addEventListener("error",m))}(t),t.hasAttribute("data-href")&&(t.href=t.getAttribute("data-href"),t.removeAttribute("data-href"))}))}function A(){var t=e.PerformanceObserver,r="largest-contentful-paint";if(!t||(t.supportedEntryTypes||[]).indexOf(r)<0)return e.requestAnimationFrame(function(){setTimeout(E,0)});new t(function(t,e){t.getEntries().some(function(t){return t.element==n})&&(e.disconnect(),E())}).observe({type:r,buffered:!0}),setTimeout(E,500)}if(e.addEventListener("load",function(){d=1,o&&h()}),!t.querySelector("link[data-href]"))return E();(r=new MutationObserver(function(t){t.forEach(function(t){[].forEach.call(t.addedNodes,function(t){"IMG"==t.nodeName?b(t):t.firstElementChild&&[].forEach.call(t.querySelectorAll("img"),b)})})})).observe(t.documentElement,{childList:!0,subtree:!0}),l.forEach(function(t){e.addEventListener(t,E,{capture:!0,passive:!0})}),t.addEventListener("DOMContentLoaded",function(){if(u=1,o)return v();(n=t.querySelector('img[fetchpriority="high"]'))?n.complete?A():(n.addEventListener("load",A),n.addEventListener("error",E)):E()}),setTimeout(E,4e3)}(document,window);
JS;

  public function __construct(
    protected AdminContext $adminContext,
    protected AccountInterface $currentUser,
    protected HttpKernelInterface $kernel,
    protected ThemeManagerInterface $themeManager,
    protected string $root,
    protected HeroPhoto $heroPhoto,
    protected FileUrlGeneratorInterface $urls,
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
    $new = $this->heroPhoto->local($html, $this->urls->generateString(HeroPhoto::DIRECTORY), $response->getCacheableMetadata()->getCacheTags());
    $new = self::styled($new, $read, $request->getBasePath());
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
    // Only a page with a hero photo holds the rest back (see SCRIPT).
    $hero = str_contains($head, '<link rel="preload" as="image"');
    foreach ($links as $tag => $href) {
      $later = preg_match('/\smedia="[^"]*"/i', $tag)
        ? preg_replace('/\smedia="[^"]*"/i', ' media="print" data-meck-later', $tag, 1)
        : preg_replace('/^<link/i', '<link media="print" data-meck-later', $tag, 1);
      if ($hero) {
        $later = preg_replace('/\shref=/i', ' data-href=', $later, 1);
      }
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
    $html = is_string($small) ? $small . substr($html, strlen($head)) : $html;
    return $hero ? self::scripts($html) : $html;
  }

  /**
   * Makes the scripts at the end of the page wait for the hero (see SCRIPT).
   *
   * Only those after the last script that is written in the page itself, as
   * that one may need the scripts before it.
   */
  protected static function scripts(string $html): string {
    $body = strpos($html, '<body');
    if ($body === FALSE || !preg_match_all('~<script\b([^>]*)>(.*?)</script>~is', $html, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $body)) {
      return $html;
    }
    $wait = [];
    foreach ($all as $script) {
      $attributes = $script[1][0];
      $type = preg_match('/\stype="([^"]*)"/i', $attributes, $m) ? strtolower(trim($m[1])) : '';
      if (!in_array($type, ['', 'module', 'text/javascript', 'application/javascript'], TRUE)) {
        continue;
      }
      if (preg_match('/\ssrc="[^"]+"/i', $attributes)) {
        $wait[] = [$script[1][1], $attributes, $type];
      }
      elseif (trim($script[2][0]) !== '') {
        $wait = [];
      }
    }
    foreach (array_reverse($wait) as [$offset, $attributes, $type]) {
      $new = preg_replace(['/\stype="[^"]*"/i', '/\ssrc=/i'], ['', ' data-meck-src='], $attributes, 1);
      $html = substr_replace($html, ' type="text/plain"' . ($type !== '' ? ' data-meck-type="' . $type . '"' : '') . $new, $offset, strlen($attributes));
    }
    return $html;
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
