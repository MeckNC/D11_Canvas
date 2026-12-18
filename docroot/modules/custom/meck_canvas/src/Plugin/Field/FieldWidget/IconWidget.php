<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_fontawesome\Element\IconPicker;

/**
 * The Font Awesome icon picker for a component's icon in Canvas.
 *
 * Components store the icon's name and show it in the solid style, so the
 * picker offers solid icons only (no style choice). Its radios are named
 * after the field item ("icon[0][icon]"), so Canvas reads the pick with the
 * mainProperty transform.
 */
#[FieldWidget(
  id: 'meck_canvas_icon',
  label: new TranslatableMarkup('Font Awesome icon picker'),
  field_types: ['string'],
)]
final class IconWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $parents = array_merge($element['#field_parents'] ?? [], [$this->fieldDefinition->getName(), $delta]);
    return ['value' => [
      '#type' => 'meck_fa_icon_picker',
      '#title' => $element['#title'] ?? $this->fieldDefinition->getLabel(),
      '#description' => $element['#description'] ?? '',
      '#parents' => $parents,
      '#default_value' => ['icon' => (string) ($items[$delta]->value ?? ''), 'style' => 'solid'],
      '#empty_option' => empty($element['#required']) ? new TranslatableMarkup('No icon') : FALSE,
      '#process' => [
        [IconPicker::class, 'processPicker'],
        [self::class, 'solidOnly'],
      ],
    ]];
  }

  /**
   * Keeps the solid style: the component shows every icon in it.
   */
  public static function solidOnly(array $element): array {
    if (isset($element['style']['#options']['solid'])) {
      $element['style']['#options'] = ['solid' => $element['style']['#options']['solid']];
      $element['style']['#default_value'] = 'solid';
      $element['style']['#access'] = FALSE;
    }
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      $icon = is_array($value) ? (string) ($value['icon'] ?? $value['value']['icon'] ?? '') : '';
      $value = ['value' => $icon === '' ? NULL : $icon];
    }
    return $values;
  }

}
