<?php

declare(strict_types=1);

namespace Drupal\meck_component_base\Controller;

use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves /.well-known/security.txt (RFC 9116; 1.8.0).
 *
 * It tells people where to report a security problem. There is none until a
 * contact is saved on Configuration > Meck Components > Keys and settings;
 * one saved on the County's main site is used by every site.
 */
final class SecurityTxtController {

  /**
   * The store id of the contact.
   */
  public const CONTACT = 'meck_component_base.security_contact';

  /**
   * The file.
   */
  public function content(): Response {
    $contact = \Drupal::hasService('meck_keys.store') ? trim((string) \Drupal::service('meck_keys.store')->get(self::CONTACT)) : '';
    if ($contact === '' || self::validate($contact) !== NULL) {
      return new Response("Not found\n", 404, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-cache, private']);
    }
    $lines = [
      'Contact: ' . (str_starts_with($contact, 'https://') ? $contact : 'mailto:' . $contact),
      // Always six months away: the file is made when it is asked for.
      'Expires: ' . gmdate('Y-m-d\T00:00:00\Z', \Drupal::time()->getRequestTime() + 180 * 86400),
      'Preferred-Languages: en',
      'Canonical: ' . Url::fromRoute('meck_component_base.security_txt', [], ['absolute' => TRUE, 'language' => \Drupal::languageManager()->getDefaultLanguage()])->toString(TRUE)->getGeneratedUrl(),
    ];
    return new Response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
  }

  /**
   * NULL when the contact is an email or an https address, else the error.
   */
  public static function validate(string $value): ?string {
    $value = trim($value);
    $ok = !preg_match('/\s/', $value) && (str_starts_with($value, 'https://')
      ? filter_var($value, FILTER_VALIDATE_URL) !== FALSE
      : filter_var($value, FILTER_VALIDATE_EMAIL) !== FALSE);
    return $ok ? NULL : (string) t('Enter an email address or a page address that starts with https://.');
  }

}
