<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\tool\Attribute\ToolProperty;

/**
 * One member of a value object: a public property or a getter.
 *
 * Carries what the schema builder needs, the native type and the docblock
 * type and text, and knows how to read the member's value from an instance.
 *
 * @internal
 *   Describes and publishes value object outputs for tool discovery.
 */
final class ValueObjectMember {

  /**
   * Constructs a ValueObjectMember.
   *
   * @param \ReflectionProperty|\ReflectionMethod $reflector
   *   The property or getter.
   * @param \ReflectionType|null $type
   *   The native property or return type.
   * @param string|null $docType
   *   The @var or @return type from the docblock.
   * @param string $description
   *   The docblock summary, @var text, or @return text.
   * @param \Drupal\tool\Attribute\ToolProperty|null $attribute
   *   The #[ToolProperty] attribute, if any.
   */
  private function __construct(
    public readonly \ReflectionProperty|\ReflectionMethod $reflector,
    public readonly ?\ReflectionType $type,
    public readonly ?string $docType,
    public readonly string $description,
    public readonly ?ToolProperty $attribute,
  ) {}

  /**
   * Describes a public property.
   *
   * A promoted constructor property is documented on the constructor's
   * param tag, so that is read when the property has no docblock.
   */
  public static function fromProperty(\ReflectionProperty $property, ?ToolProperty $attribute): self {
    $doc_type = NULL;
    $description = '';
    $comment = $property->getDocComment();
    if ($comment !== FALSE) {
      $doc = MethodDocBlock::fromComment($comment);
      $doc_type = $doc->varType;
      $description = $doc->varDescription !== '' ? $doc->varDescription : $doc->summary;
    }
    elseif ($property->isPromoted()) {
      $constructor = $property->getDeclaringClass()->getConstructor();
      if ($constructor !== NULL) {
        $doc = MethodDocBlock::fromMethod($constructor);
        $doc_type = $doc->paramTypes[$property->getName()] ?? NULL;
        $description = $doc->paramDescriptions[$property->getName()] ?? '';
      }
    }
    return new self($property, $property->getType(), $doc_type, $description, $attribute);
  }

  /**
   * Describes a getter.
   */
  public static function fromGetter(\ReflectionMethod $method, ?ToolProperty $attribute): self {
    $doc = MethodDocBlock::fromMethod($method);
    $description = $doc->returnDescription !== '' ? $doc->returnDescription : $doc->summary;
    return new self($method, $method->getReturnType(), $doc->returnType, $description, $attribute);
  }

  /**
   * Reads the member's value from an instance.
   */
  public function read(object $object): mixed {
    if ($this->reflector instanceof \ReflectionProperty) {
      return $this->reflector->isInitialized($object) ? $this->reflector->getValue($object) : NULL;
    }
    return $this->reflector->invoke($object);
  }

}
