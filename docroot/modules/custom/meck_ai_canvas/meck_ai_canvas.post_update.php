<?php

/**
 * @file
 * Post-update functions for Meck AI Canvas.
 */

declare(strict_types=1);

/**
 * County colors in the Canvas Brand Kit; Canvas AI for developers only (0.2.0).
 */
function meck_ai_canvas_post_update_canvas_ai_county_styles(): string {
  $colors = \Drupal::service('meck_ai_canvas.brand_kit')->sync();
  \Drupal::service('meck_canvas.roles')->apply(TRUE);
  // Turned on with no budget, an agent could never answer.
  $config = \Drupal::configFactory()->getEditable('meck_ai_core.settings');
  $budgets = $config->get('budgets') ?? [];
  if (empty($budgets['A04'])) {
    $config->set('budgets', ['A04' => 300] + $budgets)->save();
  }
  return "Brand Kit: $colors County colors added or updated. Canvas AI is for developers only.";
}
