<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * The kinds of links that the DAM gives for a PDF.
 *
 * Only /content/ID/original/NAME.pdf leads to the PDF itself. A share link
 * (/s/ID/name) opens a viewer page or a converted copy, and /content/ID/pdf/
 * gives a converted copy. The DAM drops the tags and the language from the
 * copy, so a screen reader cannot use it even when the PDF was made well
 * (seen on mecknc.widen.net, Dec. 27, 2026).
 */
final class Dam {

  /**
   * Opens a viewer page, not the PDF.
   */
  public const VIEWER = 'viewer';

  /**
   * Opens a copy that has lost its tags.
   */
  public const COPY = 'copy';

  /**
   * Whether an address is on the DAM.
   */
  public static function is(string $url): bool {
    return preg_match('/(?:^|\.)(?:widen\.net|widencdn\.net)$/i', (string) parse_url($url, PHP_URL_HOST)) === 1;
  }

  /**
   * Whether a DAM link may lead to a PDF without saying so.
   */
  public static function maybe(string $url): bool {
    return self::is($url) && preg_match('#^/(?:s/[^/]+|view/pdf/[^/]+|content/[^/]+/(?:pdf|original))(?:/|$)#i', $path = (string) parse_url($url, PHP_URL_PATH)) === 1
      && !preg_match('/\.(?:jpe?g|png|gif|webp|svg|mp4|mov|docx?|xlsx?|pptx?|zip)$/i', $path);
  }

  /**
   * The parts of a /content/ID/FORMAT/NAME address.
   *
   * @return array{id: string, format: string, name: string}|null
   */
  public static function content(string $url): ?array {
    return self::is($url) && preg_match('#^/content/([^/]+)/(pdf|original)(?:/([^/]*))?$#i', (string) parse_url($url, PHP_URL_PATH), $m)
      ? ['id' => $m[1], 'format' => strtolower($m[2]), 'name' => rawurldecode($m[3] ?? '')]
      : NULL;
  }

  /**
   * The address of the PDF itself. The DAM ignores the name, so it is kept to
   * characters that are safe in every link.
   */
  public static function original(string $url, string $id, string $name): string {
    $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', preg_replace('/\.pdf$/i', '', $name)), '-') ?: 'document';
    return 'https://' . strtolower((string) parse_url($url, PHP_URL_HOST)) . '/content/' . $id . '/original/' . $name . '.pdf';
  }

  /**
   * The PDF that a viewer page shows, from its Download button.
   */
  public static function inViewer(string $url, string $html): string {
    if (preg_match('#["\'](?:https://[^/"\']+)?/content/([A-Za-z0-9-]+)/original/([^"\'?]+\.pdf)["\'?]#i', $html, $m)) {
      return self::original($url, $m[1], rawurldecode(html_entity_decode($m[2])));
    }
    return '';
  }

  /**
   * The one PDF in the DAM with this file name, or '' when there is none, when
   * there are more, or when this site has no DAM connection.
   */
  public static function find(string $url, string $filename): string {
    $filename = trim(str_replace(['"', '\\'], '', $filename));
    if ($filename === '' || !\Drupal::hasService('acquia_dam.client.factory')) {
      return '';
    }
    try {
      $found = \Drupal::service('acquia_dam.client.factory')->getSiteClient()->search('filename:("' . $filename . '")', '-created_date', 10);
    }
    catch (\Throwable $e) {
      \Drupal::logger('meck_ai_documents')->notice('The DAM did not answer a search: @m', ['@m' => $e->getMessage()]);
      return '';
    }
    $ids = [];
    foreach ($found['items'] ?? [] as $item) {
      if (mb_strtolower((string) ($item['filename'] ?? '')) === mb_strtolower($filename) && !empty($item['external_id'])) {
        $ids[$item['external_id']] = $item['external_id'];
      }
    }
    return count($ids) === 1 ? self::original($url, (string) reset($ids), $filename) : '';
  }

  /**
   * The file name in a Content-Disposition header.
   */
  public static function filename(string $header): string {
    if (preg_match("/filename\*=UTF-8''([^;]+)/i", $header, $m)) {
      return rawurldecode(trim($m[1]));
    }
    return preg_match('/filename="?([^";]+)"?/i', $header, $m) ? trim($m[1]) : '';
  }

}
