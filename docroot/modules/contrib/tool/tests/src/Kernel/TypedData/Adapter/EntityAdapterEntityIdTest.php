<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the entity adapter builds its element from an entity ID.
 *
 * A stored value or a declared default can be an entity ID. The element
 * shows the loaded entity, or stays empty when the ID does not load
 * (#3583053).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class EntityAdapterEntityIdTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'serialization', 'tool', 'tool_test'];

  /**
   * The user the IDs point to.
   */
  private UserInterface $user;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->user = User::create(['name' => 'owner']);
    $this->user->save();
  }

  /**
   * Builds the form for a map with an owner property and returns its element.
   *
   * @param mixed $value
   *   The map value the form is built for.
   * @param mixed $default_value
   *   The owner property's declared default.
   *
   * @return array
   *   The owner property's processed element.
   */
  private function buildOwnerPropertyElement(mixed $value, mixed $default_value = NULL): array {
    $definition = new MapInputDefinition('Settings', 'Settings.', required: FALSE, property_definitions: [
      'owner' => new InputDefinition('entity:user', 'Owner', 'Owner.', required: FALSE, default_value: $default_value),
    ]);
    return $this->buildHosted(EffectiveDataDefinition::createFrom($definition), $value)['owner'];
  }

  /**
   * A map's entity property declaring a default ID shows that entity.
   */
  public function testDefaultIdShowsTheEntity(): void {
    $element = $this->buildOwnerPropertyElement(NULL, (int) $this->user->id());

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

  /**
   * A map's entity property stored as an ID shows that entity.
   */
  public function testStoredIdShowsTheEntity(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => (int) $this->user->id()]);

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

  /**
   * A map's entity property stored as an entity shows that entity.
   */
  public function testStoredEntityShowsTheEntity(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => $this->user]);

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

  /**
   * A stored ID that does not load leaves the element empty.
   */
  public function testUnknownIdRendersEmpty(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => 999]);

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * A stored value that is neither an entity nor an ID leaves it empty.
   */
  public function testNonIdValueRendersEmpty(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => ['id' => 1]]);

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * A config entity ID leaves the element empty instead of breaking it.
   */
  public function testConfigEntityIdRendersEmpty(): void {
    Role::create(['id' => 'editor', 'label' => 'Editor'])->save();
    $definition = new MapInputDefinition('Settings', 'Settings.', required: FALSE, property_definitions: [
      'role' => new InputDefinition('entity:user_role', 'Role', 'Role.', required: FALSE, default_value: 'editor'),
    ]);
    $element = $this->buildHosted(EffectiveDataDefinition::createFrom($definition))['role'];

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * An ID for an entity input of no fixed entity type leaves it empty.
   */
  public function testIdWithoutEntityTypeRendersEmpty(): void {
    $definition = new InputDefinition('entity', 'Owner', 'Owner.', required: FALSE);
    $element = $this->buildHosted(EffectiveDataDefinition::createFrom($definition), (int) $this->user->id());

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * A top-level entity input stored as an ID shows that entity.
   */
  public function testTopLevelStoredIdShowsTheEntity(): void {
    $definition = new InputDefinition('entity:user', 'Owner', 'Owner.', required: FALSE);
    $element = $this->buildHosted(EffectiveDataDefinition::createFrom($definition), (int) $this->user->id());

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

}
