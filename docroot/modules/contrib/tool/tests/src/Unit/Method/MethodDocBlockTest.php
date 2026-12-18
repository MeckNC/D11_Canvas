<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Method;

use Drupal\tool\Tool\Method\MethodDocBlock;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests reading method docblocks.
 *
 * @group tool
 */
#[Group('tool')]
final class MethodDocBlockTest extends TestCase {

  /**
   * Summary, param types and text, and return type and text are read.
   */
  public function testParsesTagsAndSummary(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'documented'));
    $this->assertSame('Does the thing.', $doc->summary, 'The summary is the first paragraph only.');
    $this->assertSame(['name' => 'string', 'count' => 'int|null'], $doc->paramTypes);
    $this->assertSame('The name. Continued on the next line.', $doc->paramDescriptions['name']);
    $this->assertSame('How many.', $doc->paramDescriptions['count']);
    $this->assertSame('bool', $doc->returnType);
    $this->assertSame('Whether it worked.', $doc->returnDescription);
  }

  /**
   * A shape type with spaces, wrapped over lines, is read as one type.
   */
  public function testWrappedShapeType(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'shaped'));
    $this->assertSame('array{title: string, tags: string[]}', $doc->paramTypes['options']);
    $this->assertSame('The options.', $doc->paramDescriptions['options']);
    $this->assertSame('array{ok: bool, notes?: string}', $doc->returnType);
    $this->assertSame('The outcome.', $doc->returnDescription);
  }

  /**
   * A wrapped @var shape on a property is read as one type, with its text.
   */
  public function testWrappedVarShape(): void {
    $doc = MethodDocBlock::fromComment((string) (new \ReflectionProperty(DocBlockFixture::class, 'cover'))->getDocComment());
    $this->assertSame('array{url: string, alt?: string}', $doc->varType);
    $this->assertSame('The cover image.', $doc->varDescription);
    $this->assertSame('', $doc->summary);

    $doc = MethodDocBlock::fromComment((string) (new \ReflectionProperty(DocBlockFixture::class, 'summarized'))->getDocComment());
    $this->assertSame('string', $doc->varType);
    $this->assertSame('', $doc->varDescription);
    $this->assertSame('The summary stands in for the @var text.', $doc->summary);
  }

  /**
   * PHPStan's refining tags replace the plain tag's type, not its text.
   */
  public function testPhpstanTagsRefineTypes(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'refined'));
    $this->assertSame(['options' => 'array{limit: int, verbose?: bool}', 'name' => 'string'], $doc->paramTypes);
    $this->assertSame('The options.', $doc->paramDescriptions['options']);
    $this->assertSame('list<int>', $doc->returnType);
    $this->assertSame('The ids.', $doc->returnDescription);

    $doc = MethodDocBlock::fromComment((string) (new \ReflectionProperty(DocBlockFixture::class, 'refinedVar'))->getDocComment());
    $this->assertSame('non-empty-array<string>', $doc->varType);
    $this->assertSame('The tags.', $doc->varDescription);
  }

  /**
   * A refining tag discovery cannot read falls back to the plain tag's type.
   */
  public function testUnreadableRefinementFallsBack(): void {
    $doc = MethodDocBlock::fromComment(<<<'DOC'
/**
 * Counts.
 *
 * @param string $mode
 * @phpstan-param 'a<b' $mode
 * @param int[] $ids
 *   The ids.
 * @param int $limit
 *   The limit.
 * @param string $class
 *   The class.
 * @param \DateTimeImmutable[] $dates
 *   The dates.
 *
 * @return \Drupal\tool\ExecutableResult
 *   The result.
 *
 * @phpstan-param list<positive-int> $ids
 * @phpstan-param int<1, 100> $limit
 * @phpstan-param class-string<\Stringable> $class
 * @phpstan-param list<EventDate> $dates
 * @phpstan-return \Drupal\tool\ExecutableResult<array{count: int}>
 */
DOC);
    $this->assertSame([
      'mode' => 'string',
      'ids' => 'int[]',
      'limit' => 'int',
      'class' => 'string',
      'dates' => '\DateTimeImmutable[]',
    ], $doc->paramTypes);
    $this->assertSame('The ids.', $doc->paramDescriptions['ids']);
    $this->assertSame('\Drupal\tool\ExecutableResult<array{count: int}>', $doc->returnType);

    $doc = MethodDocBlock::fromComment("/**\n * Counts.\n *\n * @return \\Drupal\\tool\\ExecutableResult\n * @phpstan-return \\Drupal\\tool\\ExecutableResult<array{count: positive-int}>\n */");
    $this->assertSame('\Drupal\tool\ExecutableResult<array{count: positive-int}>', $doc->returnType, 'A T discovery cannot read stays, for the method describer to report.');

    $doc = MethodDocBlock::fromComment("/**\n * Counts.\n *\n * @return ExecutableResult\n * @phpstan-return ExecutableResult<array{count: int}>\n */");
    $this->assertSame('ExecutableResult<array{count: int}>', $doc->returnType, 'A short ExecutableResult name keeps the refinement.');

    $doc = MethodDocBlock::fromComment("/**\n * Labels.\n *\n * @return iterable<string>\n * @phpstan-return \\ArrayIterator<int, string>\n */");
    $this->assertSame('iterable<string>', $doc->returnType);

    $doc = MethodDocBlock::fromComment("/**\n * The count.\n *\n * @var int\n * @phpstan-var positive-int\n */");
    $this->assertSame('int', $doc->varType);
  }

  /**
   * An inheritdoc docblock borrows the interface's docblock.
   */
  public function testInheritDoc(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'inherited'));
    $this->assertSame('Documented on the interface.', $doc->summary);
    $this->assertSame('string', $doc->paramTypes['value']);
    $this->assertSame('int', $doc->returnType);
  }

  /**
   * Text under other tags stays out of the summary and descriptions.
   */
  public function testOtherTagsAreSkipped(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'throwing'));
    $this->assertSame('Finds notes.', $doc->summary);
    $this->assertSame(['limit' => 'int'], $doc->paramTypes, 'An untyped @param has no type.');
    $this->assertSame('Only search this one.', $doc->paramDescriptions['scope']);
    $this->assertSame('At most this many. Must be < 10.', $doc->paramDescriptions['limit']);
    $this->assertSame('string[]', $doc->returnType, 'A bracket in a description does not swallow the next tags.');
  }

  /**
   * PhpStorm's {@inheritDoc} spelling is followed too.
   */
  public function testInheritDocAnyCase(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'alsoInherited'));
    $this->assertSame('Also documented on the interface.', $doc->summary);
  }

  /**
   * A one-line docblock keeps its closing marker out of the summary.
   */
  public function testOneLineDocBlock(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'oneLine'));
    $this->assertSame('Says it all on one line.', $doc->summary);
  }

  /**
   * A method with no docblock anywhere yields empty parts.
   */
  public function testUndocumented(): void {
    $doc = MethodDocBlock::fromMethod(new \ReflectionMethod(DocBlockFixture::class, 'bare'));
    $this->assertSame('', $doc->summary);
    $this->assertSame([], $doc->paramTypes);
    $this->assertNull($doc->returnType);
  }

}

/**
 * A contract whose docblocks the fixture inherits.
 */
interface DocBlockFixtureInterface {

  /**
   * Documented on the interface.
   *
   * @param string $value
   *   The value.
   *
   * @return int
   *   The result.
   */
  public function inherited(string $value): int;

  /**
   * Also documented on the interface.
   */
  public function alsoInherited(): void;

}

/**
 * Methods with the docblock shapes the parser must handle.
 */
final class DocBlockFixture implements DocBlockFixtureInterface {

  // The @var-first docblocks are the subject of the tests, so the docblock
  // standard cannot apply to these properties.
  // phpcs:disable Drupal.Commenting.VariableComment
  // phpcs:disable Drupal.Commenting.DocComment

  /**
   * @var array{url: string,
   *   alt?: string}
   *   The cover image.
   */
  public array $cover;

  /**
   * The summary stands in for the @var text.
   *
   * @var string
   */
  public string $summarized = '';

  /**
   * @var string[]
   *   The tags.
   * @phpstan-var non-empty-array<string>
   */
  public array $refinedVar;

  // phpcs:enable Drupal.Commenting.DocComment
  // phpcs:enable Drupal.Commenting.VariableComment

  /**
   * Does the thing.
   *
   * Over two lines.
   *
   * @param string $name
   *   The name.
   *   Continued on the next line.
   * @param int|null $count
   *   How many.
   *
   * @return bool
   *   Whether it worked.
   */
  public function documented(string $name, ?int $count = NULL): bool {
    return TRUE;
  }

  // phpcs:disable Drupal.Commenting.FunctionComment.MissingParamName

  /**
   * Takes a shape.
   *
   * @param array{title: string,
   *   tags: string[]} $options
   *   The options.
   *
   * @return array{ok: bool,
   *   notes?: string}
   *   The outcome.
   */
  public function shaped(array $options): array {
    return ['ok' => TRUE];
  }

  /**
   * Refines its types for PHPStan.
   *
   * @param array $options
   *   The options.
   * @param string $name
   *   The name.
   *
   * @return int[]
   *   The ids.
   *
   * @phpstan-param array{limit: int, verbose?: bool} $options
   * @phpstan-return list<int>
   */
  public function refined(array $options, string $name): array {
    return [];
  }

  // phpcs:enable Drupal.Commenting.FunctionComment.MissingParamName

  /**
   * {@inheritdoc}
   */
  public function inherited(string $value): int {
    return 0;
  }

  // phpcs:disable Drupal.Commenting.FunctionComment
  // phpcs:disable Drupal.Commenting.DocComment

  /**
   * Finds notes.
   *
   * @param $scope
   *   Only search this one.
   * @param int $limit At most this many. Must be < 10.
   *
   * @return string[]
   *   The notes.
   *
   * @throws \RuntimeException
   *   When the notebook is offline.
   */
  public function throwing($scope, int $limit): array {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function alsoInherited(): void {
  }

  /** Says it all on one line. */
  public function oneLine(): void {
  }

  public function bare(): void {
  }

  // phpcs:enable

}
