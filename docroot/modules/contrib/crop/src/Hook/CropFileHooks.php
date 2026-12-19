<?php

declare(strict_types=1);

namespace Drupal\crop\Hook;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\crop\Entity\Crop;
use Drupal\file\FileInterface;

/**
 * File hook implementations for crop.
 */
final class CropFileHooks {

  /**
   * Constructs a CropFileHooks object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\StreamWrapper\StreamWrapperManagerInterface $streamWrapperManager
   *   The stream wrapper manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly StreamWrapperManagerInterface $streamWrapperManager,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_delete() for file entities.
   *
   * Deletes orphaned crops when a file is deleted.
   */
  #[Hook('file_delete')]
  public function fileDelete(FileInterface $file): void {
    // Get all crops for the file being deleted.
    $crops = $this->entityTypeManager
      ->getStorage('crop')
      ->loadByProperties(['uri' => $file->getFileUri()]);

    foreach ($crops as $crop) {
      $crop->delete();
    }
  }

  /**
   * Implements hook_file_url_alter().
   */
  #[Hook('file_url_alter')]
  public function fileUrlAlter(&$uri): void {
    // Process only files that are stored in "styles" directory.
    if (strpos($uri, '/styles/') !== FALSE && preg_match('/\/styles\/(.*?)\/(.*?)\/(.+)/', $uri, $match)) {
      // Match image style, schema, file subdirectory and file name.
      // Get the image style ID.
      $image_style_id = $match[1];
      // Get the file path without query parameter.
      $parsed_uri = UrlHelper::parse($match[3]);
      // Get the file URI using parsed schema and file path.
      $file_uri = $match[2] . '://' . $parsed_uri['path'];

      // Prevent double hashing, if there is a hash argument already, do not add
      // it again.
      if (!empty($parsed_uri['query']['h'])) {
        return;
      }

      if ($crop = Crop::getCropFromImageStyleId($file_uri, $image_style_id)) {
        // Found a crop for this image, append a hash of it to the URL,
        // so that browsers reload the image and CDNs and proxies can be
        // bypassed.
        $shortened_hash = $crop->getShortHash();

        // If the URI has a schema and that is not http, https or data, convert
        // the URI to the external URL. Otherwise the appended query argument
        // will be encoded.
        $scheme = StreamWrapperManager::getScheme($uri);
        if ($scheme && !in_array($scheme, ['http', 'https', 'data'])) {
          if ($wrapper = $this->streamWrapperManager->getViaUri($uri)) {
            $uri = $wrapper->getExternalUrl();
          }
        }

        // Append either with a ? or a & if there are existing query arguments.
        if (strpos($uri, '?') === FALSE) {
          $uri .= '?h=' . $shortened_hash;
        }
        else {
          $uri .= '&h=' . $shortened_hash;
        }
      }
    }
  }

}
