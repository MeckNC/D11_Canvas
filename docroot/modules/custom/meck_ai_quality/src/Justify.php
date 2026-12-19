<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Justified text is not allowed on County sites (Dec. 19, 2026).
 *
 * Removes text-align: justify (style) and the CKEditor class
 * text-align-justify from formatted text and Canvas component inputs when
 * content is saved; that text becomes left-aligned. The editors' Justify
 * button is removed by meck_ai_quality_post_update_no_justify().
 */
final class Justify {

  /**
   * Field types whose values can hold editor HTML.
   */
  private const TYPES = ['text', 'text_long', 'text_with_summary', 'component_tree'];

  /**
   * Removes justification from a string.
   *
   * @return array{0: string, 1: int}
   *   The text and how many places were changed.
   */
  public static function strip(string $html): array {
    if (stripos($html, 'justify') === FALSE) {
      return [$html, 0];
    }
    $count = 0;
    // Style declarations: text-align: justify (and text-justify).
    $html = preg_replace('~text-(?:align|justify)\s*:\s*(?:inter-word|inter-character|auto|justify(?:-all)?)\s*(?:!important)?\s*;?\s*~i', '', $html, -1, $n1);
    // CKEditor 5 alignment class.
    $html = preg_replace('~(class=(\\\\?["\'])[^"\']*?)\btext-align-justify\b\s*~i', '$1', $html, -1, $n2);
    // Empty attributes left behind.
    $html = preg_replace('~\s(style|class)=(\\\\?["\'])\s*\2~i', '', $html);
    $count = $n1 + $n2;
    return [$html, $count];
  }

  /**
   * Strips justification from an entity's text before it is saved.
   *
   * @return int
   *   Places changed.
   */
  public static function entity(ContentEntityInterface $entity): int {
    $total = 0;
    foreach ($entity->getFields(FALSE) as $field) {
      if (!in_array($field->getFieldDefinition()->getType(), self::TYPES, TRUE)) {
        continue;
      }
      foreach ($field as $item) {
        foreach (['value', 'summary', 'inputs'] as $prop) {
          $value = $item->{$prop} ?? NULL;
          if (!is_string($value) || $value === '') {
            continue;
          }
          [$new, $n] = self::strip($value);
          if ($n) {
            $item->{$prop} = $new;
            $total += $n;
          }
        }
      }
    }
    return $total;
  }

}
