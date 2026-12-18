<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\TypedData\InputDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\Constraints\Choice;

/**
 * Tests a Choice constraint object whose choices come from a callback.
 *
 * Code that adds constraints in hook_tool_info_alter() can pass a Choice
 * object instead of an options array.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ChoiceConstraintObjectTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'serialization',
    'system',
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The constraint names a Choice object can be declared under.
   */
  public static function constraintNameProvider(): \Generator {
    yield 'Choice' => ['Choice'];
    yield 'AllowedValues' => ['AllowedValues'];
  }

  /**
   * Tests that the schema lists the choices the callback returns.
   *
   * @dataProvider constraintNameProvider
   */
  #[DataProvider('constraintNameProvider')]
  public function testSchemaListsCallbackChoices(string $constraint_name): void {
    $schema = $this->container->get('serializer')->normalize($this->genreDefinition($constraint_name), 'json_schema');
    $this->assertSame(['Jazz', 'Rock'], $schema['enum']);
  }

  /**
   * Tests that a near-miss snaps onto a choice the callback returns.
   *
   * @dataProvider constraintNameProvider
   */
  #[DataProvider('constraintNameProvider')]
  public function testNearMissSnapsToCallbackChoice(string $constraint_name): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('no_requirements_tool');
    $event = new ToolInputTransformEvent('genre', ' jazz ', $tool, NULL, $this->genreDefinition($constraint_name));
    $this->container->get('event_dispatcher')->dispatch($event);
    $this->assertSame('Jazz', $event->getValue());
  }

  /**
   * The genres an album can be tagged with.
   *
   * @return list<string>
   *   The genres.
   */
  public static function genres(): array {
    return ['Jazz', 'Rock'];
  }

  /**
   * Builds a genre input with a Choice object under the given name.
   */
  private function genreDefinition(string $constraint_name): InputDefinition {
    return new InputDefinition('string', 'Genre', 'The album genre.', TRUE, NULL, [
      $constraint_name => new Choice(callback: [self::class, 'genres']),
    ]);
  }

}
