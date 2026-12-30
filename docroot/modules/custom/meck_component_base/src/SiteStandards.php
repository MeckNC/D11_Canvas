<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;

/**
 * What outside graders of government sites look for on every page (1.8.0).
 *
 * ScanGov (Mike, Dec. 30, 2026) checks a site name, picture and picture
 * description for social cards, and a home page marked up as a government
 * organization. Tags a page already has (Metatag) are never replaced.
 */
final class SiteStandards {

  /**
   * The County, parent of every department's site.
   */
  public const COUNTY = ['name' => 'Mecklenburg County, North Carolina', 'url' => 'https://www.mecknc.gov/'];

  /**
   * Adds the missing tags to a page.
   */
  public static function attach(array &$attachments): void {
    if (\Drupal::service('router.admin_context')->isAdminRoute()) {
      return;
    }
    $head = (array) ($attachments['#attached']['html_head'] ?? []);
    $site = trim((string) \Drupal::config('system.site')->get('name'));
    $cache = CacheableMetadata::createFromRenderArray($attachments)
      ->addCacheTags(['config:system.site'])
      ->addCacheContexts(['url.site', 'url.path.is_front', 'route', 'languages:language_interface']);
    $add = [];
    if ($site !== '' && !self::has($head, 'og:site_name')) {
      $add['og:site_name'] = $site;
    }
    $picture = self::has($head, 'og:image') ? NULL : self::picture($cache);
    if ($picture) {
      $add['og:image'] = $picture['src'];
    }
    if (!self::has($head, 'og:image:alt')) {
      $alt = $picture['alt'] ?? self::pageAlt($cache);
      if ($alt !== '') {
        $add['og:image:alt'] = $alt;
      }
    }
    foreach ($add as $property => $content) {
      $attachments['#attached']['html_head'][] = [[
        '#tag' => 'meta',
        '#attributes' => ['property' => $property, 'content' => $content],
      ], 'meck_' . strtr($property, ':', '_')];
    }
    if (\Drupal::service('path.matcher')->isFrontPage()) {
      $attachments['#attached']['html_head'][] = [[
        '#type' => 'html_tag',
        '#tag' => 'script',
        '#attributes' => ['type' => 'application/ld+json'],
        '#value' => Markup::create(json_encode(self::organization($site), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
      ], 'meck_government_organization'];
    }
    $cache->applyTo($attachments);
  }

  /**
   * Whether the page has a filled social tag.
   */
  protected static function has(array $head, string $property): bool {
    foreach ($head as $item) {
      $attributes = $item[0]['#attributes'] ?? [];
      if (($attributes['property'] ?? '') === $property && trim((string) ($attributes['content'] ?? '')) !== '') {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The page's own photo, else the County logo: src and alt.
   */
  protected static function picture(CacheableMetadata $cache): array {
    $media = self::pageMedia($cache);
    $class = '\Drupal\staff_directory\StaffDirectoryMedia';
    if ($media && \Drupal::moduleHandler()->moduleExists('staff_directory') && class_exists($class)) {
      try {
        $image = $class::image((string) $media->uuid(), $cache, 'wide');
      }
      catch (\Throwable) {
        $image = NULL;
      }
      $src = ImageSizes::clean((string) ($image['src'] ?? ''));
      if ($src !== '') {
        return [
          'src' => str_starts_with($src, '/') ? \Drupal::request()->getSchemeAndHttpHost() . $src : $src,
          'alt' => trim((string) ($image['alt'] ?? '')),
        ];
      }
    }
    return ['src' => self::logo(), 'alt' => 'Mecklenburg County, North Carolina logo'];
  }

  /**
   * The description of the page's own photo, or ''.
   */
  protected static function pageAlt(CacheableMetadata $cache): string {
    $media = self::pageMedia($cache);
    return $media ? trim(AltText::mediaAlt($media)) : '';
  }

  /**
   * The photo in the page's Image field, when visitors may see it.
   */
  protected static function pageMedia(CacheableMetadata $cache): ?MediaInterface {
    $node = \Drupal::routeMatch()->getParameter('node');
    if (!$node instanceof NodeInterface) {
      return NULL;
    }
    $cache->addCacheableDependency($node);
    if (!$node->hasField('field_image') || $node->get('field_image')->isEmpty()) {
      return NULL;
    }
    $media = $node->get('field_image')->entity;
    if (!$media instanceof MediaInterface) {
      return NULL;
    }
    $access = $media->access('view', NULL, TRUE);
    $cache->addCacheableDependency($media)->addCacheableDependency($access);
    return $access->isAllowed() ? $media : NULL;
  }

  /**
   * The County logo at the size social cards use (1200 x 630).
   */
  public static function logo(): string {
    return \Drupal::request()->getSchemeAndHttpHost() . base_path() . \Drupal::service('extension.list.module')->getPath('meck_component_base') . '/images/share.png';
  }

  /**
   * The site as a schema.org GovernmentOrganization.
   */
  public static function organization(string $site): array {
    $out = [
      '@context' => 'https://schema.org',
      '@type' => 'GovernmentOrganization',
      'name' => $site !== '' ? $site : self::COUNTY['name'],
      'url' => Url::fromRoute('<front>', [], ['absolute' => TRUE, 'language' => \Drupal::languageManager()->getDefaultLanguage()])->toString(TRUE)->getGeneratedUrl(),
      'logo' => self::logo(),
      'areaServed' => ['@type' => 'AdministrativeArea', 'name' => self::COUNTY['name']],
    ];
    // Every site but the County's own is part of the County.
    if (!preg_match('/^mecklenburg county(?:,? (?:nc|north carolina|government))?$/i', $site)) {
      $out['parentOrganization'] = ['@type' => 'GovernmentOrganization'] + self::COUNTY;
    }
    return $out;
  }

}
