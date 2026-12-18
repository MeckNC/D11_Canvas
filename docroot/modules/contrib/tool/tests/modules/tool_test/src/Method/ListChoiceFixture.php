<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;

/**
 * Declares Choice from a callback on list inputs. Not registered as a service.
 */
final class ListChoiceFixture {

  /**
   * Tags an album with genres.
   *
   * @param list<string> $genres
   *   The genres to tag the album with.
   */
  #[ToolMethod(id: 'fixture.tag', permission: 'access content')]
  public function tag(
    #[ToolInput(constraints: ['NotBlank' => [], 'Choice' => ['callback' => [self::class, 'genres']]])] array $genres,
  ): int {
    return count($genres);
  }

  /**
   * Tags an album with genres, typed through the attribute.
   */
  #[ToolMethod(id: 'fixture.tag_typed', permission: 'access content')]
  public function tagTyped(
    #[ToolInput(
      data_type: 'string',
      multiple: TRUE,
      constraints: [
        'NotBlank' => [],
        'Choice' => ['callback' => [self::class, 'genres']],
      ],
    )]
    array $genres,
  ): int {
    return count($genres);
  }

  /**
   * Tags each track of an album with genres.
   *
   * @param list<list<string>> $genres
   *   The genres of each track.
   */
  #[ToolMethod(id: 'fixture.tag_tracks', permission: 'access content')]
  public function tagTracks(
    #[ToolInput(constraints: ['Choice' => ['callback' => [self::class, 'genres']]])] array $genres,
  ): int {
    return count($genres);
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

}
