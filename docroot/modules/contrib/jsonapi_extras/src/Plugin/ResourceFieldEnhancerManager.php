<?php

namespace Drupal\jsonapi_extras\Plugin;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;

/**
 * Manages discovery and instantiation of resourceFieldEnhancer plugins.
 */
class ResourceFieldEnhancerManager extends DefaultPluginManager {

  /**
   * Constructs a new ResourceFieldEnhancerManager.
   *
   * @param \Traversable $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend instance to use.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler to invoke the alter hook with.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/jsonapi/FieldEnhancer',
      $namespaces,
      $module_handler,
      'Drupal\jsonapi_extras\Plugin\ResourceFieldEnhancerInterface',
      'Drupal\jsonapi_extras\Attribute\ResourceFieldEnhancer',
      'Drupal\jsonapi_extras\Annotation\ResourceFieldEnhancer',
    );

    $this->alterInfo('resource_field_enhancer_info');
    $this->setCacheBackend($cache_backend, 'resource_field_enhancer_plugins');
  }

  /**
   * {@inheritdoc}
   */
  protected function alterDefinitions(&$definitions) {
    // Loop through all definitions.
    foreach ($definitions as $definition_key => $definition_info) {
      // Remove the enhancer when one of its required modules is not enabled.
      foreach ($this->getRequiredModules($definition_info) as $module) {
        if (!$this->moduleHandler->moduleExists($module)) {
          unset($definitions[$definition_key]);
          break;
        }
      }
    }

    parent::alterDefinitions($definitions);
  }

  /**
   * Gets the modules an enhancer requires to be enabled.
   *
   * The list is read from the enhancer's "requiredModules" key. For backwards
   * compatibility the legacy "dependencies" key is also honoured, but only when
   * it is a flat list of module name strings (the annotation-based format).
   *
   * The legacy key cannot be trusted for attribute-based enhancers on
   * Drupal 11.3+: core's attribute discovery reuses the reserved "dependencies"
   * property to store the plugin's class/interface/trait dependencies keyed by
   * type (e.g. ['class' => [...], 'interface' => [...]]). Passing those nested
   * arrays to ModuleHandler::moduleExists() triggers a TypeError, so anything
   * that is not a plain list of strings is ignored here.
   *
   * @param array $definition_info
   *   The plugin definition.
   *
   * @return string[]
   *   The list of required module names.
   */
  protected function getRequiredModules(array $definition_info): array {
    if (!empty($definition_info['requiredModules']) && is_array($definition_info['requiredModules'])) {
      return $definition_info['requiredModules'];
    }

    // Backwards-compatible fallback: only accept a flat list of strings.
    if (!empty($definition_info['dependencies']) && is_array($definition_info['dependencies'])) {
      $dependencies = $definition_info['dependencies'];
      if ($dependencies === array_filter($dependencies, 'is_string')) {
        return $dependencies;
      }
    }

    return [];
  }

}
