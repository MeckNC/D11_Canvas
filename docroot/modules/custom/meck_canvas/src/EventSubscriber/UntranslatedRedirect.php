<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\EventSubscriber;

use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\meck_canvas\Languages;
use Drupal\node\NodeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends a page's address in a language it is not published in to its own.
 *
 * Visitors only see pages that are translated: /es/some-page with no
 * published Spanish version goes to /some-page (302, so it follows once the
 * page is translated). A language made inactive on the County languages
 * page goes there too, even where a translation is kept.
 *
 * A page's address (alias) exists only in the languages it is translated
 * into, so /es/some-page for an untranslated page is "not found" before it
 * reaches the page: notFound() looks the address up in the site language
 * and sends it there too. Only for viewing a page; editing and admin pages are
 * left alone.
 */
final class UntranslatedRedirect implements EventSubscriberInterface {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly LanguageManagerInterface $languageManager,
    private readonly Languages $languages,
    private readonly AliasManagerInterface $aliasManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After routing (32), so the page is known.
    return [
      KernelEvents::REQUEST => ['redirect', 28],
      // Before Drupal shows its "Page not found" page (priority -50 and up).
      KernelEvents::EXCEPTION => ['notFound', 60],
    ];
  }

  /**
   * Redirects when the page has no published version in the asked language.
   */
  public function redirect(RequestEvent $event): void {
    if (!$event->isMainRequest() || !$this->languageManager->isMultilingual()
      || $this->routeMatch->getRouteName() !== 'entity.node.canonical') {
      return;
    }
    $node = $this->routeMatch->getParameter('node');
    if (!$node instanceof NodeInterface) {
      return;
    }
    $asked = $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId();
    $own = $node->getUntranslated()->language()->getId();
    if ($asked === $own || in_array($asked, [LanguageInterface::LANGCODE_NOT_SPECIFIED, LanguageInterface::LANGCODE_NOT_APPLICABLE], TRUE)) {
      return;
    }
    if ($this->languages->isActive($asked) && $node->hasTranslation($asked) && $node->getTranslation($asked)->isPublished()) {
      return;
    }
    $url = $node->getUntranslated()->toUrl('canonical', [
      'language' => $this->languageManager->getLanguage($own),
      'query' => $event->getRequest()->query->all(),
      'absolute' => TRUE,
    ])->toString();
    $response = new TrustedRedirectResponse($url, 302);
    $response->getCacheableMetadata()
      ->addCacheableDependency($node)
      ->addCacheTags(['config:meck_canvas.languages'])
      ->addCacheContexts(['languages:language_content', 'url.query_args']);
    $event->setResponse($response);
  }


  /**
   * /xx/some-page "not found": if some-page is a page's address in the site
   * language, sends the visitor there.
   */
  public function notFound(ExceptionEvent $event): void {
    if (!$event->isMainRequest() || !$event->getThrowable() instanceof NotFoundHttpException || !$this->languageManager->isMultilingual()) {
      return;
    }
    $request = $event->getRequest();
    if (!in_array($request->getMethod(), ['GET', 'HEAD'], TRUE)) {
      return;
    }
    $default = $this->languageManager->getDefaultLanguage();
    $prefixes = (array) \Drupal::config('language.negotiation')->get('url.prefixes');
    $path = '/' . ltrim($request->getPathInfo(), '/');
    $parts = explode('/', $path, 3);
    $prefix = $parts[1] ?? '';
    $code = array_search($prefix, $prefixes, TRUE);
    if ($prefix === '' || $code === FALSE || $code === $default->getId() || !isset($parts[2])) {
      return;
    }
    $alias = '/' . $parts[2];
    $system = $this->aliasManager->getPathByAlias($alias, $default->getId());
    if ($system === $alias || !preg_match('#^/node/(\d+)$#', $system, $m)) {
      return;
    }
    $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) $m[1]);
    if (!$node instanceof NodeInterface || !$node->access('view')) {
      return;
    }
    $url = $node->getUntranslated()->toUrl('canonical', [
      'language' => $default,
      'query' => $request->query->all(),
      'absolute' => TRUE,
    ])->toString();
    $response = new TrustedRedirectResponse($url, 302);
    $response->getCacheableMetadata()
      ->addCacheableDependency($node)
      ->addCacheTags(['config:meck_canvas.languages'])
      ->addCacheContexts(['url.path', 'url.query_args']);
    $event->setResponse($response);
  }

}
