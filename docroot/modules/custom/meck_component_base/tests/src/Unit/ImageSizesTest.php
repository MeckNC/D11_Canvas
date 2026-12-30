<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Unit;

use Drupal\meck_component_base\ImageSizes;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The srcset of Acquia DAM image addresses.
 */
#[CoversClass(ImageSizes::class)]
#[Group('meck_component_base')]
class ImageSizesTest extends UnitTestCase {

  /**
   * A DAM image is offered in each width, and keeps its version.
   */
  public function testWiden(): void {
    $src = 'https://mecknc.widen.net/content/abc/web/A%20photo.jpg?v=12-3';
    $this->assertSame(
      "https://mecknc.widen.net/content/abc/web/A%20photo.jpg?v=12-3&w=320 320w, https://mecknc.widen.net/content/abc/web/A%20photo.jpg?v=12-3&w=800 800w",
      ImageSizes::widen($src . '&w=800', [320, 800]),
    );
    // Never wider than the original, and no list of one size.
    $this->assertStringEndsWith('w=500 500w', ImageSizes::widen($src, [320, 800, 1090], 500));
    $this->assertSame('', ImageSizes::widen($src, [320, 800], 200));
  }

  /**
   * Hero photos ask for quality 80, once, in every size.
   */
  public function testHeroQuality(): void {
    $src = 'https://mecknc.widen.net/content/abc/web/a,b.jpg';
    $this->assertSame("$src?quality=80", ImageSizes::heroQuality($src));
    $srcset = ImageSizes::heroQuality(ImageSizes::widen($src, [480, 1408]));
    $this->assertSame("$src?w=480&quality=80 480w, $src?w=1408&quality=80 1408w", $srcset);
    $this->assertSame($srcset, ImageSizes::heroQuality($srcset));
    $local = '/sites/health/files/styles/wide/public/a.jpg?itok=x 1090w';
    $this->assertSame($local, ImageSizes::heroQuality($local));
    $this->assertSame('', ImageSizes::heroQuality(''));
  }

  /**
   * Addresses that cannot be resized keep their one src.
   */
  public function testNotResized(): void {
    foreach ([
      '',
      '/sites/health/files/a.jpg',
      'https://health.mecknc.gov/a.jpg?w=800',
      'https://widen.net.example.com/content/abc/web/a.jpg',
      'https://mecknc.widen.net/s/abc/page',
      'https://mecknc.widen.net/content/abc/original/a.jpg',
      'https://mecknc.widen.net/content/abc/web/a.jpg?w=400&h=300',
    ] as $src) {
      $this->assertSame('', ImageSizes::widen($src), $src);
    }
  }

  /**
   * Canvas's own list of sizes stays out of photo addresses (1.8.0).
   */
  public function testCanvasAddress(): void {
    $src = 'https://mecknc.widen.net/content/abc/web/photo.jpg?v=1&alternateWidths=https%3A//mecknc.widen.net/content/abc/jpeg/photo.jpg%3Fq%3D100%26w%3D%7Bwidth%7D';
    $this->assertSame('https://mecknc.widen.net/content/abc/web/photo.jpg?v=1', ImageSizes::clean($src));
    $this->assertSame('https://a.example/x.jpg', ImageSizes::clean('https://a.example/x.jpg?alternateWidths=1'));
    $this->assertSame('/x.jpg?a=1&b=2', ImageSizes::clean('/x.jpg?a=1&alternateWidths=z&b=2'));
    $srcset = ImageSizes::widen($src, [320, 640]);
    $this->assertStringNotContainsString('alternateWidths', $srcset);
    $this->assertStringContainsString('photo.jpg?v=1&w=320 320w', $srcset);
  }

}
