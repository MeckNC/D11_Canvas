<?php

/**
 * @file
 * Post updates for Meck AI Editor.
 */

declare(strict_types=1);

use Drupal\meck_ai_editor\Drush\Commands\EditorCommands;

/**
 * Alt text describes only what is in the picture (0.7.0).
 */
function meck_ai_editor_post_update_alt_rules(): string {
  $config = \Drupal::configFactory()->getEditable('ai_image_alt_text.settings');
  // Only where the County prompt is in use.
  if (!str_contains((string) $config->get('prompt'), 'Mecklenburg County')) {
    return 'The County alt text prompt is not in use here.';
  }
  $config->set('prompt', EditorCommands::ALT_PROMPT)->save();
  return 'The County alt text prompt was updated.';
}
