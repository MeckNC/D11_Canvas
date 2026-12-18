<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit;

use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\ValueViolationsTrait;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Tests the rebuild that puts a name or position onto a violation's path.
 *
 * @group tool
 */
class ValueViolationsTraitTest extends UnitTestCase {

  /**
   * Tests a rebuilt violation keeps everything but its path.
   *
   * The constructor takes the constraint before the cause; handing the cause
   * to the constraint slot dropped the constraint and threw for a violation
   * that carried a cause.
   *
   * @covers \Drupal\tool\ValueViolationsTrait::addItemViolations
   * @covers \Drupal\tool\ValueViolationsTrait::joinPath
   */
  public function testRebuildKeepsTheViolationMetadata(): void {
    $constraint = new NotNull();
    $original = new ConstraintViolation('This value should not be null.', 'This value should not be {{ null }}.', ['{{ null }}' => 'null'], 'the-root', 'sku', 'the-value', 2, NotNull::IS_NULL_ERROR, $constraint, 'the-cause');
    $subject = new class() {
      use ValueViolationsTrait;

      /**
       * Satisfies the trait's other helpers; the rebuild never calls it.
       */
      protected function getTypedDataManager(): TypedDataManagerInterface {
        throw new \LogicException('The rebuild needs no typed data manager.');
      }

      /**
       * Exposes the protected rebuild.
       */
      public function rebuild(ConstraintViolationListInterface $found, int|string $position): ConstraintViolationList {
        $violations = new ConstraintViolationList();
        $this->addItemViolations($violations, $found, $position);
        return $violations;
      }

    };

    $rebuilt = $subject->rebuild(new ConstraintViolationList([$original]), 0);
    $this->assertCount(1, $rebuilt);
    $violation = $rebuilt->get(0);
    $this->assertSame('0.sku', $violation->getPropertyPath());
    $this->assertSame($original->getMessage(), $violation->getMessage());
    $this->assertSame($original->getMessageTemplate(), $violation->getMessageTemplate());
    $this->assertSame($original->getParameters(), $violation->getParameters());
    $this->assertSame('the-root', $violation->getRoot());
    $this->assertSame('the-value', $violation->getInvalidValue());
    $this->assertSame(2, $violation->getPlural());
    $this->assertSame(NotNull::IS_NULL_ERROR, $violation->getCode());
    $this->assertSame($constraint, $violation->getConstraint());
    $this->assertSame('the-cause', $violation->getCause());

    // An empty inner path takes the name alone; a nested one stacks.
    $this->assertSame('answer', $subject->rebuild(new ConstraintViolationList([new ConstraintViolation('m', NULL, [], NULL, '', NULL)]), 'answer')->get(0)->getPropertyPath());
    $this->assertSame('rows.0.sku', $subject->rebuild($rebuilt, 'rows')->get(0)->getPropertyPath());
  }

}
