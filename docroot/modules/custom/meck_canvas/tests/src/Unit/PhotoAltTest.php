<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\meck_canvas\PhotoAlt;
use Drupal\Tests\UnitTestCase;

/**
 * @coversDefaultClass \Drupal\meck_canvas\PhotoAlt
 * @group meck_canvas
 */
final class PhotoAltTest extends UnitTestCase {

  /**
   * @covers ::resolve
   */
  public function testResolve(): void {
    $image = ['src' => 'x.jpg', 'alt' => 'County Manager Mike Bryant'];
    $this->assertSame('County Manager Mike Bryant', PhotoAlt::resolve($image, []));
    $this->assertSame('County Manager Mike Bryant', PhotoAlt::resolve($image, ['image_alt_mode' => 'media', 'image_alt' => 'Other']));
    $this->assertSame('', PhotoAlt::resolve($image, ['image_alt_mode' => 'decorative', 'image_alt' => 'Other']));
    $this->assertSame('Other', PhotoAlt::resolve($image, ['image_alt_mode' => 'custom', 'image_alt' => '  Other ']));
    $this->assertSame('', PhotoAlt::resolve(['src' => 'x.jpg'], ['image_alt_mode' => 'custom']));
  }

  /**
   * @covers ::targetId
   */
  public function testTargetId(): void {
    $this->assertSame(787, PhotoAlt::targetId(['target_id' => '787']));
    $this->assertSame(787, PhotoAlt::targetId(['sourceType' => 'static', 'value' => ['target_id' => 787]]));
    $this->assertSame(5, PhotoAlt::targetId([['target_id' => 5]]));
    $this->assertNull(PhotoAlt::targetId([]));
    $this->assertNull(PhotoAlt::targetId('787'));
  }

}
