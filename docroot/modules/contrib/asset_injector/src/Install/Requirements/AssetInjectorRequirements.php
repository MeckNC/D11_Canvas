<?php

namespace Drupal\asset_injector\Install\Requirements;

use Drupal\Core\Extension\InstallRequirementsInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Checks that the asset directory is writable.
 *
 * Used for the install phase directly, and by the runtime and update
 * requirements hooks in \Drupal\asset_injector\Hook\AssetInjectorHooks.
 */
class AssetInjectorRequirements implements InstallRequirementsInterface {

  /**
   * {@inheritdoc}
   */
  public static function getRequirements(): array {
    // Core loads this class before the module is installed, when the module's
    // namespace is not autoloadable yet, so it must not use other module
    // classes. Keep in sync with AssetFileStorage::getDirectoryUri().
    $file_system = \Drupal::service('file_system');
    $directory = \Drupal::service('stream_wrapper_manager')
      ->normalizeUri('assets://asset_injector');
    // The directory is created when the first asset file is written. Until
    // then, check that it can be created. Nothing is written here, as this
    // runs on every status report.
    $checked = is_dir($directory) ? $directory : $file_system->dirname($directory);
    $writable = is_dir($checked) && is_writable($checked);

    return [
      'asset_injector' => [
        'title' => new TranslatableMarkup('Asset Injector'),
        'value' => $writable ? new TranslatableMarkup('Directory is writable') : new TranslatableMarkup('Directory not writable'),
        'description' => new TranslatableMarkup('%directory should have write access.', ['%directory' => $checked]),
        'severity' => $writable ? RequirementSeverity::OK : RequirementSeverity::Error,
      ],
    ];
  }

}
