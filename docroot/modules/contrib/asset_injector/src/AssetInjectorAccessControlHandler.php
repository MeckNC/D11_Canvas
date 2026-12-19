<?php

namespace Drupal\asset_injector;

use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Condition\ConditionAccessResolverTrait;
use Drupal\Core\Condition\ConditionInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Plugin\Context\ContextHandlerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines the access control handler for the asset_injector entity types.
 *
 * @see \Drupal\asset_injector\Entity\AssetInjectorCss
 * @see \Drupal\asset_injector\Entity\AssetInjectorJs
 */
class AssetInjectorAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

  use ConditionAccessResolverTrait;

  /**
   * The plugin context handler.
   *
   * @var \Drupal\Core\Plugin\Context\ContextHandlerInterface
   */
  protected $contextHandler;

  /**
   * The context manager service.
   *
   * @var \Drupal\Core\Plugin\Context\ContextRepositoryInterface
   */
  protected $contextRepository;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static(
      $entity_type,
      $container->get('context.handler'),
      $container->get('context.repository')
    );
  }

  /**
   * Constructs the asset_injector access control handler instance.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   * @param \Drupal\Core\Plugin\Context\ContextHandlerInterface $context_handler
   *   The ContextHandler for applying contexts to conditions properly.
   * @param \Drupal\Core\Plugin\Context\ContextRepositoryInterface $context_repository
   *   The lazy context repository service.
   */
  public function __construct(EntityTypeInterface $entity_type, ContextHandlerInterface $context_handler, ContextRepositoryInterface $context_repository) {
    parent::__construct($entity_type);
    $this->contextHandler = $context_handler;
    $this->contextRepository = $context_repository;
  }

  /**
   * Determine if the asset should be attached to the current page.
   *
   * This evaluates the asset's status and visibility conditions only and is
   * not an access check. Do not use it to grant access to the asset entity.
   *
   * @param \Drupal\asset_injector\AssetInjectorInterface $entity
   *   The asset entity.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed if the asset should be attached, forbidden otherwise, with
   *   cacheability metadata from the asset and its conditions.
   */
  public function shouldAttach(AssetInjectorInterface $entity) {
    // Don't attach disabled assets.
    if (!$entity->status()) {
      return AccessResult::forbidden()->addCacheableDependency($entity);
    }

    $conditions = [];
    $theme_condition = NULL;
    foreach ($entity->getConditionsCollection() as $condition_id => $condition) {
      if ($condition instanceof ContextAwarePluginInterface) {
        try {
          $contexts = $this->contextRepository->getRuntimeContexts(array_values($condition->getContextMapping()));
          $this->contextHandler->applyContextMapping($condition, $contexts);
        }
        catch (ContextException) {
          // The condition resolver handles conditions with missing context.
        }
      }

      // The current_theme condition is resolved on its own.
      // @see resolveThemeCondition()
      if ($condition_id === 'current_theme') {
        $theme_condition = $condition;
        continue;
      }
      $conditions[$condition_id] = $condition;
    }

    $logic = $entity->requiresAllConditions() || empty($conditions) ? 'and' : 'or';
    $allowed = $this->resolveConditions($conditions, $logic);

    if ($theme_condition) {
      $theme_allowed = $this->resolveThemeCondition($theme_condition);
      $allowed = $logic === 'and' ? $allowed && $theme_allowed : $allowed || $theme_allowed;
      $conditions['current_theme'] = $theme_condition;
    }

    $access = $allowed ? AccessResult::allowed() : AccessResult::forbidden();
    $this->mergeCacheabilityFromConditions($access, $conditions);

    // Ensure that access is evaluated again when the asset changes.
    return $access->addCacheableDependency($entity);
  }

  /**
   * Resolves a current_theme condition.
   *
   * Before Drupal 9.5 the condition could list several themes. Those legacy
   * configurations are evaluated as one condition per theme, on copies so the
   * asset's own condition collection is left alone.
   *
   * @param \Drupal\Core\Condition\ConditionInterface $theme_condition
   *   The current_theme condition.
   *
   * @return bool
   *   Whether the condition passes.
   */
  protected function resolveThemeCondition(ConditionInterface $theme_condition): bool {
    $configuration = $theme_condition->getConfiguration();
    $themes = $configuration['theme'] ?? '';
    if (!is_array($themes)) {
      return $this->resolveConditions([$theme_condition], 'and');
    }

    $themes = array_filter($themes);
    if (!$themes) {
      // No theme selected means the condition doesn't restrict anything.
      return TRUE;
    }

    $theme_conditions = [];
    foreach ($themes as $theme) {
      $single_theme_condition = clone $theme_condition;
      $single_theme_condition->setConfiguration(['theme' => $theme] + $configuration);
      $theme_conditions[] = $single_theme_condition;
    }
    // A negated condition must not match any of the themes; otherwise any one
    // of them is enough.
    return $this->resolveConditions($theme_conditions, $theme_condition->isNegated() ? 'and' : 'or');
  }

  /**
   * Merges cacheable metadata from conditions onto the access result object.
   *
   * @param \Drupal\Core\Access\AccessResult $access
   *   The access result object.
   * @param \Drupal\Core\Condition\ConditionInterface[] $conditions
   *   List of conditions.
   */
  protected function mergeCacheabilityFromConditions(AccessResult $access, array $conditions) {
    foreach ($conditions as $condition) {
      if ($condition instanceof CacheableDependencyInterface) {
        $access->addCacheTags($condition->getCacheTags());
        $access->addCacheContexts($condition->getCacheContexts());
        $access->setCacheMaxAge(Cache::mergeMaxAges($access->getCacheMaxAge(), $condition->getCacheMaxAge()));
      }
    }
  }

}
