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
    $element['#attached']['library'][] = 'meck_canvas/color_widget';
    $rules = [];
    static::plainLabels($element, $rules);
    if ($rules) {
      // One small style sheet for the swatches: Canvas's React rejects a
      // style attribute written as text.
      $element['swatch_styles'] = [
        '#type' => 'html_tag',
        '#tag' => 'style',
        '#value' => implode("\n", $rules),
        '#weight' => -200,
      ];
    }
    return $element;
  }

  /**
   * Radio labels as plain text, with the swatch drawn from a CSS variable.
   *
   * Canvas prints a radio's label as text, so the picker's swatch markup
   * would show as tags. The color name and hex stay readable, and a class
   * per color (with a CSS rule in $rules) paints the radio button itself
   * in that color.
   */
  private static function plainLabels(array &$element, array &$rules): void {
    foreach ($element as $key => &$child) {
      if (!is_array($child) || str_starts_with((string) $key, '#')) {
        continue;
      }
      if (($child['#type'] ?? '') === 'radio') {
        $attributes = $child['#attributes'] ?? [];
        $name = (string) ($attributes['data-name'] ?? strip_tags((string) ($child['#title'] ?? '')));
        $hex = (string) ($attributes['data-hex'] ?? '');
        $child['#title'] = $hex !== '' ? $name . ' (' . strtoupper($hex) . ')' : $name;
        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $hex)) {
          // On the radio itself: Canvas keeps an input's classes, not its
          // wrapper's.
          $class = 'meck-canvas-swatch--' . strtolower(substr($hex, 1));
          $child['#attributes']['class'][] = 'meck-canvas-swatch';
          $child['#attributes']['class'][] = $class;
          $rules[$class] = 'input.' . $class . ' { background-color: ' . $hex . '; }';
        }
        continue;
      }
      static::plainLabels($child, $rules);
    }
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
