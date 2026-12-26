<?php

/**
 * @file
 * Post-update functions for Meck Workflow Email.
 */

declare(strict_types=1);

/**
 * Fills in Reroute Email settings the site saved before they existed.
 */
function meck_workflow_email_post_update_reroute_email_settings(): string {
  if (!\Drupal::moduleHandler()->moduleExists('reroute_email')) {
    return 'Reroute Email is not installed.';
  }
  $config = \Drupal::configFactory()->getEditable('reroute_email.settings');
  $added = [];
  foreach (['allowed' => '', 'roles' => [], 'mailkeys' => '', 'mailkeys_skip' => ''] as $key => $empty) {
    if ($config->get($key) === NULL) {
      $config->set($key, $empty);
      $added[] = $key;
    }
  }
  if ($added) {
    $config->save();
  }
  return $added ? 'Added empty settings: ' . implode(', ', $added) . '. Emails are rerouted as before.' : 'Nothing to add.';
}
