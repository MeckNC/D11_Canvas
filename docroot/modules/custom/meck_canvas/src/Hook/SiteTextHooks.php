<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Keeps the site's own text translated (see \Drupal\meck_canvas\SiteTranslate).
 */
final class SiteTextHooks {

  /**
   * Implements hook_cron().
   *
   * Translates site text that has no translation yet (for example a menu
   * link added on the County site, listed once a page showed it in another
   * language) into the languages pages are translated into. Existing
   * translations are left alone. Waits quietly while no AI provider is set.
   */
  #[Hook('cron')]
  public function cron(): void {
    if (!\Drupal::moduleHandler()->moduleExists('locale') || !\Drupal::moduleHandler()->moduleExists('ai_translate')) {
      return;
    }
    $provider = \Drupal::service('ai.provider')->getDefaultProviderForOperationType('translate_text');
    if (empty($provider['provider_id'])) {
      return;
    }
    /** @var \Drupal\meck_canvas\SiteTranslate $site */
    $site = \Drupal::service('meck_canvas.site_translate');
    $codes = $site->languagesInUse();
    if (!$codes) {
      return;
    }
    try {
      $site->translate($codes);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_canvas')->error('Site text translation failed: @message', ['@message' => $e->getMessage()]);
    }
  }

}
