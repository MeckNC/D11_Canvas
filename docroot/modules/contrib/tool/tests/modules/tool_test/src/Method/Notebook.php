<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\ToolEntityInput;
use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Attribute\ToolProperty;
use Drupal\tool\Exception\InputException;
use Drupal\tool\ExecutableResult;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\user\RoleInterface;
use Drupal\user\UserInterface;

/**
 * A service that exposes its methods as tools through attributes.
 */
final class Notebook implements NotebookInterface {

  /**
   * Notes recorded by touch(), so tests can see the call happened.
   *
   * @var array<int, int>
   */
  public array $touches = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[ToolMethod(id: 'tool_test.notebook.greet', operation: ToolOperation::Transform, permission: 'access content')]
  public function greet(string $name, string $salutation = 'Hello'): string {
    return "$salutation, $name!";
  }

  /**
   * {@inheritdoc}
   */
  #[ToolMethod(
    id: 'notebook_count',
    label: 'Count notes',
    operation: ToolOperation::Read,
  )]
  #[ToolOutput(name: 'count')]
  public function countNotes(#[ToolEntityInput(op: 'view')] UserInterface $account): int {
    return (int) $account->id() * 10;
  }

  /**
   * Counts the notes of several accounts.
   *
   * @param \Drupal\user\UserInterface[] $accounts
   *   The accounts whose notes to count.
   *
   * @return int
   *   The number of notes.
   */
  #[ToolMethod(id: 'tool_test.notebook.count_many', operation: ToolOperation::Read, permission: 'access content')]
  public function countMany(#[ToolEntityInput(op: 'view')] array $accounts): int {
    return array_sum(array_map(static fn(UserInterface $account): int => (int) $account->id() * 10, $accounts));
  }

  /**
   * Declares two outputs but returns one value, which is a developer error.
   *
   * @return string
   *   Not an array keyed by output name.
   */
  #[ToolMethod(id: 'tool_test.notebook.misshapen_pair', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'first', data_type: 'string')]
  #[ToolOutput(name: 'second', data_type: 'string')]
  public function misshapenPair(): string {
    return 'first';
  }

  /**
   * Looks up a note in a backend that fails the way a service can.
   *
   * @param string $name
   *   The note name.
   *
   * @return string
   *   The note.
   */
  #[ToolMethod(id: 'tool_test.notebook.lookup', operation: ToolOperation::Read, permission: 'access content')]
  public function lookup(string $name): string {
    if ($name === 'untitled') {
      throw new InputException('Choose a name other than untitled.', inputNames: ['name']);
    }
    if ($name === 'missing') {
      throw new \InvalidArgumentException('Service "notebook.secret_backend" not found.');
    }
    return $name;
  }

  /**
   * Archives the oldest notes.
   *
   * @param int $limit
   *   How many notes to archive.
   */
  #[ToolMethod(id: 'tool_test.notebook.archive', operation: ToolOperation::Write, permission: 'access content')]
  #[ToolOutput(name: 'archived', data_type: 'integer', description: 'How many notes were archived.')]
  public function archive(int $limit): ExecutableResult {
    if ($limit < 1) {
      return ExecutableResult::failure(new TranslatableMarkup('There is nothing to archive.'), ['archived' => 0], FailureCategory::Runtime);
    }
    return ExecutableResult::success(new TranslatableMarkup('Archived @count notes.', ['@count' => $limit]), ['archived' => $limit]);
  }

  /**
   * Lists the albums of a year.
   *
   * @param int $year
   *   The year to list.
   *
   * @return \Drupal\tool\ExecutableResult<array{year: int, albums: list<\Drupal\tool_test\Method\Album>}>
   *   The year and its albums.
   */
  #[ToolMethod(id: 'tool_test.notebook.albums_of_year', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'year', description: 'The year that was listed.')]
  public function albumsOfYear(int $year): ExecutableResult {
    if ($year < 2000) {
      return ExecutableResult::failure(new TranslatableMarkup('There are no albums before 2000.'), [], FailureCategory::Input);
    }
    return ExecutableResult::success(new TranslatableMarkup('One album in @year.', ['@year' => $year]), [
      'year' => $year,
      'albums' => [new Album('Summer', $year, updated: new \DateTimeImmutable('2026-07-01T10:00:00+00:00'))],
    ])->withCacheableDependency((new CacheableMetadata())->setCacheTags(['album_year:' . $year]));
  }

  /**
   * Finds the newest album.
   *
   * @return \Drupal\tool\ExecutableResult<\Drupal\tool_test\Method\Album>
   *   The newest album.
   */
  #[ToolMethod(id: 'tool_test.notebook.newest_album', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'album', members: ['title', 'year'])]
  public function newestAlbum(): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Found it.'), ['album' => new Album('Summer', 2026)]);
  }

  /**
   * Hands over the newest album as an object, with nothing documented.
   */
  #[ToolMethod(id: 'tool_test.notebook.album_object', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'album', data_type: 'any', description: 'The album object.')]
  public function albumObject(): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Found it.'), ['album' => new Album('Summer', 2026)]);
  }

  /**
   * Exports the notebook's translations to files.
   *
   * @param string $langcode
   *   The language to export.
   */
  #[ToolMethod(id: 'tool_test.notebook.export', operation: ToolOperation::Write, permission: 'access content', destructive: FALSE)]
  #[ToolOutput(name: 'run', members: ['langcode', 'documents' => ['uri', 'problems']])]
  public function export(string $langcode): ExportRun {
    return new ExportRun($langcode, [
      new ExportedDocument("public://export/$langcode/1.po", ['Line 4 is empty.'], 'abc'),
      new ExportedDocument("public://export/$langcode/2.po", ['Missing plural forms.'], 'def'),
    ], '/tmp/export');
  }

  /**
   * Labels a note, with an optional remark the caller may leave out.
   *
   * @param string $title
   *   The note title.
   * @param string|null $remark
   *   A remark to add, or NULL for none.
   *
   * @return string
   *   The label.
   */
  #[ToolMethod(id: 'tool_test.notebook.label', operation: ToolOperation::Transform, permission: 'access content')]
  public function label(string $title, ?string $remark): string {
    return $remark === NULL ? $title : "$title ($remark)";
  }

  /**
   * Captions a note, keeping the caption unless the caller clears it.
   *
   * @param string $title
   *   The note title.
   * @param string|null $caption
   *   The caption, or NULL to clear it.
   *
   * @return string
   *   The captioned title.
   */
  #[ToolMethod(id: 'tool_test.notebook.caption', operation: ToolOperation::Transform, permission: 'access content')]
  public function caption(string $title, ?string $caption = 'kept'): string {
    return $caption === NULL ? "$title (cleared)" : "$title ($caption)";
  }

  /**
   * Records that the notebook was touched.
   *
   * @param int $times
   *   How many times to record the touch.
   */
  #[ToolMethod(id: 'tool_test.notebook.touch', access: 'touchAccess', destructive: TRUE)]
  public function touch($times = 1): void {
    $this->touches[] = $times;
  }

  /**
   * Decides who may touch the notebook.
   *
   * @param array<string, mixed> $values
   *   The tool input values.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The calling account.
   */
  public function touchAccess(array $values, AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf(($values['times'] ?? 1) < 5 && $account->isAuthenticated());
  }

  /**
   * Returns the account that owns the notebook.
   *
   * @param \Drupal\user\UserInterface $account
   *   The account to hand back.
   *
   * @return \Drupal\user\UserInterface
   *   The same account.
   */
  #[ToolMethod(id: 'tool_test.notebook.owner', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'owner')]
  public function owner(#[ToolEntityInput(op: 'view')] UserInterface $account): UserInterface {
    return $account;
  }

  /**
   * Schedules a note with a priority.
   *
   * @param \Drupal\tool_test\Method\NotePriority $priority
   *   How urgent the note is.
   * @param \DateTimeInterface $when
   *   When the note is due.
   *
   * @return string
   *   The priority and due date.
   */
  #[ToolMethod(id: 'tool_test.notebook.schedule', operation: ToolOperation::Read, permission: 'access content')]
  public function schedule(NotePriority $priority, \DateTimeInterface $when): string {
    return $priority->value . '@' . $when->format('Y-m-d');
  }

  /**
   * Raises a note's severity by one level when it is flagged red.
   *
   * @param \Drupal\tool_test\Method\NoteSeverity $severity
   *   How severe the note is.
   * @param \Drupal\tool_test\Method\NoteColor $color
   *   The flag color.
   *
   * @return \Drupal\tool_test\Method\NoteSeverity
   *   The resulting severity.
   */
  #[ToolMethod(id: 'tool_test.notebook.flag', operation: ToolOperation::Read, permission: 'access content')]
  public function flag(NoteSeverity $severity, NoteColor $color): NoteSeverity {
    if ($color === NoteColor::Green) {
      return $severity;
    }
    return NoteSeverity::tryFrom($severity->value + 1) ?? NoteSeverity::Error;
  }

  /**
   * Picks the flag color for a severity.
   *
   * @param \Drupal\tool_test\Method\NoteSeverity $severity
   *   How severe the note is.
   *
   * @return \Drupal\tool_test\Method\NoteColor
   *   Red from a warning up, green below.
   */
  #[ToolMethod(id: 'tool_test.notebook.color_for', operation: ToolOperation::Read, permission: 'access content')]
  public function colorFor(NoteSeverity $severity): NoteColor {
    return $severity === NoteSeverity::Info ? NoteColor::Green : NoteColor::Red;
  }

  /**
   * Postpones a due date by one day.
   *
   * @param \DateTimeInterface $when
   *   The current due date.
   *
   * @return \DateTimeImmutable
   *   The new due date.
   */
  #[ToolMethod(id: 'tool_test.notebook.postpone', operation: ToolOperation::Read, permission: 'access content')]
  public function postpone(\DateTimeInterface $when): \DateTimeImmutable {
    return \DateTimeImmutable::createFromInterface($when)->modify('+1 day');
  }

  /**
   * Lists the names of the given priorities.
   *
   * @param \Drupal\tool_test\Method\NotePriority[] $priorities
   *   The priorities to name.
   *
   * @return string[]
   *   The case names.
   */
  #[ToolMethod(id: 'tool_test.notebook.priority_names', operation: ToolOperation::Read, permission: 'access content')]
  public function priorityNames(array $priorities): array {
    return array_map(static fn(NotePriority $priority): string => $priority->name, $priorities);
  }

  /**
   * Lists the tags for a note.
   *
   * @param string $name
   *   The note name.
   *
   * @return string[]
   *   The tags.
   */
  #[ToolMethod(id: 'tool_test.notebook.tags_for', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'tags')]
  public function tagsFor(string $name): array {
    return [$name, 'note'];
  }

  /**
   * Finds notes by a word in their name.
   *
   * @param string $word
   *   One word or phrase.
   * @param string[] $tags
   *   Tags every match must carry.
   *
   * @return string[]
   *   The matching note names.
   */
  #[ToolMethod(id: 'tool_test.notebook.find_notes', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'names', example: 'groceries')]
  public function findNotes(
    #[ToolInput(example: 'groceries')]
    string $word,
    #[ToolInput(example: 'weekly')]
    array $tags = [],
  ): array {
    return array_merge([$word], $tags);
  }

  /**
   * Renames a note.
   *
   * @param string $name
   *   The current note name.
   * @param array $options
   *   Rename options.
   *
   * @return string
   *   The new name.
   */
  #[ToolMethod(
    id: 'tool_test.notebook.rename',
    operation: ToolOperation::Write,
    permission: 'access content',
  )]
  public function rename(
    string $name,
    #[ToolInput(definition: new MapInputDefinition(
      label: 'Options',
      description: 'Rename options.',
      required: FALSE,
      property_definitions: [
        'suffix' => new InputDefinition('string', 'Suffix', 'Appended to the name.', required: FALSE),
      ],
    ))]
    array $options = [],
  ): string {
    return $name . ($options['suffix'] ?? '');
  }

  /**
   * Summarizes a note.
   *
   * @param string $name
   *   The note name.
   *
   * @return array{name: string, count: int, tags?: string[]}
   *   The summary.
   */
  #[ToolMethod(id: 'tool_test.notebook.summary', operation: ToolOperation::Read, permission: 'access content')]
  public function summary(string $name): array {
    return ['name' => $name, 'count' => strlen($name), 'tags' => ['note']];
  }

  /**
   * Lists albums the notebook links to.
   *
   * @return array{title: string, year: int, cover?: array{url: string}}[]
   *   The albums, newest first.
   */
  #[ToolMethod(id: 'tool_test.notebook.albums', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'albums')]
  public function albums(): array {
    return [
      ['title' => 'Summer', 'year' => 2026, 'cover' => ['url' => '/summer.jpg']],
      ['title' => 'Winter', 'year' => 2025],
    ];
  }

  // The shape is wrapped on purpose: Drupal docblocks wrap at 80 columns and
  // the type parser must follow a type onto the next line. The sniff cannot.
  // phpcs:disable Drupal.Commenting.FunctionComment.MissingParamName

  /**
   * Applies options to the notebook.
   *
   * @param array{verbose?: bool, limit?: int,
   *   labels?: string[]} $options
   *   The options to apply.
   *
   * @return string
   *   A summary of what was applied.
   */
  #[ToolMethod(id: 'tool_test.notebook.configure', operation: ToolOperation::Write, permission: 'access content')]
  public function configure(array $options): string {
    return implode(',', array_keys($options));
  }

  // phpcs:enable Drupal.Commenting.FunctionComment.MissingParamName

  /**
   * Finds the featured album.
   *
   * @param string $name
   *   The album to feature.
   *
   * @return \Drupal\tool_test\Method\Album
   *   The featured album.
   */
  #[ToolMethod(id: 'tool_test.notebook.featured_album', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'album')]
  public function featuredAlbum(string $name): Album {
    $parent = new Album('Archive', 2000);
    return new Album($name, 2026, [
      new Image('Sunrise', 'https://example.com/sunrise', 'Taken at dawn.', 4, 3),
      new Image('Sunset', 'https://example.com/sunset'),
    ], $parent);
  }

  /**
   * Gets the current session, a class that marks nothing itself.
   *
   * @return \Drupal\tool_test\Method\UnmarkedSession
   *   The session.
   */
  #[ToolMethod(id: 'tool_test.notebook.session', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'session', members: ['token'])]
  public function session(): UnmarkedSession {
    return new UnmarkedSession('abc');
  }

  /**
   * Describes a role.
   *
   * @param \Drupal\user\RoleInterface $role
   *   The role to describe.
   *
   * @return string
   *   The role label.
   */
  #[ToolMethod(id: 'tool_test.notebook.describe_role', operation: ToolOperation::Read)]
  public function describeRole(#[ToolEntityInput(op: 'view')] RoleInterface $role): string {
    return (string) $role->label();
  }

  /**
   * Lists every role.
   *
   * @return \Drupal\user\RoleInterface[]
   *   The roles.
   */
  #[ToolMethod(id: 'tool_test.notebook.roles', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'roles')]
  public function roles(): array {
    return array_values($this->entityTypeManager->getStorage('user_role')->loadMultiple());
  }

  /**
   * Reads the notebook settings.
   *
   * @return \Drupal\Core\Config\ImmutableConfig
   *   The tool_test.settings_fixture config.
   */
  #[ToolMethod(id: 'tool_test.notebook.settings', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'settings', config: 'tool_test.settings_fixture')]
  public function settings(): ImmutableConfig {
    return $this->configFactory->get('tool_test.settings_fixture');
  }

  /**
   * Updates the notebook settings.
   *
   * @param array $values
   *   The settings keys to change.
   *
   * @return string[]
   *   The keys that were changed.
   */
  #[ToolMethod(id: 'tool_test.notebook.update_settings', operation: ToolOperation::Write, permission: 'administer site configuration')]
  #[ToolOutput(name: 'changed')]
  public function updateSettings(#[ToolInput(config: 'tool_test.settings_fixture')] array $values): array {
    $config = $this->configFactory->getEditable('tool_test.settings_fixture');
    foreach ($values as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    return array_keys($values);
  }

  /**
   * Lists cover images.
   *
   * @return \Drupal\tool_test\Method\Image[]
   *   The covers.
   */
  #[ToolMethod(id: 'tool_test.notebook.covers', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'covers', members: [
    'title',
    new ToolProperty(name: 'caption', omit_when_null: TRUE),
    new ToolProperty(name: 'url', description: 'Where the image lives.', example: 'https://example.com/photos/sunrise'),
    'date',
    'credit',
  ])]
  public function covers(): array {
    return [
      new Image('Sunrise', 'https://example.com/sunrise', '<em>Dawn</em>', 4, 3, 1785606907, 'Ansel'),
      new Image('Sunset', 'https://example.com/sunset'),
    ];
  }

  /**
   * Finds images by a word in their title.
   *
   * @param string $word
   *   The word to look for.
   *
   * @return array{total: int, summary?: string,
   *   results: \Drupal\tool_test\Method\Image[]}
   *   How many matched, a note when nothing did, and the matches.
   */
  #[ToolMethod(id: 'tool_test.notebook.search', operation: ToolOperation::Read, permission: 'access content')]
  #[ToolOutput(name: 'total', description: 'How many images matched, before paging.', example: 2)]
  #[ToolOutput(name: 'results', members: ['title', 'url'])]
  public function search(string $word): array {
    $images = [
      new Image('Sunrise', 'https://example.com/sunrise', '<em>Dawn</em>', 4, 3, 1785606907),
      new Image('Sunset', 'https://example.com/sunset'),
    ];
    $matches = array_values(array_filter($images, static fn(Image $image): bool => stripos($image->getTitle(), $word) !== FALSE));
    $result = ['total' => count($matches), 'results' => $matches];
    if ($matches === []) {
      $result['summary'] = 'Nothing matched.';
    }
    return $result;
  }

  /**
   * Adds a note written in Markdown.
   *
   * @param string $body
   *   The note.
   *
   * @return int
   *   The note length.
   */
  #[ToolMethod(id: 'tool_test.notebook.add_note', operation: ToolOperation::Write, permission: 'access content')]
  public function addNote(#[ToolInput(media_type: 'text/markdown')] string $body): int {
    return strlen($body);
  }

  /**
   * Not a tool: has no attribute.
   */
  public function forget(): void {
  }

}
