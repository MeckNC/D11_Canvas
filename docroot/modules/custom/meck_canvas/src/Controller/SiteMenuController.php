<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Session\AccountInterface;

/**
 * The site menu inside Canvas (meck_canvas 0.19.0, Dec. 19, 2026).
 *
 * The same sections as the Gin sidebar (core Navigation), read from the
 * admin menu with the user's access, two levels deep. js/site-menu.js draws
 * it in a panel that slides out from Canvas's left bar.
 */
final class SiteMenuController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(
    private readonly MenuLinkTreeInterface $menuTree,
    private readonly AccountInterface $currentUser,
  ) {}

  public function menu(): CacheableJsonResponse {
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['user.permissions', 'languages:language_interface']);
    $cache->addCacheTags(['config:system.menu.admin']);
    $parameters = (new MenuTreeParameters())->setRoot('system.admin')->excludeRoot()->setMaxDepth(2)->onlyEnabledLinks();
    $tree = $this->menuTree->load('admin', $parameters);
    $tree = $this->menuTree->transform($tree, [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ]);
    $item = static function ($element) use ($cache): ?array {
      if (!$element->access || !$element->access->isAllowed()) {
        return NULL;
      }
      $cache->addCacheableDependency($element->access);
      $url = $element->link->getUrlObject();
      $generated = $url->toString(TRUE);
      $cache->addCacheableDependency($generated);
      return [
        'title' => (string) $element->link->getTitle(),
        'description' => (string) $element->link->getDescription(),
        'url' => $generated->getGeneratedUrl(),
      ];
    };
    $sections = [];
    foreach ($tree as $element) {
      $section = $item($element);
      if ($section === NULL) {
        continue;
      }
      $section['children'] = [];
      foreach ($element->subtree as $child) {
        if ($link = $item($child)) {
          $section['children'][] = $link;
        }
      }
      $sections[] = $section;
    }
    $response = new CacheableJsonResponse([
      'sections' => $sections,
      'account' => [
        'name' => $this->currentUser->getDisplayName(),
        'url' => '/user',
      ],
    ]);
    $response->addCacheableDependency($cache);
    return $response;
  }

}
