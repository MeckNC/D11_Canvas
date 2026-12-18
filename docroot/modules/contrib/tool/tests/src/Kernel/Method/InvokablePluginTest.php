<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Method;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool\Tool\Method\MethodSignature;
use Drupal\tool\Tool\ToolManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests #[Tool] plugins that take their definitions from a public __invoke().
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class InvokablePluginTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * The tool plugin manager.
   */
  private ToolManager $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['user']);
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * Attribute definitions are kept and the rest is inferred from __invoke().
   */
  public function testBlendsAttributeAndSignature(): void {
    $definition = $this->toolManager->getDefinition('typed_salutation_tool');
    $this->assertInstanceOf(MethodSignature::class, $definition->getSignature());
    $this->assertSame(['name', 'salutation'], $definition->getSignature()->parameters);

    $inputs = $definition->getInputDefinitions();
    $this->assertSame(['salutation', 'name'], array_keys($inputs), 'The attribute input comes first; the inferred one is added.');
    $this->assertSame('The salutation to use.', (string) $inputs['salutation']->getDescription());
    $this->assertFalse($inputs['salutation']->isRequired());
    $this->assertSame('string', $inputs['name']->getDataType());
    $this->assertTrue($inputs['name']->isRequired());
    $this->assertSame('The name to address.', (string) $inputs['name']->getDescription());

    $outputs = $definition->getOutputDefinitions();
    $this->assertSame(['message'], array_keys($outputs));
    $this->assertSame('string', $outputs['message']->getDataType());
    $this->assertSame('The generated message.', (string) $outputs['message']->getDescription());
  }

  /**
   * The typed plugin advertises the same schema shape as its hand-written twin.
   */
  public function testMatchesHandWrittenPlugin(): void {
    $serializer = $this->container->get('tool.definition_serializer');
    $typed = $serializer->normalizeInputSchema($this->toolManager->createInstance('typed_salutation_tool'));
    $written = $serializer->normalizeInputSchema($this->toolManager->createInstance('greeting_tool'));

    // Compare everything but the human-readable text, which differs by design.
    $shapes = static fn(array $schema): array => array_map(
      static fn(array $property): array => array_diff_key($property, ['title' => TRUE, 'description' => TRUE]),
      (array) $schema['properties'],
    );
    $this->assertSame(['name'], $written['required'] ?? []);
    $this->assertSame(['name'], $typed['required'] ?? []);
    $this->assertSame($shapes($written)['name'], $shapes($typed)['name']);
    $this->assertSame($shapes($written)['greeting'], $shapes($typed)['salutation'], 'The optional input advertises the same schema either way.');
  }

  /**
   * Executing calls __invoke() with named arguments and publishes the output.
   */
  public function testExecute(): void {
    $this->setUpCurrentUser();
    $tool = $this->toolManager->createInstance('typed_salutation_tool');
    $tool->setInputValue('name', 'Dries');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('Hello, Dries!', $tool->getOutputValue('message'));

    $tool = $this->toolManager->createInstance('typed_salutation_tool');
    $tool->setInputValue('name', 'Dries');
    $tool->setInputValue('salutation', 'Hoi');
    $tool->execute();
    $this->assertSame('Hoi, Dries!', $tool->getOutputValue('message'));
  }

  /**
   * A plugin can make the declared entity operation its whole access rule.
   */
  public function testEntityInputAccess(): void {
    $definition = $this->toolManager->getDefinition('typed_entity_tool');
    $this->assertSame(['account' => 'view'], $definition->getSignature()->entityAccess);
    $this->assertSame('entity:user', $definition->getInputDefinition('account')->getDataType());

    $viewer = $this->setUpCurrentUser([], ['access user profiles']);
    $other = $this->createUser([], 'someone');
    $tool = $this->toolManager->createInstance('typed_entity_tool');
    $tool->setInputValue('account', $other);
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertSame('someone', $tool->getOutputValue('result'));

    $this->setUpCurrentUser();
    $tool = $this->toolManager->createInstance('typed_entity_tool');
    $tool->setInputValue('account', $other);
    $this->assertFalse($tool->access(), 'Without "access user profiles" the viewer may not view another account.');
    $this->assertNotSame($viewer->id(), $other->id());
  }

  /**
   * An entity operation as the whole rule denies a call without an entity.
   */
  public function testEntityInputAccessWithoutEntityIsNotAllowed(): void {
    $this->setUpCurrentUser([], ['access user profiles']);
    $other = $this->createUser([], 'someone');
    $tool = $this->toolManager->createInstance('typed_optional_entity_tool');
    $tool->setInputValue('account', $other);
    $this->assertTrue($tool->access());

    $tool = $this->toolManager->createInstance('typed_optional_entity_tool');
    $this->assertFalse($tool->access(), 'With no entity passed, nothing grants access.');
  }

  /**
   * A plugin that overrides doExecute() keeps its definitions as written.
   */
  public function testDoExecuteOverrideIgnoresInvoke(): void {
    $definition = $this->toolManager->getDefinition('callable_helper_tool');
    $this->assertNull($definition->getSignature());
    $this->assertSame(['word'], array_keys($definition->getInputDefinitions()));

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('callable_helper_tool');
    $tool->setInputValue('word', 'quiet');
    $tool->execute();
    $this->assertSame('QUIET', (string) $tool->getResultMessage());
  }

  /**
   * The declared entity operation holds without a checkAccess() override.
   */
  public function testEntityInputAccessWithPermission(): void {
    $other = $this->createUser();

    $this->setUpCurrentUser([], ['access content', 'access user profiles']);
    $tool = $this->toolManager->createInstance('typed_permission_entity_tool');
    $tool->setInputValue('account', $other);
    $this->assertTrue($tool->access());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('typed_permission_entity_tool');
    $tool->setInputValue('account', $other);
    $this->assertFalse($tool->access(), 'The permission alone does not grant view access to another account.');
  }

}
