<?php

namespace Drupal\asset_injector\Entity;

use Drupal\asset_injector\AssetFileStorage;
use Drupal\asset_injector\AssetInjectorInterface;
use Drupal\asset_injector\AssetInjectorManager;
use Drupal\Core\Condition\ConditionInterface;
use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityWithPluginCollectionInterface;
use Drupal\Core\Executable\ExecutableManagerInterface;

/**
 * Class AssetInjectorBase: Base asset injector class.
 *
 * @package Drupal\asset_injector\AssetInjectorBase.
 */
abstract class AssetInjectorBase extends ConfigEntityBase implements AssetInjectorInterface, EntityWithPluginCollectionInterface {

  /**
   * The Asset Injector ID.
   *
   * @var string
   */
  public $id;

  /**
   * The Injector label.
   *
   * @var string
   */
  public $label;

  /**
   * The code of the asset.
   */
  public ?string $code = NULL;

  /**
   * Require all conditions.
   */
  public ?bool $conditions_require_all = TRUE;

  /**
   * The conditions settings for this asset.
   *
   * @var array
   */
  protected $conditions = [];

  /**
   * The available contexts for this asset and its conditions.
   *
   * @var array
   */
  protected $contexts = [];

  /**
   * The conditions collection.
   *
   * @var \Drupal\Core\Condition\ConditionPluginCollection
   */
  protected $conditionsCollection;

  /**
   * The condition plugin manager.
   *
   * @var \Drupal\Core\Executable\ExecutableManagerInterface
   */
  protected $conditionPluginManager;

  /**
   * {@inheritdoc}
   */
  public function libraryNameSuffix(): string {
    $extension = $this->extension();
    return "$extension.$this->id";
  }

  /**
   * {@inheritdoc}
   */
  abstract public function libraryInfo(): array;

  /**
   * {@inheritdoc}
   */
  abstract public function extension(): string;

  /**
   * {@inheritdoc}
   */
  public function internalFileUri(): string {
    $storage = new AssetFileStorage($this);
    return $storage->createFile();
  }

  /**
   * {@inheritdoc}
   */
  public function filePathRelativeToDrupalRoot(): string {
    $path = \Drupal::service('file_url_generator')
      ->generateAbsoluteString($this->internalFileUri());
    return str_replace(base_path(), '/', parse_url($path, PHP_URL_PATH));
  }

  /**
   * {@inheritdoc}
   */
  public function getCode(): string {
    return $this->code ?? '';
  }

  /**
   * {@inheritdoc}
   *
   * Deletes the assets' files. This runs however the entities are deleted,
   * including through the storage and config import.
   */
  public static function preDelete(EntityStorageInterface $storage, array $entities) {
    parent::preDelete($storage, $entities);
    foreach ($entities as $entity) {
      (new AssetFileStorage($entity))->deleteFiles();
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities) {
    parent::postDelete($storage, $entities);
    static::resetAssetManager();
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE) {
    parent::postSave($storage, $update);
    static::resetAssetManager();
  }

  /**
   * Clears the assets the manager evaluated for the current request.
   */
  protected static function resetAssetManager(): void {
    if (\Drupal::hasService(AssetInjectorManager::class)) {
      \Drupal::service(AssetInjectorManager::class)->resetCache();
    }
  }

  /**
   * On update delete this asset's file(s), will be recreated later.
   */
  public function preSave(EntityStorageInterface $storage) {
    $original_id = $this->getOriginalId();
    if ($original_id) {
      $original = $storage->loadUnchanged($original_id);
      // This happens to fail on config import.
      if ($original instanceof AssetInjectorInterface) {
        $asset_file_storage = new AssetFileStorage($original);
        $asset_file_storage->deleteFiles();
      }
    }
    parent::preSave($storage);
  }

  /**
   * {@inheritdoc}
   */
  public function requiresAllConditions(): bool {
    return (bool) $this->conditions_require_all;
  }

  /**
   * {@inheritdoc}
   */
  public function getPluginCollections() {
    return ['conditions' => $this->getConditionsCollection()];
  }

  /**
   * {@inheritdoc}
   */
  public function getConditions(): array {
    return $this->getConditionsCollection()->getConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function setConditionsConfig($instance_id, array $configuration): self {
    $conditions = $this->getConditionsCollection();
    if (!$conditions->has($instance_id)) {
      $configuration['id'] = $instance_id;
      $conditions->addInstanceId($instance_id, $configuration);
    }
    else {
      $conditions->setInstanceConfiguration($instance_id, $configuration);
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getConditionsCollection(): ConditionPluginCollection {
    if (!isset($this->conditionsCollection)) {
      $this->conditionsCollection = new ConditionPluginCollection($this->conditionPluginManager(), $this->get('conditions'));
    }
    return $this->conditionsCollection;
  }

  /**
   * {@inheritdoc}
   */
  public function setConditionsCollection(ConditionPluginCollection $conditions): self {
    $this->conditionsCollection = $conditions;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getConditionsInstance($instance_id): ConditionInterface {
    return $this->getConditionsCollection()->get($instance_id);
  }

  /**
   * Gets the condition plugin manager.
   *
   * @return \Drupal\Core\Executable\ExecutableManagerInterface
   *   The condition plugin manager.
   */
  protected function conditionPluginManager(): ExecutableManagerInterface {
    if (!isset($this->conditionPluginManager)) {
      $this->conditionPluginManager = \Drupal::service('plugin.manager.condition');
    }
    return $this->conditionPluginManager;
  }

}
