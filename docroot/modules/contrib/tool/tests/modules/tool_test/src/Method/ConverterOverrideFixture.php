<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\TypedData\InputDefinition;

/**
 * Overrides the advertised type of enum and DateTime parameters.
 *
 * Not registered as a service.
 */
final class ConverterOverrideFixture {

  /**
   * Schedules a note, advertising both inputs as plain strings.
   */
  #[ToolMethod(id: 'fixture.schedule_as_strings', permission: 'access content')]
  public function schedule(
    #[ToolInput(data_type: 'string')] NotePriority $priority,
    #[ToolInput(definition: new InputDefinition('string', 'When', 'When the note is due.'))] \DateTimeInterface $when,
  ): string {
    return $priority->value . '@' . $when->format('Y-m-d');
  }

}
