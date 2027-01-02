<?php

declare(strict_types=1);

namespace Drupal\project_status_tracker;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\MediaInterface;
use Drupal\meck_component_base\ComponentColors;

/**
 * Defaults, normalization and validation for Project status tracker settings.
 *
 * Driven entirely by ProjectTrackerSpec::definition().
 */
final class ProjectTrackerData {

  /**
   * Default settings for a new block.
   *
   * Lists start empty here (merging configuration would otherwise duplicate
   * a default item); the editor form adds one empty item per list.
   */
  public static function defaults(): array {
    $spec = ProjectTrackerSpec::definition();
    $out = [];
    foreach ($spec['section'] as $field => $def) {
      $out[$field] = static::defaultValue($def);
    }
    foreach ($spec['lists'] as $list => $info) {
      $out[$list] = [];
    }
    return $out;
  }

  /**
   * An empty item for a list.
   */
  public static function emptyItem(string $list): array {
    $spec = ProjectTrackerSpec::definition();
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
      'radios' => (string) ($def['default'] ?? ''),
      default => (string) ($def['default'] ?? ''),
    };
  }

  /**
   * Flattens group containers (details elements) out of a submitted value.
   */
  public static function flatten(array $raw): array {
    $spec = ProjectTrackerSpec::definition();
    $flat = [];
    // Plain values first, then the values inside each group. A group may share
    // its name with one of its fields (for example "image"), so a group's
    // array never replaces a field value and is never dropped.
    // 1.3.4 (bug F1): normalize() flattens values that are already flat. The
    // image picker's own value (['target_id' => 'media:ID']) is an array
    // under the "image" key too, so it was taken for the "image" group and
    // the image was lost when the full block form was submitted. An array
    // is a group only when it holds one of that group's fields.
    foreach ($raw as $key => $value) {
      if (!static::isGroupValue($spec, (string) $key, $value)) {
        $flat[$key] = $value;
      }
    }
    foreach ($raw as $key => $value) {
      if (static::isGroupValue($spec, (string) $key, $value)) {
        foreach ($value as $k => $v) {
          $flat[$k] = $v;
        }
      }
    }
    return $flat;
  }

  /**
   * Whether a submitted value is a group's container (1.3.4).
   *
   * True for an array under a group's name that holds at least one field
   * (or list) of that group; false for a field value that shares the
   * group's name, such as the image picker's ['target_id' => 'media:ID'].
   */
  public static function isGroupValue(array $spec, string $key, mixed $value): bool {
    if (!isset($spec['groups'][$key]) || !is_array($value)) {
      return FALSE;
    }
    $members = [];
    foreach ($spec['section'] ?? [] as $field => $def) {
      if (($def['group'] ?? NULL) === $key) {
        $members[] = (string) $field;
      }
    }
    foreach ($spec['lists'] ?? [] as $list => $info) {
      if (($info['group'] ?? NULL) === $key) {
        $members[] = (string) $list;
      }
    }
    return (bool) array_intersect(array_map('strval', array_keys($value)), $members);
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
    $spec = ProjectTrackerSpec::definition();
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
    $out['phases'] = static::phaseIds($out['phases']);
    // 1.1.0: a chosen document replaces a link saved before 1.1.0.
    foreach ($out['documents'] as &$doc) {
      if ($doc['document'] !== '') {
        $doc['url'] = '';
        $doc['file_info'] = '';
      }
    }
    unset($doc);
    return $out;
  }

  /**
   * Gives every phase a stable key ("p1", "p2" …), keeping existing keys.
   *
   * Phases saved before 1.1.0 have no key and get "p" + their position, so
   * the result is the same every time the same settings are read.
   */
  public static function phaseIds(array $phases): array {
    $seen = [];
    foreach ($phases as $i => $p) {
      $id = (string) ($p['id'] ?? '');
      if ($id !== '' && !isset($seen[$id])) {
        $seen[$id] = TRUE;
      }
      else {
        $phases[$i]['id'] = '';
      }
    }
    foreach ($phases as $i => $p) {
      if ($phases[$i]['id'] === '') {
        $n = $i + 1;
        while (isset($seen['p' . $n])) {
          $n++;
        }
        $phases[$i]['id'] = 'p' . $n;
        $seen['p' . $n] = TRUE;
      }
    }
    return $phases;
  }

  /**
   * Normalizes one value.
   */
  public static function normalizeValue(array $def, mixed $value): mixed {
    switch ($def['type']) {
      case 'formatted':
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

      case 'radios':
        $value = (string) $value;
        return array_key_exists($value, $def['options']) ? $value : (string) ($def['default'] ?? '');

      case 'media':
        return static::mediaUuid($value);

      case 'document':
        // The picker submits ['target_id' => 'media:ID'].
        if (is_array($value)) {
          $value = $value['target_id'] ?? '';
        }
        return static::mediaUuid($value);

      case 'key':
      case 'phase':
        $value = is_scalar($value) ? trim((string) $value) : '';
        return preg_match('/^p\d{1,4}$/', $value) ? $value : '';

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
    $spec = ProjectTrackerSpec::definition();
    foreach ($spec['lists'][$list]['fields'] as $field => $def) {
      if (!empty($def['ignore_empty'])) {
        continue;
      }
      $v = $item[$field] ?? '';
      if ($def['type'] === 'formatted') {
        $v = trim(strip_tags((string) ($v['value'] ?? '')));
      }
      if (in_array($def['type'], ['select', 'radios', 'checkbox', 'phase', 'key'], TRUE)) {
        continue;
      }
      if (is_string($v) && $v !== '') {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Validates settings.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Messages keyed by path: "section.FIELD" or "lists.LIST.INDEX.FIELD".
   */
  public static function validate(array $section, bool $required = FALSE): array {
    $spec = ProjectTrackerSpec::definition();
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
        $errors["lists.$list.0." . array_key_first($info['fields'])] = new TranslatableMarkup('@plural: add at least @n @label.', [
          '@plural' => new TranslatableMarkup($info['plural']),
          '@n' => (int) $info['min_used'],
          '@label' => mb_strtolower((string) new TranslatableMarkup((int) $info['min_used'] === 1 ? $info['label'] : $info['plural'])),
        ]);
      }
    }
    foreach (ProjectTrackerSpec::validate($section) as $path => $message) {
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
    $empty = $def['type'] === 'formatted' ? trim(strip_tags((string) ($value['value'] ?? ''))) === '' : (is_string($value) && $value === '');
    if ($empty) {
      // The document picker is checked in ProjectTrackerSpec::validate(),
      // because a link saved before 1.1.0 has no document.
      return !empty($def['required']) && $in_use && $def['type'] !== 'document' ? new TranslatableMarkup('@title is required.', ['@title' => $title]) : NULL;
    }
    switch ($def['type']) {
      case 'url':
        if (static::safeUrl((string) $value) === NULL) {
          return new TranslatableMarkup('@title: pick a page, or enter a full web address starting with https://.', ['@title' => $title]);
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
      case 'document':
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
   * Formats a Y-m-d date for display in AP Style, e.g. "Oct. 23, 2026".
   */
  public static function displayDate(string $ymd, string $format = 'M j, Y'): string {
    // AP Style (see ApDate). The old PHP $format only says whether to show
    // the weekday (D/l) and the year (Y).
    return ApDate::date($ymd, (bool) preg_match('/[Dl]/', $format), str_contains($format, 'Y'));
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
   * Document media types offered in the document picker (1.1.0).
   *
   * @return string[]
   *   Media type IDs: Acquia DAM document types first, then local ones
   *   (File source types such as "Document").
   */
  public static function documentMediaTypes(): array {
    $dam = [];
    $local = [];
    foreach (\Drupal::entityTypeManager()->getStorage('media_type')->loadMultiple() as $id => $type) {
      if (!ProjectTrackerDocument::isDocumentType($type)) {
        continue;
      }
      if (str_starts_with((string) $type->get('source'), 'acquia_dam')) {
        $dam[] = (string) $id;
      }
      else {
        $local[] = (string) $id;
      }
    }
    sort($dam);
    sort($local);
    return array_merge($dam, $local);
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
    // 1.1.0, the document picker: "media:ID" tokens; the last pick wins.
    if (preg_match_all('/(?:^|\s)media:(\d+)(?=\s|$)/', $value, $all)) {
      $media = \Drupal::entityTypeManager()->getStorage('media')->load(end($all[1]));
      return $media ? $media->uuid() : '';
    }
    if (preg_match('/^(\d+)(,|$)/', $value, $m) || preg_match('/\((\d+)\)$/', $value, $m)) {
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
