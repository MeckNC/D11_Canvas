<?php

declare(strict_types=1);

namespace Drupal\crop\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Help hook implementations for crop.
 */
final class CropHelpHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.crop') {
      return NULL;
    }

    $output = '';
    $output .= '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t("<a href=':crop'>Crop</a> provides basic API for image cropping. This module won't do much by itself. Users should pick one of UI modules that utilize this API.</a>", [
      ':crop' => 'http://drupal.org/project/crop',
    ]) . '</p>';

    $output .= '<h3>' . $this->t('Configuration') . '</h3>';
    $output .= '<p>' . $this->t('This is API module. In order to crop your images you need a UI module. There are currently two UI modules that use Crop API:') . '</p>';

    $output .= '<ul>';
    $output .= '<li>' . $this->t('<a href=":image_widget_crop">Image widget crop</a>', [
      ':image_widget_crop' => 'https://www.drupal.org/project/image_widget_crop',
    ]) . '</li>';
    $output .= '<li>' . $this->t('<a href=":focal_point">Focal point</a>', [
      ':focal_point' => 'https://www.drupal.org/project/focal_point',
    ]) . '</li>';
    $output .= '</ul>';

    $output .= '<h3>' . $this->t('Technical details') . '</h3>';
    $output .= '<p>' . $this->t('Initial discussion can be found on <a href=":manual">manual crop issue queue</a>.', [
      ':manual' => 'https://www.drupal.org/node/2368945',
    ]) . '</p>';

    return $output;
  }

}
