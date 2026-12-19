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
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends a page's address in a language it is not published in to its own.
 *
 * Visitors only see pages that are translated: /es/some-page with no
 * published Spanish version goes to /some-page (302, so it follows once the
 * page is translated). A language made inactive on the County languages
 * page goes there too, even where a translation is kept. Only for viewing a page; editing and admin pages are
 * left alone.
 */
final class UntranslatedRedirect implements EventSubscriberInterface {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly LanguageManagerInterface $languageManager,
    private readonly Languages $languages,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After routing (32), so the page is known.
    return [KernelEvents::REQUEST => ['redirect', 28]];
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

}
