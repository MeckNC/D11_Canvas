<?php

declare(strict_types=1);

namespace Drupal\acquia_optimize;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Builds the status report entries for Acquia Web Governance.
 *
 * Shared by the runtime_requirements hook class and by the procedural
 * hook_requirements() that Drupal 10 and 11.1 still rely on.
 */
final class RuntimeRequirements {

  /**
   * Builds the runtime requirements.
   *
   * @param \Drupal\acquia_optimize\ApiClient $apiClient
   *   The API client.
   *
   * @return array
   *   The requirements, keyed by requirement name.
   */
  public static function build(ApiClient $apiClient): array {
    // RequirementSeverity was added in Drupal 11.2, and the REQUIREMENT_*
    // constants are removed in Drupal 12.
    $response = $apiClient->validateLibrary();

    if (!isset($response['error'])) {
      return [
        'acquia_optimize' => [
          'title' => new TranslatableMarkup('Acquia Web Governance'),
          'description' => new TranslatableMarkup('The Acquia Web Governance library is installed and the API is reachable.'),
          'severity' => DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => RequirementSeverity::OK, fn() => REQUIREMENT_OK),
        ],
      ];
    }

    return [
      'acquia_optimize' => [
        'title' => new TranslatableMarkup('Acquia Web Governance'),
        'description' => $response['error'],
        'severity' => DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => RequirementSeverity::Error, fn() => REQUIREMENT_ERROR),
      ],
    ];
  }

}
