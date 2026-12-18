<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\TypedData;

use Drupal\Tests\UnitTestCase;
use Drupal\tool\TypedData\EntityOutputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the nullable flag on the output definition family.
 *
 * @group tool
 */
#[Group('tool')]
final class OutputDefinitionNullableTest extends UnitTestCase {

  /**
   * Tests the flag defaults to FALSE whatever required says.
   *
   * Null means absence unless the output declares otherwise, so a
   * declaration without the flag never advertises or carries null
   * (#3583043).
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $required
   *   A required definition without an explicit flag.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $optional
   *   An optional definition without an explicit flag.
   *
   * @dataProvider families
   */
  #[DataProvider('families')]
  public function testDefaultsToFalse(OutputDefinitionInterface $required, OutputDefinitionInterface $optional): void {
    $this->assertFalse($required->isNullable());
    $this->assertFalse($optional->isNullable());
    // The default does not track a later change to required.
    $this->assertFalse($required->setRequired(FALSE)->isNullable());
    $this->assertFalse($optional->setRequired(TRUE)->isNullable());
  }

  /**
   * Tests an explicit flag stands on its own.
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $required
   *   A required definition without an explicit flag.
   *
   * @dataProvider families
   */
  #[DataProvider('families')]
  public function testExplicitFlagIsIndependent(OutputDefinitionInterface $required): void {
    $this->assertTrue($required->setNullable()->isNullable());
    $this->assertTrue($required->isRequired(), 'Allowing null does not make the output optional.');
    $this->assertTrue($required->setRequired(FALSE)->isNullable(), 'An explicit TRUE survives the output becoming optional.');
    $this->assertFalse($required->setNullable(FALSE)->isNullable());
  }

  /**
   * Tests the constructor parameter on every family.
   */
  public function testConstructorParameter(): void {
    $this->assertTrue((new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE))->isNullable());
    $this->assertTrue((new OutputDefinition('integer', 'Date', 'When.', required: FALSE, nullable: TRUE))->isNullable());
    $this->assertFalse((new OutputDefinition('integer', 'Date', 'When.', required: FALSE))->isNullable());
    $this->assertTrue((new MapOutputDefinition('Image', 'A photo.', nullable: TRUE))->isNullable());
    $this->assertTrue((new ListOutputDefinition('Tags', 'The tags.', nullable: TRUE))->isNullable());
    $this->assertTrue((new EntityOutputDefinition('entity:node', 'Match', 'The match.', nullable: TRUE))->isNullable());
  }

  /**
   * Provides a required and an optional definition of each family.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\OutputDefinitionInterface, \Drupal\tool\TypedData\OutputDefinitionInterface}>
   *   The definitions.
   */
  public static function families(): iterable {
    yield 'scalar' => [
      new OutputDefinition('string', 'Title', 'The title.'),
      new OutputDefinition('string', 'Title', 'The title.', required: FALSE),
    ];
    yield 'map' => [
      new MapOutputDefinition('Settings', 'The settings.'),
      new MapOutputDefinition('Settings', 'The settings.', required: FALSE),
    ];
    yield 'list' => [
      new ListOutputDefinition('Tags', 'The tags.'),
      new ListOutputDefinition('Tags', 'The tags.', required: FALSE),
    ];
    yield 'entity' => [
      new EntityOutputDefinition('entity:node', 'Match', 'The match.'),
      new EntityOutputDefinition('entity:node', 'Match', 'The match.', required: FALSE),
    ];
  }

}
