<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Method;

use ColinODell\PsrTestLogger\TestLogger;
use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\NullBackend;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool\DependencyInjection\ToolMethodPass;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\Method\MethodTool;
use Drupal\tool\Tool\Method\MethodToolDefinition;
use Drupal\tool\Tool\Method\MethodToolDefinitionBuilder;
use Drupal\tool\Tool\Method\TypedMethodDescriber;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool_test\Method\Album;
use Drupal\tool_test\Method\AlbumLister;
use Drupal\tool_test\Method\AliasedResultFixture;
use Drupal\tool_test\Method\AmbiguousReturnFixture;
use Drupal\tool_test\Method\BundleClassFixture;
use Drupal\tool_test\Method\CoercionMethods;
use Drupal\tool_test\Method\ConverterOverrideFixture;
use Drupal\tool_test\Method\DerivativeIdFixture;
use Drupal\tool_test\Method\EntityInputOnScalarFixture;
use Drupal\tool_test\Method\EntityInShapeFixture;
use Drupal\tool_test\Method\EntityWithoutOpFixture;
use Drupal\tool_test\Method\EnumInShapeFixture;
use Drupal\tool_test\Method\ExportRun;
use Drupal\tool_test\Method\GeneratorFixture;
use Drupal\tool_test\Method\HiddenAccessFixture;
use Drupal\tool_test\Method\Image;
use Drupal\tool_test\Method\InputOnMethodFixture;
use Drupal\tool_test\Method\IntegerKeyedShapeFixture;
use Drupal\tool_test\Method\InvokerAccessFixture;
use Drupal\tool_test\Method\ListChoiceFixture;
use Drupal\tool_test\Method\MembersOnScalarFixture;
use Drupal\tool_test\Method\MissingIdFixture;
use Drupal\tool_test\Method\MultipleOnScalarFixture;
use Drupal\tool_test\Method\NestedListFixture;
use Drupal\tool_test\Method\NestedMembersOnScalarFixture;
use Drupal\tool_test\Method\NestedOmitWhenNullFixture;
use Drupal\tool_test\Method\NoAccessFixture;
use Drupal\tool_test\Method\NonEmptyInputsFixture;
use Drupal\tool_test\Method\NonPublicMethodFixture;
use Drupal\tool_test\Method\Notebook;
use Drupal\tool_test\Method\NullabilityFixture;
use Drupal\tool_test\Method\NullableShapeFixture;
use Drupal\tool_test\Method\NoteColor;
use Drupal\tool_test\Method\NotePriority;
use Drupal\tool_test\Method\NoteSeverity;
use Drupal\tool_test\Method\OmitOnRequiredFixture;
use Drupal\tool_test\Method\OptionalEntityAccessFixture;
use Drupal\tool_test\Method\PermissionSyntaxFixture;
use Drupal\tool_test\Method\RefinedDocTypeFixture;
use Drupal\tool_test\Method\SeveralOutputsResultFixture;
use Drupal\tool_test\Method\SpacedResultFixture;
use Drupal\tool_test\Method\Shelf;
use Drupal\tool_test\Method\ShortClassNameFixture;
use Drupal\tool_test\Method\UnsupportedDocTypeFixture;
use Drupal\tool_test\Method\StaffAccount;
use Drupal\tool_test\Method\TreeNodeFixture;
use Drupal\tool_test\Method\FluentFixture;
use Drupal\tool_test\Method\Greeter;
use Drupal\tool_test\Method\UnknownMemberFixture;
use Drupal\tool_test\Method\UnmarkedFixture;
use Drupal\tool_test\Method\UnmarkedSession;
use Drupal\tool_test\Method\UnreadableAttributesFixture;
use Drupal\tool_test\Method\UnclosedResultFixture;
use Drupal\tool_test\Method\UnknownConfigFixture;
use Drupal\tool_test\Method\UnknownShapeKeyFixture;
use Drupal\tool_test\Method\UnknownTypeFixture;
use Drupal\tool_test\Method\UntypedOutputsFixture;
use Drupal\tool_test\Method\UntypedResultFixture;
use Drupal\tool_test\Plugin\tool\Tool\DerivedPermissionTool;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;

/**
 * Tests tools defined with #[ToolMethod] on service methods.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class MethodToolTest extends KernelTestBase {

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
   * The compiler pass records only services with attributed methods.
   */
  public function testCompilerPassFindsAttributedServices(): void {
    $services = $this->container->getParameter('tool.method_tools');
    $this->assertSame([
      'tool_test.notebook' => Notebook::class,
      'tool_test.coercion_methods' => CoercionMethods::class,
      'tool_test.album_lister' => AlbumLister::class,
      'tool_test.shelf' => Shelf::class,
      'tool_test.greeter' => Greeter::class,
    ], $services, 'Shelf only names #[ToolMethod] in its parent, so it is found through the tool.methods tag.');
  }

  /**
   * A method tool may not take the ID of a plugin class.
   */
  public function testPluginIdCollisionIsSkippedAndLogged(): void {
    $logger = new TestLogger();
    $builder = $this->createBuilder($logger);

    $definitions = $builder->build(['tool_test.album_lister' => AlbumLister::class], ['tool_test.album_lister' => []]);

    $this->assertSame([], $definitions);
    $this->assertCount(1, $logger->records);
    $this->assertStringContainsString('is defined both by a plugin class and by tool_test.album_lister::__invoke()', (string) $logger->records[0]['context']['@message']);
  }

  /**
   * A method tool that takes a plugin derivative's ID is skipped and logged.
   */
  public function testDerivativeIdCollisionIsSkippedAndLogged(): void {
    $logger = new TestLogger();
    $manager = $this->managerWithServices(['fixture.derivative' => DerivativeIdFixture::class], $logger);

    $definitions = $manager->getDefinitions();

    $this->assertSame(DerivedPermissionTool::class, $definitions['derived_permission_tool:single']->getClass());
    $this->assertCount(1, $logger->records);
    $this->assertStringContainsString('The tool "derived_permission_tool:single" is defined both by a plugin class and by fixture.derivative::claim()', (string) $logger->records[0]['context']['@message']);
  }

  /**
   * A #[ToolMethod] on a non-public method is reported, not ignored.
   */
  public function testNonPublicMethodIsReported(): void {
    $container = new ContainerBuilder();
    $container->register('fixture.protected', NonPublicMethodFixture::class);
    (new ToolMethodPass())->process($container);
    $this->assertSame(['fixture.protected' => NonPublicMethodFixture::class], $container->getParameter(ToolMethodPass::PARAMETER));

    $logger = new TestLogger();
    $definitions = $this->managerWithServices(['fixture.protected' => NonPublicMethodFixture::class], $logger)->getDefinitions();

    $this->assertArrayNotHasKey('fixture.hidden', $definitions);
    $this->assertCount(1, $logger->records);
    $this->assertSame(NonPublicMethodFixture::class . '::hidden() carries #[ToolMethod] but is not public, so it cannot be called.', (string) $logger->records[0]['context']['@message']);
  }

  /**
   * Creates a tool manager that discovers the given method tool services.
   *
   * @param array<string, class-string> $services
   *   Service classes keyed by service ID.
   * @param \Psr\Log\LoggerInterface $logger
   *   Receives the tools left out.
   */
  private function managerWithServices(array $services, LoggerInterface $logger): ToolManager {
    return new ToolManager(
      $this->container->get('container.namespaces'),
      new NullBackend('tool'),
      $this->container->get('module_handler'),
      $this->container->get('entity_type.manager'),
      $this->container->get('config.typed'),
      $this->container->get('entity_type.bundle.info'),
      $services,
      $logger,
    );
  }

  /**
   * Creates a definition builder outside the container.
   *
   * @param \Psr\Log\LoggerInterface|null $logger
   *   Receives the tools left out. Without one, the first failure throws.
   */
  private function createBuilder(?LoggerInterface $logger = NULL): MethodToolDefinitionBuilder {
    return new MethodToolDefinitionBuilder(new TypedMethodDescriber($this->container->get('entity_type.manager'), $this->container->get('config.typed'), $this->container->get('entity_type.bundle.info')), $logger);
  }

  /**
   * Definitions are inferred from the signature and the interface docblock.
   */
  public function testDefinitionInferredFromSignatureAndDocblock(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.greet');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertSame(MethodTool::class, $definition->getClass());
    $this->assertSame('tool_test', $definition->getProvider());
    $this->assertSame('tool_test.notebook', $definition->getServiceId());
    $this->assertSame('greet', $definition->getMethod());
    $this->assertSame('Greet', (string) $definition->getLabel());
    $this->assertSame('Writes a salutation for someone.', (string) $definition->getDescription());
    $this->assertSame(ToolOperation::Transform, $definition->get('operation'));
    $this->assertSame('access content', $definition->getPermission());

    $inputs = $definition->getInputDefinitions();
    $this->assertSame(['name', 'salutation'], array_keys($inputs));
    $this->assertSame('string', $inputs['name']->getDataType());
    $this->assertTrue($inputs['name']->isRequired());
    $this->assertSame('The name of the person to greet.', (string) $inputs['name']->getDescription());
    $this->assertFalse($inputs['salutation']->isRequired());
    $this->assertSame('Hello', $inputs['salutation']->getDefaultValue());

    $outputs = $definition->getOutputDefinitions();
    $this->assertSame(['result'], array_keys($outputs));
    $this->assertSame('string', $outputs['result']->getDataType());
    $this->assertSame('The full salutation.', (string) $outputs['result']->getDescription());
  }

  /**
   * Attribute values win over inferred ones, and entity parameters are typed.
   */
  public function testAttributeOverridesAndEntityParameter(): void {
    $definition = $this->toolManager->getDefinition('notebook_count');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertSame('Count notes', (string) $definition->getLabel());
    $this->assertSame(ToolOperation::Read, $definition->get('operation'));
    $this->assertSame(['account' => 'view'], $definition->getEntityAccess());
    $this->assertSame('entity:user', $definition->getInputDefinition('account')->getDataType());
    $this->assertSame('integer', $definition->getOutputDefinition('count')->getDataType());
  }

  /**
   * Tests an undeclared destructive flag follows the method's operation.
   *
   * The attribute hands NULL to the definition, so an undeclared Write
   * method counts as destructive and an undeclared Read one does not; a
   * declaration either way survives the builder (#3583086).
   */
  public function testDestructiveFollowsTheOperationUnlessDeclared(): void {
    $archive = $this->toolManager->getDefinition('tool_test.notebook.archive');
    $this->assertNull($archive->get('destructive'));
    $this->assertTrue($archive->isDestructive(), 'An undeclared Write method is destructive.');

    $count = $this->toolManager->getDefinition('notebook_count');
    $this->assertNull($count->get('destructive'));
    $this->assertFalse($count->isDestructive(), 'An undeclared Read method is not.');

    $export = $this->toolManager->getDefinition('tool_test.notebook.export');
    $this->assertFalse($export->get('destructive'));
    $this->assertFalse($export->isDestructive(), 'A Write method that only adds data says so.');

    $touch = $this->toolManager->getDefinition('tool_test.notebook.touch');
    $this->assertTrue($touch->get('destructive'));
    $this->assertTrue($touch->isDestructive());
  }

  /**
   * An untyped parameter falls back to its @param type; void has no output.
   */
  public function testDocblockTypeAndVoidReturn(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.touch');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertTrue($definition->isDestructive());
    $this->assertSame('touchAccess', $definition->getAccessMethod());
    $times = $definition->getInputDefinition('times');
    $this->assertSame('integer', $times->getDataType());
    $this->assertFalse($times->isRequired());
    $this->assertSame(1, $times->getDefaultValue());
    $this->assertSame([], $definition->getOutputDefinitions());
    $this->assertNull($definition->getOutputName());
    $this->assertFalse($this->toolManager->hasDefinition('tool_test.notebook.forget'));
  }

  /**
   * Executing the tool calls the service method with named arguments.
   */
  public function testExecuteCallsServiceMethod(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.greet');
    $tool->setInputValue('name', 'Dries');
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus());
    $this->assertSame('Hello, Dries!', $tool->getOutputValue('result'));

    $tool = $this->toolManager->createInstance('tool_test.notebook.greet');
    $tool->setInputValue('name', 'Dries');
    $tool->setInputValue('salutation', 'Hoi');
    $tool->execute();
    $this->assertSame('Hoi, Dries!', $tool->getOutputValue('result'));
  }

  /**
   * A valid value of another scalar type is cast to the parameter's type.
   *
   * Typed data accepts TRUE for a string; the strict-types call must not
   * turn that into a TypeError.
   */
  public function testScalarIsCastToParameterType(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.greet');
    $tool->setInputValue('name', TRUE);
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('Hello, 1!', $tool->getOutputValue('result'));
  }

  /**
   * A nullable parameter without a default is optional and receives NULL.
   */
  public function testNullableParameterWithoutDefault(): void {
    $this->setUpCurrentUser([], ['access content']);
    $this->assertFalse($this->toolManager->getDefinition('tool_test.notebook.label')->getInputDefinition('remark')->isRequired());

    $tool = $this->toolManager->createInstance('tool_test.notebook.label');
    $tool->setInputValue('title', 'Groceries');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('Groceries', $tool->getOutputValue('result'));

    $tool = $this->toolManager->createInstance('tool_test.notebook.label');
    $tool->setInputValue('title', 'Groceries');
    $tool->setInputValue('remark', 'urgent');
    $tool->execute();
    $this->assertSame('Groceries (urgent)', $tool->getOutputValue('result'));
  }

  /**
   * A void method still reports success and reaches the service instance.
   */
  public function testVoidMethodExecution(): void {
    $this->setUpCurrentUser();
    $tool = $this->toolManager->createInstance('tool_test.notebook.touch');
    $tool->setInputValue('times', 3);
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus());
    $this->assertSame([], $tool->getOutputValues());
    $this->assertSame([3], $this->container->get('tool_test.notebook')->touches);
  }

  /**
   * The permission check denies an account without the permission.
   */
  public function testPermissionAccess(): void {
    $this->setUpCurrentUser();
    $tool = $this->toolManager->createInstance('tool_test.notebook.greet');
    $tool->setInputValue('name', 'Dries');
    $access = $tool->access(NULL, TRUE);
    $this->assertInstanceOf(AccessResultInterface::class, $access);
    $this->assertFalse($access->isAllowed());
    $this->assertFalse($tool->access());
  }

  /**
   * A method's permission uses the route syntax of #[Tool(permission:)].
   */
  public function testPermissionSyntaxMatchesPluginTools(): void {
    $logger = new TestLogger();
    $builder = $this->createBuilder($logger);
    $definitions = $builder->build(['fixture' => PermissionSyntaxFixture::class]);

    $auditor = $this->setUpCurrentUser([], ['audit test tools']);
    $this->assertTrue(ToolManager::checkPermission($definitions['fixture.either_permission'], $auditor)->isAllowed());
    $this->assertFalse(ToolManager::checkPermission($definitions['fixture.either_permission'], $this->createUser())->isAllowed());

    $this->assertArrayNotHasKey('fixture.mixed_permission', $definitions, 'A mixed permission skips that tool only.');
    $this->assertCount(1, $logger->records);
    $this->assertStringContainsString('mixes "," and "+"', (string) $logger->records[0]['context']['@message']);
  }

  /**
   * An access method the tool cannot call fails discovery.
   */
  public function testHiddenAccessMethodIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('names the access method "mayArchive", which must be public and not static.');
    $builder->build(['fixture' => HiddenAccessFixture::class]);
  }

  /**
   * Two-parameter access methods work with and without an invoker.
   */
  public function testAccessMethod(): void {
    $this->setUpCurrentUser();
    foreach ([NULL, new Invoker('test_caller')] as $invoker) {
      $tool = $this->toolManager->createInstance('tool_test.notebook.touch', [], $invoker);
      $tool->setInputValue('times', 9);
      $this->assertFalse($tool->access());

      $tool = $this->toolManager->createInstance('tool_test.notebook.touch', [], $invoker);
      $tool->setInputValue('times', 2);
      $this->assertTrue($tool->access());
    }
  }

  /**
   * Access callbacks receive the tool's invoker, including NULL when unset.
   */
  public function testAccessMethodReceivesInvoker(): void {
    $service = new InvokerAccessFixture();
    $this->container->set('fixture.invoker_access', $service);
    $manager = $this->managerWithServices(['fixture.invoker_access' => InvokerAccessFixture::class], new TestLogger());

    $cases = [
      [new Invoker('test_local', InvokerCapability::EntitiesAsHandles), TRUE],
      [new Invoker('test_remote'), FALSE],
      [NULL, FALSE],
    ];
    foreach ($cases as [$invoker, $allowed]) {
      $tool = $manager->createInstance('fixture.invoker_access', [], $invoker);
      $access = $tool->access(NULL, TRUE);
      $this->assertInstanceOf(AccessResultInterface::class, $access);
      $this->assertSame($allowed, $access->isAllowed());
      $this->assertSame($invoker, $service->lastAccessInvoker, 'The callback receives the same invoker object, or NULL, for each tool instance.');
      $this->assertInstanceOf(CacheableDependencyInterface::class, $access);
      $this->assertSame(0, $access->getCacheMaxAge());
      $this->assertSame($allowed, $tool->access());
    }
  }

  /**
   * Entity access on an input is checked for the calling account.
   */
  public function testEntityAccess(): void {
    $viewer = $this->setUpCurrentUser([], ['access user profiles']);
    $other = $this->createUser();

    $tool = $this->toolManager->createInstance('notebook_count');
    $tool->setInputValue('account', $other);
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertSame((int) $other->id() * 10, $tool->getOutputValue('count'));

    $blocked_viewer = $this->setUpCurrentUser();
    $tool = $this->toolManager->createInstance('notebook_count');
    $tool->setInputValue('account', $other);
    $this->assertFalse($tool->access(), 'Without "access user profiles" the viewer may not view another account.');

    $tool = $this->toolManager->createInstance('notebook_count');
    $tool->setInputValue('account', $blocked_viewer);
    $this->assertTrue($tool->access(), 'An account may always view itself.');
    $this->assertNotSame($viewer->id(), $blocked_viewer->id());
  }

  /**
   * Every entity in a list input must grant the declared operation.
   */
  public function testEntityListAccess(): void {
    $caller = $this->setUpCurrentUser([], ['access content']);
    $other = $this->createUser();

    $tool = $this->toolManager->createInstance('tool_test.notebook.count_many');
    $tool->setInputValue('accounts', [$caller]);
    $this->assertTrue($tool->access(), 'An account may always view itself.');
    $tool->execute();
    $this->assertSame((int) $caller->id() * 10, $tool->getOutputValue('result'));

    $tool = $this->toolManager->createInstance('tool_test.notebook.count_many');
    $tool->setInputValue('accounts', [$caller, $other]);
    $this->assertFalse($tool->access(), 'One account the caller may not view denies the whole call.');

    $this->setUpCurrentUser([], ['access content', 'access user profiles']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.count_many');
    $tool->setInputValue('accounts', [$caller, $other]);
    $this->assertTrue($tool->access(), 'Access is granted once every account in the list grants it.');
  }

  /**
   * A decorated service is described from its class and runs decorated.
   *
   * The compiler pass runs before decorators are applied, so the attributes
   * come from the decorated class, while the container hands out the
   * decorator, which is what decorating a service is for.
   */
  public function testDecoratedServiceRunsThroughTheDecorator(): void {
    $definition = $this->toolManager->getDefinition('tool_test.greeter.greet');
    $this->assertSame('Greets someone by name.', (string) $definition->getDescription());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.greeter.greet');
    $tool->setInputValue('name', 'Ada');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('HELLO, ADA!', $tool->getOutputValue('result'));
  }

  /**
   * Only an InputException from a service reaches the caller as input error.
   *
   * Any other \InvalidArgumentException can carry internals, such as a
   * service ID, so it is logged and reported as a failed run.
   */
  public function testServiceInvalidArgumentIsNotAnInputError(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.lookup');
    $tool->setInputValue('name', 'missing');
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertSame(FailureCategory::Runtime, $tool->getResult()->getFailureCategory());
    $this->assertSame('Tool execution failed: RuntimeException. The full error has been logged.', (string) $tool->getResultMessage());

    $tool = $this->toolManager->createInstance('tool_test.notebook.lookup');
    $tool->setInputValue('name', 'untitled');
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertSame(FailureCategory::Input, $tool->getResult()->getFailureCategory());
    $this->assertSame("Invalid input:\nname: Choose a name other than untitled.", (string) $tool->getResultMessage());
  }

  /**
   * A method declaring several outputs must return an array keyed by them.
   */
  public function testSeveralOutputsRequireAnArray(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.misshapen_pair');
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertSame(FailureCategory::Runtime, $tool->getResult()->getFailureCategory());
    $this->assertSame('Tool execution failed: LogicException. The full error has been logged.', (string) $tool->getResultMessage());
  }

  /**
   * Entity inputs and outputs work through handles for wire invokers.
   */
  public function testEntityHandles(): void {
    $user = $this->setUpCurrentUser([], ['access content']);
    $invoker = new Invoker('test_wire', InvokerCapability::EntitiesAsHandles);

    $tool = $this->toolManager->createInstance('tool_test.notebook.owner', [], $invoker);
    $handle = $this->container->get('tool.handle_store')->store($user);
    $tool->setInputValue('account', $handle);
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame($user->id(), $tool->getOutputValue('owner')->id());

    $published = $tool->getFormattedResult()->getContextValues()['owner'];
    $this->assertIsString($published);
    $this->assertSame($user->id(), $this->container->get('tool.handle_store')->resolve($published)->id(), 'The output is published as a handle to the same account.');
  }

  /**
   * A held permission does not stand in for a denied entity operation.
   */
  public function testPermissionAndEntityAccessCombine(): void {
    $other = $this->createUser();

    $this->setUpCurrentUser([], ['access content', 'access user profiles']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.owner');
    $tool->setInputValue('account', $other);
    $this->assertTrue($tool->access());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.owner');
    $tool->setInputValue('account', $other);
    $this->assertFalse($tool->access(), 'The permission is held, but viewing another account is not.');
  }

  /**
   * A method without any access declaration fails discovery loudly.
   */
  public function testMissingAccessDeclarationIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('declares no access check');
    $builder->build(['fixture' => NoAccessFixture::class]);
  }

  /**
   * An entity check the caller can skip does not count as an access check.
   */
  public function testAvoidableEntityCheckIsRejected(): void {
    $logger = new TestLogger();
    $builder = $this->createBuilder($logger);

    $this->assertSame([], $builder->build(['fixture' => OptionalEntityAccessFixture::class]));
    $this->assertCount(2, $logger->records);
    foreach ($logger->records as $record) {
      $this->assertStringContainsString('declares no access check that runs on every call', (string) $record['context']['@message']);
    }
  }

  /**
   * A members list selects nested members, so domain classes stay unmarked.
   */
  public function testNestedMembersAreSelectedAtTheCallSite(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.export');
    $run = $definition->getOutputDefinitions()['run'];
    $this->assertInstanceOf(MapOutputDefinition::class, $run);
    $this->assertSame(['langcode', 'documents'], array_keys($run->getPropertyDefinitions()));
    $this->assertInstanceOf(ListOutputDefinition::class, $run->getPropertyDefinitions()['documents']);
    $documents = $run->getPropertyDefinitions()['documents']->getItemDefinition();
    $this->assertInstanceOf(MapOutputDefinition::class, $documents);
    $this->assertSame(['uri', 'problems'], array_keys($documents->getPropertyDefinitions()));
    $this->assertSame('What the post-write check found wrong with the file.', (string) $documents->getPropertyDefinitions()['problems']->getDescription());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.export');
    $tool->setInputValue('langcode', 'nl');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame([
      'langcode' => 'nl',
      'documents' => [
        ['uri' => 'public://export/nl/1.po', 'problems' => ['Line 4 is empty.']],
        ['uri' => 'public://export/nl/2.po', 'problems' => ['Missing plural forms.']],
      ],
    ], $tool->getOutputValue('run'));
    $this->assertCount(0, $tool->validateOutputs());
  }

  /**
   * A nested selection on a member that holds no value object is rejected.
   */
  public function testNestedMembersOnScalarAreRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The members selected for the member langcode of ' . ExportRun::class . ' (tool "fixture.export") have nothing to select from: it does not hold a value object or a list of them.');
    $builder->build(['fixture' => NestedMembersOnScalarFixture::class]);
  }

  /**
   * A call-site omit_when_null on a nested member fails discovery.
   */
  public function testNestedOmitWhenNullIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('sets omit_when_null on the nested member updated');
    $builder->build(['fixture' => NestedOmitWhenNullFixture::class]);
  }

  /**
   * A list of lists is a list whose item is itself a list.
   */
  public function testListOfListsIsNestedList(): void {
    $builder = $this->createBuilder();
    $definition = $builder->build(['fixture' => NestedListFixture::class])['fixture.transpose'];

    $rows = $definition->getInputDefinition('rows');
    $this->assertInstanceOf(ListInputDefinition::class, $rows);
    $this->assertTrue($rows->isRequired());
    $this->assertInstanceOf(ListInputDefinition::class, $rows->getItemDefinition());
    $this->assertSame('string', $rows->getItemDefinition()->getItemDefinition()->getDataType());

    $columns = $definition->getOutputDefinition('result');
    $this->assertInstanceOf(ListOutputDefinition::class, $columns);
    $this->assertInstanceOf(ListOutputDefinition::class, $columns->getItemDefinition());
    $this->assertSame('string', $columns->getItemDefinition()->getItemDefinition()->getDataType());
  }

  /**
   * Declared constraints bind a list or map input, not its items.
   *
   * The constraints an enum item implies still bind each item.
   */
  public function testDeclaredConstraintsBindTheListOrMap(): void {
    $builder = $this->createBuilder();
    $definition = $builder->build(['fixture' => NonEmptyInputsFixture::class])['fixture.weigh'];
    $serializer = $this->container->get('serializer');

    $priorities = $definition->getInputDefinition('priorities');
    $this->assertInstanceOf(ListInputDefinition::class, $priorities);
    $this->assertArrayHasKey('NotBlank', $priorities->getConstraints());
    $this->assertArrayNotHasKey('NotBlank', $priorities->getItemDefinition()->getConstraints());
    $schema = $serializer->normalize($priorities, 'json_schema');
    $this->assertSame(1, $schema['minItems']);
    $this->assertSame(['low', 'high'], $schema['items']['enum']);

    $weights = $definition->getInputDefinition('weights');
    $this->assertInstanceOf(MapInputDefinition::class, $weights);
    $this->assertSame(1, $serializer->normalize($weights, 'json_schema')['minProperties']);
  }

  /**
   * A declared Choice on a list input checks each item, not the list.
   */
  public function testDeclaredChoiceBindsEachListItem(): void {
    $builder = $this->createBuilder();
    $genres = $builder->build(['fixture' => ListChoiceFixture::class])['fixture.tag']->getInputDefinition('genres');

    $this->assertInstanceOf(ListInputDefinition::class, $genres);
    $this->assertSame(['NotBlank'], array_keys($genres->getConstraints()));
    $schema = $this->container->get('serializer')->normalize($genres, 'json_schema');
    $this->assertSame(1, $schema['minItems']);
    $this->assertSame(['Jazz', 'Rock'], $schema['items']['enum']);

    $typed_data_manager = $this->container->get('typed_data_manager');
    $this->assertCount(0, $typed_data_manager->create($genres, ['Jazz', 'Rock'])->validate());
    $violations = $typed_data_manager->create($genres, ['Jazz', 'Polka'])->validate();
    $this->assertCount(1, $violations);
    $this->assertSame('1', $violations[0]->getPropertyPath());
  }

  /**
   * A typed list and a list of lists bind the same constraints the same way.
   */
  public function testListConstraintsMatchAcrossSpellings(): void {
    $builder = $this->createBuilder();
    $definitions = $builder->build(['fixture' => ListChoiceFixture::class]);
    $typed_data_manager = $this->container->get('typed_data_manager');

    $typed = $definitions['fixture.tag_typed']->getInputDefinition('genres');
    $this->assertInstanceOf(ListInputDefinition::class, $typed);
    $this->assertSame(['NotBlank'], array_keys($typed->getConstraints()));
    $this->assertArrayHasKey('Choice', $typed->getItemDefinition()->getConstraints());

    $nested = $definitions['fixture.tag_tracks']->getInputDefinition('genres');
    $this->assertInstanceOf(ListInputDefinition::class, $nested);
    $this->assertSame([], $nested->getConstraints());
    $this->assertCount(0, $typed_data_manager->create($nested, [['Jazz'], ['Rock', 'Jazz']])->validate());
    $this->assertCount(1, $typed_data_manager->create($nested, [['Jazz'], ['Polka']])->validate());
  }

  /**
   * A tool ID is never derived, so renaming a service cannot change it.
   */
  public function testMissingIdIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage(MissingIdFixture::class . '::echoWord() has no tool ID. Set id on #[ToolMethod].');
    $builder->build(['fixture' => MissingIdFixture::class]);
  }

  /**
   * A parameter type that cannot be inferred fails discovery loudly.
   */
  public function testUnknownParameterTypeIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The type array of parameter $things');
    $builder->build(['fixture' => UnknownTypeFixture::class]);
  }

  /**
   * A method returning an ExecutableResult sets its own message and status.
   */
  public function testReturnedResultIsUsedAsIs(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.archive');
    $outputs = $definition->getOutputDefinitions();
    $this->assertSame(['archived'], array_keys($outputs));
    $this->assertSame('integer', $outputs['archived']->getDataType());
    $this->assertSame('How many notes were archived.', (string) $outputs['archived']->getDescription());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.archive');
    $tool->setInputValue('limit', 2);
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('Archived 2 notes.', (string) $tool->getResultMessage());
    $this->assertSame(2, $tool->getOutputValue('archived'));

    $tool = $this->toolManager->createInstance('tool_test.notebook.archive');
    $tool->setInputValue('limit', 0);
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertSame('There is nothing to archive.', (string) $tool->getResultMessage());
    $this->assertSame(FailureCategory::Runtime, $tool->getResult()->getFailureCategory());
    $this->assertSame(['archived' => 0], $tool->getResult()->getContextValues());
    // A failure's values are outputs too (#3583039).
    $this->assertSame(0, $tool->getOutputValue('archived'));
  }

  /**
   * Without a documented type, a result's values are published as returned.
   */
  public function testUndocumentedResultValuesAreNotNormalized(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.album_object');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertInstanceOf(Album::class, $tool->getOutputValue('album'));
  }

  /**
   * A documented ExecutableResult<array{...}> types the result's outputs.
   */
  public function testResultOutputsFromShape(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.albums_of_year');
    $outputs = $definition->getOutputDefinitions();
    $this->assertSame(['year', 'albums'], array_keys($outputs));
    $this->assertSame('integer', $outputs['year']->getDataType());
    $this->assertSame('The year that was listed.', (string) $outputs['year']->getDescription());
    $this->assertInstanceOf(ListOutputDefinition::class, $outputs['albums']);
    $item = $outputs['albums']->getItemDefinition();
    $this->assertInstanceOf(MapOutputDefinition::class, $item);
    $this->assertSame(['title', 'year', 'images', 'parent', 'updated'], array_keys($item->getPropertyDefinitions()));
    $this->assertSame('The album title.', (string) $item->getPropertyDefinitions()['title']->getDescription());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.albums_of_year');
    $tool->setInputValue('year', 2026);
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('One album in 2026.', (string) $tool->getResultMessage());
    $this->assertSame(2026, $tool->getOutputValue('year'));
    $this->assertSame([
      ['title' => 'Summer', 'year' => 2026, 'images' => [], 'parent' => NULL, 'updated' => '2026-07-01T10:00:00+00:00'],
    ], $tool->getOutputValue('albums'));
    $this->assertCount(0, $tool->validateOutputs(), 'The normalized albums satisfy the advertised shape.');

    $tool = $this->toolManager->createInstance('tool_test.notebook.albums_of_year');
    $tool->setInputValue('year', 1999);
    $tool->execute();
    $this->assertFalse($tool->getResultStatus());
    $this->assertSame(FailureCategory::Input, $tool->getResult()->getFailureCategory());
  }

  /**
   * A documented ExecutableResult<Album> types its single output.
   */
  public function testResultSingleOutputFromType(): void {
    $outputs = $this->toolManager->getDefinition('tool_test.notebook.newest_album')->getOutputDefinitions();
    $this->assertSame(['album'], array_keys($outputs));
    $this->assertInstanceOf(MapOutputDefinition::class, $outputs['album']);
    $this->assertSame(['title', 'year'], array_keys($outputs['album']->getPropertyDefinitions()));
    $this->assertSame('The newest album.', (string) $outputs['album']->getDescription());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.newest_album');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(['title' => 'Summer', 'year' => 2026], $tool->getOutputValue('album'));
  }

  /**
   * A documented result keeps the cacheability the method declared.
   */
  public function testDocumentedResultKeepsCacheability(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.albums_of_year');
    $tool->setInputValue('year', 2026);
    $tool->execute();
    $this->assertSame(['album_year:2026'], $tool->getResult()->getCacheTags());
    $this->assertSame(Cache::PERMANENT, $tool->getResult()->getCacheMaxAge());

    $undeclared = $this->toolManager->createInstance('tool_test.notebook.newest_album');
    $undeclared->execute();
    $this->assertSame(0, $undeclared->getResult()->getCacheMaxAge());
  }

  /**
   * An ExecutableResult says nothing about its outputs, so each needs a type.
   */
  public function testUntypedOutputOfReturnedResultIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The output "count" of ' . UntypedResultFixture::class . '::countWords() needs a data_type or a definition: it returns an ExecutableResult, so nothing can be inferred from the return type. Document what it publishes as "@return \\Drupal\\tool\\ExecutableResult<array{name: type}>".');
    $builder->build(['fixture' => UntypedResultFixture::class]);
  }

  /**
   * Several outputs need a documented result type that is an array shape.
   */
  public function testSeveralOutputsNeedShapedResult(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage(SeveralOutputsResultFixture::class . '::count() declares several outputs, so the type argument of its @return ExecutableResult must be an array shape with one key per output.');
    $builder->build(['fixture' => SeveralOutputsResultFixture::class]);
  }

  /**
   * The native return type pins the class before "<", so an alias reads.
   */
  public function testAliasedResultTypesItsOutputs(): void {
    $definitions = $this->createBuilder()->build(['fixture' => AliasedResultFixture::class]);
    $outputs = $definitions['fixture.count_words_aliased']->getOutputDefinitions();
    $this->assertSame(['count'], array_keys($outputs));
    $this->assertSame('integer', $outputs['count']->getDataType());
  }

  /**
   * A space before "<" would drop the documented outputs, so it is rejected.
   */
  public function testSpaceBeforeResultTypeArgumentIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The @return of ' . SpacedResultFixture::class . '::countWords() has a space before its type argument. Write it as "ExecutableResult<...>".');
    $builder->build(['fixture' => SpacedResultFixture::class]);
  }

  /**
   * A type argument that does not parse would drop the outputs, so it throws.
   */
  public function testUnreadableResultTypeArgumentIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The @return of ' . UnclosedResultFixture::class . '::countWords() has a type argument that cannot be read. Write it as "ExecutableResult<...>".');
    $builder->build(['fixture' => UnclosedResultFixture::class]);
  }

  /**
   * A broken method tool is logged and left out; the other tools remain.
   */
  public function testInvalidMethodToolIsSkippedAndLogged(): void {
    $logger = new TestLogger();
    $manager = new ToolManager(
      $this->container->get('container.namespaces'),
      new NullBackend('tool'),
      $this->container->get('module_handler'),
      $this->container->get('entity_type.manager'),
      $this->container->get('config.typed'),
      $this->container->get('entity_type.bundle.info'),
      [
        'tool_test.notebook' => Notebook::class,
        'tool_test.unmarked' => UnmarkedFixture::class,
        'tool_test.album_lister' => AlbumLister::class,
        'tool_test.album_lister_copy' => AlbumLister::class,
      ],
      $logger,
    );

    $definitions = $manager->getDefinitions();

    $this->assertArrayHasKey('tool_test.notebook.greet', $definitions);
    $this->assertArrayNotHasKey('fixture.session', $definitions);
    $this->assertSame('tool_test.album_lister', $definitions['tool_test.album_lister']->getServiceId());
    $this->assertSame([
      'Skipped the tool fixture.session: ' . UnmarkedSession::class . ' has no member marked #[ToolProperty], so there is nothing to publish. Mark the members to publish, or return a documented array shape.',
      'Skipped the tool tool_test.album_lister: ' . AlbumLister::class . '::__invoke() and ' . AlbumLister::class . '::__invoke() both define the tool "tool_test.album_lister".',
    ], array_map(static fn(array $record): string => strtr($record['message'], array_filter($record['context'], 'is_scalar')), $logger->records));
  }

  /**
   * An attribute PHP cannot instantiate skips its own tool only.
   */
  public function testUnreadableAttributeSkipsOneTool(): void {
    $logger = new TestLogger();
    $builder = $this->createBuilder($logger);

    $definitions = $builder->build(['fixture' => UnreadableAttributesFixture::class]);

    $this->assertSame(['fixture.readable'], array_keys($definitions));
    $this->assertCount(2, $logger->records);
    $this->assertStringContainsString('is not a valid tool ID', (string) $logger->records[0]['context']['@message']);
    $this->assertStringContainsString('An attribute on ' . UnreadableAttributesFixture::class . '::emptyOp() cannot be read', (string) $logger->records[1]['context']['@message']);
  }

  /**
   * A returned class with no marked member fails discovery, so it cannot leak.
   */
  public function testUnmarkedClassIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage(UnmarkedSession::class . ' has no member marked #[ToolProperty], so there is nothing to publish.');
    $builder->build(['fixture' => UnmarkedFixture::class]);
  }

  /**
   * A members list publishes a class that marks nothing itself.
   */
  public function testMembersListMarksUnannotatedClass(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.session');
    $session = $definition->getOutputDefinition('session');
    $this->assertInstanceOf(MapOutputDefinition::class, $session);
    $this->assertSame(['token'], array_keys($session->getPropertyDefinitions()));
    $tool = $this->toolManager->createInstance('tool_test.notebook.session');
    $tool->execute();
    $this->assertSame(['token' => 'abc'], $tool->getOutputValue('session'));
  }

  /**
   * A method tool can reproduce every definition of a class-based tool.
   *
   * CoercionMethods::coerce() mirrors CoercionTestTool using docblock list
   * types, complete definitions on parameters, and individual #[ToolInput]
   * overrides. The advertised schemas must match.
   */
  public function testParityWithClassBasedTool(): void {
    $serializer = $this->container->get('tool.definition_serializer');
    $original = $this->toolManager->createInstance('coercion_test_tool');
    $twin = $this->toolManager->createInstance('coercion_method_tool');

    $original_definition = $this->toolManager->getDefinition('coercion_test_tool');
    $twin_definition = $this->toolManager->getDefinition('coercion_method_tool');
    $this->assertSame((string) $original_definition->getDescription(), (string) $twin_definition->getDescription());
    $this->assertEquals($serializer->normalizeInputSchema($original), $serializer->normalizeInputSchema($twin));
    $this->assertEquals($serializer->normalizeOutputDefinitions($original), $serializer->normalizeOutputDefinitions($twin));

    $original_inputs = $original->getInputDefinitions();
    foreach ($twin->getInputDefinitions() as $name => $definition) {
      $this->assertSame($original_inputs[$name]->isRequired(), $definition->isRequired(), "$name required");
      $this->assertSame((string) $original_inputs[$name]->getLabel(), (string) $definition->getLabel(), "$name label");
      $this->assertSame((string) $original_inputs[$name]->getDescription(), (string) $definition->getDescription(), "$name description");
    }
  }

  /**
   * Several #[ToolOutput] attributes are filled from the returned array.
   */
  public function testDeclaredOutputsFromReturnedArray(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('coercion_method_tool');
    $tool->setInputValue('tags', ['a', 'b']);
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', [1, 2]);
    $tool->setInputValue('settings', ['verbose' => TRUE, 'limit' => 3]);
    $tool->setInputValue('category', 'page');
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(['a', 'b'], $tool->getOutputValue('tags'));
    $this->assertSame([1, 2], $tool->getOutputValue('numbers'));
    $this->assertSame('page', $tool->getOutputValue('category'));
    $this->assertNull($tool->getOutputValue('price'));
  }

  /**
   * Enum and DateTime parameters advertise scalars and receive objects.
   */
  public function testEnumAndDateTimeParameters(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.schedule');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $priority = $definition->getInputDefinition('priority');
    $this->assertSame('string', $priority->getDataType());
    $this->assertSame(['choices' => ['low', 'high']], $priority->getConstraint('Choice'));
    $this->assertSame('datetime_iso8601', $definition->getInputDefinition('when')->getDataType());
    $this->assertSame([], $definition->getInputDefinition('when')->getConstraint('DateTime'), 'A DateTime object is a full datetime, never a bare date.');
    $this->assertSame([
      'priority' => NotePriority::class,
      'when' => \DateTimeImmutable::class,
    ], $definition->getArgumentConverters());
    $schema = $this->container->get('tool.definition_serializer')->normalizeInputSchema($this->toolManager->createInstance('tool_test.notebook.schedule'));
    $this->assertSame('date-time', $schema['properties']['when']['format']);

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.schedule');
    $tool->setInputValue('priority', 'high');
    $tool->setInputValue('when', '2026-09-11T10:00:00+00:00');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('high@2026-09-11', $tool->getOutputValue('result'));

    $tool = $this->toolManager->createInstance('tool_test.notebook.schedule');
    $tool->setInputValue('priority', 'urgent');
    $tool->setInputValue('when', '2026-09-11T10:00:00+00:00');
    $this->assertFalse($tool->access(), 'A value outside the enum fails validation.');
  }

  /**
   * Integer-backed and unit enums advertise their cases and reach the method.
   */
  public function testIntegerAndUnitEnumParameters(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.flag');
    $severity = $definition->getInputDefinition('severity');
    $this->assertSame('integer', $severity->getDataType());
    $this->assertSame(['choices' => [1, 2, 3]], $severity->getConstraint('Choice'));
    $color = $definition->getInputDefinition('color');
    $this->assertSame('string', $color->getDataType());
    $this->assertSame(['choices' => ['Red', 'Green']], $color->getConstraint('Choice'));
    $this->assertSame([
      'severity' => NoteSeverity::class,
      'color' => NoteColor::class,
    ], $definition->getArgumentConverters());
    $output = $definition->getOutputDefinition('result');
    $this->assertSame('integer', $output->getDataType());
    $this->assertSame(['choices' => [1, 2, 3]], $output->getConstraint('Choice'));

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.flag');
    $tool->setInputValue('severity', 2);
    $tool->setInputValue('color', 'Red');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(3, $tool->getOutputValue('result'), 'The returned case is published as its integer value.');

    $tool = $this->toolManager->createInstance('tool_test.notebook.flag');
    $tool->setInputValue('severity', 2);
    $tool->setInputValue('color', 'Blue');
    $this->assertFalse($tool->access(), 'A name outside the unit enum fails validation.');
  }

  /**
   * Unit enum and DateTime returns are published as their scalar forms.
   */
  public function testUnitEnumAndDateTimeReturns(): void {
    $color = $this->toolManager->getDefinition('tool_test.notebook.color_for')->getOutputDefinition('result');
    $this->assertSame('string', $color->getDataType());
    $this->assertSame(['choices' => ['Red', 'Green']], $color->getConstraint('Choice'));
    $due = $this->toolManager->getDefinition('tool_test.notebook.postpone')->getOutputDefinition('result');
    $this->assertSame('datetime_iso8601', $due->getDataType());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.color_for');
    $tool->setInputValue('severity', 1);
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('Green', $tool->getOutputValue('result'), 'A unit enum case is published as its name.');

    $tool = $this->toolManager->createInstance('tool_test.notebook.postpone');
    $tool->setInputValue('when', '2026-09-11T10:00:00+00:00');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('2026-09-12T10:00:00+00:00', $tool->getOutputValue('result'));
    $this->assertCount(0, $tool->validateOutputs(), 'The published date satisfies the advertised format.');
  }

  /**
   * Each item of a list of enums reaches the method as an enum case.
   */
  public function testEnumListParameter(): void {
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.priority_names');
    $tool->setInputValue('priorities', ['high', 'low']);
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(['High', 'Low'], $tool->getOutputValue('result'));
  }

  /**
   * An enum or DateTime parameter is converted whatever it advertises.
   */
  public function testOverriddenEnumAndDateTimeAreConverted(): void {
    $builder = $this->createBuilder();
    $definition = $builder->build(['fixture' => ConverterOverrideFixture::class])['fixture.schedule_as_strings'];
    $this->assertSame('string', $definition->getInputDefinition('when')->getDataType());
    $this->assertSame([
      'priority' => NotePriority::class,
      'when' => \DateTimeImmutable::class,
    ], $definition->getArgumentConverters());
  }

  /**
   * An enum inside an array shape fails discovery instead of arriving raw.
   */
  public function testEnumInShapeIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('sits inside an array shape or a nested list, where it reaches the method as a plain value, not as Drupal\\tool_test\\Method\\NotePriority');
    $builder->build(['fixture' => EnumInShapeFixture::class]);
  }

  /**
   * A native nullable type stays nullable when the docblock leaves NULL out.
   */
  public function testNativeNullabilityWinsOverDocblock(): void {
    $builder = $this->createBuilder();
    $definitions = $builder->build(['fixture' => NullabilityFixture::class]);

    $filter = $definitions['fixture.filter_tags'];
    $this->assertFalse($filter->getInputDefinition('tags')->isRequired());
    $this->assertTrue($filter->getOutputDefinition('result')->isRequired(), 'A nullable return is always present (#3583043).');
    $this->assertTrue($filter->getOutputDefinition('result')->isNullable());

    $chosen = $definitions['fixture.chosen_tags']->getOutputDefinition('result');
    $this->assertInstanceOf(MapOutputDefinition::class, $chosen);
    $this->assertFalse($chosen->getPropertyDefinition('tags')->isRequired());
  }

  /**
   * A nullable parameter with a non-NULL default is a nullable input.
   *
   * Leaving it out gives the default, and an explicit NULL reaches the
   * method as NULL, so the input advertises null (#3583106).
   */
  public function testNullableParameterWithDefaultIsNullable(): void {
    $builder = $this->createBuilder();
    $limit = $builder->build(['fixture' => NullabilityFixture::class])['fixture.filter_tags']->getInputDefinition('limit');
    $this->assertFalse($limit->isRequired());
    $this->assertTrue($limit->isNullable());
    $this->assertSame(10, $limit->getDefaultValue());

    $schema = $this->container->get('serializer')->normalize($limit, 'json_schema');
    $this->assertSame(['integer', 'null'], $schema['type']);

    // A nullable parameter without a default stays optional and not nullable:
    // its NULL is already the method's default.
    $tags = $builder->build(['fixture' => NullabilityFixture::class])['fixture.filter_tags']->getInputDefinition('tags');
    $this->assertFalse($tags->isRequired());
    $this->assertFalse($tags->isNullable());
  }

  /**
   * Only a native nullable type makes a parameter or shape key nullable.
   *
   * An untyped parameter allows NULL in PHP, but its docblock type does not
   * say null is a value, so it keeps reading null as its default. A shape key
   * with a nullable type takes null as a value, so a null sent for it is not
   * dropped as "left out" (#3583106).
   */
  public function testDocblockOnlyParameterIsNotNullable(): void {
    $page = $this->createBuilder()->build(['fixture' => NullabilityFixture::class])['fixture.page_tags'];

    $limit = $page->getInputDefinition('limit');
    $this->assertFalse($limit->isNullable());
    $schema = $this->container->get('serializer')->normalize($limit, 'json_schema');
    $this->assertSame('integer', $schema['type']);

    $filter = $page->getInputDefinition('filter');
    $this->assertInstanceOf(MapInputDefinition::class, $filter);
    $key = $filter->getPropertyDefinition('limit');
    $this->assertInstanceOf(InputDefinitionInterface::class, $key);
    $this->assertFalse($key->isRequired());
    $this->assertTrue($key->isNullable());
  }

  /**
   * A nullable parameter with a default tells "left out" from NULL.
   */
  public function testNullableParameterWithDefaultReceivesNull(): void {
    $this->setUpCurrentUser([], ['access content']);
    $runner = $this->container->get('tool.runner');

    $invocation = $runner->run('tool_test.notebook.caption', ['title' => 'Groceries']);
    $this->assertSame('Groceries (kept)', $invocation->getResult()->getContextValues()['result']);

    $invocation = $runner->run('tool_test.notebook.caption', ['title' => 'Groceries', 'caption' => NULL]);
    $this->assertSame('Groceries (cleared)', $invocation->getResult()->getContextValues()['result']);

    $invocation = $runner->run('tool_test.notebook.caption', ['title' => 'Groceries', 'caption' => 'urgent']);
    $this->assertSame('Groceries (urgent)', $invocation->getResult()->getContextValues()['result']);
  }

  /**
   * A documented return shape that may be NULL fails discovery.
   */
  public function testNullableReturnShapeIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The documented return shape of ' . NullableShapeFixture::class . '::find() allows NULL');
    $builder->build(['fixture' => NullableShapeFixture::class]);
  }

  /**
   * Without docblock text, a definition has no description, not its label.
   */
  public function testMissingDescriptionIsNotTheLabel(): void {
    $builder = $this->createBuilder();
    $result = $builder->build(['fixture' => GeneratorFixture::class])['fixture.tag_names']->getOutputDefinition('result');
    $this->assertSame('The tag names.', (string) $result->getDescription());

    $definition = $builder->build(['fixture' => DerivativeIdFixture::class])['derived_permission_tool:single'];
    $claimed = $definition->getOutputDefinition('result');
    $this->assertSame('', (string) $claimed->getDescription());
    $this->assertArrayNotHasKey('description', $this->container->get('serializer')->normalize($claimed, 'json_schema'));
  }

  /**
   * A scalar refinement in a docblock fails discovery naming the spellings.
   */
  public function testUnsupportedDocblockSpellingIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The documented type of parameter $ids of ' . UnsupportedDocTypeFixture::class . '::count() cannot be inferred: The type "positive-int" is not supported. Supported spellings:');
    $builder->build(['fixture' => UnsupportedDocTypeFixture::class]);
  }

  /**
   * A @phpstan-* type discovery cannot read leaves the plain tag in charge.
   */
  public function testUnreadableRefinementKeepsPlainType(): void {
    $builder = $this->createBuilder();
    $count = $builder->build(['fixture' => RefinedDocTypeFixture::class])['fixture.count'];
    $ids = $count->getInputDefinition('ids');
    $this->assertInstanceOf(ListInputDefinition::class, $ids);
    $this->assertSame('integer', $ids->getItemDefinition()->getDataType());
    $this->assertSame('The album ids.', (string) $ids->getDescription());
    $this->assertSame('integer', $count->getInputDefinition('limit')->getDataType());
  }

  /**
   * A short class name in a docblock fails discovery instead of reading as any.
   */
  public function testShortDocblockClassNameIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The documented type Album of ' . ShortClassNameFixture::class . '::featured() is not a class that can be loaded.');
    $builder->build(['fixture' => ShortClassNameFixture::class]);
  }

  /**
   * A generator return is typed from the docblock, as a list.
   */
  public function testGeneratorReturnUsesDocblock(): void {
    $builder = $this->createBuilder();
    $result = $builder->build(['fixture' => GeneratorFixture::class])['fixture.tag_names']->getOutputDefinition('result');
    $this->assertInstanceOf(ListOutputDefinition::class, $result);
    $this->assertSame('string', $result->getItemDefinition()->getDataType());
  }

  /**
   * A subclass of an entity class that no bundle uses fails discovery.
   *
   * No loaded entity is an instance of it, so every call would fail.
   */
  public function testUnregisteredBundleClassIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The type ' . StaffAccount::class . ' of parameter $account of ' . BundleClassFixture::class . '::promote() extends the user entity class but is not the class of any of its bundles');
    $builder->build(['fixture' => BundleClassFixture::class]);
  }

  /**
   * A list input on a parameter that cannot take an array fails discovery.
   */
  public function testMultipleOnScalarIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('makes it a list, but the parameter is typed string');
    $builder->build(['fixture' => MultipleOnScalarFixture::class]);
  }

  /**
   * An example on the attribute reaches the definition and the schema.
   */
  public function testInputExample(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.find_notes');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertSame(['groceries'], $definition->getInputDefinition('word')->getExamples());
    $tags = $definition->getInputDefinition('tags');
    $this->assertInstanceOf(ListInputDefinition::class, $tags);
    $this->assertSame(['weekly'], $tags->getItemDefinition()->getExamples());
    $this->assertSame([], $this->toolManager->getDefinition('tool_test.notebook.greet')->getInputDefinition('name')->getExamples());

    $this->setUpCurrentUser([], ['access content']);
    $serializer = $this->container->get('tool.definition_serializer');
    $tool = $this->toolManager->createInstance('tool_test.notebook.find_notes');
    $schema = $serializer->normalizeInputSchema($tool);
    $this->assertSame(['groceries'], $schema['properties']['word']['examples']);
    $this->assertSame(['weekly'], $schema['properties']['tags']['items']['examples'], 'A list input carries the example on its items.');
    $this->assertArrayNotHasKey('examples', $schema['properties']['tags']);
  }

  /**
   * A docblock list return type becomes a list output.
   */
  public function testListReturnType(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.tags_for');
    $output = $definition->getOutputDefinition('tags');
    $this->assertInstanceOf(ListOutputDefinition::class, $output);
    $this->assertSame('string', $output->getItemDefinition()->getDataType());
    $this->assertTrue($output->isRequired(), 'A non-nullable array return is always present, so the list is required.');

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.tags_for');
    $tool->setInputValue('name', 'Dries');
    $tool->execute();
    $this->assertSame(['Dries', 'note'], $tool->getOutputValue('tags'));
  }

  /**
   * A complete definition on a parameter replaces inference for it alone.
   */
  public function testParameterInputDefinition(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.rename');
    $options = $definition->getInputDefinition('options');
    $this->assertSame('map', $options->getDataType());
    $this->assertFalse($options->isRequired());
    $this->assertSame('string', $definition->getInputDefinition('name')->getDataType());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.rename');
    $tool->setInputValue('name', 'todo');
    $tool->setInputValue('options', ['suffix' => '-done']);
    $tool->execute();
    $this->assertSame('todo-done', $tool->getOutputValue('result'));
  }

  /**
   * An entity parameter without #[ToolEntityInput] fails discovery loudly.
   */
  public function testEntityParameterWithoutOpIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('Parameter $account of Drupal\\tool_test\\Method\\EntityWithoutOpFixture::inspect() takes an entity and must carry #[ToolEntityInput(op: ...)]');
    $builder->build(['fixture' => EntityWithoutOpFixture::class]);
  }

  /**
   * An entity inside an array shape fails discovery, so it is never unchecked.
   */
  public function testEntityInShapeIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('Parameter $targets of Drupal\\tool_test\\Method\\EntityInShapeFixture::names() holds an entity inside a map or array shape');
    $builder->build(['fixture' => EntityInShapeFixture::class]);
  }

  /**
   * A ToolEntityInput on a non-entity parameter fails discovery loudly.
   */
  public function testEntityInputOnScalarIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('carries #[ToolEntityInput] but its input type "string" is not an entity');
    $builder->build(['fixture' => EntityInputOnScalarFixture::class]);
  }

  /**
   * A single #[ToolOutput] renames the inferred output and keeps its type.
   */
  public function testSingleToolOutputRefinesInferredOutput(): void {
    $definition = $this->toolManager->getDefinition('notebook_count');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertSame('count', $definition->getOutputName());
    $this->assertFalse($definition->returnsOutputMap());
    $count = $definition->getOutputDefinition('count');
    $this->assertSame('integer', $count->getDataType());
    $this->assertSame('The number of notes.', (string) $count->getDescription());
  }

  /**
   * With several outputs each one must say its type.
   */
  public function testUntypedOutputIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The output "last" of Drupal\\tool_test\\Method\\UntypedOutputsFixture::split() needs a data_type or a definition');
    $builder->build(['fixture' => UntypedOutputsFixture::class]);
  }

  /**
   * A documented return shape becomes one typed output per key.
   */
  public function testReturnShapeBecomesOutputMap(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.summary');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertTrue($definition->returnsOutputMap());
    $outputs = $definition->getOutputDefinitions();
    $this->assertSame(['name', 'count', 'tags'], array_keys($outputs));
    $this->assertSame('string', $outputs['name']->getDataType());
    $this->assertSame('integer', $outputs['count']->getDataType());
    $this->assertTrue($outputs['count']->isRequired());
    $this->assertInstanceOf(ListOutputDefinition::class, $outputs['tags']);
    $this->assertSame('string', $outputs['tags']->getItemDefinition()->getDataType());
    $this->assertFalse($outputs['tags']->isRequired(), 'A "key?:" entry is an optional output.');

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.summary');
    $tool->setInputValue('name', 'todo');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(['name' => 'todo', 'count' => 4, 'tags' => ['note']], $tool->getOutputValues());
  }

  /**
   * A #[ToolInput] on the method, rather than a parameter, fails discovery.
   */
  public function testToolInputOnMethodIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('#[ToolInput] on ' . InputOnMethodFixture::class . '::greet() describes no parameter. Put it on the parameter it refines.');
    $builder->build(['fixture' => InputOnMethodFixture::class]);
  }

  /**
   * A #[ToolOutput] naming a key of the return shape refines that key.
   */
  public function testToolOutputRefinesShapeKey(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.search');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertTrue($definition->returnsOutputMap(), 'The shape is still the output map.');
    $outputs = $definition->getOutputDefinitions();
    $this->assertSame(['total', 'summary', 'results'], array_keys($outputs), 'Every key of the shape, in its order.');
    $this->assertSame('integer', $outputs['total']->getDataType());
    $this->assertTrue($outputs['total']->isRequired());
    $this->assertSame('How many images matched, before paging.', (string) $outputs['total']->getDescription());
    $this->assertFalse($outputs['summary']->isRequired());
    $this->assertInstanceOf(ListOutputDefinition::class, $outputs['results']);
    $this->assertTrue($outputs['results']->isRequired());
    $results = $outputs['results']->getItemDefinition();
    $this->assertInstanceOf(MapOutputDefinition::class, $results);
    $this->assertSame(['title', 'url'], array_keys($results->getPropertyDefinitions()), 'The members list applies to the key it refines.');
    $this->assertSame(['results' => ['title', 'url']], $definition->getSignature()->outputMembers);

    Image::$expensiveCalls = 0;
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.search');
    $tool->setInputValue('word', 'sun');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(2, $tool->getOutputValue('total'));
    $this->assertSame([
      ['title' => 'Sunrise', 'url' => 'https://example.com/sunrise'],
      ['title' => 'Sunset', 'url' => 'https://example.com/sunset'],
    ], $tool->getOutputValue('results'));
    $this->assertSame(0, Image::$expensiveCalls, 'A getter outside the allowlist never runs.');
    $this->assertCount(0, $tool->validateOutputs());
  }

  /**
   * With a documented shape, a #[ToolOutput] must name one of its keys.
   */
  public function testToolOutputMustNameShapeKey(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('#[ToolOutput(name: "count")] on ' . UnknownShapeKeyFixture::class . '::count() names no key of the documented return shape, which has total, results.');
    $builder->build(['fixture' => UnknownShapeKeyFixture::class]);
  }

  /**
   * A members list on an output with no members to select fails discovery.
   */
  public function testMembersOnScalarOutputIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The members of #[ToolOutput(name: "titles")] on ' . MembersOnScalarFixture::class . '::titles() (tool "fixture.titles") have nothing to select from: the output is not a value object or a list of them.');
    $builder->build(['fixture' => MembersOnScalarFixture::class]);
  }

  /**
   * A list of shapes with one #[ToolOutput] is a list of map outputs.
   */
  public function testListOfShapesIsListOfMapsOutput(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.albums');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertFalse($definition->returnsOutputMap());
    $albums = $definition->getOutputDefinition('albums');
    $this->assertInstanceOf(ListOutputDefinition::class, $albums);
    $this->assertTrue($albums->isRequired());
    $this->assertSame('The albums, newest first.', (string) $albums->getDescription());
    $this->assertInstanceOf(MapOutputDefinition::class, $albums->getItemDefinition());
    $properties = $albums->getItemDefinition()->getPropertyDefinitions();
    $this->assertSame(['title', 'year', 'cover'], array_keys($properties));
    $this->assertSame('integer', $properties['year']->getDataType());
    $cover = $properties['cover'];
    $this->assertInstanceOf(MapOutputDefinition::class, $cover);
    $this->assertFalse($cover->isRequired());
    $this->assertSame('string', $cover->getPropertyDefinition('url')->getDataType());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.albums');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertCount(2, $tool->getOutputValue('albums'));
    $this->assertCount(0, $tool->validateOutputs(), 'The returned albums satisfy the advertised shape.');
  }

  /**
   * An array<int, V> inside a return shape publishes V, not an empty object.
   */
  public function testIntegerKeyedArrayInShapeIsList(): void {
    $definition = $this->createBuilder()->build(['fixture' => IntegerKeyedShapeFixture::class])['fixture.search'];
    $results = $definition->getOutputDefinition('results');
    $this->assertInstanceOf(ListOutputDefinition::class, $results);
    $this->assertInstanceOf(MapOutputDefinition::class, $results->getItemDefinition());

    $schema = $this->container->get('serializer')->normalize($results, 'json_schema');
    $this->assertSame('array', $schema['type']);
    $this->assertSame(['title', 'url'], array_keys($schema['items']['properties']));
  }

  /**
   * A documented parameter shape, wrapped across lines, is a map input.
   */
  public function testParameterShapeBecomesMapInput(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.configure');
    $options = $definition->getInputDefinition('options');
    $this->assertInstanceOf(MapInputDefinition::class, $options);
    $this->assertTrue($options->isRequired());
    $this->assertSame('The options to apply.', (string) $options->getDescription());
    $properties = $options->getPropertyDefinitions();
    $this->assertSame(['verbose', 'limit', 'labels'], array_keys($properties));
    $this->assertSame('boolean', $properties['verbose']->getDataType());
    $this->assertFalse($properties['verbose']->isRequired());
    $this->assertInstanceOf(ListInputDefinition::class, $properties['labels']);

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.configure');
    $tool->setInputValue('options', ['verbose' => TRUE, 'labels' => ['a']]);
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertSame('verbose,labels', $tool->getOutputValue('result'));
  }

  /**
   * A class-level #[ToolMethod] makes an invokable service the tool itself.
   */
  public function testInvokableServiceBecomesTool(): void {
    $definition = $this->toolManager->getDefinition('tool_test.album_lister');
    $this->assertInstanceOf(MethodToolDefinition::class, $definition);
    $this->assertSame('__invoke', $definition->getMethod());
    $this->assertSame('Album lister', (string) $definition->getLabel());
    $this->assertSame('Lists albums from a year.', (string) $definition->getDescription());
    $this->assertFalse($definition->getInputDefinition('year')->isRequired());
    $albums = $definition->getOutputDefinition('albums');
    $this->assertInstanceOf(ListOutputDefinition::class, $albums);
    $this->assertInstanceOf(MapOutputDefinition::class, $albums->getItemDefinition());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.album_lister');
    $tool->setInputValue('year', 2025);
    $tool->execute();
    $this->assertSame([['title' => 'Winter', 'year' => 2025]], $tool->getOutputValue('albums'));
  }

  /**
   * A fluent method publishes no output.
   */
  public function testFluentReturnHasNoOutput(): void {
    $builder = $this->createBuilder();
    $definitions = $builder->build(['fixture' => FluentFixture::class]);

    $this->assertSame(['fixture.fluent_static', 'fixture.fluent_self', 'fixture.fluent_named'], array_keys($definitions));
    foreach ($definitions as $id => $definition) {
      $this->assertSame([], $definition->getOutputDefinitions(), "$id publishes nothing.");
    }
  }

  /**
   * A return type that names no single class fails discovery for that tool.
   */
  public function testAmbiguousObjectReturnIsRejected(): void {
    $logger = new TestLogger();
    $builder = $this->createBuilder($logger);
    $definitions = $builder->build(['fixture' => AmbiguousReturnFixture::class]);

    $this->assertSame(['fixture.typed_union_return'], array_keys($definitions), 'A data_type makes any return type describable.');
    $messages = array_map(static fn(array $record): string => (string) $record['context']['@message'], $logger->records);
    $this->assertSame([
      AmbiguousReturnFixture::class . '::anyObject() returns object, which does not name one class to describe. Declare #[ToolOutput(data_type: ...)] or a complete definition, or return a single class.',
      AmbiguousReturnFixture::class . '::either() returns ArrayObject|SplObjectStorage, which does not name one class to describe. Declare #[ToolOutput(data_type: ...)] or a complete definition, or return a single class.',
      AmbiguousReturnFixture::class . '::chain() carries #[ToolOutput] but returns the object it was called on, which has nothing to publish. Remove the attribute or declare a data_type.',
    ], $messages);
  }

  /**
   * A self reference through a shape or a nested list stops the recursion.
   */
  public function testValueObjectSelfReferenceThroughDocType(): void {
    $builder = $this->createBuilder();
    $definitions = $builder->build(['fixture' => TreeNodeFixture::class]);

    $result = $definitions['fixture.root']->getOutputDefinition('result');
    $this->assertInstanceOf(MapOutputDefinition::class, $result);
    $properties = $result->getPropertyDefinitions();
    $wrapped = $properties['wrapped'];
    $this->assertInstanceOf(MapOutputDefinition::class, $wrapped);
    $this->assertSame('any', $wrapped->getPropertyDefinitions()['child']->getDataType());
    $grid = $properties['grid'];
    $this->assertInstanceOf(ListOutputDefinition::class, $grid);
    $row = $grid->getItemDefinition();
    $this->assertInstanceOf(ListOutputDefinition::class, $row);
    $this->assertSame('any', $row->getItemDefinition()->getDataType());
  }

  /**
   * A value object return is described by its members and published as a map.
   */
  public function testValueObjectOutput(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.featured_album');
    $album = $definition->getOutputDefinition('album');
    $this->assertInstanceOf(MapOutputDefinition::class, $album);
    $this->assertSame('The featured album.', (string) $album->getDescription());

    $properties = $album->getPropertyDefinitions();
    $this->assertSame(['title', 'year', 'images', 'parent', 'updated'], array_keys($properties));
    $this->assertSame('string', $properties['title']->getDataType());
    $this->assertSame('datetime_iso8601', $properties['updated']->getDataType());
    $this->assertSame([], $properties['updated']->getConstraint('DateTime'), 'A DateTime member is published as RFC 3339 and described as date-time.');
    $this->assertSame('The album title.', (string) $properties['title']->getDescription());
    $this->assertSame('integer', $properties['year']->getDataType());
    $this->assertSame('any', $properties['parent']->getDataType(), 'A self reference stops the recursion.');
    $this->assertTrue($properties['parent']->isRequired(), 'A nullable member is always present (#3583043).');
    $this->assertTrue($properties['parent']->isNullable());

    $images = $properties['images'];
    $this->assertInstanceOf(ListOutputDefinition::class, $images);
    $this->assertTrue($images->isRequired(), 'A non-nullable array property is required, and the schema lists it so.');
    $this->assertSame('The images, in display order.', (string) $images->getDescription());
    $this->assertInstanceOf(MapOutputDefinition::class, $images->getItemDefinition());
    $image = $images->getItemDefinition()->getPropertyDefinitions();
    // Marked getters become members. isLandscape() is unmarked.
    // withTitle() and toArray() never qualify as getters.
    $this->assertSame(['title', 'url', 'caption', 'date', 'credit', 'has_caption', 'width', 'expensive'], array_keys($image));
    $this->assertSame('uri', $image['url']->getDataType());
    $this->assertStringStartsWith("The image's own page.", (string) $image['url']->getDescription());
    $this->assertTrue($image['caption']->isRequired(), 'A nullable member is always present and may be null.');
    $this->assertTrue($image['caption']->isNullable());
    $this->assertFalse($image['credit']->isRequired(), 'A member marked omit_when_null is optional and never null.');
    $this->assertFalse($image['credit']->isNullable());
    $this->assertSame('boolean', $image['has_caption']->getDataType());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.featured_album');
    $tool->setInputValue('name', 'Summer');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $value = $tool->getOutputValue('album');
    $this->assertSame('Summer', $value['title']);
    $this->assertSame(2026, $value['year']);
    $this->assertSame([
      [
        'title' => 'Sunrise',
        'url' => 'https://example.com/sunrise',
        'caption' => 'Taken at dawn.',
        'date' => NULL,
        'has_caption' => TRUE,
        'width' => 4,
        'expensive' => 'expensive',
      ],
      [
        'title' => 'Sunset',
        'url' => 'https://example.com/sunset',
        'caption' => NULL,
        'date' => NULL,
        'has_caption' => FALSE,
        'width' => 0,
        'expensive' => 'expensive',
      ],
    ], $value['images']);
    $this->assertArrayNotHasKey('credit', $value['images'][0], 'A member marked omit_when_null on the class is left out when NULL, nested or not.');
    $this->assertSame('Archive', $value['parent']['title'], 'The self-referencing member is still published, typed as any.');
    $this->assertCount(0, $tool->validateOutputs(), 'The published array satisfies the advertised shape.');
  }

  /**
   * A config entity parameter is an entity input of its entity type.
   */
  public function testConfigEntityInput(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.describe_role');
    $this->assertSame('entity:user_role', $definition->getInputDefinition('role')->getDataType());

    $this->setUpCurrentUser([], ['administer permissions', 'access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.describe_role');
    $tool->setInputValue('role', Role::load(RoleInterface::AUTHENTICATED_ID));
    $access = $tool->access(NULL, TRUE);
    $this->assertTrue($access->isAllowed(), $access instanceof AccessResultReasonInterface ? (string) $access->getReason() : 'denied');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame('Authenticated user', $tool->getOutputValue('result'));
  }

  /**
   * A list of config entities is a list output of their entity type.
   */
  public function testConfigEntityListOutput(): void {
    $output = $this->toolManager->getDefinition('tool_test.notebook.roles')->getOutputDefinition('roles');
    $this->assertInstanceOf(ListOutputDefinition::class, $output);
    $this->assertSame('entity:user_role', $output->getItemDefinition()->getDataType());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.roles');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $roles = $tool->getOutputValue('roles');
    $this->assertContainsOnlyInstancesOf(RoleInterface::class, $roles);
    $this->assertContains(RoleInterface::AUTHENTICATED_ID, array_map(static fn (RoleInterface $role): string => (string) $role->id(), $roles));
  }

  /**
   * A config name on an output describes it from the config schema.
   */
  public function testConfigOutputFromSchema(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.settings');
    $settings = $definition->getOutputDefinition('settings');
    $this->assertInstanceOf(MapOutputDefinition::class, $settings);
    $this->assertSame('Tool test settings fixture', (string) $settings->getLabel());
    $properties = $settings->getPropertyDefinitions();
    $this->assertSame(['title', 'limit', 'tags'], array_keys($properties));
    $this->assertSame('string', $properties['title']->getDataType());
    $this->assertSame('Title', (string) $properties['title']->getLabel());
    $this->assertSame('integer', $properties['limit']->getDataType());
    $this->assertSame('list', $properties['tags']->getDataType());

    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.settings');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame([], $tool->getOutputValue('settings'), 'A PHP caller reads the empty config as an empty array.');
    $this->assertSame('{}', json_encode($tool->getFormattedResult()->getContextValues()['settings']), 'On the wire an empty map is an object, as its schema says.');

    $this->config('tool_test.settings_fixture')->set('title', 'Notebook')->set('limit', 3)->set('tags', ['a'])->save();
    $tool = $this->toolManager->createInstance('tool_test.notebook.settings');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(['title' => 'Notebook', 'limit' => 3, 'tags' => ['a']], $tool->getOutputValue('settings'));
    $this->assertCount(0, $tool->validateOutputs(), 'The config values satisfy their own schema.');
  }

  /**
   * A config name on an input validates the values against the schema.
   */
  public function testConfigInputFromSchema(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.update_settings');
    $values = $definition->getInputDefinition('values');
    $this->assertInstanceOf(MapInputDefinition::class, $values);
    $this->assertSame('integer', $values->getPropertyDefinition('limit')->getDataType());

    $this->setUpCurrentUser([], ['administer site configuration']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.update_settings');
    $tool->setInputValue('values', ['title' => 'Renamed', 'limit' => 5]);
    $this->assertTrue($tool->access());
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame(['title', 'limit'], $tool->getOutputValue('changed'));
    $this->assertSame(5, $this->config('tool_test.settings_fixture')->get('limit'));

    $tool = $this->toolManager->createInstance('tool_test.notebook.update_settings');
    $tool->setInputValue('values', ['limit' => 'many']);
    $this->assertFalse($tool->access(), 'A value the schema rejects fails validation.');
  }

  /**
   * A config name without a schema fails discovery loudly.
   */
  public function testUnknownConfigIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('names the config "tool_test.no_such_config", which has no config schema');
    $builder->build(['fixture' => UnknownConfigFixture::class]);
  }

  /**
   * An output allowlist picks members at the call site and refines them.
   */
  public function testOutputMembersAllowlist(): void {
    $definition = $this->toolManager->getDefinition('tool_test.notebook.covers');
    $this->assertSame(['covers' => ['title', 'caption', 'url', 'date', 'credit']], $definition->getSignature()->outputMembers);
    $this->assertSame(['covers' => ['caption']], $definition->getSignature()->omittedWhenNull);
    $covers = $definition->getOutputDefinition('covers');
    $this->assertInstanceOf(ListOutputDefinition::class, $covers);
    $this->assertInstanceOf(MapOutputDefinition::class, $covers->getItemDefinition());
    $properties = $covers->getItemDefinition()->getPropertyDefinitions();
    $this->assertSame(['title', 'caption', 'url', 'date', 'credit'], array_keys($properties), 'Only the listed members, in order.');
    $this->assertSame('timestamp', $properties['date']->getDataType());
    $this->assertTrue($properties['date']->isRequired(), 'A data_type refinement keeps the nullability of the getter: present and nullable.');
    $this->assertTrue($properties['date']->isNullable());
    $this->assertSame('Where the image lives.', (string) $properties['url']->getDescription(), 'The call site refined the description.');
    $this->assertSame('uri', $properties['url']->getDataType(), 'The class attribute still applies where the call site is silent.');
    $this->assertSame(['type' => 'text/html'], $properties['caption']->getConstraint('MediaType'));

    Image::$expensiveCalls = 0;
    $this->setUpCurrentUser([], ['access content']);
    $tool = $this->toolManager->createInstance('tool_test.notebook.covers');
    $tool->execute();
    $this->assertTrue($tool->getResultStatus(), (string) $tool->getResultMessage());
    $this->assertSame([
      [
        'title' => 'Sunrise',
        'caption' => '<em>Dawn</em>',
        'url' => 'https://example.com/sunrise',
        'date' => 1785606907,
        'credit' => 'Ansel',
      ],
      ['title' => 'Sunset', 'url' => 'https://example.com/sunset', 'date' => NULL],
    ], $tool->getOutputValue('covers'), 'A NULL caption is omitted by the call site, a NULL credit by the class, and a NULL date is published.');
    $this->assertSame(0, Image::$expensiveCalls, 'A getter outside the allowlist never runs.');
    $this->assertCount(0, $tool->validateOutputs());
  }

  /**
   * A member that can never be NULL cannot be marked omit_when_null.
   */
  public function testOmitWhenNullNeedsNullableMember(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The member name of Drupal\\tool_test\\Method\\Badge is marked omit_when_null, but its type does not allow NULL, so there is never anything to omit.');
    $builder->build(['fixture' => OmitOnRequiredFixture::class]);
  }

  /**
   * Media types reach the schema; a member without text gets no description.
   */
  public function testMediaTypeAndDescriptionInSchema(): void {
    $serializer = $this->container->get('tool.definition_serializer');

    $tool = $this->toolManager->createInstance('tool_test.notebook.covers');
    $schema = $serializer->normalizeOutputDefinitions($tool)['covers'];
    $this->assertSame('text/html', $schema['items']['properties']['caption']['contentMediaType']);
    $this->assertArrayNotHasKey('contentMediaType', $schema['items']['properties']['title']);
    $this->assertSame('uri', $schema['items']['properties']['url']['format'], 'The uri data type is published as the uri format, as Canvas does.');

    $tool = $this->toolManager->createInstance('tool_test.notebook.add_note');
    $schema = $serializer->normalizeInputSchema($tool);
    $this->assertSame('text/markdown', $schema['properties']['body']['contentMediaType']);

    $tool = $this->toolManager->createInstance('tool_test.notebook.featured_album');
    $image = $serializer->normalizeOutputDefinitions($tool)['album']['properties']['images']['items']['properties'];
    $this->assertSame('Width', $image['width']['title']);
    $this->assertArrayNotHasKey('description', $image['width'], 'No docblock means no description, not the title repeated.');
    $this->assertSame('Gets the title.', $image['title']['description']);
  }

  /**
   * Member examples reach the schema, from the class or the call site.
   */
  public function testMemberExamplesInSchema(): void {
    $tool = $this->toolManager->createInstance('tool_test.notebook.covers');
    $image = $this->container->get('tool.definition_serializer')->normalizeOutputDefinitions($tool)['covers']['items']['properties'];
    $this->assertSame(['Sunrise over the lake'], $image['title']['examples']);
    $this->assertSame(['https://example.com/photos/sunrise'], $image['url']['examples'], 'The call site adds an example the class does not declare.');
    $this->assertArrayNotHasKey('examples', $image['caption']);
  }

  /**
   * Output examples reach the schema, on the items of a list output.
   */
  public function testOutputExamplesInSchema(): void {
    $serializer = $this->container->get('tool.definition_serializer');

    $tool = $this->toolManager->createInstance('tool_test.notebook.find_notes');
    $names = $serializer->normalizeOutputDefinitions($tool)['names'];
    $this->assertSame(['groceries'], $names['items']['examples']);
    $this->assertArrayNotHasKey('examples', $names);

    $tool = $this->toolManager->createInstance('tool_test.notebook.search');
    $outputs = $serializer->normalizeOutputDefinitions($tool);
    $this->assertSame([2], $outputs['total']['examples'], 'A key of a documented return shape takes an example.');
    $this->assertArrayNotHasKey('examples', $outputs['results']);
  }

  /**
   * An allowlisted member the class does not have fails discovery loudly.
   */
  public function testUnknownMemberIsRejected(): void {
    $builder = $this->createBuilder();
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('The members of #[ToolOutput] on ' . UnknownMemberFixture::class . '::list() (tool "fixture.list") do not match the class: ' . Image::class . ' has no member "nope"');
    $builder->build(['fixture' => UnknownMemberFixture::class]);
  }

}
