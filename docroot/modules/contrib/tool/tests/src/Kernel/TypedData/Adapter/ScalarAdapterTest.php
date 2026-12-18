<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\TypedData\DataDefinition;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Plugin\tool\TypedData\Adapter\UndefinedAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the single-input adapters build and read plain values (#3583052).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class ScalarAdapterTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool', 'tool_test', 'user'];

  /**
   * Provides each scalar type with the element it is drawn as.
   */
  public static function scalarTypes(): array {
    return [
      'string' => ['string', 'textfield', 'hello'],
      'text' => ['text', 'textarea', "line one\nline two"],
      'email' => ['email', 'email', 'someone@example.com'],
      'integer' => ['integer', 'number', 3],
      'float' => ['float', 'number', 1.5],
      'decimal' => ['decimal', 'number', '2.50'],
      'boolean' => ['boolean', 'checkbox', TRUE],
    ];
  }

  /**
   * Tests the element is the input itself, holding the value given.
   *
   * @dataProvider scalarTypes
   */
  #[DataProvider('scalarTypes')]
  public function testElementIsTheInput(string $data_type, string $element_type, mixed $value): void {
    $definition = DataDefinition::create($data_type)
      ->setLabel('Thing')
      ->setDescription('What the thing is.')
      ->setRequired(TRUE);
    $element = $this->adapterFor($definition)->buildElement($definition, $value);

    $this->assertSame($element_type, $element['#type']);
    $this->assertSame($value, $element['#default_value']);
    $this->assertSame('Thing', (string) $element['#title']);
    $this->assertSame('What the thing is.', (string) $element['#description']);
    $this->assertTrue($element['#required']);
    $this->assertFalse($element['#disabled']);
    $this->assertArrayNotHasKey('value', $element, 'Nothing is nested under a value key.');
  }

  /**
   * Tests a value is read back as posted, with empty meaning nothing.
   *
   * @dataProvider scalarTypes
   */
  #[DataProvider('scalarTypes')]
  public function testValueIsReadBackAsPosted(string $data_type, string $element_type, mixed $value): void {
    $definition = DataDefinition::create($data_type);
    $adapter = $this->adapterFor($definition);
    $element = $adapter->buildElement($definition, NULL);

    $this->assertNull($adapter->extractValue($definition, $element, ''));
    $this->assertNull($adapter->extractValue($definition, $element, NULL));
    // What Form API posts is handed on as is: the host casts once.
    $this->assertSame('3', $adapter->extractValue($definition, $element, '3'));
    $this->assertSame(1, $adapter->extractValue($definition, $element, 1));
    $this->assertSame(0, $adapter->extractValue($definition, $element, 0));
  }

  /**
   * Tests the properties the host sets on the element are kept.
   */
  public function testHostPropertiesWin(): void {
    $definition = DataDefinition::create('string')->setLabel('Declared');
    $element = $this->adapterFor($definition)->buildElement($definition, 'x', [
      '#title' => 'Host',
      '#weight' => 9,
    ]);

    $this->assertSame('Host', $element['#title']);
    $this->assertSame(9, $element['#weight']);
    $this->assertSame('x', $element['#default_value']);
  }

  /**
   * Tests a Length constraint becomes the input's #maxlength (#3583055).
   */
  public function testLengthBecomesMaxlength(): void {
    foreach (['string', 'text', 'email'] as $data_type) {
      $definition = DataDefinition::create($data_type)->addConstraint('Length', ['max' => 12]);
      $element = $this->adapterFor($definition)->buildElement($definition, NULL);
      $this->assertSame(12, $element['#maxlength'], $data_type);

      $definition = DataDefinition::create($data_type)->addConstraint('Length', 7);
      $element = $this->adapterFor($definition)->buildElement($definition, NULL);
      $this->assertSame(7, $element['#maxlength'], "$data_type with the shorthand option");

      $definition = DataDefinition::create($data_type)->addConstraint('Length', ['min' => 2]);
      $element = $this->adapterFor($definition)->buildElement($definition, NULL);
      $this->assertArrayNotHasKey('#maxlength', $element, "$data_type with no maximum");
    }
  }

  /**
   * Tests a Range constraint becomes the number's #min and #max (#3583055).
   */
  public function testRangeBecomesMinAndMax(): void {
    $definition = DataDefinition::create('integer')->addConstraint('Range', ['min' => 1, 'max' => 10]);
    $element = $this->adapterFor($definition)->buildElement($definition, NULL);
    $this->assertSame(1, $element['#min']);
    $this->assertSame(10, $element['#max']);

    $definition = DataDefinition::create('integer')->addConstraint('Range', ['min' => 0]);
    $element = $this->adapterFor($definition)->buildElement($definition, NULL);
    $this->assertSame(0, $element['#min']);
    $this->assertArrayNotHasKey('#max', $element);

    $definition = DataDefinition::create('float');
    $element = $this->adapterFor($definition)->buildElement($definition, NULL);
    $this->assertSame('any', $element['#step']);
    $definition = DataDefinition::create('decimal');
    $element = $this->adapterFor($definition)->buildElement($definition, NULL);
    $this->assertSame(0.1, $element['#step']);
  }

  /**
   * Tests a type without an adapter is shown as such and reads as nothing.
   */
  public function testUndefinedTypeIsShownAndReadsNothing(): void {
    $definition = DataDefinition::create('language_reference');
    $adapter = $this->adapterFor($definition);
    $this->assertInstanceOf(UndefinedAdapter::class, $adapter);
    $element = $adapter->buildElement($definition, 'anything');

    $this->assertSame('item', $element['#type']);
    $this->assertStringContainsString('language_reference', (string) $element['#markup']);
    $this->assertNull($adapter->extractValue($definition, $element, 'anything'));
  }

  /**
   * Tests a scalar round trip through a processed form.
   */
  public function testHostedRoundTrip(): void {
    $definition = DataDefinition::create('string')->setLabel('Subject');
    $element = $this->buildHosted($definition, 'built with');
    $this->assertSame(['settings', 'input'], $element['#parents']);
    $this->assertSame('built with', $element['#value']);

    $form_state = $this->submitHosted($definition, 'posted');
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame('posted', $form_state->get('extracted'));

    $form_state = $this->submitHosted($definition, '');
    $this->assertNull($form_state->get('extracted'));
  }

}
