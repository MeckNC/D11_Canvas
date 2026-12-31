<?php

/**
 * @file
 * Post update functions for meck_component_base.
 */

declare(strict_types=1);

use Drupal\meck_component_base\DamDescriptionField;

/**
 * Adds the DAM description field to "Acquia DAM: Image" (1.5.8).
 *
 * Mike's decision B (queue line 55): acquia_dam_image_asset gets the same
 * Description field and DAM "description" mapping as acquia_dam_image, so
 * its images get alt text from the DAM description. Config only; no media
 * item is changed. Sites without that media type are left alone.
 */
function meck_component_base_post_update_dam_image_asset_description(): string {
  return DamDescriptionField::apply();
}

/**
 * Removes the separate DAM description and legacy alt widgets (1.5.9).
 */
function meck_component_base_post_update_dam_image_asset_description_hide_widgets(): string {
  return DamDescriptionField::hideWidgets();
}

/**
 * Puts the public content types in the XML sitemap (1.6.7).
 */
function meck_component_base_post_update_sitemap_content_types(): string {
  return \Drupal\meck_component_base\Sitemap::apply();
}

/**
 * Browsers keep to HTTPS for a year, as on the live sites (1.10.1).
 */
function meck_component_base_post_update_https_one_year(): string {
  $config = \Drupal::configFactory()->getEditable('seckit.settings');
  if (!$config->get('seckit_ssl.hsts') || (int) $config->get('seckit_ssl.hsts_max_age') >= 31536000) {
    return 'Nothing to change.';
  }
  $config->set('seckit_ssl.hsts_max_age', 31536000)->save();
  return 'Browsers now keep to HTTPS for a year.';
}
