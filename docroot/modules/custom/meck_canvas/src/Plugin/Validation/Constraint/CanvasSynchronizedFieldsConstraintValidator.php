<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Validation\Constraint;

use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\content_translation\Plugin\Validation\Constraint\ContentTranslationSynchronizedFieldsConstraintValidator;
use Drupal\Core\Entity\FieldableEntityInterface;
use Symfony\Component\Validator\Constraint;

/**
 * Skips core's synchronized-fields rule for entities with a Canvas layout.
 *
 * Canvas shares a page's layout across its translations and publishes every
 * translation together in one default revision. With content moderation,
 * core forbids a save that changes shared values and other translations at
 * once, so any layout edit of a translated page failed with "Non-translatable
 * field elements can only be changed when updating the original language":
 * when publishing, and also in the Page data panel's checks. That rule
 * protects pending (draft) revisions, which Canvas never creates; Canvas's
 * own ComponentTreeSymmetricalTranslation rule still checks the layout.
 * Everything else keeps core's rule.
 */
class CanvasSynchronizedFieldsConstraintValidator extends ContentTranslationSynchronizedFieldsConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate($value, Constraint $constraint): void {
    if ($value instanceof FieldableEntityInterface) {
      foreach ($value->getFieldDefinitions() as $definition) {
        if ($definition->getType() === ComponentTreeItem::PLUGIN_ID) {
          return;
        }
      }
    }
    parent::validate($value, $constraint);
  }

}
