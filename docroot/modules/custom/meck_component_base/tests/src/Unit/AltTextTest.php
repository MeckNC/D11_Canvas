<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\meck_component_base\AltText;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the DAM alt / description / default fallback and the length warning.
 *
 * @group meck_component_base
 * @coversDefaultClass \Drupal\meck_component_base\AltText
 */
class AltTextTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The warning text is a TranslatableMarkup (1.4.2: the test sets the
    // translation stub, 1.4.1 ran it without a container and it failed).
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * @covers ::preferredMediaAlt
   */
  public function testPreferredMediaAltOrderAndWhitespace(): void {
    $this->assertSame('Headshot of Dena', AltText::preferredMediaAlt('Headshot of Dena', 'A long description', 'file alt'));
    $this->assertSame('County seal on a white background', AltText::preferredMediaAlt('', 'County seal on a white background', 'file alt'));
    $this->assertSame('file alt', AltText::preferredMediaAlt('', '', 'file alt'));
    $this->assertSame('Description text', AltText::preferredMediaAlt("  \t\n  ", 'Description text', 'file alt'));
    $this->assertSame('file alt', AltText::preferredMediaAlt('', " \n\t ", 'file alt'));
    $this->assertSame('', AltText::preferredMediaAlt('  ', "\t", '  '));
    $this->assertSame('Headshot', AltText::preferredMediaAlt('  Headshot  ', 'desc', 'file'));
  }

  /**
   * @covers ::lengthWarningMessage
   * @covers ::lengthWarningMarkup
   * @covers ::error
   */
  public function testLengthWarningDoesNotCutOrBlockAt150(): void {
    $this->assertSame('215/150 characters. Please shorten this alt text.', (string) AltText::lengthWarningMessage(215));
    $ok = AltText::lengthWarningMarkup(str_repeat('a', 150), 'meck-alt-photo-length');
    $this->assertStringNotContainsString('Please shorten', $ok);
    $this->assertStringContainsString('aria-live="polite"', $ok);
    $over = str_repeat('a', 215);
    $markup = AltText::lengthWarningMarkup($over, 'meck-alt-photo-length');
    $this->assertStringContainsString('215/150 characters. Please shorten this alt text.', $markup);
    $this->assertStringContainsString('meck-alt-length--over', $markup);
    $this->assertNull(AltText::error(AltText::CUSTOM, $over, '', TRUE));
    $this->assertNotNull(AltText::error(AltText::CUSTOM, str_repeat('a', 301), '', TRUE));
  }

  /**
   * @covers ::isFileName
   */
  public function testFileName(): void {
    foreach (['Mow Green.png, Air Quality document', 'mc-img-aq-industry.jpg', "Don't Drive at Lunch.png, Air Quality document"] as $alt) {
      $this->assertTrue(AltText::isFileName($alt), $alt);
    }
    foreach (['', 'A solar panel. Photo by Ann.', 'Cards, Air Quality document', 'People at long tables'] as $alt) {
      $this->assertFalse(AltText::isFileName($alt), $alt);
    }
  }

  /**
   * @covers ::elements
   */
  public function testElementsDefaultToMediaForUnsetMode(): void {
    $elements = AltText::elements('photo_alt', 'photo_alt_text', '', '', '');
    $this->assertSame(AltText::MEDIA, $elements['photo_alt']['#default_value']);
  }

}
