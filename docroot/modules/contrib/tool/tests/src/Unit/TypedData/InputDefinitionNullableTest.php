<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\TypedData;

use Drupal\Tests\UnitTestCase;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\ListDefinitionBase;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the nullable flag on the input definition family.
 *
 * @group tool
 */
#[Group('tool')]
final class InputDefinitionNullableTest extends UnitTestCase {

  /**
   * Tests the flag defaults to FALSE whatever required says.
   *
   * Null means the input was not given unless the input declares otherwise,
   * which keeps every existing declaration as it was (#3583106).
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $required
   *   A required definition without an explicit flag.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $optional
   *   An optional definition without an explicit flag.
   *
   * @dataProvider families
   */
  #[DataProvider('families')]
  public function testDefaultsToFalse(InputDefinitionInterface $required, InputDefinitionInterface $optional): void {
    $this->assertFalse($required->isNullable());
    $this->assertFalse($optional->isNullable());
    // The default does not track a later change to required.
    $this->assertFalse($required->setRequired(FALSE)->isNullable());
    $this->assertFalse($optional->setRequired(TRUE)->isNullable());
  }

  /**
   * Tests an explicit flag stands on its own.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $required
   *   A required definition without an explicit flag.
   *
   * @dataProvider families
   */
  #[DataProvider('families')]
  public function testExplicitFlagIsIndependent(InputDefinitionInterface $required): void {
    $this->assertTrue($required->setNullable()->isNullable());
    $this->assertTrue($required->isRequired(), 'Accepting null does not make the input optional.');
    $this->assertTrue($required->setRequired(FALSE)->isNullable(), 'An explicit TRUE survives the input becoming optional.');
    $this->assertFalse($required->setNullable(FALSE)->isNullable());
  }

  /**
   * Tests the trailing constructor parameter on every family.
   */
  public function testConstructorParameter(): void {
    $this->assertTrue((new InputDefinition('string', 'Summary', 'The summary.', nullable: TRUE))->isNullable());
    $this->assertTrue((new InputDefinition('string', 'Summary', 'The summary.', required: FALSE, nullable: TRUE))->isNullable());
    $this->assertFalse((new InputDefinition('string', 'Summary', 'The summary.', required: FALSE))->isNullable());
    $this->assertTrue((new MapInputDefinition('Settings', 'The settings.', nullable: TRUE))->isNullable());
    $this->assertTrue((new ListInputDefinition('Tags', 'The tags.', nullable: TRUE))->isNullable());
    $this->assertTrue((new EntityInputDefinition('entity:node', 'Article', 'The article.', nullable: TRUE))->isNullable());
  }

  /**
   * Tests the flag is the last parameter, so positional calls keep working.
   */
  public function testExistingPositionalArgumentsKeepTheirMeaning(): void {
    $item = new InputDefinition('string', 'Tag', 'A tag.');
    $map = new MapInputDefinition('Settings', 'The settings.', TRUE, NULL, [], [], TRUE, $item);
    $this->assertTrue($map->isLocked());
    $this->assertSame($item, $map->getItemDefinition());
    $this->assertFalse($map->isNullable());
    $list = new ListInputDefinition('Tags', 'The tags.', TRUE, NULL, [], $item, TRUE);
    $this->assertTrue($list->isLocked());
    $this->assertFalse($list->isNullable());
  }

  /**
   * Tests a list built from a nullable input carries the flag on the list.
   */
  public function testListOfMovesTheFlagToTheList(): void {
    $list = ListDefinitionBase::listOf(new InputDefinition('string', 'Tag', 'A tag.', required: FALSE, nullable: TRUE));
    $this->assertInstanceOf(ListInputDefinition::class, $list);
    $this->assertTrue($list->isNullable(), 'The list takes the nullable flag.');
    $item = $list->getItemDefinition();
    $this->assertInstanceOf(InputDefinitionInterface::class, $item);
    $this->assertFalse($item->isNullable(), 'An item slot never holds null.');
  }

  /**
   * Provides a required and an optional definition of each family.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\InputDefinitionInterface, \Drupal\tool\TypedData\InputDefinitionInterface}>
   *   The definitions.
   */
  public static function families(): iterable {
    yield 'scalar' => [
      new InputDefinition('string', 'Title', 'The title.'),
      new InputDefinition('string', 'Title', 'The title.', required: FALSE),
    ];
    yield 'map' => [
      new MapInputDefinition('Settings', 'The settings.'),
      new MapInputDefinition('Settings', 'The settings.', required: FALSE),
    ];
    yield 'list' => [
      new ListInputDefinition('Tags', 'The tags.'),
      new ListInputDefinition('Tags', 'The tags.', required: FALSE),
    ];
    yield 'entity' => [
      new EntityInputDefinition('entity:node', 'Article', 'The article.'),
      new EntityInputDefinition('entity:node', 'Article', 'The article.', required: FALSE),
    ];
  }

}
