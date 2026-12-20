<?php

declare(strict_types=1);

namespace Drupal\meck_admin_nav\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Hook\Order\OrderAfter;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Gin sidebar: Blocks, Files, Media and Global alerts under Content; Global
 * alert under Create; no Pages or Translation (1.4.0).
 */
final class MenuHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_menu_links_discovered_alter().
   *
   * Content becomes a group: Overview (the content list), then Blocks, Files
   * and Media, which were separate items. Runs after Navigation, which adds
   * those items in its own alter hook.
   */
  #[Hook('menu_links_discovered_alter', order: new OrderAfter(['navigation', 'canvas', 'tmgmt_local']))]
  public function menuLinksDiscoveredAlter(array &$links): void {
    if (!isset($links['navigation.content'])) {
      return;
    }
    $links['meck_admin_nav.content_overview'] = array_merge($links['navigation.content'], [
      'id' => 'meck_admin_nav.content_overview',
      'title' => $this->t('Overview'),
      'route_name' => 'system.admin_content',
      'route_parameters' => [],
      'parent' => 'navigation.content',
      'weight' => -50,
      'provider' => 'meck_admin_nav',
    ]);
    // 1.1.0: Create lists only the Meck content types: the D10 types
    // (Facility, Global, News, Page, Service) are left out of the menu.
    foreach (['facility', 'global', 'news', 'page', 'service'] as $bundle) {
      unset($links["navigation.content.node_type.$bundle"]);
    }
    // 1.5.0: Blocks, Files and Media move from CMS to the seal (the Tools
    // menu) (Mike, Dec. 19, 2026). Before 1.5.0 they sat under Content.
    $seal = isset($links['admin_toolbar_tools.help']) ? 'admin_toolbar_tools.help' : 'navigation.content';
    foreach (['navigation.blocks' => 10, 'navigation.files' => 11, 'navigation.media' => 12] as $id => $weight) {
      if (isset($links[$id])) {
        $links[$id]['parent'] = $seal;
        $links[$id]['weight'] = $weight;
      }
    }
    // 1.2.0: Global alerts (Meck Global Alerts, on www only) under Content
    // too. Drupal hides the link from anyone without "Post global alerts".
    if (isset($links['entity.meck_global_alert.collection'])) {
      $links['meck_admin_nav.global_alerts'] = array_merge($links['navigation.content'], [
        'id' => 'meck_admin_nav.global_alerts',
        'title' => $this->t('Global alerts'),
        'description' => $this->t('Alerts across the top of every page on every county site.'),
        'route_name' => 'entity.meck_global_alert.collection',
        'route_parameters' => [],
        'parent' => 'navigation.content',
        'weight' => 40,
        'provider' => 'meck_admin_nav',
      ]);
      // 1.4.0: and "Global alert" under Create (Mike, Dec. 19, 2026).
      if (isset($links['navigation.create'])) {
        $links['meck_admin_nav.create_global_alert'] = array_merge($links['navigation.create'], [
          'id' => 'meck_admin_nav.create_global_alert',
          'title' => $this->t('Global alert'),
          'description' => $this->t('An alert across the top of every page on every county site.'),
          'route_name' => 'entity.meck_global_alert.add_form',
          'route_parameters' => [],
          'parent' => 'navigation.create',
          'weight' => 100,
          'provider' => 'meck_admin_nav',
        ]);
      }
    }
    // 1.4.0: no "Pages" (Canvas's own page type, not used: County pages are
    // Meck content types edited in Canvas) and no "Translation" (the older
    // translation-job system; AI translation and the MeckNC Translation
    // Glossary replace it). The pages still work for whoever has the URL.
    // 1.5.0: off the seal too: Logout (the user menu has it), and the
    // translation-job Cart, Providers, Manage tasks and Settings, which moved
    // there once Translation was hidden (Mike, Dec. 19, 2026).
    $hidden_routes = [
      'view.canvas_pages.page_1',
      'entity.canvas_page.collection',
      'tmgmt.cart',
      'entity.tmgmt_translator.collection',
      'tmgmt.settings',
    ];
    foreach ($links as $id => $link) {
      $route = (string) ($link['route_name'] ?? '');
      $parent = (string) ($link['parent'] ?? '');
      if ($id === 'tmgmt.admin_tmgmt'
        || in_array($route, $hidden_routes, TRUE)
        || str_starts_with($route, 'view.tmgmt_local_manage_translate_task.')
        || ($route === 'user.logout' && $parent === 'admin_toolbar_tools.help')) {
        $links[$id]['enabled'] = 0;
      }
    }
    // 1.6.0: no CMS group (Mike, Dec. 19, 2026). Overview (the content list)
    // goes to the top of Create, and anything else still under CMS follows
    // the content types there, so no link is lost. Hiding Translation left
    // its Manage tasks item behind (tmgmt_local adds it in its own alter
    // hook), so that goes too.
    if (isset($links['navigation.create'])) {
      foreach ($links as $id => $link) {
        if (($link['parent'] ?? '') === 'navigation.content') {
          $links[$id]['parent'] = 'navigation.create';
          $links[$id]['menu_name'] = $links['navigation.create']['menu_name'] ?? ($link['menu_name'] ?? 'content');
          $links[$id]['weight'] = $id === 'meck_admin_nav.content_overview' ? -1000 : 90 + (int) ($link['weight'] ?? 0);
        }
      }
      $links['navigation.content']['enabled'] = 0;
    }
    if (isset($links['tmgmt_local_manage_translate_task'])) {
      $links['tmgmt_local_manage_translate_task']['enabled'] = 0;
    }
  }

  /**
   * Implements hook_local_tasks_alter().
   *
   * 1.4.0: no "Pages" tab on Content (see menuLinksDiscoveredAlter()).
   * 1.6.1: runs last, and drops any tab left without a route: Views adds
   * keys to its tabs after other modules' alters, which left a half tab
   * and a PHP warning.
   */
  #[Hook('local_tasks_alter', order: Order::Last)]
  public function localTasksAlter(array &$local_tasks): void {
    foreach ($local_tasks as $id => $task) {
      if (($task['route_name'] ?? '') === 'view.canvas_pages.page_1' || ($task['route_name'] ?? '') === 'entity.canvas_page.collection') {
        unset($local_tasks[$id]);
      }
    }
    foreach ($local_tasks as $id => $task) {
      if (empty($task['route_name'])) {
        unset($local_tasks[$id]);
      }
    }
  }

}
