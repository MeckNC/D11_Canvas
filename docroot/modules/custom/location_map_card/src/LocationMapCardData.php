<?php

declare(strict_types=1);

namespace Drupal\location_map_card;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_component_base\ComponentColors;
use Drupal\media\MediaInterface;

/**
 * Defaults, normalization and validation for Location and map card settings.
 *
 * Driven entirely by LocationMapCardSpec::definition().
 */
final class LocationMapCardData {

  /**
   * Default settings for a new block.
   *
   * Lists start empty here (merging configuration would otherwise duplicate
   * a default item); the editor form adds one empty item per list.
   */
  public static function defaults(): array {
    $spec = LocationMapCardSpec::definition();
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
    foreach (LocationMapCardSpec::definition()['lists'] as $list => $info) {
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
    $spec = LocationMapCardSpec::definition();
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
    $spec = LocationMapCardSpec::definition();
    $groups = $spec['groups'] ?? [];
    // A group may share its name with a list (the "hours" group holds the
    // "hours" list). Stored settings keep the list flat (a plain list of
    // rows), so a list-shaped value is a value, never a group container.
    $is_group = static function (string|int $key, mixed $value) use ($groups, $spec): bool {
      if (!isset($groups[$key]) || !is_array($value)) {
        return FALSE;
      }
      return !(isset($spec['lists'][$key]) && (array_is_list($value) || isset($value['items'])));
    };
    $flat = [];
    // Plain values first, then the values inside each group. A group may share
    // its name with one of its fields (for example "image"), so a group's
    // array never replaces a field value and is never dropped.
    foreach ($raw as $key => $value) {
      if (!$is_group($key, $value)) {
        $flat[$key] = $value;
      }
    }
    foreach ($raw as $key => $value) {
      if ($is_group($key, $value)) {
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
    $spec = LocationMapCardSpec::definition();
    $raw = static::upgrade(static::flatten($raw));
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
   * Upgrades 1.0.x settings (flat values) at read time.
   *
   * Runs on every normalize(), so blocks that location_map_card_post_update_
   * hours_more_link() did not reach (or that are imported from old
   * configuration) still render and edit correctly:
   * - The old second button link (hours_url) becomes the More hours
   *   information link (hours_more_url) when that is empty. Its text
   *   (hours_text) is dropped: the new link has fixed text.
   * - An unset Map type ('') becomes "Map image" when a map image is chosen,
   *   "None" for a saved block without one, and "Embedded Google map" for a
   *   new block (no address yet).
   * hours_text and hours_url are not Spec fields, so normalize() drops them
   * and the next save removes them from configuration.
   */
  public static function upgrade(array $raw): array {
    $old = is_scalar($raw['hours_url'] ?? NULL) ? trim((string) $raw['hours_url']) : '';
    $new = is_scalar($raw['hours_more_url'] ?? NULL) ? trim((string) $raw['hours_more_url']) : '';
    if ($old !== '' && $new === '') {
      $raw['hours_more_url'] = $old;
    }
    $type = is_scalar($raw['map_type'] ?? NULL) ? (string) $raw['map_type'] : '';
    if (!in_array($type, ['none', 'image', 'google'], TRUE)) {
      $image = static::mediaUuid($raw['map_image'] ?? '');
      $address = '';
      foreach (['street', 'city'] as $key) {
        $address .= is_scalar($raw[$key] ?? NULL) ? trim((string) $raw[$key]) : '';
      }
      $raw['map_type'] = $image !== '' ? 'image' : ($address === '' ? 'google' : 'none');
    }
    // 1.1.5: "Map of NAME" (1.1.4's map_alt "name", its default) becomes
    // written alt text with the same words.
    if (($raw['map_alt'] ?? NULL) === 'name') {
      $name = LocationMapCardRenderer::placeName([
        'name' => is_scalar($raw['name'] ?? NULL) ? $raw['name'] : '',
        'heading' => is_scalar($raw['heading'] ?? NULL) ? $raw['heading'] : '',
        'street' => is_scalar($raw['street'] ?? NULL) ? $raw['street'] : '',
        'city' => is_scalar($raw['city'] ?? NULL) ? $raw['city'] : '',
      ]);
      $raw['map_alt'] = 'custom';
      $raw['map_alt_text'] = (string) new TranslatableMarkup('Map of @name', ['@name' => $name]);
    }
    return $raw;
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
    $spec = LocationMapCardSpec::definition();
    foreach ($spec['lists'][$list]['fields'] as $field => $def) {
      if (!empty($def['ignore_empty'])) {
        continue;
      }
      $v = $item[$field] ?? '';
      if ($def['type'] === 'formatted') {
        $v = trim(strip_tags((string) ($v['value'] ?? '')));
      }
      if (in_array($def['type'], ['select', 'radios', 'checkbox'], TRUE)) {
        // A select marked "counts" (the hours row's First day) makes the
        // row used when it has a value.
        if (!empty($def['counts']) && (string) $v !== '') {
          return FALSE;
        }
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
    $spec = LocationMapCardSpec::definition();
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
        $label = (int) $info['min_used'] === 1 ? $info['label'] : $info['plural'];
        $errors["lists.$list.0." . array_key_first($info['fields'])] = new TranslatableMarkup('Add at least @n @label.', [
          '@n' => (int) $info['min_used'],
          '@label' => mb_strtolower((string) new TranslatableMarkup($label)),
        ]);
      }
    }
    foreach (LocationMapCardSpec::validate($section) as $path => $message) {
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

      case 'email':
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
          return new TranslatableMarkup('@title: enter an email address, for example First.Last@MeckNC.gov.', ['@title' => $title]);
        }
        break;

      case 'tel':
        if (!PhoneNumber::isValid((string) $value)) {
          return PhoneNumber::errorMessage($title);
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
    // The map image picker: "media:ID" tokens; the last pick wins.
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
