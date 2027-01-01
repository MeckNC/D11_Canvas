<?php

declare(strict_types=1);

namespace Drupal\meck_waste_search;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * The item list is changed on the Solid Waste site only.
 */
final class EditAccess implements AccessInterface {

  public function __construct(private readonly WasteList $list) {}

  /**
   * Checks the permission and the site.
   */
  public function access(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, WasteList::PERMISSION)
      ->andIf(AccessResult::allowedIf($this->list->isHome())->addCacheContexts(['url.site']));
  }

}
