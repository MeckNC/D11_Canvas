<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a given map input receives its optional property defaults.
 *
 * The input schema advertises each property's default, so a caller may
 * leave the property out and expect the tool to see the default, as it does
 * for a top-level input (#3583135).
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\TypedInputsTrait
 */
#[RunTestsInSeparateProcesses]
class MapPropertyDefaultTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
    'tool',
    'tool_test',
  ];

  /**
   * Tests the values the tool receives for each given input.
   *
   * @param array<string, mixed> $inputs
   *   The input values to set, keyed by input name.
   * @param array<string, mixed> $expected
   *   The executable values the tool must receive.
   *
   * @covers ::getExecutableValue
   * @dataProvider providerReceivedValues
   */
  #[DataProvider('providerReceivedValues')]
  public function testReceivedValues(array $inputs, array $expected): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('map_property_default_tool');
    foreach ($inputs as $name => $value) {
      $tool->setInputValue($name, $value);
    }
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame($expected, $result->getContextValues()['received']);
  }

  /**
   * Provides input values and the executable values the tool receives.
   *
   * The preset and pinned maps read from their default and locked values in
   * every case, so each case also checks those value sources.
   */
  public static function providerReceivedValues(): \Generator {
    $received = static fn (array $values): array => array_merge([
      'settings' => NULL,
      'variants' => NULL,
      'regions' => NULL,
      'preset' => ['name' => 'basic', 'level' => 1],
      'pinned' => ['name' => 'fixed', 'level' => 1],
    ], $values);
    $border_default = ['style' => 'dashed', 'width' => 1];

    yield 'an absent optional property gets its default' => [
      ['settings' => ['title' => 'Report']],
      $received([
        'settings' => ['title' => 'Report', 'size' => 'medium', 'border' => $border_default],
      ]),
    ];
    yield 'a given property keeps its value' => [
      ['settings' => ['title' => 'Report', 'size' => 'large', 'color' => 'red']],
      $received([
        'settings' => ['title' => 'Report', 'size' => 'large', 'color' => 'red', 'border' => $border_default],
      ]),
    ];
    yield 'a given nested map gets its property default' => [
      ['settings' => ['title' => 'Report', 'layout' => []]],
      $received([
        'settings' => [
          'title' => 'Report',
          'layout' => ['columns' => 2],
          'size' => 'medium',
          'border' => $border_default,
        ],
      ]),
    ];
    yield 'a given nested map gets its property default, not the map default' => [
      ['settings' => ['title' => 'Report', 'border' => ['width' => 3]]],
      $received([
        'settings' => ['title' => 'Report', 'border' => ['width' => 3, 'style' => 'solid'], 'size' => 'medium'],
      ]),
    ];
    yield 'each map item of a list gets its property default' => [
      ['variants' => [['sku' => 'A'], ['sku' => 'B', 'stock' => 5]]],
      $received(['variants' => [['sku' => 'A', 'stock' => 0], ['sku' => 'B', 'stock' => 5]]]),
    ];
    yield 'each item of a keyed map gets its property default' => [
      [
        'regions' => [
          'header' => ['label' => 'Header'],
          'footer' => ['label' => 'Footer', 'weight' => 5],
        ],
      ],
      $received([
        'regions' => [
          'header' => ['label' => 'Header', 'weight' => 0],
          'footer' => ['label' => 'Footer', 'weight' => 5],
        ],
      ]),
    ];
    yield 'an absent optional map stays absent' => [
      [],
      $received([]),
    ];
  }

  /**
   * Tests that a configured map value receives its property defaults.
   *
   * @covers ::getExecutableValue
   */
  public function testConfiguredValueGetsPropertyDefaults(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('map_property_default_tool');
    $tool->setConfiguration(['settings' => ['title' => 'Configured']]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame(
      ['title' => 'Configured', 'size' => 'medium', 'border' => ['style' => 'dashed', 'width' => 1]],
      $result->getContextValues()['received']['settings'],
    );
  }

  /**
   * Tests that an absent required property is still reported.
   *
   * The default of a required property is left out: filling it would hide
   * a value the caller had to send.
   *
   * @covers ::getExecutableValue
   */
  public function testAbsentRequiredPropertyIsReported(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('map_property_default_tool');
    $tool->setInputValue('settings', ['size' => 'small']);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('settings.title', (string) $tool->getResultMessage());
  }

}
