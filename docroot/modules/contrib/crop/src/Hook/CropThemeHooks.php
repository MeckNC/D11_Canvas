<?php

declare(strict_types=1);

namespace Drupal\crop\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook implementations for crop.
 */
final class CropThemeHooks {

  /**
   * Constructs a CropThemeHooks object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'crop_crop_summary' => [
        'variables' => ['data' => [], 'effect' => []],
        // Drupal 11.2 and later call this instead of looking for
        // template_preprocess_crop_crop_summary(). Older versions ignore the
        // key and call that function.
        'initial preprocess' => self::class . ':preprocessCropCropSummary',
      ],
    ];
  }

  /**
   * Prepares variables for crop_crop summary template.
   *
   * Default template: crop-crop-summary.html.twig.
   *
   * @param array $variables
   *   An associative array containing:
   *   - data: The image effect configuration.
   *   - effect: The image effect definition.
   */
  public function preprocessCropCropSummary(array &$variables): void {
    if (!empty($variables['data']['crop_type'])) {
      $type = $this->entityTypeManager->getStorage('crop_type')->load($variables['data']['crop_type']);
      if ($type) {
        $variables['data']['crop_type'] = $type->label();
      }
    }
  }

}
