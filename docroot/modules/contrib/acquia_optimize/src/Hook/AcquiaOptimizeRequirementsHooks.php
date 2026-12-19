<?php

declare(strict_types=1);

namespace Drupal\acquia_optimize\Hook;

use Drupal\acquia_optimize\ApiClient;
use Drupal\acquia_optimize\RuntimeRequirements;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Requirements hook implementations for Acquia Web Governance.
 */
final class AcquiaOptimizeRequirementsHooks {

  /**
   * Constructs an AcquiaOptimizeRequirementsHooks object.
   *
   * @param \Drupal\acquia_optimize\ApiClient $apiClient
   *   The API client.
   */
  public function __construct(
    #[Autowire(service: 'acquia_optimize.api_client')]
    private readonly ApiClient $apiClient,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    return RuntimeRequirements::build($this->apiClient);
  }

}
