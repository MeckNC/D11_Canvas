<?php

/**
 * @file
 * Post update functions for the Tool module.
 */

/**
 * Installs the serialization module, a newly declared dependency.
 */
function tool_post_update_install_serialization(): void {
  \Drupal::service('module_installer')->install(['serialization']);
}

/**
 * Rebuilds the container for the tool manager's method tool arguments.
 */
function tool_post_update_method_tools(): void {
  // Empty on purpose: running any post update rebuilds the container, which
  // passes the tool manager its new arguments and runs ToolMethodPass.
}
