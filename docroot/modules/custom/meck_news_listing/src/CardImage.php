<?php

declare(strict_types=1);

namespace Drupal\meck_news_listing;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\media\MediaInterface;
use Drupal\meck_component_base\ImageSizes;

/**
 * The card image: the node's existing Image field (field_image, a media).
 *
 * Nothing new is stored. The image comes from the media the editor already
 * picked in the node's "Image" field; the alt text is that media's own alt
 * text, or empty (decorative) when the media has none. The file name is never
 * used as alt text.
 *
 * Source order:
 * 1. Acquia DAM media: the same remote thumbnail the site's own DAM embed
 *    code formatter renders (EmbedCodeFactory "remotely_referenced_thumbnail
 *    _image").
 * 2. Otherwise: the media's source image file, then its stored thumbnail
 *    file, when that file exists.
 * No image (empty field, no access, nothing found): NULL, so the card has no
 * image area at all.
 */
class CardImage {

  /**
   * The existing node field used for the card image.
   */
  public const FIELD = 'field_image';

  /**
   * Requested width of the remote DAM thumbnail (CSS crops it to the card).
   */
  public const WIDTH = 800;

  /**
   * The widths a browser may pick from; none is larger than WIDTH (1.7.6).
   */
  public const WIDTHS = [320, 480, 640, 720, self::WIDTH];

  public function __construct(protected FileUrlGeneratorInterface $fileUrlGenerator) {}

  /**
   * Image data for a node, or NULL.
   *
   * @return array{src: string, srcset: string, alt: string, width: int|null, height: int|null, tags: string[]}|null
   *   The image URL, its smaller sizes (1.5.3), alt text ('' = decorative), size when known and the
   *   cache tags of the media.
   */
  public function forNode(?FieldableEntityInterface $node): ?array {
    if (!$node || !$node->hasField(self::FIELD) || $node->get(self::FIELD)->isEmpty()) {
      return NULL;
    }
    $media = $node->get(self::FIELD)->entity;
    if (!$media instanceof MediaInterface || !$media->access('view')) {
      return NULL;
    }
    return $this->forMedia($media);
  }

  /**
   * Image data for a media entity, or NULL.
   */
  public function forMedia(MediaInterface $media): ?array {
    $image = $this->remote($media) ?? $this->local($media);
    if (!$image || $image['src'] === '') {
      return NULL;
    }
    $image['alt'] = $this->alt($media);
    $image['tags'] = $media->getCacheTags();
    return $image;
  }

  /**
   * The media's own alt text; '' (decorative) when it has none.
   */
  public function alt(MediaInterface $media): string {
    // Acquia DAM media keep their alt text in acquia_dam_alt_text.
    if ($media->hasField('acquia_dam_alt_text')) {
      $value = trim((string) $media->get('acquia_dam_alt_text')->value);
      if ($value !== '') {
        return $value;
      }
    }
    // Core image media: the alt of the source image field.
    $field = $this->sourceField($media);
    if ($field && $media->get($field)->getFieldDefinition()->getType() === 'image') {
      return trim((string) $media->get($field)->alt);
    }
    return '';
  }

  /**
   * The DAM remote thumbnail the site's own formatter would print.
   */
  protected function remote(MediaInterface $media): ?array {
    $factory = '\Drupal\acquia_dam\EmbedCodeFactory';
    $plugin = (string) $media->getSource()->getPluginId();
    if (!str_starts_with($plugin, 'acquia_dam_asset') || !class_exists($factory)) {
      return NULL;
    }
    try {
      $embed = $factory::renderAsset('remotely_referenced_thumbnail_image', $media, self::WIDTH, 'lazy');
    }
    catch (\Throwable) {
      return NULL;
    }
    $src = is_array($embed) ? (string) ($embed['#uri'] ?? '') : '';
    if (!preg_match('#^https://#', $src)) {
      return NULL;
    }
    return ['src' => $src, 'width' => NULL, 'height' => NULL, 'srcset' => ImageSizes::widen($src, self::WIDTHS)];
  }

  /**
   * The media's source image file, then its thumbnail file.
   */
  protected function local(MediaInterface $media): ?array {
    $candidates = [];
    $field = $this->sourceField($media);
    if ($field && $media->get($field)->getFieldDefinition()->getType() === 'image') {
      $candidates[] = $media->get($field)->first();
    }
    if ($media->hasField('thumbnail')) {
      $candidates[] = $media->get('thumbnail')->first();
    }
    foreach (array_filter($candidates) as $item) {
      $file = $item->entity ?? NULL;
      if (!$file || !method_exists($file, 'getFileUri')) {
        continue;
      }
      $uri = (string) $file->getFileUri();
      if ($uri === '' || !file_exists($uri)) {
        continue;
      }
      $width = (int) ($item->width ?? 0);
      $height = (int) ($item->height ?? 0);
      $sizes = ImageSizes::file($uri, $width, $height);
      return [
        'src' => $sizes['src'] ?? $this->fileUrlGenerator->generateString($uri),
        'width' => $width ?: NULL,
        'height' => $height ?: NULL,
        'srcset' => $sizes['srcset'] ?? '',
      ];
    }
    return NULL;
  }

  /**
   * The media source field name, if the media has it.
   */
  protected function sourceField(MediaInterface $media): ?string {
    try {
      $name = $media->getSource()->getSourceFieldDefinition($media->bundle->entity)?->getName();
    }
    catch (\Throwable) {
      return NULL;
    }
    return $name && $media->hasField($name) ? $name : NULL;
  }

}
