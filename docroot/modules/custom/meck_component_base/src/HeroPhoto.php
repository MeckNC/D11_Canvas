<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

use Drupal\Component\Utility\Crypt;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheTagsChecksumInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\PrivateKey;
use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;

/**
 * Copies of the hero photo that a page sends itself (1.10.0).
 *
 * The photo stays in Acquia DAM. A phone on a slow connection loses about a
 * tenth of a second finding and opening a second server for it, so visitors
 * get a copy from this site. A copy is made when a browser first asks (as an
 * image style is), then sent straight by the web server. A photo that changes
 * in the DAM gets a new address.
 */
final class HeroPhoto {

  /**
   * The folder of the copies.
   */
  public const DIRECTORY = 'public://meck-hero';

  /**
   * Copies older than this are removed; one still in use is made again.
   */
  public const KEEP = 30 * 86400;

  /**
   * The largest photo that is copied, in bytes.
   */
  public const LIMIT = 5000000;

  public function __construct(
    protected ClientInterface $client,
    protected FileSystemInterface $files,
    protected PrivateKey $key,
    protected CacheTagsChecksumInterface $checksum,
  ) {}

  /**
   * The page with this site's addresses for its hero photo.
   *
   * @param string $html
   *   The page. Its hero photo is the one it preloads.
   * @param string $folder
   *   The address of the folder of the copies.
   * @param string[] $tags
   *   The cache tags of the page. Acquia DAM clears its own when a photo
   *   changes.
   */
  public function local(string $html, string $folder, array $tags = []): string {
    if (!preg_match('~<link rel="preload" as="image"[^>]*>~', $html, $preload) || !preg_match('~<img\b[^>]*\bfetchpriority="high"[^>]*>~i', $html, $image)) {
      return $html;
    }
    $dam = array_values(array_filter($tags, static fn(string $tag): bool => str_starts_with($tag, 'acquia-dam-asset:')));
    $version = $dam ? (string) $this->checksum->getCurrentChecksum($dam) : '';
    foreach ([$preload[0], $image[0]] as $tag) {
      $new = preg_replace_callback('~https://[^\s"\'/]+/content/[^\s"\']*[^\s"\',]~', function (array $m) use ($folder, $version): string {
        $address = Html::decodeEntities($m[0]);
        if (!self::isDam($address)) {
          return $m[0];
        }
        $name = substr(hash('sha256', $address . '|' . $version), 0, 24) . '.webp';
        return Html::escape($folder . '/' . $name . '?' . http_build_query(['from' => $address, 'token' => $this->token($name, $address)], '', '&', PHP_QUERY_RFC3986));
      }, $tag);
      $html = str_replace($tag, (string) $new, $html);
    }
    return $html;
  }

  /**
   * The photo for an address made by local(), or NULL.
   */
  public function get(string $name, string $address): ?string {
    try {
      $response = $this->client->request('GET', $address, [
        'headers' => ['Accept' => 'image/webp'],
        'timeout' => 8,
        'connect_timeout' => 3,
        'allow_redirects' => FALSE,
      ]);
      $photo = $response->getStatusCode() === 200 && str_starts_with($response->getHeaderLine('Content-Type'), 'image/webp') ? (string) $response->getBody() : '';
    }
    catch (\Throwable) {
      return NULL;
    }
    // "RIFF....WEBP".
    if (strlen($photo) > self::LIMIT || substr($photo, 0, 4) !== 'RIFF' || substr($photo, 8, 4) !== 'WEBP') {
      return NULL;
    }
    try {
      $directory = self::DIRECTORY;
      if ($this->files->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
        $this->files->saveData($photo, $directory . '/' . $name, FileExists::Replace);
      }
    }
    catch (\Throwable) {
      // It is sent all the same, and made again next time.
    }
    return $photo;
  }

  /**
   * Whether this site made the address.
   */
  public function valid(string $name, string $address, string $token): bool {
    return self::isDam($address) && hash_equals($this->token($name, $address), $token);
  }

  /**
   * Removes old copies.
   */
  public function clean(int $now): void {
    if (is_dir(self::DIRECTORY)) {
      foreach ($this->files->scanDirectory(self::DIRECTORY, '/^[0-9a-f]{24}\.webp$/', ['recurse' => FALSE]) as $uri => $file) {
        if ((int) @filemtime($uri) < $now - self::KEEP) {
          $this->files->delete($uri);
        }
      }
    }
  }

  /**
   * Whether an address is a photo in Acquia DAM.
   */
  protected static function isDam(string $address): bool {
    return (bool) preg_match('~^https://(?:[a-z0-9-]+\.)*widen\.net/content/~i', $address);
  }

  /**
   * Proves that this site made the address.
   */
  protected function token(string $name, string $address): string {
    return Crypt::hmacBase64('meck-hero:' . $name . ':' . $address, $this->key->get() . Settings::getHashSalt());
  }

}
