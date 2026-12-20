<?php

namespace Drupal\acquia_dam;

use Drupal\acquia_dam\Entity\ImageAltTextField;
use Drupal\acquia_dam\Entity\MediaSourceField;
use Drupal\acquia_dam\Plugin\Field\FieldType\AssetItem;
use Drupal\Core\Link;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\MediaInterface;

/**
 * Generates specific embed codes depending on source plugins of media item.
 */
final class EmbedCodeFactory implements TrustedCallbackInterface {

  use StringTranslationTrait;

  /**
   * Default value for the image loading attribute.
   */
  const DEFAULT_IMAGE_LOADING = 'lazy';

  /**
   * Allowed values for the image loading attribute.
   */
  const ALLOWED_IMAGE_LOADING_VALUES = ['lazy', 'eager'];

  /**
   * Returns an array containing select options for select render.
   *
   * @param string|null $asset_type
   *   Asset type.
   *
   * @return string[]
   *   Select options for given type or full mapping if asset type not provided.
   */
  public static function getSelectOptions(?string $asset_type = NULL): array {
    // Generated URL won't have the download option.
    // https://www.drupal.org/project/drupal/issues/2984272 Core issue where
    // "." in the query parameter gets replaced with "_" so the url with
    // "t.download=true" will be replaced with "t_download=true".
    $image_styles = [];
    /** @var \Drupal\acquia_dam\ImageStyleHelper $image_style_helper */
    $image_style_helper = \Drupal::service('acquia_dam.image_style_support');
    foreach ($image_style_helper->getAllowedImageStyles() as $styles) {
      $image_styles[$styles->id()] = $styles->label();
    }
    $image_styles = ['original' => 'Original'] + $image_styles;
    $mapping = [
      'audio' => [
        'remote_streaming' => 'Remote streaming',
        'remote_streaming_download' => 'Remote streaming with download',
      ],
      'documents' => [
        'inline_view_download' => 'Inline viewer with download',
        'link_text_download' => 'Text linked to viewer with download',
        'link_thumbnail_download' => 'Thumbnail linked to viewer with download',
        'link_thumbnail' => 'Thumbnail linked to viewer without download',
      ],
      'generic' => [
        'link_download' => 'A simple link directly pointing to the remote asset file',
      ],
      'archive' => [
        'link_download' => 'A simple link directly pointing to the remote asset file',
      ],
      'image' => $image_styles,
      'pdf' => [
        'inline_view_download' => 'Inline viewer with download',
        'inline_view' => 'Inline viewer without download',
        'link_text_download' => 'Text linked to viewer with download',
        'link_text' => 'Text linked to viewer without download',
        'link_thumbnail_download' => 'Thumbnail linked to viewer with download',
        'link_thumbnail' => 'Thumbnail linked to viewer without download',
      ],
      'spinset' => [
        'inline_view' => 'Inline viewer without download',
        'link_text' => 'Text linked to viewer without download',
      ],
      'video' => [
        'inline_view_download' => 'Inline player with download',
        'inline_view' => 'Inline player without download',
        'link_thumbnail_download' => 'Thumbnail linked to player with download',
        'link_thumbnail' => 'Thumbnail linked to player without download',
        'video_stream' => 'Using the browser\'s default HTML5 player – controls displayed',
        'video_stream_muted_looped_autoplay' => 'Using the browser\'s default HTML5 player – no controls, autoplay, muted & looped',
      ],
    ];

    // If the universal 'remotely referenced thumbnail image' option is the
    // default embed style of this formatter used for this field type, then
    // add it to all media types as it's independent from them.
    $field_definition = \Drupal::service('plugin.manager.field.field_type')->getDefinition('acquia_dam_asset');

    if (isset($field_definition['default_formatter'])) {
      $default_formatter_settings = \Drupal::service('plugin.manager.field.formatter')->getDefaultSettings('acquia_dam_embed_code');

      if (isset($default_formatter_settings['embed_style'])) {
        $default_embed_style = $default_formatter_settings['embed_style'];
        $remote_thumbnail_embed_style_name = 'remotely_referenced_thumbnail_image';

        if ($default_embed_style === $remote_thumbnail_embed_style_name) {
          $thumbnail_image_option = [$remote_thumbnail_embed_style_name => 'Thumbnail image of the finalized asset version, or the alternate preview if set'];
          if ($asset_type) {
            foreach ($mapping as $key => $value) {
              $mapping[$key] += $thumbnail_image_option;
            }
          }
          else {
            $mapping['General'] = $thumbnail_image_option;
          }
        }
      }
    }

    return $asset_type ? $mapping[$asset_type] : $mapping;
  }

  /**
   * Returns a render array based on the parameters.
   *
   * @param string $format
   *   Embed code id for formatting.
   * @param \Drupal\media\MediaInterface $media
   *   Media instance.
   * @param int|null $thumbnail_width
   *   (optional) Asset thumbnail width to render.
   * @param string|null $image_loading
   *   (optional) Image loading behavior: 'lazy' or 'eager'. Defaults to 'lazy'.
   *
   * @return array
   *   Render array.
   *
   * @throws \Drupal\acquia_dam\Exception\DamServerException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   */
  public static function renderAsset(string $format, MediaInterface $media, ?int $thumbnail_width = 150, ?string $image_loading = 'lazy'): array {
    $embed_code = [];

    // Validate and sanitize the image_loading parameter.
    $image_loading = self::normalizeImageLoadingSetting($image_loading);

    /** @var \Drupal\acquia_dam\Plugin\media\Source\Asset $source */
    $source = $media->getSource();
    $asset_field = $media->get(MediaSourceField::SOURCE_FIELD_NAME)->first();
    assert($asset_field instanceof AssetItem);

    // Fetch alt text from the media entity, falling back to the media label
    // without its file extension if not available.
    $alt_text = ImageAltTextField::getAltText($media);

    // Providing the embed code of the thumbnail image is independent from the
    // media type.
    if ($format === 'remotely_referenced_thumbnail_image' ||
      ($source->getDerivativeId() !== 'image' && ImageStyle::load($format))
    ) {
      // thumbnail_uri_remote already includes ?v={version_id} appended by
      // Asset::getRemoteThumbnailUri() for CDN cache-busting. Append the width
      // parameter using & when ?v= is present, or ? when the URL has no query
      // string (e.g. legacy assets with no version_id stored).
      $remote_thumbnail_uri = $source->getMetadata($media, 'thumbnail_uri_remote');
      // An asset removed from or unavailable in the DAM has no thumbnail
      // address: render nothing rather than a broken image (and no PHP 8.1
      // "Passing null to str_contains()" deprecation).
      if (!is_string($remote_thumbnail_uri) || $remote_thumbnail_uri === '') {
        return [];
      }
      $separator = str_contains($remote_thumbnail_uri, '?') ? '&' : '?';
      $embed_code = [
        '#theme' => 'image',
        '#alt' => $alt_text,
        '#attributes' => [
          'loading' => $image_loading,
        ],
      ];
      if ($format === 'remotely_referenced_thumbnail_image') {
        $remote_thumbnail_uri = $remote_thumbnail_uri . $separator . 'w=' . $thumbnail_width;
        $embed_code['#attributes']['width'] = $thumbnail_width;
      }
      else {
        $dimensions = self::getImageDimensions($format);
        $remote_thumbnail_uri = $remote_thumbnail_uri . $separator . 'w=' . $dimensions['width'];
        $embed_code['#attributes']['width'] = $dimensions['width'];
        $embed_code['#attributes']['height'] = $dimensions['height'];
      }
      $embed_code['#uri'] = $remote_thumbnail_uri;

      return $embed_code;
    }

    // Get the domain for the embed code.
    $embed_codes = $source->getMetadata($media, 'embeds');
    $original = parse_url($embed_codes['original']['url']);
    $domain = "https://" . $original['host'];
    $external_id = $source->getMetadata($media, 'external_id');
    $version_id = $source->getMetadata($media, 'version_id');

    switch ($source->getDerivativeId()) {
      case 'audio':
        $embed_code = self::renderAudioAsset($domain, $external_id, $format, $media->getName(), self::encodeFilename($media->getName()), $version_id);
        break;

      case 'documents':
      case 'pdf':
        $embed_code = self::renderDocumentsPdfAsset($domain, $external_id, $format, $media->getName(), self::encodeFilename($media->getName()), $version_id, $image_loading);
        break;

      case 'video':
        $embed_code = self::renderVideoAsset($domain, $external_id, $format, $media->getName(), self::encodeFilename($media->getName()), $version_id, $image_loading);
        break;

      case 'spinset':
        $embed_code = self::renderSpinsetAsset($domain, $external_id, $format, $media->getName(), self::encodeFilename($media->getName()), $version_id);
        break;

      case 'image':
        $image_properties = $source->getMetadata($media, 'image_properties');
        $dimensions = self::getImageDimensions($format, $image_properties, $media, $asset_field);

        if ($format === 'original') {
          $embed_code = [
            '#theme' => 'image',
            '#uri' => "acquia-dam://$asset_field->asset_id/$asset_field->version_id",
            '#alt' => $alt_text,
            '#attributes' => ['loading' => $image_loading],
          ];
          if (!empty($dimensions['width'])) {
            $embed_code['#width'] = $dimensions['width'];
          }
          if (!empty($dimensions['height'])) {
            $embed_code['#height'] = $dimensions['height'];
          }
        }
        else {
          $embed_code = [
            '#theme' => 'image_style',
            '#uri' => "acquia-dam://$asset_field->asset_id/$asset_field->version_id.png",
            '#style_name' => $format,
            '#alt' => $alt_text,
            '#width' => $dimensions['width'],
            '#height' => $dimensions['height'],
            '#attributes' => ['loading' => $image_loading],
          ];
        }
        break;

      default:
        $embed_code = self::renderAsLink($embed_codes['original']['url'], $media->getName());
    }

    return $embed_code;
  }

  /**
   * Normalize and validate an image loading setting.
   *
   * Handles legacy values (NULL, empty strings) by falling back to the
   * default. Supports pre-patch configs where `image_loading` may be NULL
   * or an empty string.
   *
   * @param mixed $value
   *   The raw image loading setting value.
   *
   * @return string
   *   A valid 'lazy' or 'eager' value.
   */
  public static function normalizeImageLoadingSetting(mixed $value): string {
    if (in_array($value, self::ALLOWED_IMAGE_LOADING_VALUES, TRUE)) {
      return $value;
    }
    return self::DEFAULT_IMAGE_LOADING;
  }

  /**
   * Extract the image loading attribute value from a formatter setting.
   *
   * Handles both mapping format (`['attribute' => 'lazy']`) and plain
   * string format (`'lazy'`).
   *
   * @param mixed $setting
   *   The raw value from `$this->getSetting('image_loading')`.
   *
   * @return string|null
   *   The attribute value, or NULL if extraction fails.
   */
  public static function extractImageLoadingAttribute(mixed $setting): ?string {
    if (is_array($setting)) {
      return $setting['attribute'] ?? NULL;
    }
    return is_string($setting) ? $setting : NULL;
  }

  /**
   * Get the delivered image dimensions for an embed format.
   *
   * The declared width and height must describe the bitmap Acquia DAM
   * (Widen) actually returns, otherwise the browser stretches it into the
   * declared box. The
   * mapped effects give the real emitted w/h, which can differ from the style
   * configuration: a focal point effect shrinks its box to the rendition, and
   * an image larger than a source is scaled down to fit. The style's nominal
   * box is only a fallback when no effect produced one.
   *
   * @param string $format
   *   The image style format.
   * @param array|null $image_properties
   *   Image properties from metadata.
   * @param \Drupal\media\MediaInterface|null $media
   *   The media entity, used to resolve the style effects.
   * @param object|null $asset_field
   *   The source field item carrying the asset and version IDs.
   *
   * @return array
   *   Array with 'width' and 'height' keys.
   */
  private static function getImageDimensions(string $format, ?array $image_properties = NULL, ?MediaInterface $media = NULL, $asset_field = NULL): array {
    // Use isset() to preserve valid zero dimensions (0 is falsy but valid).
    $width = (isset($image_properties['width']) && $image_properties['width'] !== '') ? $image_properties['width'] : NULL;
    $height = (isset($image_properties['height']) && $image_properties['height'] !== '') ? $image_properties['height'] : NULL;

    // Fallback to image style dimensions for SVGs or missing properties.
    if ($format !== 'original') {
      $image_style = ImageStyle::load($format);
      if ($image_style) {
        // Prefer the delivered box so the attributes match the bitmap.
        $emitted = self::getEmittedEffectDimensions($format, $image_style, $media, $asset_field);
        if ($emitted !== NULL) {
          return $emitted;
        }

        return self::getImageStyleDimensions($image_style);
      }
    }

    // Fallback to asset's own image properties if style can't be loaded.
    return [
      'width' => $width,
      'height' => $height,
    ];
  }

  /**
   * Reads the width and height the style's effects will actually emit.
   *
   * @param string $format
   *   The image style format.
   * @param \Drupal\image\Entity\ImageStyle $image_style
   *   The loaded image style.
   * @param \Drupal\media\MediaInterface|null $media
   *   The media entity.
   * @param object|null $asset_field
   *   The source field item carrying the asset and version IDs.
   *
   * @return array|null
   *   Array with 'width' and 'height', or NULL when the effects emit neither.
   */
  private static function getEmittedEffectDimensions(string $format, ImageStyle $image_style, ?MediaInterface $media, $asset_field): ?array {
    if ($media === NULL || $asset_field === NULL || empty($asset_field->asset_id) || empty($asset_field->version_id)) {
      return NULL;
    }

    try {
      $effects = EmbedCodeUrlBuilder::mapImageEffects(
        $image_style->getEffects()->getConfiguration(),
        $media->getSource()->getMetadata($media, 'image_properties'),
        "acquia-dam://$asset_field->asset_id/$asset_field->version_id.png"
      );
    }
    catch (\Exception $e) {
      // Leave the style box as the declared size when effects cannot map.
      return NULL;
    }

    if (isset($effects['w'], $effects['h']) && (int) $effects['w'] > 0 && (int) $effects['h'] > 0) {
      return [
        'width' => (int) $effects['w'],
        'height' => (int) $effects['h'],
      ];
    }

    return NULL;
  }

  /**
   * Extract dimensions from image style configuration.
   *
   * @param \Drupal\image\Entity\ImageStyle $image_style
   *   The image style entity.
   *
   * @return array
   *   Array with 'width' and 'height' keys.
   */
  private static function getImageStyleDimensions(ImageStyle $image_style): array {
    $width = $height = NULL;

    // Check effects for dimension information.
    foreach ($image_style->getEffects() as $effect) {
      $config = $effect->getConfiguration();
      $data = $config['data'] ?? [];

      // Use === NULL (not !) to avoid skipping valid zero dimensions.
      if (isset($data['width']) && $data['width'] !== '' && $width === NULL) {
        $width = $data['width'];
      }
      if (isset($data['height']) && $data['height'] !== '' && $height === NULL) {
        $height = $data['height'];
      }

      // Break once both dimensions are found.
      if ($width !== NULL && $height !== NULL) {
        break;
      }
    }

    return [
      'width' => $width,
      'height' => $height,
    ];
  }

  /**
   * Returns an audio asset render array based on the parameters.
   *
   * @param string $domain
   *   Domain.
   * @param string $external_id
   *   Asset external id.
   * @param string $format
   *   Embed code id for formatting.
   * @param string $filename
   *   Media name.
   * @param string $encoded_filename
   *   URL encoded filename.
   * @param string $version_id
   *   Asset version id.
   *
   * @return array
   *   Render array.
   */
  protected static function renderAudioAsset(string $domain, string $external_id, string $format, string $filename, string $encoded_filename, string $version_id): array {
    $build = [
      '#type' => 'html_tag',
      '#tag' => 'audio',
      '#attributes' => [
        'controls' => TRUE,
        'oncontextmenu' => 'return false;',
        'preload' => 'metadata',
        'title' => t('Listen audio file "@filename"', ['@filename' => $encoded_filename]),
      ],
      'children' => [
        '#type' => 'html_tag',
        '#tag' => 'source',
        '#attributes' => [
          'type' => 'audio/mpeg',
          'src' => "$domain/content/$external_id/mp3/$filename?v={$version_id}",
        ],
      ],
    ];

    if (!str_contains($format, 'download')) {
      $build['#attributes']['controlsList'] = 'nodownload';
    }

    return $build;
  }

  /**
   * Returns a pdf/document asset render array based on the parameters.
   *
   * @param string $domain
   *   Domain.
   * @param string $external_id
   *   Asset external id.
   * @param string $format
   *   Embed code id for formatting.
   * @param string $filename
   *   Media name.
   * @param string $encoded_filename
   *   URL encoded filename.
   * @param string $version_id
   *   Asset version id.
   * @param string $image_loading
   *   Image loading behavior: 'lazy' or 'eager'. Defaults to 'lazy'.
   *
   * @return array
   *   Render array.
   */
  protected static function renderDocumentsPdfAsset(string $domain, string $external_id, string $format, string $filename, string $encoded_filename, string $version_id, string $image_loading = 'lazy'): array {
    switch ($format) {
      case 'original':
        $url = "{$domain}/content/{$external_id}/original/{$encoded_filename}?download=true&v={$version_id}";
        $embed = self::renderAsLink($url, $filename);
        break;

      case 'inline_view_download':
        $embed = [
          '#type' => 'html_tag',
          '#tag' => 'iframe',
          '#attributes' => [
            'src' => "{$domain}/view/pdf/{$external_id}/{$encoded_filename}?t.download=true&v={$version_id}",
            'title' => "Document for $filename",
            'webkitallowfullscreen' => '',
            'mozallowfullscreen' => '',
            'allowfullscreen' => '',
          ],
        ];
        break;

      case 'inline_view':
        $embed = [
          '#type' => 'html_tag',
          '#tag' => 'iframe',
          '#attributes' => [
            'src' => "{$domain}/content/{$external_id}/pdf/{$encoded_filename}?v={$version_id}",
            'title' => "Document for $filename",
            'webkitallowfullscreen' => '',
            'mozallowfullscreen' => '',
            'allowfullscreen' => '',
          ],
        ];
        break;

      case 'link_text_download':
        $url = "{$domain}/view/pdf/{$external_id}/{$encoded_filename}?t.download=true&v={$version_id}";
        $embed = self::renderAsLink($url, $filename);
        break;

      case 'link_text':
        $url = "{$domain}/content/{$external_id}/pdf/{$encoded_filename}?v={$version_id}";
        $embed = self::renderAsLink($url, $filename);
        break;

      case 'link_thumbnail_download':
        $filename_without_extension = self::getFilenameWithoutExtension($encoded_filename);

        $asset_url = "{$domain}/view/pdf/{$external_id}/{$encoded_filename}?t.download=true&v={$version_id}";
        $thumbnail_url = "{$domain}/content/{$external_id}/jpeg/{$filename_without_extension}.jpg?v={$version_id}";

        $embed = self::renderAsThumbnailLink($asset_url, $thumbnail_url, $filename, $image_loading);
        break;

      case 'link_thumbnail':
        $filename_without_extension = self::getFilenameWithoutExtension($encoded_filename);

        $asset_url = "{$domain}/view/pdf/{$external_id}/{$filename}?v={$version_id}";
        $thumbnail_url = "{$domain}/content/{$external_id}/jpeg/{$filename_without_extension}.jpg?v={$version_id}";

        $embed = self::renderAsThumbnailLink($asset_url, $thumbnail_url, $filename, $image_loading);
        break;

      default:
        $embed = [];
    }

    return $embed;
  }

  /**
   * Returns a video asset render array based on the parameters.
   *
   * @param string $domain
   *   Domain.
   * @param string $external_id
   *   Asset external id.
   * @param string $format
   *   Embed code id for formatting.
   * @param string $filename
   *   Filename.
   * @param string $encoded_filename
   *   URL encoded filename.
   * @param string $version_id
   *   Asset version id.
   * @param string $image_loading
   *   Image loading behavior: 'lazy' or 'eager'. Defaults to 'lazy'.
   *
   * @return array
   *   Render array.
   */
  protected static function renderVideoAsset(string $domain, string $external_id, string $format, string $filename, string $encoded_filename, string $version_id, string $image_loading = 'lazy'): array {
    switch ($format) {
      case 'original':
        $url = "{$domain}/content/{$external_id}/original/{$encoded_filename}?download=true&v={$version_id}";
        $embed = self::renderAsLink($url, $filename);
        break;

      case 'inline_view_download':
        $embed = [
          '#theme' => 'acquia_dam_iframe_responsive',
          '#src' => "{$domain}/view/video/{$external_id}/{$encoded_filename}?t.download=true&v={$version_id}",
        ];
        break;

      case 'inline_view':
        $embed = [
          '#theme' => 'acquia_dam_iframe_responsive',
          '#src' => "{$domain}/view/video/{$external_id}/{$encoded_filename}?v={$version_id}",
        ];
        break;

      case 'link_thumbnail_download':
        $filename_without_extension = self::getFilenameWithoutExtension($encoded_filename);

        $asset_url = "{$domain}/view/video/{$external_id}/{$encoded_filename}?t.download=true&v={$version_id}";
        $thumbnail_url = "{$domain}/content/{$external_id}/jpeg/{$filename_without_extension}.jpg?v={$version_id}";

        $embed = self::renderAsThumbnailLink($asset_url, $thumbnail_url, $filename, $image_loading);
        break;

      case 'link_thumbnail':
        $filename_without_extension = self::getFilenameWithoutExtension($encoded_filename);

        $asset_url = "{$domain}/view/video/{$external_id}/{$encoded_filename}?v={$version_id}";
        $thumbnail_url = "{$domain}/content/{$external_id}/jpeg/{$filename_without_extension}.jpg?v={$version_id}";

        $embed = self::renderAsThumbnailLink($asset_url, $thumbnail_url, $filename, $image_loading);
        break;

      case 'video_stream':
        $embed = [
          '#theme' => 'acquia_dam_video_stream',
          '#attributes' => [
            "controls" => "controls",
          ],
          '#source_attributes' => [
            'src' => "{$domain}/content/{$external_id}/mp4/{$encoded_filename}?quality=hd&v={$version_id}",
            'video' => "video/mp4",
          ],
        ];
        break;

      case 'video_stream_muted_looped_autoplay':
        $embed = [
          '#theme' => 'acquia_dam_video_stream',
          '#attributes' => [
            "muted" => TRUE,
            "autoplay" => TRUE,
            "loop" => TRUE,
            "playsinline" => TRUE,
          ],
          '#source_attributes' => [
            'src' => "{$domain}/content/{$external_id}/mp4/{$encoded_filename}?quality=hd&v={$version_id}",
            'video' => "video/mp4",
          ],
        ];
        break;

      default:
        $embed = [];
    }

    return $embed;
  }

  /**
   * Returns a spinset asset render array based on the parameters.
   *
   * @param string $domain
   *   Domain.
   * @param string $external_id
   *   Asset external id.
   * @param string $format
   *   Embed code id for formatting.
   * @param string $filename
   *   Filename.
   * @param string $encoded_filename
   *   URL encoded filename.
   * @param string $version_id
   *   Asset version id.
   *
   * @return array
   *   Render array.
   */
  protected static function renderSpinsetAsset(string $domain, string $external_id, string $format, string $filename, string $encoded_filename, string $version_id): array {
    switch ($format) {
      case 'original':
        $embed = [
          '#type' => 'markup',
          '#markup' => "{$domain}/content/{$external_id}/original/{$encoded_filename}?download=true&v={$version_id}",
        ];
        break;

      case 'inline_view':
        $embed = [
          '#theme' => 'acquia_dam_iframe_responsive',
          '#src' => "{$domain}/view/spinset/{$external_id}/{$encoded_filename}?v={$version_id}",
        ];
        break;

      case 'link_text':
        $url = "{$domain}/view/spinset/{$external_id}/{$encoded_filename}?v={$version_id}";
        $embed = self::renderAsLink($url, $filename);
        break;

      default:
        $embed = [];
    }

    return $embed;
  }

  /**
   * Returns link pointing to the given asset embed.
   *
   * @param string $url
   *   Link url.
   * @param string $asset_name
   *   Asset name as link name.
   *
   * @return array
   *   Render array.
   */
  protected static function renderAsLink(string $url, string $asset_name): array {
    $link = Link::fromTextAndUrl($asset_name, Url::fromUri($url, ['attributes' => ['target' => '_blank']]));
    $build = $link->toRenderable();
    $build['#post_render'] = [[static::class, 'postRenderDamLink']];
    $build['#attributes']['title'] = t('Download the file of asset "@asset_name"', ['@asset_name' => $asset_name]);

    return $build;
  }

  /**
   * Returns thumbnail as a link.
   *
   * @param string $url
   *   Asset url.
   * @param string $thumbnail_url
   *   Thumbnail url.
   * @param string $name
   *   File name.
   * @param string $image_loading
   *   Image loading behavior: 'lazy' or 'eager'. Defaults to 'lazy'.
   *
   * @return array
   *   Render array.
   */
  protected static function renderAsThumbnailLink(string $url, string $thumbnail_url, string $name, string $image_loading = 'lazy'): array {
    $link_title = [
      '#theme' => 'image',
      '#width' => 300,
      '#height' => 300,
      '#uri' => $thumbnail_url,
      '#alt' => sprintf('%s preview', $name),
      '#attributes' => ['loading' => $image_loading],
    ];

    return [
      '#type' => 'container',
      '#theme_wrappers' => ['container__acquia_dam_asset'],
      'embed' => [
        '#type' => 'link',
        '#title' => $link_title,
        '#url' => Url::fromUri($url, ['attributes' => ['target' => '_blank']]),
        '#post_render' => [[static::class, 'postRenderDamLink']],
      ],
    ];
  }

  /**
   * Replace t_download within the markup with the correct key.
   *
   * @param string $markup
   *   Link markup generated for embed code.
   *
   * @return string
   *   Markup.
   */
  public static function postRenderDamLink(string $markup) {
    if (!str_contains($markup, 't_download')) {
      return $markup;
    }

    return str_replace('t_download', 't.download', $markup);
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() {
    return ['postRenderDamLink'];
  }

  /**
   * Replaces certain characters in the filename so it matches the DAM ones.
   *
   * @param string $filename
   *   Media name.
   *
   * @return string
   *   Returns filename.
   */
  private static function encodeFilename(string $filename) {
    return str_replace(
      [' ', "'", '"'],
      ['-', '', ''],
      $filename
    );
  }

  /**
   * Gets a filename without the extension.
   *
   * @param string $filename
   *   Media name.
   *
   * @return string
   *   Returns filename without the extension.
   */
  private static function getFilenameWithoutExtension(string $filename) {
    $filename_without_extension = pathinfo($filename, PATHINFO_FILENAME);
    $filename_without_extension = urlencode($filename_without_extension);

    return $filename_without_extension;
  }

}
