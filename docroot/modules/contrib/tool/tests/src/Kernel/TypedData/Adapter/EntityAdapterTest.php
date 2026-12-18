<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\Entity\TypedData\EntityDataDefinition;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\tool\Plugin\tool\TypedData\Adapter\EntityAdapter;

/**
 * Tests the entity adapter draws a type and an autocomplete (#3583052).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class EntityAdapterTest extends KernelTestBase {

  use AdapterTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'text', 'entity_test', 'tool', 'tool_test'];

  /**
   * The #name of the hosted element's type-switch submit.
   */
  private const SET_TYPE = 'tool-entity-settings-input-set';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->container->get('router.builder')->rebuild();
    // The autocomplete shows an entity's label only to an account that may
    // view it.
    $this->setUpCurrentUser([], ['view test entity']);
  }

  /**
   * Builds an entity definition.
   */
  private function definition(bool $required = TRUE): EntityDataDefinition {
    return EntityDataDefinition::create('entity_test')->setLabel('Subject')->setRequired($required);
  }

  /**
   * Tests the element holds the entity's type and the entity itself.
   */
  public function testElementHoldsTheEntity(): void {
    $entity = EntityTest::create(['name' => 'Probe']);
    $entity->save();
    $definition = $this->definition();
    $this->assertInstanceOf(EntityAdapter::class, $this->adapterFor($definition));

    $element = $this->buildHosted($definition, $entity);
    $this->assertSame('fieldset', $element['#type']);
    $this->assertSame('Subject', (string) $element['#title']);
    $this->assertArrayNotHasKey('value', $element);
    $this->assertSame('select', $element['entity_type_id']['#type']);
    $this->assertArrayHasKey('entity_test', $element['entity_type_id']['#options']);
    $this->assertSame('entity_test', $element['entity_type_id']['#value']);
    $this->assertSame('entity_autocomplete', $element['entity_id']['#type']);
    $this->assertSame('entity_test', $element['entity_id']['#target_type']);
    $this->assertSame('Probe (' . $entity->id() . ')', $element['entity_id']['#value']);
    $this->assertTrue($element['entity_id']['#required']);
    $this->assertSame(['settings', 'input', 'entity_id'], $element['entity_id']['#parents']);

    $element = $this->buildHosted($this->definition(FALSE), NULL);
    $this->assertFalse($element['entity_id']['#required']);
    $this->assertSame('', (string) $element['entity_id']['#value']);
  }

  /**
   * Tests the posted type and entity read back as the entity.
   */
  public function testReadsTheEntity(): void {
    $entity = EntityTest::create(['name' => 'Probe']);
    $entity->save();
    $definition = $this->definition();
    $adapter = $this->adapterFor($definition);
    $element = $adapter->buildElement($definition, NULL);

    $read = fn (?array $posted) => $adapter->extractValue($definition, $element, $posted);
    $typed = 'Probe (' . $entity->id() . ')';

    $this->assertNull($read(NULL));
    $this->assertNull($read(['entity_type_id' => 'entity_test', 'entity_id' => '']));
    $this->assertNull($read(['entity_type_id' => 'no_such_type', 'entity_id' => 1]));
    $this->assertSame($entity->id(), $read(['entity_type_id' => 'entity_test', 'entity_id' => $entity->id()])->id());
    $this->assertSame($entity->id(), $read(['entity_type_id' => 'entity_test', 'entity_id' => $typed])->id(), 'The autocomplete text is read before its own validation ran.');

    $form_state = $this->submitHosted($definition, ['entity_type_id' => 'entity_test', 'entity_id' => $typed]);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame($entity->id(), $form_state->get('extracted')->id());
  }

  /**
   * Tests a read-only input keeps its entity whatever type is posted.
   */
  public function testReadOnlyInputIgnoresThePostedType(): void {
    $entity = EntityTest::create(['name' => 'Probe']);
    $entity->save();
    $definition = $this->definition()->setReadOnly(TRUE);

    // The type switch cannot even fire: the whole fieldset is disabled, so
    // its hidden submit is too. A crafted post is read as a plain submit.
    $form_state = $this->submitHosted($definition, [
      'entity_type_id' => 'user',
      'entity_id' => '',
    ], NULL, $entity);
    $element = $form_state->getCompleteForm()['settings']['input'];

    $this->assertTrue($element['entity_type_id']['#disabled']);
    $this->assertSame('entity_test', $element['entity_type_id']['#value']);
    $this->assertSame('entity_test', $element['entity_id']['#target_type']);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame($entity->id(), $form_state->get('extracted')->id(), 'The held entity is what the submission reads back.');
  }

  /**
   * Tests switching the type rebuilds the autocomplete for it, emptied.
   */
  public function testSwitchingTheTypeEmptiesTheAutocomplete(): void {
    $entity = EntityTest::create(['name' => 'Probe']);
    $entity->save();
    $definition = $this->definition();

    $form_state = $this->submitHosted($definition, [
      'entity_type_id' => 'user',
      'entity_id' => 'Probe (' . $entity->id() . ')',
    ], self::SET_TYPE, $entity);
    $element = $this->rebuildHosted($form_state);

    $this->assertSame('user', $element['entity_type_id']['#value']);
    $this->assertSame('user', $element['entity_id']['#target_type']);
    $this->assertSame('', (string) $element['entity_id']['#value'], 'What named an entity of the type before is gone.');
    $this->assertNull($element['entity_id']['#default_value'], 'The entity of the type before is not offered as the choice.');
  }

}
