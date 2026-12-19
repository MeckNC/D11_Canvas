<?php

namespace Drupal\jsonapi_extras\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a Plugin annotation object for resource field enhancers.
 *
 * @see \Drupal\jsonapi_extras\Plugin\ResourceFieldEnhancerInterface
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class ResourceFieldEnhancer extends Plugin {

  /**
   * Constructs a ResourceFieldEnhancer attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The human-readable name of the formatter type.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   A short description of the formatter type.
   * @param array $requiredModules
   *   The name of modules that are required for this enhancer to be usable.
   * @param array $dependencies
   *   The former name for $requiredModules. Kept only so existing enhancers
   *   that still pass "dependencies:" do not fatal with an unknown named
   *   argument. It cannot actually be used to declare module requirements: on
   *   Drupal 11.3+ core's attribute discovery repurposes the reserved
   *   "dependencies" property for the plugin's class/interface/trait
   *   dependencies, so any module list passed here is overwritten and lost.
   * @param array $field_types
   *   The field types that this enhancer can be applied to. An empty array
   *   means the enhancer is available for every field type.
   *
   * @see https://www.drupal.org/project/jsonapi_extras/issues/3584099
   */
  public function __construct(
    string $id,
    public readonly TranslatableMarkup $label,
    public readonly TranslatableMarkup $description,
    public array|null $requiredModules = [],
    public array|null $dependencies = [],
    public array|null $field_types = [],
  ) {
    parent::__construct($id);

    if (!is_null($this->dependencies) && !empty($this->dependencies)) {
      @trigger_error('Using $dependencies for a ResourceFieldEnhancer is deprecated in jsonapi_extras:3.29.0 and is removed from jsonapi_extras:4.0.0. Use $requiredModules instead. See https://www.drupal.org/project/jsonapi_extras/issues/3584099', E_USER_DEPRECATED);
    }
  }

}
