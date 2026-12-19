<?php

declare(strict_types=1);

namespace Drupal\crop\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a CropEntityProvider attribute for plugin discovery.
 *
 * @see \Drupal\crop\EntityProviderManager
 * @see hook_crop_entity_provider_info_alter()
 * @see plugin_api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CropEntityProvider extends Plugin {

  /**
   * Constructs a CropEntityProvider attribute.
   *
   * @param string $entity_type
   *   Entity type plugin provides.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The human-readable name of the crop entity provider.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $description
   *   A brief description of the crop entity provider.
   */
  public function __construct(
    public readonly string $entity_type,
    public readonly ?TranslatableMarkup $label = NULL,
    public readonly TranslatableMarkup|string $description = '',
  ) {
    // Crop entity providers are keyed by the entity type they support.
    parent::__construct($entity_type);
  }

}
