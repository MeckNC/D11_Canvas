<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Method;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Attribute\ToolProperty;
use Drupal\tool\Tool\Method\ValueObject;
use Drupal\tool\Tool\Method\ValueObjectDescriber;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Drupal\tool_test\Method\Album;
use Drupal\tool_test\Method\Badge;
use Drupal\tool_test\Method\ExportedDocument;
use Drupal\tool_test\Method\ExportRun;
use Drupal\tool_test\Method\Image;
use Drupal\tool_test\Method\UnmarkedSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests describing value objects without declaring or executing a tool.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ValueObjectDescriberTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * The public value object describer.
   */
  private ValueObjectDescriber $describer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->describer = $this->container->get('tool.value_object_describer');
  }

  /**
   * All marked getters are described without calling any of them.
   */
  public function testDescribesWholeObject(): void {
    $this->assertSame($this->describer, $this->container->get(ValueObjectDescriber::class));
    Image::$expensiveCalls = 0;
    $definition = $this->describer->describe(Image::class);
    $this->assertInstanceOf(MapOutputDefinition::class, $definition);
    $this->assertSame('Image', (string) $definition->getLabel());
    $schema = $this->container->get('serializer')->normalize($definition, 'json_schema');

    $this->assertSame('object', $schema['type']);
    $this->assertSame(['title', 'url', 'caption', 'date', 'credit', 'has_caption', 'width', 'expensive'], array_keys($schema['properties']));
    $this->assertSame('Gets the title.', $schema['properties']['title']['description']);
    $this->assertSame(['Sunrise over the lake'], $schema['properties']['title']['examples']);
    $this->assertSame('uri', $schema['properties']['url']['format']);
    $this->assertSame('text/html', $schema['properties']['caption']['contentMediaType']);
    $caption = $definition->getPropertyDefinition('caption');
    $this->assertInstanceOf(OutputDefinitionInterface::class, $caption);
    $this->assertTrue($caption->isNullable());
    $this->assertContains('caption', $schema['required']);
    $this->assertNotContains('credit', $schema['required']);
    $this->assertSame('string', $schema['properties']['credit']['type']);
    $this->assertSame(0, Image::$expensiveCalls);
  }

  /**
   * Nested properties have the same schema as an actual tool output.
   */
  public function testMatchesToolOutput(): void {
    $definition = $this->describer->describe(Album::class);
    $tool_definition = $this->container->get('plugin.manager.tool')->getDefinition('tool_test.notebook.featured_album')->getOutputDefinition('album');
    $serializer = $this->container->get('serializer');
    $schema = $serializer->normalize($definition, 'json_schema');
    $tool_schema = $serializer->normalize($tool_definition, 'json_schema');

    $this->assertSame($tool_schema['properties'], $schema['properties']);
    $this->assertSame($tool_schema['required'], $schema['required']);
    $this->assertInstanceOf(MapOutputDefinition::class, $definition);
    $this->assertSame('any', $definition->getPropertyDefinition('parent')->getDataType(), 'Self references stop the recursion.');
  }

  /**
   * Selected members keep their order and match the normalized value.
   */
  public function testSelectsMembers(): void {
    $members = ['url', 'title'];
    $definition = $this->describer->describe('\\' . Image::class, $members);
    $schema = $this->container->get('serializer')->normalize($definition, 'json_schema');
    $this->assertSame($members, array_keys($schema['properties']));
    $this->assertSame($members, $schema['required']);
    $value = ValueObject::normalize(new Image('Sunrise', 'https://example.com/sunrise'), only: $members);
    $this->assertSame(['url' => 'https://example.com/sunrise', 'title' => 'Sunrise'], $value);
  }

  /**
   * Call-site refinements produce the same schema as a tool's members list.
   */
  public function testRefinesMembers(): void {
    $definition = $this->describer->describe(Image::class, [
      'title',
      new ToolProperty(name: 'caption', omit_when_null: TRUE),
      new ToolProperty(name: 'url', description: 'Where the image lives.', example: 'https://example.com/photos/sunrise'),
      'date',
      'credit',
    ]);
    $covers = $this->container->get('plugin.manager.tool')->getDefinition('tool_test.notebook.covers')->getOutputDefinition('covers');
    $serializer = $this->container->get('serializer');
    $schema = $serializer->normalize($definition, 'json_schema');
    $tool_schema = $serializer->normalize($covers, 'json_schema')['items'];
    $this->assertSame($tool_schema['properties'], $schema['properties']);
    $this->assertSame($tool_schema['required'], $schema['required']);
  }

  /**
   * Nested selections describe unannotated objects and lists of objects.
   */
  public function testSelectsNestedMembers(): void {
    $members = ['langcode', 'documents' => ['uri', 'problems']];
    $definition = $this->describer->describe(ExportRun::class, $members);
    $serializer = $this->container->get('serializer');
    $schema = $serializer->normalize($definition, 'json_schema');
    $this->assertSame(['langcode', 'documents'], array_keys($schema['properties']));
    $documents = $schema['properties']['documents'];
    $this->assertSame('array', $documents['type']);
    $this->assertSame(['uri', 'problems'], array_keys($documents['items']['properties']));
    $this->assertSame('What the post-write check found wrong with the file.', $documents['items']['properties']['problems']['description']);

    $tool_definition = $this->container->get('plugin.manager.tool')->getDefinition('tool_test.notebook.export')->getOutputDefinition('run');
    $this->assertSame($serializer->normalize($tool_definition, 'json_schema')['properties'], $schema['properties']);
    $run = new ExportRun('nl', [new ExportedDocument('public://nl.po', [], 'abc')], '/tmp/export');
    $this->assertSame(['langcode' => 'nl', 'documents' => [['uri' => 'public://nl.po', 'problems' => []]]], ValueObject::normalize($run, only: $members));
  }

  /**
   * Explicit selection can expose public state that has no attributes.
   */
  public function testSelectsUnmarkedMembers(): void {
    $definition = $this->describer->describe(UnmarkedSession::class, ['token']);
    $schema = $this->container->get('serializer')->normalize($definition, 'json_schema');
    $this->assertSame(['token'], array_keys($schema['properties']));
    $this->assertSame('string', $schema['properties']['token']['type']);

    $definition = $this->describer->describe(Image::class, ['landscape']);
    $schema = $this->container->get('serializer')->normalize($definition, 'json_schema');
    $this->assertSame(['landscape'], array_keys($schema['properties']));
    $this->assertSame('boolean', $schema['properties']['landscape']['type']);
  }

  /**
   * Invalid requests name the class without inventing a tool context.
   *
   * @param string $class
   *   The class to describe.
   * @param array $members
   *   The requested members.
   * @param string $message
   *   The relevant error detail.
   *
   * @dataProvider invalidObjectProvider
   */
  #[DataProvider('invalidObjectProvider')]
  public function testRejectsInvalidObjects(string $class, array $members, string $message): void {
    try {
      $this->describer->describe($class, $members);
      $this->fail('An invalid value object request must throw.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertStringContainsString($class, $e->getMessage());
      $this->assertStringContainsString($message, $e->getMessage());
      $this->assertStringNotContainsString('(tool ', $e->getMessage());
      $this->assertStringNotContainsString('#[ToolOutput]', $e->getMessage());
    }
  }

  /**
   * Provides unsupported classes and invalid member selections.
   *
   * @return iterable<string, array{string, array, string}>
   *   The class, selection, and expected error detail.
   */
  public static function invalidObjectProvider(): iterable {
    yield 'unmarked class' => [UnmarkedSession::class, [], 'no member marked #[ToolProperty]'];
    yield 'unknown class' => ['Drupal\\tool_test\\MissingValueObject', [], 'not a value object'];
    yield 'opaque class' => [\DateTimeImmutable::class, [], 'not a value object'];
    yield 'opaque class with selection' => [\DateTimeImmutable::class, ['timezone'], 'not a value object'];
    yield 'unknown member' => [Image::class, ['missing'], 'has no member "missing"'];
    yield 'invalid entry' => [Image::class, [42], 'Each entry of a members list'];
    yield 'empty nested selection' => [Image::class, ['caption' => []], 'non-empty list'];
    yield 'unnamed refinement' => [
      Image::class,
      [new ToolProperty(description: 'Caption')],
      'whose name says which member',
    ];
    yield 'nested selection on scalar' => [Image::class, ['caption' => ['text']], 'does not hold a value object'];
    yield 'unknown nested member' => [Album::class, ['images' => ['missing']], 'has no member "missing"'];
    yield 'invalid nested omission' => [
      Album::class,
      ['images' => [new ToolProperty(name: 'caption', omit_when_null: TRUE)]],
      'sets omit_when_null on the nested member caption',
    ];
    yield 'invalid class attribute' => [Badge::class, [], 'its type does not allow NULL'];
  }

}
