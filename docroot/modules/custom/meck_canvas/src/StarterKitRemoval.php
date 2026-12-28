<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

/**
 * Takes the Acquia CMS starter kit out of a site and keeps what the site uses.
 *
 * The starter kit marked the Image and Document media types, their fields,
 * the image styles and the image layouts (also those of DAM images) as its
 * own. Uninstalled the usual way, it would delete them all, and with them
 * the site's media. Here they are released first; then only the modules go
 * (Mike, Dec. 28, 2026).
 */
final class StarterKitRemoval {

  public const PREFIX = 'acquia_cms_';

  /**
   * One configuration without anything that ties it to the starter kit.
   */
  public static function release(string $name, array $data): array {
    if (isset($data['dependencies']) && is_array($data['dependencies'])) {
      $data['dependencies'] = self::withoutModules($data['dependencies']);
    }
    if (str_starts_with($name, 'views.view.')) {
      foreach ($data['display'] ?? [] as $id => $display) {
        foreach (['header', 'footer', 'empty'] as $area) {
          foreach ($display['display_options'][$area] ?? [] as $key => $handler) {
            if (($handler['plugin_id'] ?? '') === 'main_listing_pages_view') {
              // Core's own text area shows the same text.
              $handler['field'] = 'area';
              $handler['plugin_id'] = 'text';
              unset($handler['simulate_unavailable']);
              $data['display'][$id]['display_options'][$area][$key] = $handler;
            }
          }
        }
      }
    }
    if ($name === 'system.theme.global' || str_ends_with($name, '.settings')) {
      foreach (['logo', 'favicon'] as $picture) {
        if (str_contains((string) ($data[$picture]['path'] ?? ''), 'contrib/' . rtrim(self::PREFIX, '_') . '/')) {
          // The file is in a folder that no longer exists.
          $data[$picture]['path'] = '';
          $data[$picture]['use_default'] = TRUE;
        }
      }
    }
    return self::withoutThirdParty($data);
  }

  private static function withoutModules(array $dependencies): array {
    if (isset($dependencies['module'])) {
      $left = array_values(array_filter($dependencies['module'], static fn($m): bool => !str_starts_with((string) $m, self::PREFIX)));
      if ($left === []) {
        unset($dependencies['module']);
      }
      else {
        $dependencies['module'] = $left;
      }
    }
    if (isset($dependencies['enforced'])) {
      $dependencies['enforced'] = self::withoutModules($dependencies['enforced']);
      if ($dependencies['enforced'] === []) {
        unset($dependencies['enforced']);
      }
    }
    return $dependencies;
  }

  private static function withoutThirdParty(array $data): array {
    foreach ($data as $key => $value) {
      if (!is_array($value)) {
        continue;
      }
      if ($key === 'third_party_settings') {
        $kept = array_filter($value, static fn($m): bool => !str_starts_with((string) $m, self::PREFIX), ARRAY_FILTER_USE_KEY);
        if ($kept === [] && $value !== []) {
          unset($data[$key]);
          continue;
        }
        $value = $kept;
      }
      $data[$key] = self::withoutThirdParty($value);
    }
    return $data;
  }

  /**
   * Releases the configuration, then takes the modules off this site.
   *
   * The modules have no tables or content of their own. Their uninstall check
   * asks for all images and documents to be deleted first, so they are taken
   * off the list of modules here instead.
   *
   * @return array{released: string[], modules: string[]}
   */
  public static function run(): array {
    $factory = \Drupal::configFactory();
    $modules = array_values(array_filter(
      array_keys((array) $factory->getEditable('core.extension')->get('module')),
      static fn($m): bool => str_starts_with((string) $m, self::PREFIX),
    ));
    $released = [];
    foreach ($factory->listAll() as $name) {
      if (str_starts_with($name, self::PREFIX) || $name === 'core.extension') {
        continue;
      }
      $config = $factory->getEditable($name);
      $before = $config->getRawData();
      $after = self::release($name, $before);
      if ($after !== $before) {
        $config->setData($after)->save();
        $released[] = $name;
      }
    }
    // The password rules stay, under a plain name.
    $old = $factory->getEditable('password_policy.password_policy.acquia_cms');
    if (!$old->isNew()) {
      $policy = $old->getRawData();
      $policy['id'] = 'mecknc';
      $policy['label'] = 'Mecklenburg County';
      unset($policy['_core']);
      $old->delete();
      $factory->getEditable('password_policy.password_policy.mecknc')->setData($policy)->save();
      $released[] = 'password_policy.password_policy.mecknc';
    }
    foreach ($factory->listAll(self::PREFIX) as $name) {
      $factory->getEditable($name)->delete();
    }
    $extension = $factory->getEditable('core.extension');
    foreach ($modules as $module) {
      $extension->clear("module.$module");
      \Drupal::service('update.update_hook_registry')->deleteInstalledVersion($module);
    }
    $extension->save();
    // Post updates that ran for these modules are forgotten too.
    $store = \Drupal::keyValue('post_update');
    $ran = (array) $store->get('existing_updates', []);
    $store->set('existing_updates', array_values(array_filter($ran, static fn($u): bool => !str_starts_with((string) $u, self::PREFIX))));
    return ['released' => $released, 'modules' => $modules];
  }

}
