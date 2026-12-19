<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the social media links field schema.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
class SocialMediaLinksFieldSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'node',
    'social_media_links_field',
    'social_media_links_field_test',
    'system',
    'user',
  ];

  /**
   * Tests importing fields from default config.
   */
  public function testSchema() {
    $this->installEntitySchema('node');
    NodeType::create(['type' => 'page'])->save();
    // If schema is missed, the next command will fail.
    $this->installConfig(['social_media_links_field_test']);
  }

}
