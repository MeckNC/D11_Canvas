<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\image\Plugin\Field\FieldType\ImageItem;
use Drupal\media\MediaInterface;

/**
 * The one "Alternative text" choice under every image picker (1.4.1).
 *
 * Three radios directly under the picker, then a text field shown only for
 * the third:
 * - "Use the image's own alt text (shows: '…')"  (mode "media")
 * - "Decorative: the text next to it already says it" (mode "decorative")
 * - "Write alt text for this block only" (mode "custom", with the text)
 *
 * Stored as two plain strings (mode and text), so a component keeps flat
 * settings. resolve() gives the alt attribute; error() is the one shared
 * validation message ("no alt anywhere means an error under the picker").
 *
 * mediaAlt() (1.5.6): an Acquia DAM image uses its DAM Description only
 * (never the DAM Alt Text field, the image alt or the title; an empty
 * description gives no alt). Other media use the source image's alt, then
 * the thumbnail's alt, never the media name.
 *
 * Usage (any form):
 * @code
 * $form += AltText::elements('photo_alt', 'photo_alt_text', $mode, $text, AltText::mediaAlt($media));
 * @endcode
 */
final class AltText {

  const MEDIA = 'media';
  const DECORATIVE = 'decorative';
  const CUSTOM = 'custom';
  const MODES = [self::MEDIA, self::DECORATIVE, self::CUSTOM];

  /**
   * Recommended maximum length of alt text, in characters.
   *
   * A live warning is shown over this length. The text is not cut off,
   * and saving is not blocked at this length.
   */
  const RECOMMENDED_LENGTH = 150;

  /**
   * DAM asset description field: a DAM image's only alt text source (1.5.6).
   */
  const DESCRIPTION_FIELD = 'field_acquiadam_asset_descrip';

  /**
   * Loads a media item from "media:ID", an ID, a UUID or "Label (ID)".
   */
  public static function loadMedia(string $value): ?MediaInterface {
    $value = trim($value);
    if ($value === '' || !\Drupal::entityTypeManager()->hasDefinition('media')) {
      return NULL;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('media');
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value)) {
      $found = $storage->loadByProperties(['uuid' => $value]);
      $media = $found ? reset($found) : NULL;
    }
    elseif (preg_match('/(?:^|\s|:|\()(\d+)\)?$/', $value, $m)) {
      $media = $storage->load($m[1]);
    }
    else {
      $media = NULL;
    }
    return $media instanceof MediaInterface ? $media : NULL;
  }

  /**
   * The media item's own alt text, or '' when it has none.
   *
   * 1.5.6 (Mike, Nov 17 3:41 PM ET): an Acquia DAM image's alt text is its
   * DAM description (field_acquiadam_asset_descrip) and nothing else. The
   * DAM Alt Text field, the image alt and the title are never used; an
   * empty description gives '' so the "no alt" rule (write it, or choose
   * Decorative) still applies. Other media: the source image's alt, then
   * the thumbnail's alt. An alt that is just the media name (the title,
   * with or without its file extension) never counts. Whitespace-only
   * values count as empty.
   */
  public static function mediaAlt(?MediaInterface $media): string {
    if ($media === NULL) {
      return '';
    }
    if (static::isDam($media)) {
      $alt = static::plainField($media, self::DESCRIPTION_FIELD);
      return static::isFileName($alt) ? '' : static::translated($alt, $media);
    }
    $alt = static::defaultMediaAlt($media);
    return static::isTitle($alt, $media) || static::isFileName($alt) ? '' : static::translated($alt, $media);
  }

  /**
   * Key-value collection of translated alt texts (1.7.2).
   *
   * Keys are "{langcode}:{sha1 of the English alt text}". Filled by
   * meck_canvas (AltTranslations), which translates alt texts on the
   * Spanish, Vietnamese… pages with AI Translate.
   */
  public const TRANSLATIONS = 'meck_alt_translations';

  /**
   * The photo's alt text in the page's language, once it is translated.
   *
   * A DAM description (or image alt) is English only. On a page in another
   * language this returns its stored translation; until there is one, the
   * English text, and the text is queued for translation (meck_canvas).
   */
  public static function translated(string $alt, MediaInterface $media): string {
    if ($alt === '' || !\Drupal::hasService('language_manager') || !\Drupal::hasService('keyvalue')) {
      return $alt;
    }
    $language = \Drupal::languageManager()->getCurrentLanguage(\Drupal\Core\Language\LanguageInterface::TYPE_CONTENT)->getId();
    $source = \Drupal::languageManager()->getDefaultLanguage()->getId();
    if ($language === $source) {
      return $alt;
    }
    $key = $language . ':' . sha1($alt);
    $found = \Drupal::keyValue(self::TRANSLATIONS)->get($key);
    if (is_string($found) && $found !== '') {
      return $found;
    }
    if (\Drupal::hasService('meck_canvas.alt_translations')) {
      \Drupal::service('meck_canvas.alt_translations')->request($alt, $language, (int) $media->id());
    }
    return $alt;
  }

  /**
   * Whether the media item is an Acquia DAM asset.
   *
   * True for the Acquia DAM media sources and for any media type that has
   * the DAM description or DAM Alt Text field.
   */
  public static function isDam(MediaInterface $media): bool {
    if ($media->hasField(self::DESCRIPTION_FIELD) || $media->hasField('acquia_dam_alt_text')) {
      return TRUE;
    }
    try {
      $plugin = (string) $media->getSource()->getPluginId();
    }
    catch (\Throwable) {
      return FALSE;
    }
    return str_starts_with($plugin, 'acquia_dam') || str_starts_with($plugin, 'acquiadam') || str_starts_with($plugin, 'media_acquiadam');
  }

  /**
   * Whether an alt text is just the media name (the title).
   */
  private static function isTitle(string $alt, MediaInterface $media): bool {
    $alt = mb_strtolower(trim($alt));
    $name = mb_strtolower(trim((string) $media->label()));
    return $alt !== '' && $name !== '' && ($alt === $name || $alt === trim(pathinfo($name, PATHINFO_FILENAME)));
  }

  /**
   * Whether an alt text is only a file name (1.12.1).
   *
   * "Mow Green.png, Air Quality document" or "mc-img-aq-industry.jpg" says
   * nothing about the picture, so it counts as no alt text.
   */
  public static function isFileName(string $alt): bool {
    return (bool) preg_match('/^[^.,;:!?]{1,100}\.(?:jpe?g|png|gif|webp|svg|tiff?|bmp|ai|eps|psd|heic)(?:,[^.]{0,60}\bdocument)?$/i', trim($alt));
  }

  /**
   * Picks DAM Alt Text, else Description, else the current default.
   *
   * Each value is trimmed. Whitespace-only counts as empty. Public so the
   * fallback order can be unit-tested without a media entity.
   *
   * Not used by mediaAlt() since 1.5.6 (a DAM image's alt is its
   * description only); kept so other callers do not break.
   */
  public static function preferredMediaAlt(string $dam_alt, string $description, string $fallback): string {
    $dam_alt = trim($dam_alt);
    if ($dam_alt !== '') {
      return $dam_alt;
    }
    $description = trim($description);
    if ($description !== '') {
      return $description;
    }
    return trim($fallback);
  }

  /**
   * Alt from the source image, DAM local copy or thumbnail (non-DAM media).
   */
  private static function defaultMediaAlt(MediaInterface $media): string {
    $fields = [];
    try {
      $source_field = $media->getSource()->getSourceFieldDefinition($media->get('bundle')->entity)?->getName();
      if ($source_field) {
        $fields[] = $source_field;
      }
    }
    catch (\Throwable) {
      // A broken media source: fall through to the other fields.
    }
    $fields[] = 'acquia_dam_managed_image';
    $fields[] = 'thumbnail';
    foreach (array_unique($fields) as $field) {
      if (!$media->hasField($field)) {
        continue;
      }
      $item = $media->get($field)->first();
      if ($item instanceof ImageItem) {
        $alt = trim((string) ($item->get('alt')->getValue() ?? ''));
        // Core writes the media name into thumbnail alt; that is no alt.
        if ($alt !== '' && !($field === 'thumbnail' && $alt === trim((string) $media->label()))) {
          return $alt;
        }
      }
    }
    return '';
  }

  /**
   * A trimmed plain-string field, or '' when the field is missing or empty.
   */
  private static function plainField(MediaInterface $media, string $field): string {
    if (!$media->hasField($field)) {
      return '';
    }
    return trim((string) $media->get($field)->value);
  }

  /**
   * The three radio labels.
   *
   * @param string $media_alt
   *   The picked image's own alt text ('' when it has none or nothing is
   *   picked yet).
   * @param string[] $modes
   *   The modes this component offers (default: all three).
   * @param bool $picked
   *   Whether an image is picked yet.
   */
  public static function options(string $media_alt, array $modes = self::MODES, bool $picked = TRUE): array {
    $own = !$picked
      ? new TranslatableMarkup("Use the image's own alt text")
      : ($media_alt === ''
        ? new TranslatableMarkup("Use the image's own alt text (this image has none)")
        : new TranslatableMarkup("Use the image's own alt text (shows: '@alt')", ['@alt' => Unicode::truncate($media_alt, 120, TRUE, TRUE)]));
    $all = [
      self::MEDIA => $own,
      self::DECORATIVE => new TranslatableMarkup('Decorative: the text next to it already says it'),
      self::CUSTOM => new TranslatableMarkup('Write alt text for this block only'),
    ];
    return array_intersect_key($all, array_flip($modes));
  }

  /**
   * The radios and the text field, as two sibling form elements.
   *
   * @param string $mode_key
   *   Form key of the radios.
   * @param string $text_key
   *   Form key of the text field.
   * @param string $mode
   *   Saved mode ('' gives $options['default']).
   * @param string $text
   *   Saved text.
   * @param string $media_alt
   *   The picked image's own alt text.
   * @param array $options
   *   Extra options for the radios and text field:
   *   - default: the mode for a new block (default "media").
   *   - modes: the modes offered (default all three).
   *   - picked: whether an image is picked (default TRUE).
   *   - id: a stable id for #states (default: the keys).
   *   - help: extra help under the radios.
   *   - weight: weight of the radios (the text field gets +0.01).
   */
  public static function elements(string $mode_key, string $text_key, string $mode, string $text, string $media_alt, array $options = []): array {
    $modes = $options['modes'] ?? self::MODES;
    $mode = in_array($mode, $modes, TRUE) ? $mode : ($options['default'] ?? self::MEDIA);
    $id = Html::cleanCssIdentifier('meck-alt-' . ($options['id'] ?? $mode_key));
    $radios = [
      '#type' => 'radios',
      '#title' => new TranslatableMarkup('Alternative text'),
      '#options' => static::options($media_alt, $modes, $options['picked'] ?? TRUE),
      '#default_value' => $mode,
      // 1.5.6: the picked image's own alt text, used to pre-fill "Write alt
      // text for this block only" when it is chosen and still empty.
      '#attributes' => ['data-meck-alt' => $id, 'data-meck-alt-media' => ($options['picked'] ?? TRUE) ? $media_alt : ''],
      '#description' => $options['help'] ?? new TranslatableMarkup('What a screen reader says for the image. Choose Decorative when the words next to it already say what it shows.'),
    ];
    $field = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Alt text for this block'),
      '#default_value' => $text,
      '#maxlength' => 300,
      '#description' => new TranslatableMarkup('Say what the image shows and why it is here, in a short sentence. For example: "Map of the Hal Marshall Center and its parking lot."'),
      '#states' => [
        'visible' => [':input[data-meck-alt="' . $id . '"]' => ['value' => self::CUSTOM]],
        'required' => [':input[data-meck-alt="' . $id . '"]' => ['value' => self::CUSTOM]],
      ],
    ];
    if (isset($options['weight'])) {
      $radios['#weight'] = $options['weight'];
      $field['#weight'] = $options['weight'] + 0.01;
    }
    static::attachLengthWarning($radios, $field, $media_alt, $text, $id, $options['picked'] ?? TRUE);
    return [$mode_key => $radios, $text_key => $field];
  }

  /**
   * Updates a built radios element for the picked image (spec builders).
   *
   * Spec builders draw the radios from a static definition; this puts the
   * image's own alt text into the first label and links the text field.
   */
  public static function decorate(array &$radios, array &$text, string $media_alt, string $id, bool $picked = TRUE): void {
    $id = Html::cleanCssIdentifier('meck-alt-' . $id);
    $radios['#title'] = new TranslatableMarkup('Alternative text');
    $radios['#options'] = static::options($media_alt, array_keys($radios['#options'] ?? array_flip(self::MODES)), $picked);
    $radios['#attributes']['data-meck-alt'] = $id;
    $radios['#attributes']['data-meck-alt-media'] = $picked ? $media_alt : '';
    $text['#title'] = new TranslatableMarkup('Alt text for this block');
    // Added to any visible condition already there (all must be met).
    $text['#states']['visible'][':input[data-meck-alt="' . $id . '"]'] = ['value' => self::CUSTOM];
    $text['#states']['required'] = [':input[data-meck-alt="' . $id . '"]' => ['value' => self::CUSTOM]];
    unset($text['#label_attributes']['class'], $text['#attributes']['aria-required']);
    static::attachLengthWarning($radios, $text, $media_alt, (string) ($text['#default_value'] ?? $text['#value'] ?? ''), $id, $picked);
  }

  /**
   * Adds the live 150-character warning under the alt text field.
   *
   * The warning is also printed server-side when the current text is over
   * 150 characters. The field is not cut off, and saving is not blocked
   * at 150 (error() still caps custom text at 300).
   */
  public static function attachLengthWarning(array &$radios, array &$field, string $media_alt, string $text, string $id, bool $picked = TRUE): void {
    $live_id = $id . '-length';
    $field['#attributes']['data-meck-alt-input'] = $live_id;
    $field['#after_build'][] = [static::class, 'afterBuildLengthWarning'];
    $field['#suffix'] = ($field['#suffix'] ?? '') . static::lengthWarningMarkup($text, $live_id);
    $field['#attached']['library'][] = 'meck_component_base/alt_text';
    // "Suggest alt text (AI)" under the field, for editors allowed AI help.
    if (\Drupal::hasService('module_handler') && \Drupal::hasService('current_user') && \Drupal::moduleHandler()->moduleExists('meck_ai_editor') && \Drupal::currentUser()->hasPermission('use meck ai editor')) {
      $field['#attached']['library'][] = 'meck_ai_editor/alt_suggest';
    }
    $field['#cache']['contexts'][] = 'user.permissions';
    if ($picked && mb_strlen($media_alt) > self::RECOMMENDED_LENGTH) {
      $media_live_id = $id . '-media-length';
      $radios['#suffix'] = ($radios['#suffix'] ?? '') . static::lengthWarningMarkup($media_alt, $media_live_id);
      static::addDescribedBy($radios, $media_live_id);
    }
  }

  /**
   * Appends the live-region id to aria-describedby after Drupal builds the field.
   */
  public static function afterBuildLengthWarning(array $element, $form_state): array {
    $live_id = $element['#attributes']['data-meck-alt-input'] ?? '';
    if ($live_id !== '') {
      static::addDescribedBy($element, $live_id);
    }
    return $element;
  }

  /**
   * The warning shown when alt text is over 150 characters.
   */
  public static function lengthWarningMessage(int $count): TranslatableMarkup {
    return new TranslatableMarkup('@count/150 characters. Please shorten this alt text.', ['@count' => $count]);
  }

  /**
   * Markup for the polite live region under the alt text field.
   */
  public static function lengthWarningMarkup(string $text, string $id): string {
    $id = Html::cleanCssIdentifier($id);
    $count = mb_strlen($text);
    $over = $count > self::RECOMMENDED_LENGTH;
    $class = 'meck-alt-length' . ($over ? ' meck-alt-length--over' : '');
    $message = $over ? Html::escape((string) static::lengthWarningMessage($count)) : '';
    return '<p id="' . Html::escape($id) . '" class="' . $class . '" aria-live="polite" aria-atomic="true">' . $message . '</p>';
  }

  /**
   * Appends an id to an element's aria-describedby attribute.
   */
  private static function addDescribedBy(array &$element, string $id): void {
    $existing = $element['#attributes']['aria-describedby'] ?? '';
    $ids = preg_split('/\s+/', trim((string) $existing)) ?: [];
    $ids[] = $id;
    $element['#attributes']['aria-describedby'] = implode(' ', array_unique(array_filter($ids)));
  }

  /**
   * The alt attribute: '' for decorative.
   *
   * @param string $mode
   *   Saved mode (media, decorative or custom).
   * @param string $text
   *   Custom alt text for this block.
   * @param string $media_alt
   *   The picked image's own alt text.
   * @param string $fallback
   *   Used for mode "media" when the image has no alt of its own (normally
   *   blocked by error(); kept for blocks saved before 1.4.0).
   */
  public static function resolve(string $mode, string $text, string $media_alt, string $fallback = ''): string {
    return match ($mode) {
      self::DECORATIVE => '',
      self::CUSTOM => trim($text) !== '' ? trim($text) : ($media_alt !== '' ? $media_alt : $fallback),
      default => $media_alt !== '' ? $media_alt : $fallback,
    };
  }

  /**
   * The shared validation message, or NULL.
   *
   * No alt anywhere is an error, shown under the picker. Over 150
   * characters is a warning only (see attachLengthWarning()); over 300
   * on custom text is still an error.
   */
  public static function error(string $mode, string $text, string $media_alt, bool $picked): ?TranslatableMarkup {
    if (!$picked) {
      return NULL;
    }
    if ($mode === self::CUSTOM && trim($text) === '') {
      return new TranslatableMarkup('Alternative text: write the alt text for this block, or choose another option.');
    }
    if ($mode === self::MEDIA && $media_alt === '') {
      return new TranslatableMarkup("Alternative text: this image has no alt text of its own. Write alt text for this block, or choose Decorative.");
    }
    if ($mode === self::CUSTOM && mb_strlen(trim($text)) > 300) {
      return new TranslatableMarkup('Alternative text: keep it under 300 characters. Put longer details in the text next to the image.');
    }
    return NULL;
  }

}
