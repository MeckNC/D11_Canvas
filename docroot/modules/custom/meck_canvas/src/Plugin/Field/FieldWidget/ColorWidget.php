<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_colors\Element\ColorPicker;

/**
 * The Meck color picker for a component's color in Canvas.
 *
 * For a palette-ref text prop (a section background) it offers the whole
 * palette; for a list of colors (a card's background) only those colors. It
 * stores the palette ref, as Layout Builder blocks do.
 *
 * In Canvas the swatches show inline: Canvas draws its forms with React and
 * follows only the radios themselves, so the picker's dialog, which moves the
 * swatches out of the form, is left off. Picking a swatch is a real radio
 * click, which updates the preview and the undo history.
 */
#[FieldWidget(
  id: 'meck_canvas_color',
  label: new TranslatableMarkup('Meck color picker'),
  field_types: ['string', 'list_string'],
)]
final class ColorWidget extends WidgetBase {

  /**
   * The value of a list's "no color" choice.
   */
  private const NONE = 'none';

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $allowed = $this->getFieldSetting('allowed_values');
    $refs = is_array($allowed) && $allowed !== [] ? array_values(array_diff(array_map('strval', array_keys($allowed)), [self::NONE])) : NULL;
    $picker = [
      '#type' => 'meck_color_picker',
      '#title' => $element['#title'] ?? $this->fieldDefinition->getLabel(),
      '#description' => $element['#description'] ?? '',
      '#default_value' => (string) ($items[$delta]->value ?? ''),
      '#required' => !empty($element['#required']),
      '#shades' => FALSE,
      '#refs' => $refs,
      '#process' => [
        [ColorPicker::class, 'processPicker'],
        [self::class, 'inline'],
      ],
    ];
    if ($refs !== NULL && isset($allowed[self::NONE])) {
      // A list that offers "None" stores "none", not an empty value.
      $picker['#extra'] = [self::NONE => ['label' => (string) $allowed[self::NONE], 'hex' => '#ffffff', 'edge' => '#71767a']];
      $picker['#extra_title'] = new TranslatableMarkup('No color');
    }
    elseif (empty($element['#required'])) {
      $picker['#empty_option'] = new TranslatableMarkup('None');
    }
    return ['value' => $picker];
  }

  /**
   * Shows the swatches in the form, without the picker dialog.
   */
  public static function inline(array $element): array {
    unset($element['field']);
    $element['#attached']['library'] = array_values(array_diff($element['#attached']['library'] ?? [], ['meck_colors/picker']));
    // The swatch styles, without the dialog script.
    $element['#attached']['library'][] = 'meck_colors/swatch';
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      if (($value['value'] ?? '') === '') {
        $value['value'] = NULL;
      }
    }
    return $values;
  }

}
