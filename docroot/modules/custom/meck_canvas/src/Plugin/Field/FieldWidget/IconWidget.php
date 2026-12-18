<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element\Radios;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_fontawesome\Element\IconPicker;

/**
 * The Font Awesome icon picker for a component's icon in Canvas.
 *
 * It offers the icons www allows (the icon picker's own list, a saved icon
 * included), in the solid style that components show, as a grid of icons
 * with their names and a "Search icons" box. It stores the icon's name.
 *
 * Canvas draws its forms with React and saves only standard Drupal radios,
 * and prints a radio's label as text. So each choice is a standard radio
 * whose button shows the icon: a class per icon and one small style sheet
 * draw its glyph from the self-hosted webfont (css/icon-widget.css). The
 * search box carries data-canvas-no-update, so Canvas does not save it.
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
    foreach (IconPicker::iconOptions(['#default_value' => $saved, '#value' => $saved], ['solid']) as $name => [$label]) {
      $icon = $catalog->icon((string) $name);
      $options[$name] = (string) $label;
      if ($icon !== NULL && preg_match('/^[0-9a-f]{2,6}$/i', (string) $icon[1])) {
        $codes[$name] = strtolower((string) $icon[1]);
      }
    }
    if (empty($element['#required'])) {
      $options = ['' => (string) new TranslatableMarkup('No icon')] + $options;
    }
    $title = $element['#title'] ?? $this->fieldDefinition->getLabel();
    return ['value' => [
      '#type' => 'radios',
      '#title' => $title,
      '#description' => $element['#description'] ?? '',
      '#options' => $options,
      '#default_value' => isset($options[$value]) ? $value : (isset($options['']) ? '' : NULL),
      '#required' => !empty($element['#required']),
      '#meck_codes' => $codes,
      '#process' => [
        [Radios::class, 'processRadios'],
        [self::class, 'glyphs'],
      ],
      '#attributes' => ['class' => ['meck-canvas-icons']],
      '#attached' => ['library' => ['meck_fontawesome/webfont', 'meck_canvas/icon_widget']],
    ]];
  }

  /**
   * Draws each radio button as its icon, and adds the search box.
   */
  public static function glyphs(array $element): array {
    $rules = [];
    foreach (array_keys($element['#options'] ?? []) as $name) {
      $name = (string) $name;
      if (!isset($element[$name])) {
        continue;
      }
      $element[$name]['#attributes']['class'][] = 'meck-canvas-icon';
      $code = $element['#meck_codes'][$name] ?? NULL;
      if ($name === '' || $code === NULL) {
        $element[$name]['#attributes']['class'][] = 'meck-canvas-icon--none';
        continue;
      }
      $class = 'meck-canvas-icon--' . preg_replace('/[^a-z0-9-]/', '', $name);
      $element[$name]['#attributes']['class'][] = $class;
      $element[$name]['#attributes']['data-icon-name'] = $name;
      $rules[] = 'input.' . $class . '::before { content: "\\' . $code . '"; }';
    }
    $element['icon_search'] = [
      '#type' => 'html_tag',
      '#tag' => 'input',
      '#weight' => -100,
      '#attributes' => [
        'type' => 'search',
        'class' => ['meck-canvas-icons__search'],
        'placeholder' => (string) new TranslatableMarkup('Search icons'),
        'aria-label' => (string) new TranslatableMarkup('Search icons'),
        'data-meck-canvas-icon-search' => '',
        // Canvas does not save or preview this box.
        'data-canvas-no-update' => '',
        'autocomplete' => 'off',
      ],
    ];
    if ($rules) {
      $element['icon_styles'] = [
        '#type' => 'html_tag',
        '#tag' => 'style',
        '#value' => implode(' ', $rules),
        '#weight' => -101,
      ];
    }
    return $element;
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
