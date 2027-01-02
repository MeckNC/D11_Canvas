<?php

declare(strict_types=1);

namespace Drupal\due_date_reminder;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\MediaInterface;
use Drupal\meck_component_base\ComponentColors;

/**
 * Defaults, normalization and validation for Due date reminder settings.
 *
 * Driven entirely by DueDateSpec::definition().
 */
final class DueDateData {

  /**
   * Default settings for a new block.
   *
   * Lists start empty here (merging configuration would otherwise duplicate
   * a default item); the editor form adds one empty item per list.
   */
  public static function defaults(): array {
    $spec = DueDateSpec::definition();
    $out = [];
    foreach ($spec['section'] as $field => $def) {
      $out[$field] = static::defaultValue($def);
    }
    foreach ($spec['lists'] as $list => $info) {
      // Lists may ship with example items (Spec 'defaults').
      $out[$list] = $info['defaults'] ?? [];
    }
    return $out;
  }

  /**
   * An empty item for a list.
   */
  public static function emptyItem(string $list): array {
    $spec = DueDateSpec::definition();
    $item = [];
    foreach ($spec['lists'][$list]['fields'] as $field => $def) {
      $item[$field] = static::defaultValue($def);
    }
    return $item;
  }

  /**
   * The default value for one field definition.
   */
  public static function defaultValue(array $def): mixed {
    return match ($def['type']) {
      // No format by default: the editor's first allowed format is used.
      'formatted' => ['value' => (string) ($def['default'] ?? ''), 'format' => NULL],
      'checkbox' => (bool) ($def['default'] ?? FALSE),
      'select' => (string) ($def['default'] ?? array_key_first($def['options'])),
      default => (string) ($def['default'] ?? ''),
    };
  }

  /**
   * Flattens group containers (details elements) out of a submitted value.
   */
  public static function flatten(array $raw): array {
    $spec = DueDateSpec::definition();
    $groups = $spec['groups'] ?? [];
    $flat = [];
    // Plain values first, then the values inside each group. A group may share
    // its name with one of its fields (for example "image"), so a group's
    // array never replaces a field value and is never dropped.
    foreach ($raw as $key => $value) {
      if (!isset($groups[$key]) || !is_array($value)) {
        $flat[$key] = $value;
      }
    }
    foreach ($raw as $key => $value) {
      if (isset($groups[$key]) && is_array($value)) {
        foreach ($value as $k => $v) {
          $flat[$k] = $v;
        }
      }
    }
    return $flat;
  }

  /**
   * Normalizes raw (submitted or stored) settings.
   *
   * @param array $raw
   *   Raw values.
   * @param bool $keep_empty
   *   Keep empty list items (while editing). Saved settings drop them.
   */
  public static function normalize(array $raw, bool $keep_empty = FALSE): array {
    $spec = DueDateSpec::definition();
    $raw = static::flatten($raw);
    $out = [];
    foreach ($spec['section'] as $field => $def) {
      $out[$field] = static::normalizeValue($def, $raw[$field] ?? NULL);
    }
    foreach ($spec['lists'] as $list => $info) {
      $items = $raw[$list] ?? [];
      if (is_array($items) && isset($items['items']) && is_array($items['items'])) {
        $items = $items['items'];
      }
      $clean = [];
      foreach (is_array($items) ? $items : [] as $item) {
        if (!is_array($item)) {
          continue;
        }
        $row = [];
        foreach ($info['fields'] as $field => $def) {
          $row[$field] = static::normalizeValue($def, $item[$field] ?? NULL);
        }
        if ($keep_empty || !static::isEmptyItem($list, $row)) {
          $clean[] = $row;
        }
      }
      $clean = array_slice($clean, 0, (int) $info['max']);
      if ($keep_empty && !$clean && (int) ($info['min'] ?? 1) > 0) {
        $clean[] = static::emptyItem($list);
      }
      $out[$list] = $clean;
    }
    return $out;
  }

  /**
   * Normalizes one value.
   */
  public static function normalizeValue(array $def, mixed $value): mixed {
    switch ($def['type']) {
      case 'formatted':
        // A plain string saved before the field became formatted text (the
        // Details and If you are late fields before 1.1.0) stays a string, so
        // it keeps rendering exactly as before. It becomes formatted text the
        // next time the block is saved from the editor form.
        if (is_string($value) && !empty($def['legacy_plain'])) {
          $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
          return trim(str_replace(["\r\n", "\r"], "\n", $value));
        }
        if (is_string($value)) {
          $value = ['value' => $value];
        }
        $value = is_array($value) ? $value : [];
        // Keep the format saved with the text, whatever it is called on
        // this site; FormattedText handles formats that no longer exist.
        return [
          'value' => trim((string) ($value['value'] ?? '')),
          'format' => FormattedText::clean($value['format'] ?? NULL),
        ];

      case 'checkbox':
        return (bool) $value;

      case 'select':
        // 1.4.2: palette colors (theme names, palette refs, older names).
        if (!empty($def['color_role'])) {
          return ComponentColors::clean($def, $value);
        }
        $value = (string) $value;
        // Settings saved before the shared title settings used 'h2' style
        // heading levels; map them to '2'.
        if (!array_key_exists($value, $def['options']) && preg_match('/^h([1-6])$/', $value, $m) && array_key_exists($m[1], $def['options'])) {
          $value = $m[1];
        }
        return array_key_exists($value, $def['options']) ? $value : (string) ($def['default'] ?? array_key_first($def['options']));

      case 'media':
        return static::mediaUuid($value);

      case 'number':
        $value = is_scalar($value) ? trim((string) $value) : '';
        return $value === '' || !is_numeric($value) ? '' : (string) (int) $value;

      case 'date':
        $value = is_scalar($value) ? trim((string) $value) : '';
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : ($value === '' ? '' : $value);

      default:
        $value = is_scalar($value) ? trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $value) ?? '') : '';
        if ($def['type'] === 'textarea') {
          $value = str_replace("\r\n", "\n", $value);
        }
        $max = (int) ($def['maxlength'] ?? 0);
        return $max > 0 ? mb_substr($value, 0, $max) : $value;
    }
  }

  /**
   * TRUE when every field of an item is empty.
   */
  public static function isEmptyItem(string $list, array $item): bool {
    $spec = DueDateSpec::definition();
    foreach ($spec['lists'][$list]['fields'] as $field => $def) {
      if (!empty($def['ignore_empty'])) {
        continue;
      }
      $v = $item[$field] ?? '';
      if ($def['type'] === 'formatted') {
        $v = static::formattedIsEmpty($v) ? '' : 'x';
      }
      if (in_array($def['type'], ['select', 'checkbox'], TRUE)) {
        continue;
      }
      if (is_string($v) && $v !== '') {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * TRUE when a formatted value (or a legacy plain string) has no content.
   *
   * CKEditor leaves markup such as "<p>&nbsp;</p>" in an emptied editor, so
   * tags, entities and (non-breaking) spaces do not count. Images, media,
   * iframes and similar embeds do.
   */
  public static function formattedIsEmpty(mixed $value): bool {
    $html = is_string($value) ? $value : (is_array($value) ? (string) ($value['value'] ?? '') : '');
    if (preg_match('/<(img|drupal-media|iframe|video|audio|object|embed|svg|hr)\b/i', $html)) {
      return FALSE;
    }
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', $text)) === '';
  }

  /**
   * Validates settings.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Messages keyed by path: "section.FIELD" or "lists.LIST.INDEX.FIELD".
   */
  public static function validate(array $section, bool $required = FALSE): array {
    $spec = DueDateSpec::definition();
    $errors = [];
    foreach ($spec['section'] as $field => $def) {
      $message = static::validateValue($def, $section[$field] ?? NULL, TRUE);
      if ($message) {
        $errors["section.$field"] = $message;
      }
    }
    foreach ($spec['lists'] as $list => $info) {
      $used = 0;
      foreach ($section[$list] ?? [] as $i => $item) {
        if (static::isEmptyItem($list, $item)) {
          continue;
        }
        $used++;
        foreach ($info['fields'] as $field => $def) {
          $message = static::validateValue($def, $item[$field] ?? NULL, TRUE);
          if ($message) {
            $errors["lists.$list.$i.$field"] = new TranslatableMarkup('@label @n: @message', [
              '@label' => new TranslatableMarkup($info['label']),
              '@n' => $i + 1,
              '@message' => $message,
            ]);
          }
        }
      }
      if ($used < (int) ($info['min_used'] ?? 0)) {
        $min_used = (int) $info['min_used'];
        $errors["lists.$list.0." . array_key_first($info['fields'])] = new TranslatableMarkup('@plural: add at least @n @label.', [
          '@plural' => new TranslatableMarkup($info['plural']),
          '@n' => $min_used,
          '@label' => mb_strtolower((string) new TranslatableMarkup($min_used === 1 ? $info['label'] : $info['plural'])),
        ]);
      }
    }
    foreach (DueDateSpec::validate($section) as $path => $message) {
      $errors[$path] = $message;
    }
    return $errors;
  }

  /**
   * Validates one value. Returns a message or NULL.
   */
  public static function validateValue(array $def, mixed $value, bool $in_use): ?TranslatableMarkup {
    // "Link URL (optional)" reads as "Link URL" in messages.
    $title = str_replace(' (optional)', '', (string) new TranslatableMarkup($def['title']));
    $empty = $def['type'] === 'formatted' ? static::formattedIsEmpty($value) : (is_string($value) && $value === '');
    if ($empty) {
      return !empty($def['required']) && $in_use ? new TranslatableMarkup('@title is required.', ['@title' => $title]) : NULL;
    }
    switch ($def['type']) {
      case 'url':
        if (static::safeUrl((string) $value) === NULL) {
          return new TranslatableMarkup('@title: enter a page on this site starting with /, or a full web address starting with https://.', ['@title' => $title]);
        }
        break;

      case 'email':
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
          return new TranslatableMarkup('@title: enter an email address, for example First.Last@MeckNC.gov.', ['@title' => $title]);
        }
        break;

      case 'tel':
        if (!preg_match('/^[0-9 ()+.\-]{7,25}$/', (string) $value)) {
          return new TranslatableMarkup('@title: enter a phone number, for example 980-314-3164.', ['@title' => $title]);
        }
        break;

      case 'date':
        $d = \DateTime::createFromFormat('!Y-m-d', (string) $value);
        if (!$d || $d->format('Y-m-d') !== $value) {
          return new TranslatableMarkup('@title: pick a date from the calendar.', ['@title' => $title]);
        }
        break;

      case 'media':
        if (static::loadMedia((string) $value) === NULL) {
          return new TranslatableMarkup('@title: the chosen media item no longer exists.', ['@title' => $title]);
        }
        break;
    }
    return NULL;
  }

  /**
   * Returns a safe link URL, or NULL.
   */
  public static function safeUrl(string $url): ?string {
    $url = trim($url);
    if ($url === '' || preg_match('/[\s<>"]/', $url)) {
      return NULL;
    }
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
      return $url;
    }
    if (str_starts_with($url, '#') && strlen($url) > 1) {
      return $url;
    }
    if (preg_match('#^https?://[^/\s]+#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
      return $url;
    }
    if (preg_match('/^mailto:[^@\s]+@[^@\s]+$/i', $url) || preg_match('/^tel:\+?[0-9().\- ]{3,}$/i', $url)) {
      return $url;
    }
    return NULL;
  }

  /**
   * Formats a Y-m-d date for display, e.g. "Oct 23, 2026".
   */
  public static function displayDate(string $ymd, string $format = 'M j, Y'): string {
    $d = \DateTime::createFromFormat('!Y-m-d', $ymd);
    return $d ? $d->format($format) : $ymd;
  }

  /**
   * Image media types offered in the picker.
   *
   * @return string[]
   *   Media type IDs whose source is an image (Acquia DAM image assets first).
   */
  public static function imageMediaTypes(): array {
    $types = [];
    foreach (\Drupal::entityTypeManager()->getStorage('media_type')->loadMultiple() as $id => $type) {
      try {
        $source = $type->getSource();
      }
      catch (\Throwable) {
        // A source plugin from an uninstalled module.
        continue;
      }
      // Detected, never hardcoded: core Image, Acquia DAM image assets (embed
      // or "Download and sync assets" mode) and any image source field.
      $definition = $source->getSourceFieldDefinition($type);
      if ($source->getPluginId() === 'image' || $type->get('source') === 'acquia_dam_asset:image' || ($definition !== NULL && $definition->getType() === 'image')) {
        $types[$id] = $id;
      }
    }
    uksort($types, fn ($a, $b) => (int) !str_starts_with($a, 'acquia_dam') <=> (int) !str_starts_with($b, 'acquia_dam') ?: strcmp($a, $b));
    return array_values($types);
  }

  /**
   * Converts a media ID, entity or UUID to a UUID string.
   */
  public static function mediaUuid(mixed $value): string {
    if ($value instanceof MediaInterface) {
      return $value->uuid();
    }
    if (is_array($value)) {
      $value = $value['target_id'] ?? $value['media_library_selection'] ?? reset($value);
    }
    $value = is_scalar($value) ? trim((string) $value) : '';
    if ($value === '') {
      return '';
    }
    if (preg_match('/^(?:media:)?(\d+)(,|$)/', $value, $m) || preg_match('/\((\d+)\)$/', $value, $m)) {
      $media = \Drupal::entityTypeManager()->getStorage('media')->load($m[1]);
      return $media ? $media->uuid() : '';
    }
    return preg_match('/^[0-9a-f\-]{36}$/', $value) ? $value : '';
  }

  /**
   * Media ID for a UUID, or NULL.
   */
  public static function mediaIdFromUuid(string $uuid): ?int {
    $media = static::loadMedia($uuid);
    return $media ? (int) $media->id() : NULL;
  }

  /**
   * Loads a media entity by UUID.
   */
  public static function loadMedia(string $uuid): ?MediaInterface {
    if ($uuid === '') {
      return NULL;
    }
    $found = \Drupal::entityTypeManager()->getStorage('media')->loadByProperties(['uuid' => $uuid]);
    $media = $found ? reset($found) : NULL;
    return $media instanceof MediaInterface ? $media : NULL;
  }

}
