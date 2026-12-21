<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\EventSubscriber;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\meck_canvas\PageTemplates;
use Drupal\node\NodeTypeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adding a page type opens its layouts (0.35.1, Mike, Dec. 20, 2026).
 *
 * The Create menu and Add content list every content type. For a type with
 * page layouts (PageTemplates), its link opens "New page from a template"
 * with only that type's layouts instead of the empty form. "?classic=1"
 * keeps the full form, linked from the layouts page. Types without layouts
 * (news, events, ordinances, parks) are not changed.
 */
final class AddContentToTemplates implements EventSubscriberInterface {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly AccountInterface $currentUser,
    private readonly PageTemplates $templates,
  ) {}

  public static function getSubscribedEvents(): array {
    // After routing (32), before the controller.
    return [KernelEvents::REQUEST => ['redirect', 28]];
  }

  public function redirect(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$event->isMainRequest() || !$request->isMethod('GET') || $request->query->has('classic')) {
      return;
    }
    if ($this->routeMatch->getRouteName() !== 'node.add') {
      return;
    }
    $type = $this->routeMatch->getParameter('node_type');
    $bundle = $type instanceof NodeTypeInterface ? $type->id() : (string) $type;
    if ($bundle === '' || $this->templates->forBundle($this->currentUser, $bundle) === []) {
      return;
    }
    $url = Url::fromRoute('meck_canvas.new_page', [], ['query' => ['type' => $bundle]])->toString(TRUE);
    $event->setResponse(new RedirectResponse($url->getGeneratedUrl()));
  }

}
