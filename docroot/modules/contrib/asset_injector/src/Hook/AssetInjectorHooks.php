<?php

namespace Drupal\asset_injector\Hook;

use Drupal\asset_injector\AssetFileStorage;
use Drupal\asset_injector\AssetInjectorCssInterface;
use Drupal\asset_injector\AssetInjectorInterface;
use Drupal\asset_injector\AssetInjectorJsInterface;
use Drupal\asset_injector\AssetInjectorManager;
use Drupal\asset_injector\Install\Requirements\AssetInjectorRequirements;
use Drupal\Core\Asset\AttachedAssetsInterface;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\Entity\ConfigEntityType;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Hook implementations for asset_injector.
 */
class AssetInjectorHooks {

  use StringTranslationTrait;

  /**
   * Libraries defined in asset_injector.libraries.yml, not by an asset.
   */
  protected const STATIC_LIBRARIES = ['ace-editor', 'asset_injector'];

  /**
   * Constructs the hook implementations.
   *
   * @param \Drupal\asset_injector\AssetInjectorManager $assetManager
   *   The asset injector manager.
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   The library discovery service.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   */
  public function __construct(
    protected AssetInjectorManager $assetManager,
    protected LibraryDiscoveryInterface $libraryDiscovery,
    protected FileSystemInterface $fileSystem,
    protected ModuleHandlerInterface $moduleHandler,
    protected MessengerInterface $messenger,
    protected ThemeManagerInterface $themeManager,
    protected RendererInterface $renderer,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.asset_injector':
        $output = '<p>' . $this->t('Use Asset injector rules to add small snippets of code to the page output when specific criteria are met. For example, a simple rule could float a particular div to the right on node editing pages.') . '</p>';
        return $output;

      default:
    }
  }

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    return AssetInjectorRequirements::getRequirements();
  }

  /**
   * Implements hook_update_requirements().
   */
  #[Hook('update_requirements')]
  public function updateRequirements(): array {
    return AssetInjectorRequirements::getRequirements();
  }

  /**
   * Implements hook_entity_type_build().
   *
   * Mark our entities for use in AssetInjectorManager::getEntityTypes().
   * This way contrib modules can add additional assets by implementing
   * \Drupal\asset_injector\AssetInjectorInterface.
   */
  #[Hook('entity_type_build')]
  public function entityTypeBuild(array &$entity_types) {
    foreach ($entity_types as $entity_type) {
      if ($entity_type instanceof ConfigEntityType) {
        $interfaces = class_implements($entity_type->getClass());
        if (isset($interfaces[AssetInjectorInterface::class])) {
          // Mark as ours.
          $entity_type->set('asset_injector_entity_type', TRUE);
          // Add our duplicate-form.
          $path = $entity_type->getLinkTemplate('canonical');
          $entity_type->setLinkTemplate('duplicate-form', "{$path}/duplicate");
        }
      }
    }
  }

  /**
   * Implements hook_css_alter().
   *
   * Moves asset CSS after the theme CSS so it can override it.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css, AttachedAssetsInterface $assets) {
    foreach ($assets->getLibraries() as $library_id) {
      [$extension, $name] = explode('/', $library_id, 2) + [1 => ''];
      if ($extension !== 'asset_injector' || in_array($name, static::STATIC_LIBRARIES, TRUE)) {
        continue;
      }
      $library = $this->libraryDiscovery->getLibraryByName($extension, $name);
      foreach ($library['css'] ?? [] as $file) {
        if (isset($file['data'], $css[$file['data']])) {
          $css[$file['data']]['group'] = 999;
        }
      }
    }
  }

  /**
   * Implements hook_library_info_build().
   *
   * Map the library IDs attached in pageAttachments() to the actual assets.
   * Note that drupal prefixes the IDs with our module name so we must not do
   * that here.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild() {
    $libraries = [];
    foreach ($this->assetManager->getAssets() as $asset) {
      if ($library_info = $asset->libraryInfo()) {
        $libraries[$asset->libraryNameSuffix()] = $library_info;
      }
    }
    $this->moduleHandler->alter('asset_injector_library_info_build', $libraries);
    return $libraries;
  }

  /**
   * Implements hook_library_info_alter().
   *
   * Adds CSS assets that opted in to the CKEditor 5 stylesheets. This runs
   * after ckeditor5_library_info_alter(), which replaces that library.
   * Libraries are cached per theme, not per page, so conditions don't apply.
   */
  #[Hook('library_info_alter', order: Order::Last)]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'ckeditor5' || !isset($libraries['internal.drupal.ckeditor5.stylesheets'])) {
      return;
    }
    foreach ($this->assetManager->getAssets() as $asset) {
      if ($asset instanceof AssetInjectorCssInterface && $asset->status() && $asset->includeInEditor()) {
        $libraries['internal.drupal.ckeditor5.stylesheets']['css']['theme'][$asset->filePathRelativeToDrupalRoot()] = [];
      }
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * Give the render system the IDs of the currently active assets (that may
   * depend on the current page and other context - think config overrides).
   * These IDs are mapped to the actual assets
   * in libraryInfoBuild().
   * Note that the IDs are namespaced with our module name.
   *
   * Concerning cache contexts: The config override system may introduce
   * additional cache contexts to aur assets. Think css that varies by domain.
   * By adding our assets as cacheable dependencies all contexts they may carry
   * apply to the rendered result.
   *
   * Note that the list_cache_tags (library_info) are not added here and need
   * not, as the caller already does it. Setting asset entities list_cache_tags
   * to library_info makes the library-info invalidate on asset change.
   * While changing and deleting of assets will trigger invalidation by their
   * individual cache tags, the list cache tags guarantees invalidation on new
   * asset creation.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments) {
    $this->addElementLibraries($attachments);
  }

  /**
   * Implements hook_preprocess_HOOK().
   *
   * Hook_page_attachments doesn't run for maintenance-page.
   */
  #[Hook('preprocess_maintenance_page')]
  public function preprocessMaintenancePage(array &$variables) {
    $this->addElementLibraries($variables);
  }

  /**
   * Attach asset libraries to render elements.
   *
   * @param array $element
   *   Render element.
   */
  protected function addElementLibraries(array &$element): void {
    // The cacheability of every condition decision is kept, including for
    // assets that were left out, so the result varies by the conditions'
    // cache contexts (user roles, path, and so on).
    $cacheability = new CacheableMetadata();
    foreach ($this->assetManager->getAssets(TRUE, [], $cacheability) as $asset) {
      $element['#attached']['library'][] = 'asset_injector/' . $asset->libraryNameSuffix();
    }

    // Add the list cache data from the asset type definitions. Without doing
    // this, when a new asset injector is added, page caches won't be
    // invalidated and the new asset won't be displayed until someone manually
    // clears cache.
    foreach ($this->assetManager->getEntityTypes() as $type) {
      $cacheability->addCacheTags($type->getListCacheTags());
      $cacheability->addCacheContexts($type->getListCacheContexts());
    }
    $this->renderer->addCacheableDependency($element, $cacheability);
  }

  /**
   * Implements hook_cache_flush().
   *
   * Delete all asset files.
   */
  #[Hook('cache_flush')]
  public function cacheFlush() {
    try {
      AssetFileStorage::deleteAllFiles($this->fileSystem);
    }
    catch (\Exception $e) {
      $this->messenger->addWarning($this->t('Unable to regenerate the Asset Injector assets. This is due to a file permission issue, please contact the site administrator.'));
    }
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Insert <noscript> code into page region.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(&$vars) {
    $cacheability = new CacheableMetadata();
    $assets = $this->assetManager->getAssets(TRUE, [], $cacheability);
    $active_theme = $this->themeManager->getActiveTheme()->getName();

    foreach ($assets as $asset) {
      if (!$asset instanceof AssetInjectorJsInterface || $asset->getNoscript() === '') {
        continue;
      }
      $region = $asset->getNoscriptRegion($active_theme);
      if ($region) {
        $element = [
          '#type' => 'inline_template',
          '#template' => '<noscript>{{ code | raw }}</noscript>',
          '#context' => [
            'code' => $asset->getNoscript(),
          ],
        ];
        $cacheability->applyTo($element);
        $vars['page'][$region][$asset->id() . '-noscript'] = $element;
      }
    }
  }

}
