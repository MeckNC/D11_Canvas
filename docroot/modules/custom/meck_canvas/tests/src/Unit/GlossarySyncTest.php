<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Drupal\meck_canvas\Glossary;
use Drupal\meck_canvas\GlossarySync;
use Drupal\Tests\UnitTestCase;

/**
 * The parent's glossary is used, read only, on child sites (0.27.0).
 *
 * @group meck_canvas
 */
final class GlossarySyncTest extends UnitTestCase {

  private array $state = [];

  private function boot(string $role): void {
    new Settings(['meck_canvas_glossary_role' => $role]);
    $container = new ContainerBuilder();
    $container->set('config.factory', $this->getConfigFactoryStub([
      Glossary::CONFIG => [
        'keep' => ['Local name'],
        'terms' => [['english' => 'Local', 'translations' => ['es' => 'Local es']]],
      ],
    ]));
    $state = $this->createMock(StateInterface::class);
    $state->method('get')->willReturnCallback(fn(string $key, $default = NULL) => $this->state[$key] ?? $default);
    $container->set('state', $state);
    \Drupal::setContainer($container);
  }

  public function testParentPublishesItsOwnList(): void {
    $this->boot('parent');
    $this->assertTrue(GlossarySync::isParent());
    $this->assertSame(['Local name'], Glossary::keep());
    $feed = GlossarySync::feed();
    $this->assertSame(GlossarySync::FORMAT, $feed['format']);
    $this->assertSame('Local', $feed['terms'][0]['english']);
  }

  public function testChildUsesTheParentsCopy(): void {
    $this->boot('child');
    $this->assertFalse(GlossarySync::isParent());
    // No copy yet: the site's own list.
    $this->assertSame(['Local name'], Glossary::keep());
    $this->state[GlossarySync::STATE] = [
      'keep' => ['MeckNC'],
      'terms' => [['english' => 'Top Stories', 'translations' => ['es' => 'Noticias destacadas']]],
      'checked' => 5,
    ];
    $this->assertSame(['MeckNC'], Glossary::keep());
    $this->assertSame(['es' => ['Top Stories' => 'Noticias destacadas']], Glossary::terms());
    $this->assertSame(5, GlossarySync::status()['checked']);
  }

}
