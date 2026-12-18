<?php

namespace Drupal\tool\TypedData;

/**
 * Trait for input definitions.
 *
 * @internal
 *   Shared implementation of the definition classes; not a public API.
 */
trait InputDefinitionTrait {
  use ExamplesTrait;

  /**
   * Determines whether the value is locked.
   *
   * @var bool
   *   Whether a data value is locked.
   */
  protected $isLocked = FALSE;

  /**
   * {@inheritdoc}
   */
  public function isLocked(): bool {
    return $this->isLocked;
  }

  /**
   * {@inheritdoc}
   */
  public function setLocked($locked = TRUE): static {
    $this->isLocked = $locked;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isNullable(): bool {
    return $this->definition['nullable'] ?? FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function setNullable(bool $nullable = TRUE): static {
    $this->definition['nullable'] = $nullable;
    return $this;
  }

}
