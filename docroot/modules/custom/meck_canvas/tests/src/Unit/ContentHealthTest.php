<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\meck_canvas\ContentHealth;
use Drupal\Tests\UnitTestCase;

/**
 * Reading grades (0.30.0).
 *
 * @group meck_canvas
 */
final class ContentHealthTest extends UnitTestCase {

  public function testGrade(): void {
    $this->assertNull(ContentHealth::grade('Too short to measure.'));
    $easy = str_repeat('We fix the road. You can call us. The park is open. ', 12);
    $hard = str_repeat('Residents experiencing difficulties accessing transportation infrastructure are encouraged to communicate concerns utilizing the designated administrative notification procedures. ', 6);
    $this->assertLessThan(4, ContentHealth::grade($easy));
    $this->assertGreaterThan(14, ContentHealth::grade($hard));
  }

}
