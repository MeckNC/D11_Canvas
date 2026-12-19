<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Validation\Constraint;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\meck_canvas\PhotoAlt;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Flags Canvas photos with no alt text, at the photo's settings.
 *
 * The property path points at the component's alt text prop
 * ("{field}.{delta}.inputs.image_alt_mode"), so Canvas's review panel links
 * the message to the card or hero.
 */
class PhotoAltConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldableEntityInterface) {
      return;
    }
    foreach ($value->getFields(FALSE) as $field_name => $items) {
      if ($items->getFieldDefinition()->getType() !== ComponentTreeItem::PLUGIN_ID) {
        continue;
      }
      foreach ($items as $delta => $item) {
        if (!$item instanceof ComponentTreeItem) {
          continue;
        }
        $problem = PhotoAlt::problem($item);
        if ($problem !== NULL) {
          $this->context->buildViolation($problem['message'])
            ->atPath("$field_name.$delta.inputs." . $problem['prop'])
            ->addViolation();
        }
      }
    }
  }

}
