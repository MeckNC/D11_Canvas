<?php

declare(strict_types=1);

namespace Drupal\meck_accessibility;

use Drupal\Core\Site\Settings;

/**
 * Which accessibility tools the header offers: one at a time.
 *
 * - legacy: Recite Me only (meck_reciteme), as before.
 * - native: the County's own accessibility panel (this module) only.
 * - disabled: neither.
 *
 * Set per environment in settings.php (or the environment's secrets file):
 *
 *   $settings['meck_accessibility_provider'] = 'native';
 *
 * Without that line: "native" in the Acquia Cloud IDE
 * (AH_SITE_ENVIRONMENT "ide"), "legacy" everywhere else, so dev, stage and
 * production keep Recite Me until someone sets the line there.
 */
final class Provider {

  public const LEGACY = 'legacy';
  public const NATIVE = 'native';
  public const DISABLED = 'disabled';

  /**
   * The active provider.
   */
  public static function current(): string {
    $value = Settings::get('meck_accessibility_provider');
    if (in_array($value, [self::LEGACY, self::NATIVE, self::DISABLED], TRUE)) {
      return $value;
    }
    $environment = (string) (getenv('AH_SITE_ENVIRONMENT') ?: ($_ENV['AH_SITE_ENVIRONMENT'] ?? ''));
    return $environment === 'ide' ? self::NATIVE : self::LEGACY;
  }

  /**
   * TRUE when Recite Me may load.
   */
  public static function reciteMe(): bool {
    return self::current() === self::LEGACY;
  }

  /**
   * TRUE when the native panel loads.
   */
  public static function native(): bool {
    return self::current() === self::NATIVE;
  }

}
