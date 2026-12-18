<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\tool\Plugin\tool\TypedData\Adapter\ListAdapter;

/**
 * Tests the list adapter draws rows and reads them back (#3583052).
 *
 * The rows are drawn when the form is processed, so every test goes through
 * the form builder; the buttons are pressed the way a programmed submission
 * presses them.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class ListAdapterTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool', 'tool_test', 'user'];

  /**
   * The #name prefix of the hosted list's buttons.
   */
  private const BUTTONS = 'tool-list-settings-input';

  /**
   * Builds a list of strings.
   */
  private function strings(?int $max = NULL): ListDataDefinition {
    $definition = ListDataDefinition::create('string')->setLabel('Tags');
    if ($max !== NULL) {
      $definition->addConstraint('Count', ['max' => $max]);
    }
    return $definition;
  }

  /**
   * Returns the row deltas an element draws.
   */
  private function rows(array $element): array {
    return array_values(array_filter(array_keys($element), 'is_int'));
  }

  /**
   * Tests the element is a fieldset of one row per value, one when empty.
   */
  public function testRowsFollowTheValue(): void {
    $definition = $this->strings();
    $this->assertInstanceOf(ListAdapter::class, $this->adapterFor($definition));

    $element = $this->buildHosted($definition, ['a', 'b']);
    $this->assertSame('fieldset', $element['#type']);
    $this->assertSame('Tags', (string) $element['#title']);
    $this->assertSame([0, 1], $this->rows($element));
    $this->assertSame('textfield', $element[0]['#type']);
    $this->assertSame('a', $element[0]['#value']);
    $this->assertSame('b', $element[1]['#value']);
    $this->assertSame(['settings', 'input', 1], $element[1]['#parents']);
    $this->assertArrayNotHasKey('value', $element[0]);
    $this->assertSame('submit', $element['remove_1']['#type']);
    $this->assertSame('submit', $element['add']['#type']);
    $this->assertSame('hidden', $element['present'][1]['#type']);
    $this->assertSame(['settings', 'input', 'present', 1], $element['present'][1]['#parents']);
    $this->assertStringContainsString('id="' . self::BUTTONS . '"', $element['#prefix']);

    $element = $this->buildHosted($definition, NULL);
    $this->assertSame([0], $this->rows($element), 'An empty list offers one empty row.');
    $this->assertNull($element[0]['#default_value']);
  }

  /**
   * Tests the rows are read in order, empty rows dropped, buttons ignored.
   */
  public function testRowsAreReadBack(): void {
    $form_state = $this->submitHosted($this->strings(), [
      0 => 'a',
      1 => '',
      2 => 'c',
      'remove_0' => 'Remove',
      'add' => 'Add another item',
    ]);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame(['a', 'c'], $form_state->get('extracted'));

    $form_state = $this->submitHosted($this->strings(), [0 => '']);
    $this->assertSame([], $form_state->get('extracted'), 'An empty list is a list.');
  }

  /**
   * Tests "Add another item" adds a row and keeps what was typed.
   */
  public function testAddAnotherKeepsTheRows(): void {
    $form_state = $this->submitHosted($this->strings(), [0 => 'typed', 1 => 'also'], self::BUTTONS . '-add');
    $element = $this->rebuildHosted($form_state);

    $this->assertSame([0, 1, 2], $this->rows($element));
    $this->assertSame('typed', $element[0]['#value']);
    $this->assertSame('also', $element[1]['#value']);
    $this->assertSame('', (string) $element[2]['#value']);
  }

  /**
   * Tests "Remove" takes its row out and the rows after it move up.
   */
  public function testRemoveShiftsTheRowsAfter(): void {
    $form_state = $this->submitHosted($this->strings(), [0 => 'first', 1 => 'second', 2 => 'third'], self::BUTTONS . '-remove-1');
    $element = $this->rebuildHosted($form_state);

    $this->assertSame([0, 1], $this->rows($element));
    $this->assertSame('first', $element[0]['#value']);
    $this->assertSame('third', $element[1]['#value']);
  }

  /**
   * Tests a row that posts nothing keeps its place through add and remove.
   *
   * An unchecked checkbox posts no key at all, so the rows are read by the
   * markers posted with them, never by which value keys arrived.
   */
  public function testUncheckedRowsKeepTheirPlace(): void {
    $definition = ListDataDefinition::create('boolean')->setLabel('Flags');

    $element = $this->buildHosted($definition, [TRUE, FALSE, TRUE]);
    $this->assertSame([0, 1, 2], $this->rows($element));
    $this->assertSame('checkbox', $element[1]['#type']);
    $this->assertSame([0, 1, 2], $this->rows($element['present']));

    // What a browser posts for [checked, unchecked, checked] plus "Add".
    $posted = [0 => '1', 2 => '1', 'present' => ['1', '1', '1']];
    $form_state = $this->submitHosted($definition, $posted, self::BUTTONS . '-add');
    $element = $this->rebuildHosted($form_state);
    $this->assertSame([0, 1, 2, 3], $this->rows($element));
    $this->assertSame([1, 0, 1, 0], array_map(static fn (int $delta) => (int) $element[$delta]['#value'], [0, 1, 2, 3]));
    $this->assertSame([0, 1, 2, 3], $this->rows($element['present']));

    // Removing the first row moves the unchecked one up, still unchecked.
    $form_state = $this->submitHosted($definition, $posted, self::BUTTONS . '-remove-0');
    $element = $this->rebuildHosted($form_state);
    $this->assertSame([0, 1], $this->rows($element));
    $this->assertSame([0, 1], array_map(static fn (int $delta) => (int) $element[$delta]['#value'], [0, 1]));

    $form_state = $this->submitHosted($definition, $posted);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame([1, 0, 1], $form_state->get('extracted'), 'An unchecked row is a value, not an empty row.');

    // Rows at the end that post nothing keep their places too.
    $form_state = $this->submitHosted($definition, [0 => '1', 'present' => ['1', '1', '1']]);
    $this->assertSame([1, 0, 0], $form_state->get('extracted'));
  }

  /**
   * Tests the rows are bounded by what was posted, whatever else is posted.
   *
   * The rows are read by their markers, so a posted number such as a count
   * cannot make the form draw rows nobody posted.
   */
  public function testRowsAreBoundedByThePost(): void {
    $form_state = $this->submitHosted($this->strings(), [0 => 'a', 'present' => ['1'], 'count' => '50000000']);
    $this->assertSame(['a'], $form_state->get('extracted'));
    $this->assertSame([0], $this->rows($form_state->getCompleteForm()['settings']['input']));

    // Markers that name no rows draw no rows beyond the one empty row.
    $form_state = $this->submitHosted($this->strings(), ['present' => []]);
    $this->assertSame([], $form_state->get('extracted'));
    $this->assertSame([0], $this->rows($form_state->getCompleteForm()['settings']['input']));
  }

  /**
   * Tests rows posted past the Count maximum are cut to it.
   */
  public function testRowsPastTheMaximumAreCut(): void {
    $form_state = $this->submitHosted($this->strings(2), [0 => 'a', 1 => 'b', 2 => 'c', 'present' => ['1', '1', '1']]);
    $this->assertSame(['a', 'b'], $form_state->get('extracted'));
    $this->assertSame([0, 1], $this->rows($form_state->getCompleteForm()['settings']['input']));
  }

  /**
   * Tests the Count maximum takes the add button away at the limit.
   */
  public function testCountMaximumBoundsTheRows(): void {
    $element = $this->buildHosted($this->strings(2), ['a']);
    $this->assertArrayHasKey('add', $element);

    $element = $this->buildHosted($this->strings(2), ['a', 'b']);
    $this->assertArrayNotHasKey('add', $element);
  }

  /**
   * Tests a list of maps draws each row as the map's properties.
   */
  public function testListOfMaps(): void {
    $item = MapDataDefinition::create()
      ->setPropertyDefinition('key', DataDefinition::create('string')->setLabel('Key'))
      ->setPropertyDefinition('value', DataDefinition::create('string')->setLabel('Value'));
    $definition = ListDataDefinition::createFromItemType('map')->setLabel('Pairs');
    $definition->setItemDefinition($item);

    $element = $this->buildHosted($definition, [['key' => 'a', 'value' => '1']]);
    $this->assertSame('fieldset', $element[0]['#type']);
    $this->assertSame('a', $element[0]['key']['#value']);
    $this->assertSame(['settings', 'input', 0, 'value'], $element[0]['value']['#parents']);

    $form_state = $this->submitHosted($definition, [
      0 => ['key' => 'a', 'value' => '1'],
      1 => ['key' => '', 'value' => ''],
      2 => ['key' => 'c', 'value' => ''],
    ]);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame([['key' => 'a', 'value' => '1'], ['key' => 'c']], $form_state->get('extracted'));
  }

}
