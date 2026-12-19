<?php

declare(strict_types=1);

namespace Drupal\Tests\crop\Functional;

use Drupal\media\Entity\MediaType;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the crop configuration on the media type form.
 *
 * @group crop
 */
#[Group('crop')]
#[RunTestsInSeparateProcesses]
final class MediaTypeFormTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['crop', 'media'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that the image field is saved as a third party setting.
   */
  public function testImageFieldSetting(): void {
    $media_type = $this->createMediaType('image');
    $source_field = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();
    $this->assertNull($media_type->getThirdPartySetting('crop', 'image_field'));

    $this->drupalLogin($this->drupalCreateUser(['administer media types']));
    $this->drupalGet($media_type->toUrl('edit-form'));
    $this->assertSession()->pageTextContains('Crop configuration');
    $this->submitForm(['image_field' => $source_field], 'Save');

    $media_type = MediaType::load($media_type->id());
    $this->assertSame($source_field, $media_type->getThirdPartySetting('crop', 'image_field'));
  }

}
