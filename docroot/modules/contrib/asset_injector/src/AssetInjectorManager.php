<?php

namespace Drupal\asset_injector;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Finds asset injector entities and decides which ones apply to the page.
 */
class AssetInjectorManager {

  /**
   * Evaluated assets, per request and entity type.
   *
   * Conditions depend on the request (route, path, current user), so results
   * are only reused within the request they were evaluated for.
   *
   * @var \WeakMap<\Symfony\Component\HttpFoundation\Request, array<string,
   *   array<int, array{asset: \Drupal\asset_injector\AssetInjectorInterface,
   *   access: \Drupal\Core\Access\AccessResultInterface}>>>
   */
  protected \WeakMap $evaluated;

  /**
   * Constructs the asset injector manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RequestStack $requestStack,
  ) {
    $this->evaluated = new \WeakMap();
  }

  /**
   * Gets the asset injector entity types.
   *
   * @param string[] $types
   *   Entity type IDs to limit the result to. Empty for all asset types.
   *
   * @return \Drupal\Core\Entity\EntityTypeInterface[]
   *   Asset entity types, keyed by entity type ID.
   *
   * @see \Drupal\asset_injector\Hook\AssetInjectorHooks::entityTypeBuild()
   */
  public function getEntityTypes(array $types = []): array {
    $asset_entity_types = array_filter(
      $this->entityTypeManager->getDefinitions(),
      fn(EntityTypeInterface $entity_type) => (bool) $entity_type->get('asset_injector_entity_type'),
    );
    if ($types) {
      return array_intersect_key($asset_entity_types, array_flip($types));
    }
    return $asset_entity_types;
  }

  /**
   * Gets asset entities.
   *
   * @param bool|null $active
   *   TRUE for assets that apply to the current page, FALSE for assets that
   *   don't, or NULL for all assets.
   * @param string[] $types
   *   Entity type IDs to limit the result to. Empty for all asset types.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cacheability
   *   When $active is not NULL, receives the cacheability of the decision for
   *   every asset, including the ones that were left out. Add it to whatever
   *   output depends on the result.
   *
   * @return \Drupal\asset_injector\AssetInjectorInterface[]
   *   The assets.
   */
  public function getAssets(?bool $active = NULL, array $types = [], ?RefinableCacheableDependencyInterface $cacheability = NULL): array {
    $assets = [];
    foreach (array_keys($this->getEntityTypes($types)) as $entity_type_id) {
      if ($active === NULL) {
        array_push($assets, ...array_values($this->entityTypeManager->getStorage($entity_type_id)
          ->loadMultiple()));
        continue;
      }
      foreach ($this->evaluate($entity_type_id) as ['asset' => $asset, 'access' => $access]) {
        $cacheability?->addCacheableDependency($access);
        if ($access->isAllowed() === $active) {
          $assets[] = $asset;
        }
      }
    }
    return $assets;
  }

  /**
   * Clears the evaluated assets, for example after an asset is saved.
   */
  public function resetCache(): void {
    $this->evaluated = new \WeakMap();
  }

  /**
   * Decides which assets of a type apply to the current request.
   *
   * @param string $entity_type_id
   *   The asset entity type ID.
   *
   * @return array<int, array{asset:
   *   \Drupal\asset_injector\AssetInjectorInterface, access:
   *   \Drupal\Core\Access\AccessResultInterface}> Each asset with the result
   *   of its status and condition checks.
   */
  protected function evaluate(string $entity_type_id): array {
    $request = $this->requestStack->getCurrentRequest();
    if ($request && isset($this->evaluated[$request][$entity_type_id])) {
      return $this->evaluated[$request][$entity_type_id];
    }

    $access_handler = $this->entityTypeManager->getAccessControlHandler($entity_type_id);
    $results = [];
    foreach ($this->entityTypeManager->getStorage($entity_type_id)
      ->loadMultiple() as $asset) {
      // Attachment is decided by the asset's status and conditions, not by
      // entity access, which requires the admin permission.
      $access = $access_handler instanceof AssetInjectorAccessControlHandler
        ? $access_handler->shouldAttach($asset)
        : $asset->access('view', NULL, TRUE);
      assert($access instanceof AccessResultInterface);
      $results[] = ['asset' => $asset, 'access' => $access];
    }

    if ($request instanceof Request) {
      $evaluated = $this->evaluated[$request] ?? [];
      $evaluated[$entity_type_id] = $results;
      $this->evaluated[$request] = $evaluated;
    }
    return $results;
  }

}
