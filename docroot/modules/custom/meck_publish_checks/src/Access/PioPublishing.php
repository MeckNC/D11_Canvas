<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Access;

use Drupal\Core\Session\AccessPolicyBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\CalculatedPermissionsItem;
use Drupal\Core\Session\RefinableCalculatedPermissionsInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * PIOs publish on the news and calendar site (Mike, Dec. 28, 2026).
 *
 * Everywhere else only Department Webmasters do. The roles are the same on
 * every site (meck_shared_roles copies them from County), so this difference is
 * kept here and not in a role. PIOs have the Communication Specialist role.
 */
final class PioPublishing extends AccessPolicyBase {

  public const ROLE = 'content_admin';

  /**
   * Site names from meck_meo_site_key().
   */
  public const SITES = ['news', 'countynews', 'calendar'];

  public const PERMISSIONS = [
    'use editorial transition publish',
    'use editorial transition archived_published',
    'publish auto-saves',
  ];

  public function __construct(
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function calculatePermissions(AccountInterface $account, string $scope): RefinableCalculatedPermissionsInterface {
    $calculated = parent::calculatePermissions($account, $scope);
    if (in_array(self::ROLE, $account->getRoles(), TRUE) && $this->isPioSite()) {
      $calculated->addItem(new CalculatedPermissionsItem(self::PERMISSIONS, FALSE));
    }
    return $calculated;
  }

  private function isPioSite(): bool {
    $host = (string) $this->requestStack->getCurrentRequest()?->getHost();
    return $host !== '' && function_exists('meck_meo_site_key') && in_array(meck_meo_site_key($host), self::SITES, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function getPersistentCacheContexts(): array {
    return ['user.roles', 'url.site'];
  }

}
