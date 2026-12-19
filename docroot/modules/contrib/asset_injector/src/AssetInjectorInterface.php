<?php

namespace Drupal\asset_injector;

use Drupal\Core\Condition\ConditionInterface;
use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface for defining Asset Injector entities.
 */
interface AssetInjectorInterface extends ConfigEntityInterface {

  /**
   * Gets the library array used in library_info_build.
   *
   * @return array
   *   Library info array for this asset.
   */
  public function libraryInfo(): array;

  /**
   * Get the library name suffix to append to module name.
   *
   * @return string|false
   *   Library name suffix for use in page attachments.
   *
   * @see \Drupal\asset_injector\Hook\AssetInjectorHooks::pageAttachments()
   * @see \Drupal\asset_injector\Hook\AssetInjectorHooks::libraryInfoBuild()
   */
  public function libraryNameSuffix(): string|false;

  /**
   * Get internal file uri.
   *
   * @return string
   *   Internal file uri like public://asset_injector/...
   */
  public function internalFileUri(): string;

  /**
   * Get file path relative to drupal root to use in library info.
   *
   * @return string
   *   File path relative to drupal root, with leading slash.
   */
  public function filePathRelativeToDrupalRoot(): string;

  /**
   * Get file extension.
   *
   * @return string
   *   File extension, like 'css' or 'js'.
   */
  public function extension(): string;

  /**
   * Get the asset's code.
   *
   * @return string
   *   The code of the asset.
   */
  public function getCode(): string;

  /**
   * Whether all conditions must pass for the asset to be attached.
   *
   * @return bool
   *   TRUE if all conditions must pass, FALSE if any one of them is enough.
   */
  public function requiresAllConditions(): bool;

  /**
   * Returns an array of condition configurations.
   *
   * @return array
   *   An array of condition configuration keyed by the condition ID.
   */
  public function getConditions(): array;

  /**
   * Gets conditions for this asset.
   *
   * @return \Drupal\Core\Condition\ConditionPluginCollection
   *   An array or collection of configured condition plugins.
   */
  public function getConditionsCollection(): ConditionPluginCollection;

  /**
   * Set new conditions on the asset.
   *
   * @param \Drupal\Core\Condition\ConditionPluginCollection $conditions
   *   Conditions to set.
   */
  public function setConditionsCollection(ConditionPluginCollection $conditions): self;

  /**
   * Gets a conditions condition plugin instance.
   *
   * @param string $instance_id
   *   The condition plugin instance ID.
   *
   * @return \Drupal\Core\Condition\ConditionInterface
   *   A condition plugin.
   */
  public function getConditionsInstance($instance_id): ConditionInterface;

  /**
   * Sets the conditions condition configuration.
   *
   * @param string $instance_id
   *   The condition instance ID.
   * @param array $configuration
   *   The condition configuration.
   *
   * @return $this
   */
  public function setConditionsConfig($instance_id, array $configuration): self;

}
