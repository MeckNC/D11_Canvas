<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Method;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\tool\Attribute\ToolProperty;
use Drupal\tool\Tool\Method\ValueObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests describing and flattening plain PHP objects.
 *
 * @group tool
 */
#[Group('tool')]
final class ValueObjectTest extends TestCase {

  /**
   * An iterator publishes what it yields instead of an empty object.
   */
  public function testIteratorPublishesItsItems(): void {
    $generator = (static function (): \Generator {
      yield 'a';
      yield 'b';
    })();
    $this->assertSame(['a', 'b'], ValueObject::normalize($generator));
    $this->assertSame(['x' => 1, 'y' => 2], ValueObject::normalize(new \ArrayObject(['x' => 1, 'y' => 2])));

    $repeating = (static function (): \Generator {
      yield from ['a', 'b'];
      yield from ['c'];
    })();
    $this->assertSame(['a', 'b', 'c'], ValueObject::normalize($repeating), 'Repeated keys keep every value.');
  }

  /**
   * Marked public properties are members, promoted ones included.
   */
  public function testPropertyMembers(): void {
    $this->assertTrue(ValueObject::isValueObject(PropertyFixture::class));
    $members = ValueObject::members(new \ReflectionClass(PropertyFixture::class));
    $this->assertSame(['title', 'year', 'renamed'], array_keys($members));
    $this->assertSame('The title.', $members['title']->description);
    $this->assertSame('string[]', $members['renamed']->docType);
    $this->assertSame('Labels for the thing.', $members['renamed']->description);
  }

  /**
   * A one-line @var docblock gives its text without the closing marker.
   */
  public function testOneLineVarDocBlock(): void {
    $members = ValueObject::members(new \ReflectionClass(OneLineVarFixture::class));
    $this->assertSame('string', $members['caption']->docType);
    $this->assertSame('The caption.', $members['caption']->description);
    $this->assertSame('string', $members['credit']->docType);
    $this->assertSame('', $members['credit']->description);
  }

  /**
   * Properties publish in snake_case, like getters and parameters.
   */
  public function testPropertyNamesAreSnakeCase(): void {
    $class = new \ReflectionClass(CamelCaseFixture::class);
    $this->assertSame(['target_langcode'], array_keys(ValueObject::members($class)));
    $this->assertSame(['file_count'], array_keys(ValueObject::members($class, ['file_count'])), 'An unmarked property is found by its output name.');
    $this->assertSame(['target_langcode' => 'nl'], ValueObject::normalize(new CamelCaseFixture('nl', 2)));
  }

  /**
   * Marked methods are members, named after their getter prefix.
   */
  public function testGetterMembers(): void {
    $members = ValueObject::members(new \ReflectionClass(GetterFixture::class));
    $this->assertSame(['name', 'active', 'has_owner', 'nickname', 'amount'], array_keys($members));
    $this->assertSame('The name.', $members['name']->description);
    $this->assertInstanceOf(ToolProperty::class, $members['amount']->attribute);
  }

  /**
   * A marked method without a getter prefix keeps its name.
   */
  public function testPlainMethodMembers(): void {
    $members = ValueObject::members(new \ReflectionClass(PlainMethodFixture::class));
    $this->assertSame(['total', 'cached'], array_keys($members));
    $this->assertSame(['total' => 3, 'cached' => TRUE], ValueObject::normalize(new PlainMethodFixture()));
  }

  /**
   * A mark on something that cannot be read fails instead of being skipped.
   *
   * @dataProvider unreadableMarks
   */
  #[DataProvider('unreadableMarks')]
  public function testUnreadableMarkIsRejected(string $class, string $message): void {
    $this->expectException(InvalidPluginDefinitionException::class);
    $this->expectExceptionMessage($message);
    ValueObject::isValueObject($class);
  }

  /**
   * Classes whose marks cannot be read, with the reason.
   *
   * @return iterable<string, array{class-string, string}>
   *   The class and the start of the expected message.
   */
  public static function unreadableMarks(): iterable {
    yield 'private property' => [
      PrivateMarkFixture::class,
      PrivateMarkFixture::class . '::$name is marked #[ToolProperty] but is not public',
    ];
    yield 'required argument' => [
      ArgumentMarkFixture::class,
      ArgumentMarkFixture::class . '::getLine() is marked #[ToolProperty] but takes a required argument',
    ];
  }

  /**
   * Classes that are values in themselves are not value objects.
   */
  public function testOpaqueClasses(): void {
    $this->assertFalse(ValueObject::isValueObject(\DateTimeImmutable::class));
    $this->assertFalse(ValueObject::isValueObject(Priority::class));
    $this->assertFalse(ValueObject::isValueObject(\ArrayIterator::class));
    $this->assertFalse(ValueObject::isValueObject('NoSuchClass'));
    $this->assertFalse(ValueObject::isValueObject(EmptyFixture::class), 'A class with no marked member is not a value object.');
  }

  /**
   * Objects flatten to arrays by the same rule, recursively and safely.
   */
  public function testNormalize(): void {
    $inner = new PropertyFixture('Inner', 2020, ['a']);
    $outer = new GetterFixture('Outer', $inner);
    $this->assertSame([
      'name' => 'Outer',
      'active' => TRUE,
      'has_owner' => FALSE,
      'amount' => ['title' => 'Inner', 'year' => 2020, 'renamed' => ['a']],
    ], ValueObject::normalize($outer));

    $this->assertSame('high', ValueObject::normalize(Priority::High));
    $this->assertSame('2026-09-16T00:00:00+00:00', ValueObject::normalize(new \DateTimeImmutable('2026-09-16', new \DateTimeZone('UTC'))));
    $this->assertSame([1, 'two', ['three']], ValueObject::normalize([1, 'two', ['three']]));

    $loop = new LoopFixture();
    $loop->next = $loop;
    $this->assertSame(['next' => NULL], ValueObject::normalize($loop), 'A cycle ends at NULL instead of recursing.');
  }

  /**
   * Marks on an interface or an overridden method apply to the implementation.
   */
  public function testInheritedMarks(): void {
    $described = array_keys(ValueObject::members(new \ReflectionClass(TrackInterface::class)));
    $this->assertSame(['title', 'length'], $described);
    $this->assertSame(['title' => 'Intro', 'length' => 42], ValueObject::normalize(new Track()));
    $this->assertSame(['title' => 'INTRO', 'length' => 42], ValueObject::normalize(new LoudTrack()), 'An override without its own mark keeps the parent mark.');
  }

  /**
   * A JsonSerializable object with no marked member publishes its encoding.
   */
  public function testNormalizeJsonSerializable(): void {
    $this->assertSame(
      ['slot' => '2026-10-05T09:00:00+00:00', 'free' => TRUE],
      ValueObject::normalize(new JsonSerializableFixture(new \DateTimeImmutable('2026-10-05 09:00', new \DateTimeZone('UTC')))),
    );
  }

  /**
   * An allowlist keeps only the named members, in the given order.
   */
  public function testMembersAllowlist(): void {
    $members = ValueObject::members(new \ReflectionClass(GetterFixture::class), ['amount', 'name']);
    $this->assertSame(['amount', 'name'], array_keys($members));

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('has no member "nope"');
    ValueObject::members(new \ReflectionClass(GetterFixture::class), ['nope']);
  }

  /**
   * A name a mark renamed does not fall back to the member without its mark.
   */
  public function testAllowlistRejectsRenamedMember(): void {
    try {
      ValueObject::members(new \ReflectionClass(PropertyFixture::class), ['labels']);
      $this->fail('A renamed property was selected by its old name.');
    }
    catch (\InvalidArgumentException $e) {
      $this->assertSame(PropertyFixture::class . ' has no member "labels"; ' . PropertyFixture::class . '::$labels is published as "renamed".', $e->getMessage());
    }

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(RenamedGetterFixture::class . ' has no member "credit"; ' . RenamedGetterFixture::class . '::getCredit() is published as "photographer".');
    ValueObject::members(new \ReflectionClass(RenamedGetterFixture::class), ['credit']);
  }

  /**
   * An allowlist name marks a public property or getter the class does not.
   */
  public function testAllowlistMarksUnmarkedMembers(): void {
    $members = ValueObject::members(new \ReflectionClass(EmptyFixture::class), ['secret']);
    $this->assertSame(['secret'], array_keys($members));
    $this->assertSame(['secret'], array_keys(ValueObject::members(new \ReflectionClass(GetterFixture::class), ['secret'])), 'An unmarked getter is found by its output name.');
    $seen = [];
    $this->assertSame(['secret' => 1], ValueObject::normalize(new EmptyFixture(), $seen, ['secret']));
    $this->assertSame([], ValueObject::normalize(new EmptyFixture()), 'Without a mark anywhere nothing is published.');
  }

  /**
   * A member marked omit_when_null loses its key when NULL, and only then.
   */
  public function testOmitWhenNull(): void {
    $this->assertArrayNotHasKey('nickname', ValueObject::normalize(new GetterFixture('Outer')));
    $this->assertSame('Out', ValueObject::normalize(new GetterFixture('Outer', nickname: 'Out'))['nickname']);

    $seen = [];
    $this->assertSame(
      ['name' => 'Outer', 'amount' => NULL],
      ValueObject::normalize(new GetterFixture('Outer'), $seen, ['name', 'amount']),
      'Without the mark a NULL member is published as null.'
    );
    $this->assertSame(
      ['name' => 'Outer'],
      ValueObject::normalize(new GetterFixture('Outer'), $seen, ['name', 'amount'], ['amount']),
      'A call site can mark a member too.'
    );
  }

  /**
   * Publishing with an allowlist skips the other members' getters entirely.
   */
  public function testNormalizeWithAllowlist(): void {
    $outer = new GetterFixture('Outer', new PropertyFixture('Inner', 2020, ['a']));
    $seen = [];
    $this->assertSame(
      ['name' => 'Outer', 'amount' => ['title' => 'Inner', 'year' => 2020, 'renamed' => ['a']]],
      ValueObject::normalize($outer, $seen, ['name', 'amount']),
      'The nested object still publishes every member; the allowlist is for the top level.'
    );
    $this->assertSame(
      [['name' => 'Outer']],
      ValueObject::normalize([$outer], $seen, ['name']),
      'A top-level list applies the allowlist to each item.'
    );
  }

}

/**
 * A backed enum, which normalizes to its value.
 */
enum Priority: string {
  case High = 'high';
}

/**
 * A property-based value object.
 */
final class PropertyFixture {

  /**
   * Constructs the fixture.
   *
   * @param string $title
   *   The title.
   * @param int $year
   *   The year.
   * @param string[] $labels
   *   Labels for the thing.
   * @param bool $hidden
   *   Not marked, so not published.
   */
  public function __construct(
    #[ToolProperty]
    public readonly string $title,
    #[ToolProperty]
    public readonly int $year,
    #[ToolProperty(name: 'renamed')]
    public readonly array $labels = [],
    public readonly bool $hidden = FALSE,
  ) {}

}

/**
 * A value object documented with one-line @var docblocks.
 */
final class OneLineVarFixture {

  // The one-line form is the subject of the test, so the docblock standard
  // cannot apply here.
  // phpcs:disable Drupal.Commenting.DocComment
  // phpcs:disable Drupal.Commenting.VariableComment
  /** @var string The caption. */
  #[ToolProperty]
  public string $caption = '';

  /** @var string */
  #[ToolProperty]
  public string $credit = '';
  // phpcs:enable

}

/**
 * A value object with camelCase property names.
 */
final class CamelCaseFixture {

  public function __construct(
    #[ToolProperty]
    public readonly string $targetLangcode,
    public readonly int $fileCount,
  ) {}

}

/**
 * A getter-based value object.
 */
final class GetterFixture {

  public function __construct(
    private readonly string $name,
    private readonly ?PropertyFixture $amount = NULL,
    private readonly ?string $nickname = NULL,
  ) {}

  /**
   * Gets the name.
   *
   * @return string
   *   The name.
   */
  #[ToolProperty]
  public function getName(): string {
    return $this->name;
  }

  /**
   * Whether it is active.
   */
  #[ToolProperty]
  public function isActive(): bool {
    return TRUE;
  }

  /**
   * Whether it has an owner.
   */
  #[ToolProperty]
  public function hasOwner(): bool {
    return FALSE;
  }

  /**
   * The nickname, when one was given.
   */
  #[ToolProperty(omit_when_null: TRUE)]
  public function getNickname(): ?string {
    return $this->nickname;
  }

  /**
   * Gets the nested value.
   */
  #[ToolProperty(description: 'The nested amount.')]
  public function getAmount(): ?PropertyFixture {
    return $this->amount;
  }

  /**
   * Not a member: unmarked.
   */
  public function getLine(int $index): string {
    return (string) $index;
  }

  /**
   * Not a member: unmarked.
   */
  public function toArray(): array {
    return [];
  }

  /**
   * Not a member unless a call site names it.
   */
  public function getSecret(): int {
    return 1;
  }

}

/**
 * Renames a getter with its mark.
 */
final class RenamedGetterFixture {

  /**
   * Who took the photo.
   */
  #[ToolProperty(name: 'photographer')]
  public function getCredit(): string {
    return 'Ansel';
  }

}

/**
 * A class with public members and no marks.
 */
final class EmptyFixture {

  public function __construct(public readonly int $secret = 1) {}

  /**
   * Public, but unmarked.
   */
  public function getSecret(): int {
    return $this->secret;
  }

}

/**
 * Marks methods that are not getters by name.
 */
final class PlainMethodFixture {

  /**
   * The total.
   */
  #[ToolProperty]
  public function total(): int {
    return 3;
  }

  /**
   * Whether it is cached, hidden behind an optional argument.
   */
  #[ToolProperty(name: 'cached')]
  public function isCached(bool $refresh = FALSE): bool {
    return !$refresh;
  }

}

/**
 * Marks a private promoted property instead of its getter.
 */
final class PrivateMarkFixture {

  public function __construct(
    #[ToolProperty]
    private readonly string $name = 'x',
  ) {}

  /**
   * Gets the name.
   */
  public function getName(): string {
    return $this->name;
  }

}

/**
 * Marks a method that needs an argument.
 */
final class ArgumentMarkFixture {

  /**
   * Gets a line.
   */
  #[ToolProperty]
  public function getLine(int $index): string {
    return (string) $index;
  }

}

/**
 * A self-referencing object.
 */
final class LoopFixture {

  /**
   * The next fixture, possibly this one.
   */
  #[ToolProperty]
  public ?LoopFixture $next = NULL;

}

/**
 * An object that chose its own JSON encoding and marks no member.
 */
final class JsonSerializableFixture implements \JsonSerializable {

  public function __construct(
    public readonly \DateTimeImmutable $slot,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function jsonSerialize(): array {
    return ['slot' => $this->slot, 'free' => TRUE];
  }

}

/**
 * A value object contract that marks its members.
 */
interface TrackInterface {

  /**
   * The track title.
   */
  #[ToolProperty]
  public function getTitle(): string;

  /**
   * The length in seconds.
   */
  #[ToolProperty]
  public function getLength(): int;

}

/**
 * Implements the contract without repeating its marks.
 */
class Track implements TrackInterface {

  /**
   * {@inheritdoc}
   */
  public function getTitle(): string {
    return 'Intro';
  }

  /**
   * {@inheritdoc}
   */
  public function getLength(): int {
    return 42;
  }

}

/**
 * Overrides a marked getter without marking it again.
 */
final class LoudTrack extends Track {

  /**
   * {@inheritdoc}
   */
  public function getTitle(): string {
    return strtoupper(parent::getTitle());
  }

}
