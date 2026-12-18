<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Method;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\entity_test_bundle_class\Entity\EntityTestBundleClass;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\Method\MethodToolDefinitionBuilder;
use Drupal\tool\Tool\Method\TypedMethodDescriber;
use Drupal\tool_test\Method\EntityTestBundleClassFixture;
use Drupal\tool_test\Method\PublishedEntityFixture;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests a bundle class parameter accepts only the bundles of that class.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class BundleClassInputTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'entity_test',
    'entity_test_bundle_class',
    'tool',
    'tool_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // entity_test_bundle_class registers its class for this bundle once the
    // bundle exists, on Drupal 10 and 11 alike. These are the steps of core's
    // EntityTestHelper::createBundle(), which only exists since 11.2, where
    // the entity_test_create_bundle() it replaced is deprecated; neither name
    // works on both majors.
    $state = $this->container->get('state');
    $bundles = $state->get('entity_test.bundles', ['entity_test' => ['label' => 'Entity Test Bundle']]);
    $bundles += ['bundle_class' => ['label' => 'Bundle class']];
    $state->set('entity_test.bundles', $bundles);
    $this->container->get('entity_bundle.listener')->onBundleCreate('bundle_class', 'entity_test');
  }

  /**
   * A bundle class parameter is its entity type limited to its bundles.
   *
   * An entity of another bundle is not an instance of the class, so it must
   * fail validation instead of reaching the method as a TypeError.
   */
  public function testBundleClassLimitsTheBundle(): void {
    $builder = new MethodToolDefinitionBuilder(new TypedMethodDescriber($this->container->get('entity_type.manager'), $this->container->get('config.typed'), $this->container->get('entity_type.bundle.info')));
    $input = $builder->build(['fixture' => EntityTestBundleClassFixture::class])['fixture.rename_bundle_class']->getInputDefinition('entity');
    $this->assertSame('entity:entity_test', $input->getDataType());
    $this->assertSame(['bundle' => ['bundle_class']], $input->getConstraint('Bundle'));
  }

  /**
   * An interface several entity types implement accepts any entity.
   *
   * The generic entity type keeps an entity of every one of them valid.
   */
  public function testInterfaceOfSeveralEntityTypes(): void {
    $builder = new MethodToolDefinitionBuilder(new TypedMethodDescriber($this->container->get('entity_type.manager'), $this->container->get('config.typed'), $this->container->get('entity_type.bundle.info')));
    $input = $builder->build(['fixture' => PublishedEntityFixture::class])['fixture.unpublish']->getInputDefinition('entity');
    $this->assertSame('entity', $input->getDataType());
    $this->assertNull($input->getConstraint('Bundle'));
  }

  /**
   * A bundle class of bundles of two entity types fails discovery.
   *
   * One input can check one entity type's bundles, so falling back to the
   * generic entity type would accept entities the method cannot take.
   */
  public function testBundleClassOfSeveralEntityTypesIsRejected(): void {
    $bundle_info = $this->createMock(EntityTypeBundleInfoInterface::class);
    $bundle = ['bundle_class' => ['label' => 'Bundle class', 'class' => EntityTestBundleClass::class]];
    $bundle_info->method('getAllBundleInfo')->willReturn([
      'entity_test' => $bundle,
      'entity_test_mul' => $bundle,
    ]);
    $builder = new MethodToolDefinitionBuilder(new TypedMethodDescriber($this->container->get('entity_type.manager'), $this->container->get('config.typed'), $bundle_info));

    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage('is the bundle class of bundles of several entity types (entity_test, entity_test_mul), which one input cannot check.');
    $builder->build(['fixture' => EntityTestBundleClassFixture::class]);
  }

}
