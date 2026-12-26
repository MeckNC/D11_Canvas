<?php

declare(strict_types=1);

namespace Drupal\meck_global_alerts;

use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Url;

/**
 * The translation notice in the alerts strip (1.3.0, Mike, Dec. 25, 2026).
 *
 * "Some content was translated using AI. Questions or issues? Contact us |
 * View in English", on every public page shown in a language other than the
 * site's own. It is a fixed row under the alerts, not an alert: it is never
 * in www's feed and does not count toward the three alerts shown.
 */
final class TranslationNotice {

  /**
   * Used when the page feedback settings have no contact address.
   */
  public const CONTACT = 'https://www.mecknc.gov/CharMeck311';

  /**
   * The notice's addresses, or NULL when this page has no notice.
   *
   * @return array{contact: string, english: string}|null
   */
  public static function build(BubbleableMetadata $cache): ?array {
    $cache->addCacheContexts(['languages:' . LanguageInterface::TYPE_INTERFACE]);
    $manager = \Drupal::languageManager();
    $site_language = $manager->getDefaultLanguage();
    if (!$manager->isMultilingual() || $manager->getCurrentLanguage()->getId() === $site_language->getId()) {
      return NULL;
    }
    $cache->addCacheContexts(['url.path', 'url.query_args']);
    $request = \Drupal::request();
    // "Page not found" and "Access denied" have no address of their own.
    if ($request->attributes->has('exception')) {
      return NULL;
    }
    try {
      $english = Url::fromRoute('<current>', [], [
        'language' => $site_language,
        'query' => $request->query->all(),
      ])->toString(TRUE)->getGeneratedUrl();
    }
    catch (\Throwable) {
      return NULL;
    }
    // The same "Contact us" address as the page feedback form.
    $settings = \Drupal::config('meck_page_feedback.settings');
    $cache->addCacheableDependency($settings);
    $contact = trim((string) $settings->get('contact_url'));
    if (preg_match('~^(https?://|/(?!/))~i', $contact) !== 1) {
      $contact = self::CONTACT;
    }
    return ['contact' => $contact, 'english' => $english];
  }

}
