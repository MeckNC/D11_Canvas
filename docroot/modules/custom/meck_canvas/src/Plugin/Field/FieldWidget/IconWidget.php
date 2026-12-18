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
 * The Font Awesome icon choice for a component's icon in Canvas.
 *
 * It offers the icons www allows (the Font Awesome icon picker's own list,
 * a saved icon included), by name, in the solid style that components show.
 * Canvas draws its forms with React: the icon picker's grid and dialog do
 * not save there, and a form input cannot show a glyph, so the choice is a
 * list (type a name to jump to it). It stores the icon's name.
 */
#[FieldWidget(
  id: 'meck_canvas_icon',
  label: new TranslatableMarkup('Font Awesome icon list'),
  field_types: ['string'],
)]
final class IconWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $value = (string) ($items[$delta]->value ?? '');
    $options = [];
    foreach (IconPicker::iconOptions(['#default_value' => ['icon' => $value, 'style' => 'solid'], '#value' => ['icon' => $value, 'style' => 'solid']], ['solid']) as $name => [$label]) {
      $options[$name] = (string) $label;
    }
    return ['value' => [
      '#type' => 'select',
      '#title' => $element['#title'] ?? $this->fieldDefinition->getLabel(),
      '#description' => $element['#description'] ?? '',
      '#options' => $options,
      '#empty_option' => new TranslatableMarkup('No icon'),
      '#empty_value' => '',
      '#default_value' => isset($options[$value]) ? $value : '',
      '#required' => !empty($element['#required']),
    ]];
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      $icon = (string) ($value['value'] ?? '');
      $value['value'] = $icon === '' ? NULL : $icon;
    }
    return $values;
  }

}
