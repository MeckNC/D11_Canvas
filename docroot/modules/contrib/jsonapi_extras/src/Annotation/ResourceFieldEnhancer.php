<?php

namespace Drupal\jsonapi_extras\Annotation;

use Drupal\Component\Annotation\Plugin;

/**
 * Defines a Plugin annotation object for resource field enhancers.
 *
 * @see \Drupal\jsonapi_extras\Plugin\ResourceFieldEnhancerInterface
 *
 * @Annotation
 */
class ResourceFieldEnhancer extends Plugin {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public $id;

  /**
   * The human-readable name of the formatter type.
   *
   * @var \Drupal\Core\Annotation\Translation
   *
   * @ingroup plugin_translatable
   */
  public $label;

  /**
   * A short description of the formatter type.
   *
   * @var \Drupal\Core\Annotation\Translation
   *
   * @ingroup plugin_translatable
   */
  public $description;

  /**
   * The name of the field formatter class.
   *
   * This is not provided manually, it will be added by the discovery mechanism.
   *
   * @var string
   */
  public $class;

  /**
   * The name of modules that are required for this Field Enhancer to be usable.
   *
   * @var array
   */
  public $requiredModules;

  /**
   * The former name for $requiredModules.
   *
   * Still read by ResourceFieldEnhancerManager as a fallback for
   * annotation-based enhancers that have not migrated yet.
   *
   * @var array
   *
   * @deprecated in jsonapi_extras:3.29.0 and is removed from
   *   jsonapi_extras:4.0.0. Use $requiredModules instead.
   *
   * @see https://www.drupal.org/project/jsonapi_extras/issues/3584099
   */
  public $dependencies;

  /**
   * The field types that this enhancer can be applied to.
   *
   * An empty array means the enhancer is available for every field type.
   *
   * @var array
   */
  public array $field_types = [];

}
