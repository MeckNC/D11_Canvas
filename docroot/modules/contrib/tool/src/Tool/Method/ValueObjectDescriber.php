<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\tool\TypedData\OutputDefinitionInterface;

/**
 * Describes value objects independently of tool discovery and execution.
 *
 * @api
 */
final class ValueObjectDescriber {

  /**
   * Constructs a ValueObjectDescriber.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entityTypeBundleInfo
   *   The entity bundle info.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TypedConfigManagerInterface $typedConfigManager,
    private readonly EntityTypeBundleInfoInterface $entityTypeBundleInfo,
  ) {}

  /**
   * Describes a value object using the same rules as a tool output.
   *
   * Reflects the class without constructing it or calling getters. The
   * serializer's json_schema format converts the definition to JSON Schema.
   *
   * @param class-string $class
   *   The value object class or interface.
   * @param array<int|string, mixed> $members
   *   The selection accepted by #[ToolOutput(members: ...)]: member names,
   *   named ToolProperty refinements, or member names keyed to non-empty
   *   nested selections. An empty list describes every marked member.
   *   Explicit selection also supports unmarked public properties and getters.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface
   *   A required, non-nullable map, labelled with the humanized short
   *   class name.
   *
   * @throws \InvalidArgumentException
   *   When the class or selection is invalid. The message identifies the
   *   affected class or member.
   */
  public function describe(string $class, array $members = []): OutputDefinitionInterface {
    $describer = new TypedMethodDescriber($this->entityTypeManager, $this->typedConfigManager, $this->entityTypeBundleInfo);
    return $describer->describeValueObject($class, $members);
  }

}
