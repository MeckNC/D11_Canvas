<?php

declare(strict_types=1);

namespace Drupal\meck_director_card;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Department director card settings: defaults, cleaning and checks.
 *
 * Pure functions (no services), so they are unit tested.
 */
final class DirectorData {

  /**
   * Default card color: County 2020 Purple (#211746), Mike, Dec. 11, 2026.
   */
  public const DEFAULT_COLOR = 'county_2020/purple';
  public const DEFAULT_HEX = '#211746';

  /**
   * Default department icon (Font Awesome solid).
   */
  public const DEFAULT_ICON = 'building';

  /**
   * Palette groups offered for the card color.
   */
  public const GROUPS = ['county_2020', 'county_2027'];

  /**
   * White text, the email icon and the button label sit on the card color,
   * so it must give white 4.5:1 or more (WCAG 1.4.3).
   */
  public const MIN_CONTRAST = 4.5;

  public const MAX_LENGTH = [
    'name' => 120,
    'title' => 120,
    'department' => 160,
    'email' => 254,
    'phone' => 40,
    'workplan_text' => 60,
    'photo_alt_text' => 300,
  ];

  /**
   * Saved settings with nothing filled in.
   */
  public static function defaults(): array {
    return [
      'name' => '',
      'title' => '',
      'department' => '',
      'icon' => self::DEFAULT_ICON,
      'icon_style' => 'solid',
      'color' => self::DEFAULT_COLOR,
      'photo' => '',
      'photo_alt' => 'media',
      'photo_alt_text' => '',
      'email' => '',
      'phone' => '',
      'workplan' => '',
      'workplan_text' => 'View Workplan',
      'heading_level' => '2',
      'heading_display' => '',
    ];
  }

  /**
   * Cleans saved or submitted values.
   */
  public static function normalize(array $values): array {
    $d = self::defaults();
    $text = static function ($value, int $max): string {
      $value = is_scalar($value) ? (string) $value : '';
      $value = trim((string) preg_replace('/\s+/u', ' ', $value));
      return mb_substr($value, 0, $max);
    };
    foreach (['name', 'title', 'department', 'email', 'phone', 'workplan_text', 'photo_alt_text'] as $key) {
      $d[$key] = $text($values[$key] ?? $d[$key], self::MAX_LENGTH[$key]);
    }
    $d['email'] = \Drupal\meck_component_base\StaffEmail::format($d['email'], $d['name']);
    if ($d['workplan_text'] === '') {
      $d['workplan_text'] = 'View Workplan';
    }
    [$d['icon'], $d['icon_style']] = self::cleanIcon($values['icon'] ?? '', $values['icon_style'] ?? '');
    $color = is_string($values['color'] ?? NULL) ? trim($values['color']) : '';
    $d['color'] = self::isRef($color) ? $color : self::DEFAULT_COLOR;
    $d['photo'] = is_string($values['photo'] ?? NULL) && preg_match('/^[0-9a-f-]{36}$/i', $values['photo']) ? strtolower($values['photo']) : '';
    $d['photo_alt'] = in_array($values['photo_alt'] ?? '', ['media', 'custom', 'decorative'], TRUE) ? $values['photo_alt'] : 'media';
    $d['workplan'] = is_string($values['workplan'] ?? NULL) ? mb_substr(trim($values['workplan']), 0, 2048) : '';
    $level = (string) ($values['heading_level'] ?? '2');
    $d['heading_level'] = preg_match('/^[2-6]$/', $level) ? $level : '2';
    $display = (string) ($values['heading_display'] ?? '');
    $d['heading_display'] = preg_match('/^[1-6]$/', $display) ? $display : '';
    return $d;
  }

  /**
   * The department icon: [name, style]; the default building when empty.
   */
  public static function cleanIcon($icon, $style = ''): array {
    if (is_array($icon)) {
      $style = (string) ($icon['style'] ?? $style);
      $icon = (string) ($icon['icon'] ?? '');
    }
    $icon = preg_replace('/^fa-/', '', strtolower(trim((string) $icon))) ?? '';
    if ($icon === '' || strlen($icon) > 60 || !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $icon)) {
      return [self::DEFAULT_ICON, 'solid'];
    }
    $style = strtolower(trim((string) $style));
    if ($style === '' || strlen($style) > 40 || !preg_match('/^[a-z]+(-[a-z]+)*$/', $style)) {
      $style = 'solid';
    }
    return [$icon, $style];
  }

  /**
   * TRUE for a palette ref shaped like "group/key".
   */
  public static function isRef(string $ref): bool {
    return (bool) preg_match('#^[a-z0-9_]+/[a-z0-9_]+$#', $ref);
  }

  /**
   * WCAG contrast of white on a hex color.
   */
  public static function whiteContrast(string $hex): float {
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
      $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
      return 0.0;
    }
    $lum = 0.0;
    foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
      $c = hexdec(substr($hex, $i * 2, 2)) / 255;
      $c = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
      $lum += $weight * $c;
    }
    return 1.05 / ($lum + 0.05);
  }

  /**
   * Problems with the card: field => message (empty when it is fine).
   */
  public static function errors(array $d): array {
    $errors = [];
    if ($d['name'] === '') {
      $errors['name'] = new TranslatableMarkup('Add the director’s name.');
    }
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
      $errors['email'] = new TranslatableMarkup('Enter a valid email address, for example Mark.Hahn@MeckNC.gov.');
    }
    if ($d['phone'] !== '' && strlen((string) preg_replace('/\D/', '', $d['phone'])) < 10) {
      $errors['phone'] = new TranslatableMarkup('Enter a 10-digit phone number, for example 980-314-2000.');
    }
    return $errors;
  }

}
