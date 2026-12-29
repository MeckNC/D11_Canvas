<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Canvas permissions for the site's roles, matching the editorial workflow.
 *
 * Editing a page in Canvas follows the node's own edit access, so editors
 * need no Canvas permission to edit. What differs by role:
 * - Content Contributor: edits; cannot publish. Their changes wait in
 *   "Review changes" for someone who can, like "Submit for publishing".
 * - Communication Specialist: publishes on the news and calendar site only
 *   (meck_publish_checks PioPublishing).
 * - Department Webmaster: also publishes and saves sections as patterns.
 * - Developer: publishes components and templates, not pages; also the
 *   developer tools (code components, components,
 *   templates, folders, page template, brand kit).
 * Editor roles get none of the developer tools, so Canvas hides them.
 *
 * Kept in code, not in exported config, because the exported config does
 * not have Canvas yet (a role there that named Canvas permissions would not
 * import).
 */
final class Roles {

  /**
   * Developer tools: never given to editor roles.
   */
  public const DEVELOPER = [
    'administer components',
    'administer code components',
    'administer folders',
    'administer page template',
    'administer content templates',
    'administer brand kit',
  ];

  /**
   * Permissions per role (on top of the role's node permissions).
   */
  public const MAP = [
    'content_contributor' => [],
    'content_admin' => ['administer patterns'],
    'webmaster' => ['publish auto-saves', 'administer patterns'],
    'developer' => ['publish auto-saves', 'administer patterns', ...self::DEVELOPER],
  ];

  /**
   * Canvas's own AI assistant can write components in code, so it is a
   * developer tool (0.38.4). Editors draft pages with A03 instead.
   */
  public const AI = 'use Drupal Canvas AI';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Applies the map; returns role => [added, removed] permissions.
   *
   * @return array<string, array{0: string[], 1: string[]}>
   */
  public function apply(bool $save): array {
    $known = array_keys(\Drupal::service('user.permissions')->getPermissions());
    $managed = array_unique(array_merge(['publish auto-saves', 'administer patterns', self::AI], self::DEVELOPER));
    $report = [];
    foreach (self::MAP as $id => $wanted) {
      /** @var \Drupal\user\RoleInterface|null $role */
      $role = $this->entityTypeManager->getStorage('user_role')->load($id);
      if ($role === NULL) {
        continue;
      }
      if ($id === 'developer' && $this->moduleHandler->moduleExists('canvas_ai')) {
        $wanted[] = self::AI;
      }
      $wanted = array_values(array_intersect($wanted, $known));
      $has = array_values(array_intersect($role->getPermissions(), $managed));
      $add = array_values(array_diff($wanted, $has));
      $remove = array_values(array_diff($has, $wanted));
      $report[$role->label()] = [$add, $remove];
      if ($save && ($add || $remove)) {
        foreach ($add as $permission) {
          $role->grantPermission($permission);
        }
        foreach ($remove as $permission) {
          $role->revokePermission($permission);
        }
        $role->save();
      }
    }
    return $report;
  }

}
