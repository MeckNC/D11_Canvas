<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueMemoryFactory;
use Drupal\meck_canvas\TranslationFixes;
use Drupal\Tests\UnitTestCase;

/**
 * Reviewed translations are kept for the next AI translation (0.28.0).
 *
 * @group meck_canvas
 */
final class TranslationFixesTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();
    $container = new ContainerBuilder();
    $container->set('keyvalue', new KeyValueMemoryFactory());
    $user = $this->createMock(\Drupal\Core\Session\AccountProxyInterface::class);
    $user->method('id')->willReturn(7);
    $container->set('current_user', $user);
    $time = $this->createMock(\Drupal\Component\Datetime\TimeInterface::class);
    $time->method('getRequestTime')->willReturn(100);
    $container->set('datetime.time', $time);
    \Drupal::setContainer($container);
  }

  public function testApplyUsesFixesOnlyWhenEveryColumnIsReviewed(): void {
    TranslationFixes::set('es', "Top  Stories\n", 'Noticias destacadas');
    $piece = ['_columns' => ['value'], 'value' => 'Top Stories', 'parents' => ['title', 0]];
    $this->assertSame(['value' => 'Noticias destacadas'], TranslationFixes::apply($piece, 'es')['translated']);
    $this->assertNull(TranslationFixes::apply($piece, 'vi'));
    $two = ['_columns' => ['value', 'summary'], 'value' => 'Top Stories', 'summary' => 'Not reviewed'];
    $this->assertNull(TranslationFixes::apply($two, 'es'));
    $empty = ['_columns' => ['value', 'summary'], 'value' => 'Top Stories', 'summary' => ''];
    $this->assertSame(['value' => 'Noticias destacadas', 'summary' => ''], TranslationFixes::apply($empty, 'es')['translated']);
  }

  public function testSkeletonKeepsTagsAndLinks(): void {
    $en = '<p>Call <a href="tel:311">311</a> or <strong>visit</strong>.</p>';
    $this->assertSame(TranslationFixes::skeleton($en), TranslationFixes::skeleton('<p>Llame al <a href="tel:311">311</a> o <strong>visite</strong>.</p>'));
    $this->assertNotSame(TranslationFixes::skeleton($en), TranslationFixes::skeleton('<p>Llame al <a href="https://x.example">311</a> o <strong>visite</strong>.</p>'));
    $this->assertNotSame(TranslationFixes::skeleton($en), TranslationFixes::skeleton('<p>Llame al 311 o visite.</p>'));
  }

}
