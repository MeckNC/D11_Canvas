<?php

declare(strict_types=1);

namespace Drupal\social_media_links\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook implementations for the platforms list.
 */
final class SocialMediaLinksThemeHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    return [
      'social_media_links_platforms' => [
        'variables' => [
          'platforms' => [],
          'appearance' => [],
        ],
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_HOOK() for "social_media_links_platforms".
   */
  #[Hook('theme_suggestions_social_media_links_platforms')]
  public function themeSuggestionsSocialMediaLinksPlatforms(array $variables): array {
    $suggestions = [];

    // If there is a custom suggestion add it to our base suggestion.
    if (!empty($variables['appearance']['suggestion'])) {
      $suggestions[] = 'social_media_links_platforms__' . $variables['appearance']['suggestion'];
    }

    return $suggestions;
  }

}
