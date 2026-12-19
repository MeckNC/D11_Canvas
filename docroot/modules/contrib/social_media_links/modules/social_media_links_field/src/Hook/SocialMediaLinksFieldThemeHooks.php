<?php

declare(strict_types=1);

namespace Drupal\social_media_links_field\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook implementations for the platforms list of a field.
 */
final class SocialMediaLinksFieldThemeHooks {

  /**
   * Implements hook_theme_registry_alter().
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(&$theme_registry): void {
    $theme_registry['social_media_links_platforms']['variables']['entity_type'] = NULL;
    $theme_registry['social_media_links_platforms']['variables']['entity_bundle'] = NULL;
    $theme_registry['social_media_links_platforms']['variables']['field_name'] = NULL;
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter().
   */
  #[Hook('theme_suggestions_social_media_links_platforms_alter')]
  public function themeSuggestionsSocialMediaLinksPlatformsAlter(array &$suggestions, array $variables): void {
    if (isset($variables['field_name'])) {
      $suggestions[] = 'social_media_links_platforms__' . $variables['field_name'];
      $suggestions[] = 'social_media_links_platforms__' . $variables['entity_type'] . '__' . $variables['entity_bundle'];
      $suggestions[] = 'social_media_links_platforms__' . $variables['entity_type'] . '__' . $variables['field_name'];
      $suggestions[] = 'social_media_links_platforms__' . $variables['entity_type'] . '__' . $variables['field_name'] . '__' . $variables['entity_bundle'];
    }
  }

}
