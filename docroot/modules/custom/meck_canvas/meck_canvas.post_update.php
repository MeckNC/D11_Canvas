<?php

/**
 * @file
 * Post updates for Meck Canvas.
 */

declare(strict_types=1);

/**
 * Turns on translation for Canvas pages (Canvas Translate status error).
 */
function meck_canvas_post_update_canvas_page_translation(): string {
  $changes = \Drupal::service('meck_canvas.translation')->enablePages(TRUE);
  return $changes ? 'Canvas pages: ' . implode(', ', $changes) . '.' : 'Canvas pages were already translatable.';
}
