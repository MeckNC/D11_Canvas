<?php

declare(strict_types=1);

namespace Drupal\meck_admin_nav\Hook;

use Drupal\Core\Hook\Attribute\Hook;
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
  #[Hook('menu_links_discovered_alter', order: new OrderAfter(['navigation']))]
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
    foreach (['navigation.blocks' => 10, 'navigation.files' => 20, 'navigation.media' => 30] as $id => $weight) {
      if (isset($links[$id])) {
        $links[$id]['parent'] = 'navigation.content';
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
    foreach ($links as $id => $link) {
      $route = (string) ($link['route_name'] ?? '');
      if ($route === 'view.canvas_pages.page_1' || $route === 'entity.canvas_page.collection' || $id === 'tmgmt.admin_tmgmt') {
        $links[$id]['enabled'] = 0;
      }
    }
  }

  /**
   * Implements hook_local_tasks_alter().
   *
   * 1.4.0: no "Pages" tab on Content (see menuLinksDiscoveredAlter()).
   */
  #[Hook('local_tasks_alter')]
  public function localTasksAlter(array &$local_tasks): void {
    foreach ($local_tasks as $id => $task) {
      if (($task['route_name'] ?? '') === 'view.canvas_pages.page_1' || ($task['route_name'] ?? '') === 'entity.canvas_page.collection') {
        unset($local_tasks[$id]);
      }
    }
  }

}
