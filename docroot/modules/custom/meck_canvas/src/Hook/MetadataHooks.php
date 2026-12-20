<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;

/**
 * Social share language (meck_canvas 0.32.0, Mike, Dec. 20, 2026).
 *
 * og:locale says which language a page is in (es_US on a Spanish page),
 * with og:locale:alternate for its other languages, so shares to Facebook
 * and others show the right language. <html lang>, hreflang links and the
 * translated title and description already come from Drupal and Metatag.
 */
final class MetadataHooks {

  private const LOCALES = ['en' => 'en_US', 'es' => 'es_US', 'vi' => 'vi_VN', 'zh-hans' => 'zh_CN', 'zh-hant' => 'zh_TW', 'ar' => 'ar_AR', 'fr' => 'fr_FR', 'ko' => 'ko_KR', 'ru' => 'ru_RU', 'pt-br' => 'pt_BR'];

  private static function locale(string $langcode): string {
    return self::LOCALES[strtolower($langcode)] ?? str_replace('-', '_', $langcode);
  }

  #[Hook('page_attachments')]
  public function attachments(array &$attachments): void {
    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();
    $attachments['#attached']['html_head'][] = [[
      '#tag' => 'meta',
      '#attributes' => ['property' => 'og:locale', 'content' => self::locale($langcode)],
    ], 'meck_og_locale'];
    $node = \Drupal::routeMatch()->getParameter('node');
    if ($node instanceof NodeInterface) {
      foreach (array_keys($node->getTranslationLanguages()) as $i => $code) {
        if ($code !== $langcode) {
          $attachments['#attached']['html_head'][] = [[
            '#tag' => 'meta',
            '#attributes' => ['property' => 'og:locale:alternate', 'content' => self::locale($code)],
          ], 'meck_og_locale_alt_' . $i];
        }
      }
    }
    $attachments['#cache']['contexts'][] = 'languages:language_interface';
    $attachments['#cache']['contexts'][] = 'route';
  }

}
