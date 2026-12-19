<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit\Kernel\Entity;

use Drupal\Tests\linkit\Kernel\LinkitKernelTestBase;
use Drupal\linkit\Entity\Profile;
use Drupal\linkit\Tests\ProfileCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Profile entity.
 */
#[RunTestsInSeparateProcesses]
#[Group('linkit')]
#[CoversClass(Profile::class)]
#[CoversMethod(Profile::class, 'getDescription')]
#[CoversMethod(Profile::class, 'setDescription')]
class ProfileTest extends LinkitKernelTestBase {

  use ProfileCreationTrait;

  /**
   * Test the profile description.
   */
  public function testDescription() {
    $profile = $this->createProfile(['description' => 'foo']);
    $this->assertEquals('foo', $profile->getDescription());
    $profile->setDescription('bar');
    $this->assertEquals('bar', $profile->getDescription());
  }

}
