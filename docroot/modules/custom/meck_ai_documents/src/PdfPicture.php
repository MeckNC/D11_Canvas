<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * Makes a web picture of a picture in a PDF.
 */
final class PdfPicture {

  /**
   * Most pixels that are opened, and the widest that is kept.
   */
  private const MAX_PIXELS = 24000000;
  private const MAX_WIDTH = 1600;

  /**
   * @param array $p
   *   width, height, bits, kind (jpeg, gray, rgb, cmyk, indexed), data,
   *   predictor, palette (RGB bytes), invert, and mask: the same for the
   *   see-through part, or NULL.
   *
   * @return array{bytes: string, mime: string, width: int, height: int}|null
   *   NULL when it cannot be made, or when it is one flat color.
   */
  public static function make(array $p): ?array {
    if ($p['width'] * $p['height'] > self::MAX_PIXELS || !function_exists('imagecreatefromstring')) {
      return NULL;
    }
    $image = self::open($p);
    if (!$image) {
      return NULL;
    }
    $image = self::shrink($image);
    if ($p['mask'] && ($mask = self::open($p['mask']))) {
      $image = self::flatten($image, $mask);
    }
    $image = self::trim($image);
    if (!$image) {
      return NULL;
    }
    ob_start();
    $p['kind'] === 'jpeg' && !$p['mask'] ? imagejpeg($image, NULL, 86) : imagepng($image, NULL, 6);
    $bytes = (string) ob_get_clean();
    return $bytes === '' ? NULL : ['bytes' => $bytes, 'mime' => $p['kind'] === 'jpeg' && !$p['mask'] ? 'image/jpeg' : 'image/png', 'width' => imagesx($image), 'height' => imagesy($image)];
  }

  private static function open(array $p): ?\GdImage {
    $data = $p['data'];
    if ($p['kind'] !== 'jpeg') {
      $data = $p['kind'] === 'cmyk' ? self::rgb($p) : $p;
      $data = $data ? self::png($data) : '';
    }
    $image = $data === '' ? FALSE : @imagecreatefromstring($data);
    if (!$image) {
      return NULL;
    }
    imagepalettetotruecolor($image);
    if ($p['invert'] && $p['kind'] === 'jpeg') {
      imagefilter($image, IMG_FILTER_NEGATE);
    }
    return $image;
  }

  /**
   * Raw picture data as a PNG file, which has the same row format.
   */
  private static function png(array $p): string {
    $channels = $p['kind'] === 'rgb' ? 3 : 1;
    $row = intdiv($p['width'] * $channels * $p['bits'] + 7, 8);
    $data = $p['data'];
    if ($p['predictor'] >= 10) {
      $data = str_pad(substr($data, 0, ($row + 1) * $p['height']), ($row + 1) * $p['height'], "\0");
      if ($p['invert']) {
        return '';
      }
    }
    elseif ($p['predictor'] > 1) {
      return '';
    }
    else {
      if (strlen($data) < $row * $p['height'] * 0.5) {
        return '';
      }
      $data = str_pad(substr($data, 0, $row * $p['height']), $row * $p['height'], "\xFF");
      $data = $p['invert'] ? ~$data : $data;
      $data = "\0" . implode("\0", str_split($data, $row));
    }
    $chunk = static fn(string $type, string $body): string => pack('N', strlen($body)) . $type . $body . pack('N', crc32($type . $body));
    return "\x89PNG\r\n\x1A\n"
      . $chunk('IHDR', pack('NNCCCCC', $p['width'], $p['height'], $p['bits'], ['gray' => 0, 'rgb' => 2, 'indexed' => 3][$p['kind']], 0, 0, 0))
      . ($p['kind'] === 'indexed' ? $chunk('PLTE', substr($p['palette'], 0, 3 * 2 ** $p['bits'])) : '')
      . $chunk('IDAT', (string) gzcompress($data, 1)) . $chunk('IEND', '');
  }

  /**
   * Print colors as screen colors.
   */
  private static function rgb(array $p): ?array {
    if ($p['bits'] !== 8 || $p['predictor'] > 1 || $p['width'] * $p['height'] > 6000000) {
      return NULL;
    }
    $in = $p['data'];
    $out = '';
    $n = min(strlen($in), $p['width'] * $p['height'] * 4) - 3;
    for ($i = 0; $i < $n; $i += 4) {
      $k = 255 - ord($in[$i + 3]);
      $out .= chr(intdiv((255 - ord($in[$i])) * $k, 255)) . chr(intdiv((255 - ord($in[$i + 1])) * $k, 255)) . chr(intdiv((255 - ord($in[$i + 2])) * $k, 255));
    }
    return ['kind' => 'rgb', 'data' => $out] + $p;
  }

  private static function shrink(\GdImage $image): \GdImage {
    if (imagesx($image) <= self::MAX_WIDTH) {
      return $image;
    }
    return imagescale($image, self::MAX_WIDTH, -1, IMG_BICUBIC) ?: $image;
  }

  /**
   * Puts a see-through picture on white, as on paper.
   */
  private static function flatten(\GdImage $image, \GdImage $mask): \GdImage {
    [$w, $h] = [imagesx($image), imagesy($image)];
    $mask = imagesx($mask) === $w && imagesy($mask) === $h ? $mask : imagescale($mask, $w, $h);
    for ($y = 0; $y < $h; $y++) {
      for ($x = 0; $x < $w; $x++) {
        $a = imagecolorat($mask, $x, $y) & 255;
        if ($a === 255) {
          continue;
        }
        $c = imagecolorat($image, $x, $y);
        $b = (255 - $a) * 255;
        imagesetpixel($image, $x, $y, (intdiv((($c >> 16) & 255) * $a + $b, 255) << 16) | (intdiv((($c >> 8) & 255) * $a + $b, 255) << 8) | intdiv(($c & 255) * $a + $b, 255));
      }
    }
    return $image;
  }

  /**
   * Cuts off an empty white edge. NULL for a picture with nothing on it.
   */
  private static function trim(\GdImage $image): ?\GdImage {
    [$w, $h] = [imagesx($image), imagesy($image)];
    $first = imagecolorat($image, 0, 0);
    $small = imagescale($image, min(60, $w), min(60, $h)) ?: $image;
    $flat = TRUE;
    $color = imagecolorat($small, 0, 0);
    for ($y = 0; $flat && $y < imagesy($small); $y++) {
      for ($x = 0; $flat && $x < imagesx($small); $x++) {
        $c = imagecolorat($small, $x, $y);
        $flat = abs(($c & 255) - ($color & 255)) < 6 && abs((($c >> 8) & 255) - (($color >> 8) & 255)) < 6 && abs((($c >> 16) & 255) - (($color >> 16) & 255)) < 6;
      }
    }
    if ($flat) {
      return NULL;
    }
    if (($first & 255) < 245 || (($first >> 8) & 255) < 245 || (($first >> 16) & 255) < 245) {
      return $image;
    }
    $cut = @imagecropauto($image, IMG_CROP_THRESHOLD, 0.02, 0xFFFFFF);
    return $cut && imagesx($cut) > 20 && imagesy($cut) > 10 ? $cut : $image;
  }

}
