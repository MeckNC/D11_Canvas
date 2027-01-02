<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;

/**
 * County email addresses as First.Last@MeckNC.gov.
 *
 * Mike's rule, Jan. 1, 2027, for every site: staff addresses have capitals in
 * the name and in MeckNC, and the long mecklenburgcountync.gov ending is never
 * shown. Shared addresses, such as AQ@MeckNC.gov, keep their own name.
 * Capitals make no difference to where an email goes.
 */
final class StaffEmail implements TrustedCallbackInterface {

  private const PATTERN = '/(?<![\w.%+\/=-])([a-z0-9][a-z0-9._%+\'-]*)@(?:mecknc|mecklenburgcountync)\.gov(?![\w-]|\.[a-z])/i';

  public static function trustedCallbacks(): array {
    return ['page'];
  }

  /**
   * The County addresses in a text or HTML, each in the County format.
   *
   * @param string $text
   *   The text.
   * @param string $name
   *   The person's name, when known, for capitals inside it ("McManus").
   */
  public static function format(string $text, string $name = ''): string {
    if (stripos($text, '@meck') === FALSE) {
      return $text;
    }
    return preg_replace_callback(self::PATTERN, static fn(array $m): string => self::local($m[1], $name) . '@MeckNC.gov', $text) ?? $text;
  }

  /**
   * The part before the @.
   */
  private static function local(string $local, string $name): string {
    if (!preg_match('/^[a-z\'-]+\d*(?:\.[a-z\'-]+\d*)+$/i', $local)) {
      // A shared address, such as AQ or woodardcenter.
      return $local;
    }
    $names = preg_split('/[^\p{L}\'-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $parts = [];
    foreach (explode('.', $local) as $part) {
      foreach ($names as $known) {
        $plain = str_replace(['-', "'"], '', $known);
        if ($known !== mb_strtoupper($known) && (strcasecmp($known, $part) === 0 || strcasecmp($plain, $part) === 0)) {
          $parts[] = strcasecmp($known, $part) === 0 ? $known : $plain;
          continue 2;
        }
      }
      if (strlen($part) > 2 && $part === strtoupper($part)) {
        $part = strtolower($part);
      }
      $part = preg_replace_callback('/(^|[-\'])([a-z])/', static fn(array $m): string => $m[1] . strtoupper($m[2]), $part);
      $parts[] = preg_replace_callback('/(^|-)Mc([a-z])(?=[a-z]{2})/', static fn(array $m): string => $m[1] . 'Mc' . strtoupper($m[2]), $part);
    }
    return implode('.', $parts);
  }

  /**
   * Formats the addresses on a page as it is shown to visitors.
   *
   * Ordinances and policies are official text and stay letter for letter.
   */
  public static function page(mixed $markup, array $element): mixed {
    $route = \Drupal::routeMatch();
    $node = $route->getParameter('node');
    if (is_object($node) && method_exists($node, 'bundle') && in_array($node->bundle(), ['ordinance', 'policy'], TRUE)) {
      return $markup;
    }
    if (\Drupal::service('router.admin_context')->isAdminRoute()) {
      return $markup;
    }
    $html = (string) $markup;
    $new = self::format($html);
    return $new === $html ? $markup : Markup::create($new);
  }

}
