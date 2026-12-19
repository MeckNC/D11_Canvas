<?php

declare(strict_types=1);

namespace Drupal\canvas_translate\Install\Requirements;

use Drupal\Core\Extension\InstallRequirementsInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;

/**
 * Blocks installing Canvas Translate alongside Canvas Multilingual.
 *
 * Both modules provide competing translation workflows for Canvas content and
 * cannot run side by side.
 *
 * @see \Drupal\canvas_translate\Hook\RequirementsHooks::runtimeRequirements()
 */
final class CanvasTranslateRequirements implements InstallRequirementsInterface {

  /**
   * {@inheritdoc}
   */
  public static function getRequirements(): array {
    if (!\Drupal::moduleHandler()->moduleExists('canvas_multilingual')) {
      return [];
    }
    return [
      'canvas_translate_multilingual_conflict' => self::multilingualConflict(),
    ];
  }

  /**
   * Builds the requirement shown when Canvas Multilingual is installed.
   *
   * Shared with the runtime check, so install and status report say the same.
   */
  public static function multilingualConflict(): array {
    return [
      'title' => t('Canvas Translate'),
      'description' => t('Canvas Translate is not compatible with the Canvas Multilingual module. Uninstall canvas_multilingual before using Canvas Translate.'),
      'severity' => RequirementSeverity::Error,
    ];
  }

}
