<?php

declare(strict_types=1);

namespace Drupal\staff_directory;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_component_base\ComponentColors;
use Drupal\media\MediaInterface;

/**
 * Defaults, normalization and validation for Staff directory settings.
 *
 * Driven entirely by StaffDirectorySpec::definition().
 */
final class StaffDirectoryData {

  /**
   * 1.6.0 (Mike, Dec. 7, 2026): most people in one block (was 100).
   */
  public const MAX_PEOPLE = 500;

  /**
   * 1.6.0: people shown per page in the edit form. A page of people keeps
   * the form well under PHP's max_input_vars (1000 on Acquia), however
   * many people the block holds.
   */
  public const EDIT_PAGE = 25;

  /**
   * 1.6.0: above this many bytes of people data, the people are saved
   * compressed (people_z), so a large block fits Layout Builder's section
   * storage (a 64 KB column per section).
   */
  public const PACK_OVER = 8192;

  /**
   * Largest unpacked people data accepted (4 MB).
   */
  public const UNPACK_MAX = 4194304;

  /**
   * Default settings for a new block.
   *
   * Lists start empty here (merging configuration would otherwise duplicate
   * a default item); the editor form adds one empty item per list.
   */
  public static function defaults(): array {
    $spec = StaffDirectorySpec::definition();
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
   * Fills empty lists with the Spec's example items (new blocks only).
   *
   * Kept out of defaults(): block configuration is merged with the
   * defaults, which would add the examples to every saved list.
   */
  public static function withListDefaults(array $data): array {
    foreach (StaffDirectorySpec::definition()['lists'] as $list => $info) {
      $items = $data[$list] ?? [];
      if (is_array($items) && isset($items['items']) && is_array($items['items'])) {
        $items = $items['items'];
      }
      if (!empty($info['defaults']) && (!is_array($items) || !$items)) {
        $data[$list] = $info['defaults'];
      }
    }
    return $data;
  }

  /**
   * An empty item for a list.
   */
  public static function emptyItem(string $list): array {
    $spec = StaffDirectorySpec::definition();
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
      // 1.2.0: no focus point (x and y NULL, mode '').
      'focus' => ($def['focus'] ?? '') === 'mode' ? '' : NULL,
      default => (string) ($def['default'] ?? ''),
    };
  }

  /**
   * Flattens group containers (details elements) out of a submitted value.
   */
  public static function flatten(array $raw): array {
    $spec = StaffDirectorySpec::definition();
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
    $spec = StaffDirectorySpec::definition();
    $raw = static::flatten($raw);
    $out = [];
    foreach ($spec['section'] as $field => $def) {
      $out[$field] = static::normalizeValue($def, $raw[$field] ?? NULL);
    }
    // 1.6.0: people saved compressed.
    if (empty($raw['people']) && is_string($raw['people_z'] ?? NULL) && $raw['people_z'] !== '') {
      $raw['people'] = static::unpackPeople($raw['people_z']);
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
        if (is_string($row['email'] ?? NULL) && $row['email'] !== '') {
          $row['email'] = \Drupal\meck_component_base\StaffEmail::format($row['email'], trim(($row['first'] ?? '') . ' ' . ($row['last'] ?? '')));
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
        return array_key_exists($value, $def['options']) ? $value : (string) ($def['default'] ?? array_key_first($def['options']));

      case 'radios':
        $value = (string) $value;
        return array_key_exists($value, $def['options']) ? $value : (string) ($def['default'] ?? '');

      case 'media':
        return static::mediaUuid($value);

      case 'focus':
        return static::focusValue((string) ($def['focus'] ?? ''), $value);

      case 'number':
        $value = is_scalar($value) ? trim((string) $value) : '';
        return $value === '' || !is_numeric($value) ? '' : (string) (int) $value;

      case 'date':
        $value = is_scalar($value) ? trim((string) $value) : '';
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : ($value === '' ? '' : $value);

      case 'linkedin':
        // 1.1.7: saved as https://www.linkedin.com/in/NAME (no tracking). A
        // value that is not a profile link is kept so validation can flag it.
        $value = is_scalar($value) ? trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $value) ?? '') : '';
        return $value === '' ? '' : (StaffDirectoryLinkedIn::normalize($value) ?? mb_substr($value, 0, (int) ($def['maxlength'] ?? 255)));

      case 'tel':
        $value = is_scalar($value) ? trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $value) ?? '') : '';
        // Phones are stored as 704-555-0123. A value that is not a 10-digit
        // number (for example one saved by 1.0.0 with an extension) is kept
        // as it was, so nothing is lost; validation asks the editor to fix it.
        return $value === '' ? '' : (StaffDirectoryPhone::format($value) ?? mb_substr($value, 0, (int) ($def['maxlength'] ?? 40)));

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
   * 1.2.0: normalizes a photo focus value.
   *
   * @param string $part
   *   "x" or "y" (a percentage, 0 to 100, one decimal) or "mode".
   * @param mixed $value
   *   The raw value.
   *
   * @return float|string|null
   *   x/y: a float from 0 to 100, or NULL when there is none. mode: "auto"
   *   (found by face detection), "manual" (set by hand), "none" (no face
   *   found, the top crop is used) or "" (never set: blocks saved before
   *   1.2.0, Excel and pasted rows).
   */
  public static function focusValue(string $part, mixed $value): float|string|null {
    if ($part === 'mode') {
      $value = is_scalar($value) ? trim((string) $value) : '';
      return in_array($value, ['auto', 'manual', 'none'], TRUE) ? $value : '';
    }
    if (is_string($value)) {
      $value = trim($value);
    }
    if ($value === NULL || $value === '' || is_bool($value) || !is_numeric($value)) {
      return NULL;
    }
    $value = (float) $value;
    if (is_nan($value) || is_infinite($value)) {
      return NULL;
    }
    return round(max(0.0, min(100.0, $value)), 1);
  }

  /**
   * 1.2.0: the CSS object-position for a person's photo, or '' for the default.
   *
   * Only a focus found by face detection ("auto") or set by hand ("manual")
   * is used; anything else keeps the stylesheet default (center 20%).
   */
  public static function focusPosition(array $item): string {
    $mode = static::focusValue('mode', $item['photo_focus_mode'] ?? '');
    $x = static::focusValue('x', $item['photo_focus_x'] ?? NULL);
    $y = static::focusValue('y', $item['photo_focus_y'] ?? NULL);
    if (!in_array($mode, ['auto', 'manual'], TRUE) || $x === NULL || $y === NULL) {
      return '';
    }
    $fmt = static fn (float $n): string => rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    return $fmt($x) . '% ' . $fmt($y) . '%';
  }

  /**
   * TRUE when every field of an item is empty.
   */
  public static function isEmptyItem(string $list, array $item): bool {
    $spec = StaffDirectorySpec::definition();
    foreach ($spec['lists'][$list]['fields'] as $field => $def) {
      if (!empty($def['ignore_empty'])) {
        continue;
      }
      $v = $item[$field] ?? '';
      if ($def['type'] === 'formatted') {
        $v = trim(strip_tags((string) ($v['value'] ?? '')));
      }
      if (in_array($def['type'], ['select', 'radios', 'checkbox'], TRUE)) {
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
    $spec = StaffDirectorySpec::definition();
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
      if ($used + StaffDirectorySpec::pendingCount($section, $list) < (int) ($info['min_used'] ?? 0)) {
        $label = (int) $info['min_used'] === 1 ? $info['label'] : $info['plural'];
        $errors["lists.$list.0." . array_key_first($info['fields'])] = new TranslatableMarkup('Add at least @n @label.', [
          '@n' => (int) $info['min_used'],
          '@label' => mb_strtolower((string) new TranslatableMarkup($label)),
        ]);
      }
    }
    foreach (StaffDirectorySpec::validate($section) as $path => $message) {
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
      return !empty($def['required']) && $in_use ? new TranslatableMarkup('@title is required.', ['@title' => $title]) : NULL;
    }
    switch ($def['type']) {
      case 'url':
        if (static::safeUrl((string) $value) === NULL) {
          return new TranslatableMarkup('@title: pick a page, or enter a full web address starting with https://.', ['@title' => $title]);
        }
        break;

      case 'linkedin':
        if (StaffDirectoryLinkedIn::normalize((string) $value) === NULL) {
          return new TranslatableMarkup('@title must be a LinkedIn profile link, for example https://www.linkedin.com/in/leslie-rhodes. Other sites are not accepted.', ['@title' => $title]);
        }
        break;

      case 'email':
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
          return new TranslatableMarkup('@title: enter an email address, for example First.Last@MeckNC.gov.', ['@title' => $title]);
        }
        break;

      case 'tel':
        if (!StaffDirectorySpec::isPhone((string) $value)) {
          return new TranslatableMarkup('@title must be a 10-digit phone number, for example 704-555-0123 or 704-555-0123 ext. 12. 7-digit numbers are not accepted.', ['@title' => $title]);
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
   * AP Style month names: March to July spelled out, Sept. with four letters.
   */
  public const AP_MONTHS = [1 => 'Jan.', 'Feb.', 'March', 'April', 'May', 'June', 'July', 'Aug.', 'Sept.', 'Oct.', 'Nov.', 'Dec.'];

  /**
   * Formats a Y-m-d date for display in AP Style, e.g. "Oct. 29, 2026",
   * "March 3, 2026" or "Sept. 8, 2026" (1.1.7).
   *
   * @param string $format
   *   'ap' (default) for AP Style, or a PHP date() format.
   */
  public static function displayDate(string $ymd, string $format = 'ap'): string {
    $d = \DateTime::createFromFormat('!Y-m-d', $ymd);
    if (!$d || $d->format('Y-m-d') !== $ymd) {
      return $ymd;
    }
    if ($format === 'ap') {
      return static::AP_MONTHS[(int) $d->format('n')] . ' ' . $d->format('j, Y');
    }
    return $d->format($format);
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
    // The photo picker: "media:ID" tokens; the last pick wins.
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
    if (!array_key_exists($uuid, static::$mediaByUuid)) {
      static::preloadMedia([$uuid]);
    }
    $id = static::$mediaByUuid[$uuid] ?? NULL;
    $media = $id !== NULL ? \Drupal::entityTypeManager()->getStorage('media')->load($id) : NULL;
    return $media instanceof MediaInterface ? $media : NULL;
  }

  /**
   * 1.6.0: media IDs by UUID, filled by preloadMedia().
   *
   * @var array<string, int|string|null>
   */
  protected static array $mediaByUuid = [];

  /**
   * 1.6.0: loads every photo of a block at once (one query, not one per
   * person); loadMedia() then reads them from memory.
   *
   * @param string[] $uuids
   *   Media UUIDs.
   */
  public static function preloadMedia(array $uuids): void {
    $uuids = array_values(array_unique(array_filter($uuids, static fn($u): bool => is_string($u) && $u !== '' && !array_key_exists($u, static::$mediaByUuid))));
    if (!$uuids) {
      return;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('media');
    foreach (array_chunk($uuids, 200) as $chunk) {
      foreach ($chunk as $uuid) {
        static::$mediaByUuid[$uuid] = NULL;
      }
      foreach ($storage->loadByProperties(['uuid' => $chunk]) as $media) {
        static::$mediaByUuid[$media->uuid()] = $media->id();
      }
    }
  }

  /**
   * 1.6.0: settings ready to save. A long people list is saved compressed.
   *
   * People keep only the values that are set; unpackPeople() and
   * normalize() fill in the rest.
   */
  public static function pack(array $section): array {
    $people = [];
    foreach ((array) ($section['people'] ?? []) as $person) {
      if (is_array($person)) {
        $people[] = array_filter($person, static fn($v): bool => $v !== '' && $v !== NULL && $v !== FALSE && $v !== []);
      }
    }
    $json = json_encode($people, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    unset($section['people_z']);
    if (is_string($json) && strlen($json) > self::PACK_OVER) {
      $packed = gzdeflate($json, 9);
      if ($packed !== FALSE) {
        $section['people'] = [];
        $section['people_z'] = base64_encode($packed);
      }
    }
    return $section;
  }

  /**
   * 1.6.0: the people of a compressed people_z value ([] when it is bad).
   */
  public static function unpackPeople(string $packed): array {
    $raw = base64_decode($packed, TRUE);
    if ($raw === FALSE) {
      return [];
    }
    $json = @gzinflate($raw, self::UNPACK_MAX);
    $people = is_string($json) ? json_decode($json, TRUE) : NULL;
    return is_array($people) ? array_values(array_filter($people, 'is_array')) : [];
  }

}
