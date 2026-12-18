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
 * It offers the icons www allows (the icon picker's own list, a saved icon
 * included), in the solid style that components show, plus the brand icons
 * (logos), and stores the icon's name.
 *
 * Canvas draws its forms with React and saves only standard Drupal elements,
 * and a form of 1,300 radios took seconds to draw. So the saved choice is a
 * standard select, and js/icon-widget.js draws a searchable grid of the
 * icons (from the self-hosted solid webfont) under it; picking an icon there
 * sets the select.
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
    $value = (string) ($items[$delta]->value ?? '');
    $saved = ['icon' => $value, 'style' => 'solid'];
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    $options = $codes = [];
    // Brand icons (logos such as Facebook) have names no other icon uses, and
    // components draw an icon with no solid version in its brand style.
    foreach (IconPicker::iconOptions(['#default_value' => $saved, '#value' => $saved], ['solid', 'brands']) as $name => [$label, $styles]) {
      $icon = $catalog->icon((string) $name);
      $brand = !in_array('solid', $styles, TRUE) && in_array('brands', $styles, TRUE);
      $options[$name] = $brand ? new TranslatableMarkup('@name (brand)', ['@name' => $label]) . '' : (string) $label;
      if ($icon !== NULL && preg_match('/^[0-9a-f]{2,6}$/i', (string) $icon[1])) {
        // "~" marks a glyph from the brands font.
        $codes[$name] = ($brand ? '~' : '') . strtolower((string) $icon[1]);
      }
    }
    $title = $element['#title'] ?? $this->fieldDefinition->getLabel();
    return [
      'value' => [
        '#type' => 'select',
        '#title' => $title,
        '#description' => $element['#description'] ?? '',
        '#options' => $options,
        '#empty_option' => (string) new TranslatableMarkup('No icon'),
        '#empty_value' => '',
        '#default_value' => isset($options[$value]) ? $value : '',
        '#required' => !empty($element['#required']),
        '#attributes' => ['class' => ['meck-canvas-icon-select']],
      ],
      // The grid of icons, drawn by js/icon-widget.js from this list. It only
      // sets the select above, which is what Canvas saves.
      'grid' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => ['meck-canvas-icons'],
          'data-meck-canvas-icons' => json_encode($codes, JSON_FORCE_OBJECT),
          'data-canvas-no-update' => '',
        ],
        '#attached' => ['library' => ['meck_fontawesome/webfont', 'meck_canvas/icon_widget']],
      ],
    ];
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
