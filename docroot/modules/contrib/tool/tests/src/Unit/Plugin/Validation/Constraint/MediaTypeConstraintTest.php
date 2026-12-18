<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Plugin\Validation\Constraint;

use Drupal\Tests\UnitTestCase;
use Drupal\tool\Plugin\Validation\Constraint\MediaTypeConstraint;
use Symfony\Component\Validator\Exception\MissingOptionsException;

/**
 * Tests constructing the MediaType constraint.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Plugin\Validation\Constraint\MediaTypeConstraint
 */
class MediaTypeConstraintTest extends UnitTestCase {

  /**
   * Tests the named argument that Drupal 11 passes.
   *
   * @covers ::__construct
   */
  public function testNamedArgument(): void {
    $this->assertSame('text/html', (new MediaTypeConstraint(type: 'text/html'))->type);
  }

  /**
   * Tests the options array that Drupal 10 passes positionally.
   *
   * @covers ::__construct
   */
  public function testOptionsArray(): void {
    $this->assertSame('text/html', (new MediaTypeConstraint(['type' => 'text/html']))->type);
  }

  /**
   * Tests that a missing type is rejected.
   *
   * @covers ::__construct
   */
  public function testMissingTypeIsRejected(): void {
    $this->expectException(MissingOptionsException::class);
    new MediaTypeConstraint([]);
  }

}
