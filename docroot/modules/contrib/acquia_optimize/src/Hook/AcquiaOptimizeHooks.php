<?php

declare(strict_types=1);

namespace Drupal\acquia_optimize\Hook;

use Drupal\acquia_optimize\Form\AcquiaOptimizeFormAlter;
use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Hook implementations for Acquia Web Governance.
 */
final class AcquiaOptimizeHooks {

  /**
   * Constructs an AcquiaOptimizeHooks object.
   *
   * @param \Drupal\Core\DependencyInjection\ClassResolverInterface $classResolver
   *   The class resolver.
   */
  public function __construct(
    private readonly ClassResolverInterface $classResolver,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'acquia_optimize_modal' => [
        'variables' => [
          'stage' => 'initial',
          'scan_id' => NULL,
          'has_error' => FALSE,
          'error_message' => NULL,
          'config_url' => NULL,
          'account_url' => NULL,
          'account_text' => NULL,
          'total_issues' => 0,
          'scan_date' => NULL,
          'accessibility_issues' => [],
          'seo_issues' => [],
          'readability_data' => [],
          'data_protection_violations' => [],
          'image_path' => NULL,
          'scan_result' => [],
          'status' => NULL,
        ],
        'template' => 'acquia-optimize-modal',
      ],
      // Individual section templates.
      'accessibility_section' => [
        'template' => 'accessibility-section',
      ],
      'seo_section' => [
        'template' => 'seo-section',
      ],
      'readability_section' => [
        'template' => 'readability-section',
      ],
      'data_privacy_section' => [
        'template' => 'data-privacy-section',
      ],
    ];
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node_form.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state): void {
    $this->classResolver->getInstanceFromDefinition(AcquiaOptimizeFormAlter::class)->formAlter($form, $form_state);
  }

  /**
   * Implements hook_metatag_route_entity().
   */
  #[Hook('metatag_route_entity')]
  public function metatagRouteEntity(RouteMatchInterface $route_match): ?EntityInterface {
    // Check if the route is for the node preview.
    if ($route_match->getRouteName() === 'acquia_optimize.node_preview') {
      $node_preview = $route_match->getParameter('node_preview');
      if ($node_preview instanceof EntityInterface) {
        return $node_preview;
      }
    }
    return NULL;
  }

}
