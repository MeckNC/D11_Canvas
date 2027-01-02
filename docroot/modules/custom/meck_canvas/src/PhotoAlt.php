<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\media\MediaInterface;
use Drupal\meck_component_base\AltText;

/**
 * The "Alternative text" choice under a Canvas photo (0.24.0).
 *
 * The same three choices as every Meck image picker (AltText):
 * - media: the photo's own alt text (a DAM photo's DAM description);
 * - decorative: no alt text, the text next to it already says it;
 * - custom: alt text written for this block only.
 *
 * Components with a photo have the props image_alt_mode and image_alt.
 * A photo with no alt text anywhere is an error (PhotoAltConstraint).
 */
final class PhotoAlt {

  /**
   * Canvas components with a photo and the alt text props.
   */
  public const COMPONENTS = [
    'sdc.meck_canvas.image_card',
    'sdc.meck_canvas.hero',
    'sdc.meck_canvas.gradient_hero',
    'sdc.meck_canvas.image_text_item',
    'sdc.meck_canvas.news_story',
  ];

  public const MEDIA = AltText::MEDIA;
  public const DECORATIVE = AltText::DECORATIVE;
  public const CUSTOM = AltText::CUSTOM;

  /**
   * The alt attribute for a rendered photo.
   *
   * @param array|null $image
   *   The photo as Canvas passes it ('alt' is the photo's own alt text).
   * @param array $props
   *   The component's props (image_alt_mode, image_alt).
   */
  public static function resolve(?array $image, array $props): string {
    $mode = (string) ($props['image_alt_mode'] ?? '') ?: self::MEDIA;
    if ($mode === self::DECORATIVE) {
      return '';
    }
    if ($mode === self::CUSTOM) {
      return trim((string) ($props['image_alt'] ?? ''));
    }
    return trim((string) ($image['alt'] ?? ''));
  }

  /**
   * What is wrong with an item's photo alt text, or NULL.
   *
   * @return array{prop: string, message: string}|null
   */
  public static function problem(ComponentTreeItem $item): ?array {
    try {
      if (!in_array(static::componentId($item), self::COMPONENTS, TRUE)) {
        return NULL;
      }
      $inputs = $item->getInputs() ?? [];
    }
    catch (\Throwable) {
      return NULL;
    }
    $media_id = static::targetId($inputs['image'] ?? NULL);
    if ($media_id === NULL) {
      return NULL;
    }
    $mode = static::value($inputs['image_alt_mode'] ?? NULL) ?: self::MEDIA;
    if ($mode === self::DECORATIVE) {
      return NULL;
    }
    if ($mode === self::CUSTOM) {
      return static::value($inputs['image_alt'] ?? NULL) === ''
        ? ['prop' => 'image_alt', 'message' => (string) t('Write the alt text for this photo, or choose "Decorative" if the text next to it already says what it shows.')]
        : NULL;
    }
    return static::mediaAlt($media_id) === ''
      ? ['prop' => 'image_alt_mode', 'message' => (string) t('This photo has no alt text in the DAM. Choose "Write alt text for this block only" and describe it, or choose "Decorative" if the text next to it already says what it shows.')]
      : NULL;
  }

  /**
   * A media item's own alt text (a DAM photo's description), or ''.
   */
  public static function mediaAlt(int $media_id): string {
    $media = \Drupal::entityTypeManager()->getStorage('media')->load($media_id);
    return $media instanceof MediaInterface ? AltText::mediaAlt($media) : '';
  }

  /**
   * A media item's own alt text in the site's default language (English).
   */
  public static function englishAlt(MediaInterface $media): string {
    // AltText::mediaAlt() translates for the current content language; the
    // queue needs the English text, so read the fields directly.
    if (AltText::isDam($media)) {
      $alt = $media->hasField(AltText::DESCRIPTION_FIELD) ? trim((string) $media->get(AltText::DESCRIPTION_FIELD)->value) : '';
      return AltText::isFileName($alt) ? '' : $alt;
    }
    return '';
  }

  /**
   * The item's component ID without its version.
   */
  private static function componentId(ComponentTreeItem $item): string {
    return explode('@', $item->getComponentId())[0];
  }

  /**
   * The media ID in a stored photo input, or NULL.
   */
  public static function targetId(mixed $input): ?int {
    if (!is_array($input)) {
      return NULL;
    }
    if (isset($input['target_id']) && is_numeric($input['target_id'])) {
      return (int) $input['target_id'];
    }
    foreach ($input as $value) {
      $found = static::targetId($value);
      if ($found !== NULL) {
        return $found;
      }
    }
    return NULL;
  }

  /**
   * A stored text input as a trimmed string.
   */
  private static function value(mixed $input): string {
    while (is_array($input) && array_key_exists('value', $input)) {
      $input = $input['value'];
    }
    if (is_array($input)) {
      $input = reset($input);
      while (is_array($input) && array_key_exists('value', $input)) {
        $input = $input['value'];
      }
    }
    return is_scalar($input) ? trim((string) $input) : '';
  }

}
