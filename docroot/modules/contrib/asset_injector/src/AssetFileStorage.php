<?php

namespace Drupal\asset_injector;

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelTrait;

/**
 * Class AssetFileStorage.
 *
 * This asset file storage class implements a content-addressed file system
 * where each file is stored in a location like so:
 * assets://asset_injector/[extension]/[name]-[hash].[extension]
 * Note that the name and extension-dir are redundant and purely for DX.
 *
 * Due to the nature of the config override system, the content of any asset
 * config entity can vary on external factory beyond our control, be it
 * language, domain, settings.php overrides or anything else. In other words,
 * any asset entity can map to an arbitrary number of actual assets.
 * Thus asset files are generated in AssetFileStorage::internalFileUri()
 * with a file name that is unique by their content, and only deleted on cache
 * flush.
 *
 * @see \Drupal\asset_injector\Hook\AssetInjectorHooks::pageAttachments()
 * @package Drupal\asset_injector
 */
final class AssetFileStorage {

  use LoggerChannelTrait;

  /**
   * Asset with file storage.
   *
   * @var \Drupal\asset_injector\AssetInjectorInterface
   */
  protected $asset;

  /**
   * The file system.
   */
  protected FileSystemInterface $fileSystem;

  /**
   * AssetFileStorage constructor.
   *
   * @param \Drupal\asset_injector\AssetInjectorInterface $asset
   *   The asset.
   * @param \Drupal\Core\File\FileSystemInterface|null $file_system
   *   The file system. Defaults to the file_system service.
   */
  public function __construct(AssetInjectorInterface $asset, ?FileSystemInterface $file_system = NULL) {
    $this->asset = $asset;
    $this->fileSystem = $file_system ?? self::getFileSystemService();
  }

  /**
   * Get the URI where the assets will be stored.
   *
   * @return string
   *   Internal URI using the assets:// stream wrapper.
   *
   * @see https://www.drupal.org/node/3328126
   */
  public static function getDirectoryUri(): string {
    return 'assets://asset_injector';
  }

  /**
   * Create file and return internal uri.
   *
   * @return string
   *   Internal file URI using the assets:// stream wrapper.
   */
  public function createFile() {
    $internal_uri = $this->internalFileUri();
    if (!is_file($internal_uri)) {
      $directory = dirname($internal_uri);

      try {
        $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
        $this->fileSystem->saveData($this->asset->getCode(), $internal_uri, FileExists::Replace);
      }
      catch (\Throwable $e) {
        $this->getLogger('asset_injector')
          ->error('Failed to create asset file @uri. Ensure directory permissions are correctly configured: @message', [
            '@uri' => $internal_uri,
            '@message' => $e->getMessage(),
          ]);
      }
    }
    return $internal_uri;
  }

  /**
   * Delete files for an asset.
   *
   * Yes, we can have multiple files for an asset configuration, if we have
   * overrides.
   */
  public function deleteFiles() {
    $directory = self::getDirectoryUri() . '/' . $this->asset->extension();
    if (!is_dir($directory)) {
      return;
    }
    // Match this asset's files exactly, so deleting "foo" leaves the files of
    // an asset named "foo-bar" alone. The hash is 32 hex characters for both
    // the current xxh128 names and older md5 ones.
    $mask = sprintf('/^%s-[0-9a-f]{32}\.%s$/',
      preg_quote($this->asset->id(), '/'),
      preg_quote($this->asset->extension(), '/'),
    );
    foreach ($this->fileSystem->scanDirectory($directory, $mask, ['recurse' => FALSE]) as $file) {
      $this->fileSystem->delete($file->uri);
    }
  }

  /**
   * Create the internal file URI.
   *
   * @return string
   *   File uri.
   */
  protected function internalFileUri() {
    $name = $this->asset->id();
    $extension = $this->asset->extension();
    $hash = hash('xxh128', $this->asset->getCode());
    return self::getDirectoryUri() . "/$extension/$name-$hash.$extension";
  }

  /**
   * Get the Drupal file system service.
   *
   * @return \Drupal\Core\File\FileSystemInterface
   *   File System service.
   */
  protected static function getFileSystemService() {
    return \Drupal::service('file_system');
  }

  /**
   * Delete all asset files.
   *
   * @param \Drupal\Core\File\FileSystemInterface|null $file_system
   *   The file system. Defaults to the file_system service.
   *
   * @see \Drupal\asset_injector\Hook\AssetInjectorHooks::cacheFlush()
   */
  public static function deleteAllFiles(?FileSystemInterface $file_system = NULL) {
    if (file_exists(self::getDirectoryUri())) {
      ($file_system ?? self::getFileSystemService())->deleteRecursive(self::getDirectoryUri());
    }
  }

}
