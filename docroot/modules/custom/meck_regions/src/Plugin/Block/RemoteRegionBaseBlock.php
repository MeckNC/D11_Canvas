<?php

namespace Drupal\meck_regions\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\meck_regions\CountySource;

abstract class RemoteRegionBaseBlock extends BlockBase {

  abstract public function getRegionId(): string;

  /**
   * {@inheritdoc}
   */
  public function build() {
    $markup = $this->getMarkup();
    if ($markup === '') {
      return ['#cache' => ['max-age' => 60, 'tags' => $this->getCacheTags()]];
    }
    $build = [];
    $build['content'] = [
      '#type' => 'inline_template',
      '#template' => '{{ block_html|raw }}',
      '#context' => [
        'block_html' => static::siteText($markup),
      ],
      '#cache' => [
        'max-age' => 1800,
        'tags' => $this->getCacheTags(),
        'contexts' => ['languages:language_interface'],
      ],
    ];

    return $build;
  }

  /**
   * The County's region HTML with its visible text in the visitor's language.
   *
   * In any language but the site's own, each piece of visible text (not
   * scripts, styles or attributes other than aria-label and title) goes
   * through t() with the context "meck site text", like the menus (see
   * meck_uswds _meck_uswds_site_text()); meck_canvas translates that text
   * with AI. In the site's own language the HTML is returned as it is.
   */
  public static function siteText(string $markup): string {
    $manager = \Drupal::languageManager();
    if ($markup === '' || !\Drupal::moduleHandler()->moduleExists('locale') || !$manager->isMultilingual()
      || $manager->getCurrentLanguage()->getId() === $manager->getDefaultLanguage()->getId()) {
      return $markup;
    }
    $dom = \Drupal\Component\Utility\Html::load($markup);
    $xpath = new \DOMXPath($dom);
    $translate = static function (string $text): string {
      $trimmed = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
      if ($trimmed === '' || !preg_match('/\p{L}{2}/u', $trimmed)) {
        return $text;
      }
      $translated = (string) t($trimmed, [], ['context' => 'meck site text']);
      if ($translated === $trimmed) {
        return $text;
      }
      // Keep the spaces around the text.
      preg_match('/^\s*/u', $text, $lead);
      preg_match('/\s*$/u', $text, $trail);
      return ($lead[0] ?? '') . $translated . ($trail[0] ?? '');
    };
    foreach ($xpath->query('//body//text()[not(ancestor::script) and not(ancestor::style)]') as $node) {
      $node->nodeValue = $translate($node->nodeValue);
    }
    foreach ($xpath->query('//body//*[@aria-label or @title]') as $element) {
      foreach (['aria-label', 'title'] as $attribute) {
        if ($element->hasAttribute($attribute)) {
          $element->setAttribute($attribute, $translate($element->getAttribute($attribute)));
        }
      }
    }
    return \Drupal\Component\Utility\Html::serialize($dom);
  }

  /**
   * Get the markup for a remote region.
   *
   * @return mixed|string
   *   The markup for a remote region.
   */
  public function getMarkup() {
    $markup = $this->getPayload()['markup'] ?? NULL;
    return is_string($markup) ? $markup : '';
  }

  /**
   * Fetches a JSON payload from the configured county region endpoint.
   */
  public function getPayload(?string $region = NULL): array {
    $region ??= $this->getRegionId();
    $element = match ($region) {
      'header_main_nav', 'banner_links' => 'menu',
      'footer_menu', 'footer_about', 'footer_right', 'footer_secondary' => 'footer',
      'footer_social' => 'social',
      'header_utility_nav' => 'utility',
      default => NULL,
    };
    $source = \Drupal::service('meck_regions.county_source');
    if ($element !== NULL && $source->elementMode($element) === 'local') {
      return [];
    }
    return $source->fetch('/meck_regions/get-region/' . $region, 1800) ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), CountySource::ROLE_TAGS);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    // Force remote region blocks to update every 30min.
    return 60 * 30;
  }

}
