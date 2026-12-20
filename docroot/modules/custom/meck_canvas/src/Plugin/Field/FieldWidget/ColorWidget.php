<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element\Radios;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_colors\Element\ColorPicker;

/**
 * The Meck color picker's choices, as Canvas can show them.
 *
 * For a palette-ref prop (a section background) it offers the palette; for a
 * list of colors (a card's background) only those colors. It stores the
 * palette ref, as Layout Builder blocks do.
 *
 * Canvas draws its forms with React and follows only standard Drupal radios,
 * so the Meck color picker element (one radio per swatch, in a dialog) does
 * not save there. This widget asks the Meck color picker which colors to
 * offer, in its order and with its names (so hidden colors, #refs and the
 * site default group work the same), and shows them as standard radios.
 * Each radio button is painted as its color's swatch (css/color-widget.css).
 */
#[FieldWidget(
  id: 'meck_canvas_color',
  label: new TranslatableMarkup('Meck color picker'),
  field_types: ['string', 'list_string'],
)]
final class ColorWidget extends WidgetBase {

  /**
   * A list's "no color" value.
   */
  private const NONE = 'none';

  /**
   * The "no color" choice of a palette-ref prop.
   *
   * 0.33.0: was '', but Canvas's radios turn an empty value into "0" (see
   * DrupalRadio.tsx), and an untouched choice could arrive as "undefined";
   * both fail the prop's pattern, so publishing failed with HTTP 422. This
   * value passes the pattern, and ComponentColors::canonical() reads it as
   * no color, so it renders as no background.
   */
  public const EMPTY = 'meck/none';

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $allowed = $this->getFieldSetting('allowed_values');
    $list = is_array($allowed) && $allowed !== [];
    $value = (string) ($items[$delta]->value ?? '');
    if (in_array($value, ['0', 'undefined', self::EMPTY], TRUE)) {
      $value = '';
    }
    $refs = $list ? array_values(array_diff(array_map('strval', array_keys($allowed)), [self::NONE])) : NULL;
    [$options, $hex, $groups] = static::colors($refs, $value);
    // 0.17.0 (Dec. 19, 2026): a section background (bg_color) needs white or
    // County black text at 4.5:1, or the section drops it when it renders
    // (meck_layouts SectionAttributes). Offer only those colors, so a pick
    // never silently shows no background. A saved color that fails stays
    // listed, marked, so the editor can see why.
    $unreadable = [];
    if ($this->fieldDefinition->getName() === 'bg_color' && class_exists('Drupal\\meck_layouts\\SectionSettings')) {
      foreach ($hex as $ref => $color) {
        if (\Drupal\meck_layouts\SectionSettings::textOn(strtolower($color)) === NULL) {
          if ($ref === $value) {
            $unreadable[] = $ref;
          }
          else {
            unset($options[$ref], $hex[$ref], $groups[$ref]);
          }
        }
      }
      $element['#description'] = trim(($element['#description'] ?? '') . ' ' . new TranslatableMarkup('Text on the background is white, County black or black, whichever is readable (4.5:1).'));
    }
    if ($list && isset($allowed[self::NONE])) {
      $options = [self::NONE => (string) $allowed[self::NONE]] + $options;
    }
    elseif (empty($element['#required'])) {
      $options = [self::EMPTY => (string) new TranslatableMarkup('None')] + $options;
    }
    $default = $value !== '' ? $value : ($list ? self::NONE : self::EMPTY);
    return ['value' => [
      '#type' => 'radios',
      '#title' => $element['#title'] ?? $this->fieldDefinition->getLabel(),
      '#description' => $element['#description'] ?? '',
      '#options' => $options,
      '#default_value' => isset($options[$default]) ? $default : NULL,
      '#required' => !empty($element['#required']),
      '#meck_hex' => $hex,
      '#process' => [
        [Radios::class, 'processRadios'],
        [self::class, 'swatches'],
      ],
      '#attached' => ['library' => ['meck_canvas/color_widget']],
    ],
      // 0.16.0 (Dec. 19, 2026): the Meck color picker's look in Canvas. The
      // radios above stay what Canvas saves; js/color-widget.js draws the
      // current color with "Choose…" and the swatches by group in this
      // empty element, and picks a color by clicking its radio. Without
      // JavaScript the radios show as before.
      'picker' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => ['meck-canvas-colors'],
          'data-meck-canvas-colors' => json_encode(array_map(static fn($ref) => [
            'ref' => (string) $ref,
            'name' => preg_replace('/ \\((#[0-9A-Fa-f]+)\\)( · .*)?$/u', '', (string) $options[$ref]) . (in_array($ref, $unreadable, TRUE) ? ' (' . new TranslatableMarkup('too light for white text, too dark for black: no background shows; pick another color') . ')' : ''),
            'hex' => $hex[$ref] ?? '',
            'group' => $groups[$ref] ?? '',
          ], array_keys($options)), JSON_UNESCAPED_UNICODE),
          'data-canvas-no-update' => '',
        ],
        '#attached' => ['library' => ['meck_canvas/color_widget']],
      ],
    ];
  }

  /**
   * The colors the Meck color picker offers: [ref => label], [ref => hex],
   * [ref => group title].
   *
   * @param string[]|null $refs
   *   Only these refs, or NULL for the palette.
   */
  public static function colors(?array $refs, string $value): array {
    $picker = [
      '#type' => 'meck_color_picker',
      '#title' => 'Color',
      '#parents' => ['meck_canvas_color'],
      '#value' => $value,
      '#shades' => FALSE,
      '#refs' => $refs,
      '#extra' => [],
      '#empty_option' => FALSE,
      '#groups' => NULL,
    ];
    $complete = [];
    $built = ColorPicker::processPicker($picker, new FormState(), $complete);
    $options = [];
    $hex = [];
    $groups = [];
    $default_group = NULL;
    $walk = static function (array $element, string $group) use (&$walk, &$options, &$hex, &$groups, &$default_group): void {
      foreach ($element as $key => $child) {
        if (!is_array($child) || str_starts_with((string) $key, '#')) {
          continue;
        }
        if (($child['#type'] ?? '') === 'fieldset') {
          $title = (string) ($child['#title'] ?? '');
          $default_group ??= $title;
          $walk($child, $title);
          continue;
        }
        if (($child['#type'] ?? '') === 'radio') {
          $ref = (string) ($child['#return_value'] ?? '');
          $attributes = $child['#attributes'] ?? [];
          if ($ref === '' || isset($options[$ref])) {
            continue;
          }
          $color = (string) ($attributes['data-hex'] ?? '');
          $label = (string) ($attributes['data-name'] ?? $ref) . ($color !== '' ? ' (' . strtoupper($color) . ')' : '');
          // Name the group of colors outside the site's own palette.
          if ($group !== '' && $group !== $default_group) {
            $label .= ' · ' . $group;
          }
          $options[$ref] = $label;
          $groups[$ref] = $group;
          if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
            $hex[$ref] = $color;
          }
          continue;
        }
        $walk($child, $group);
      }
    };
    $walk($built, '');
    return [$options, $hex, $groups];
  }

  /**
   * Paints each radio button as its color's swatch.
   *
   * Canvas keeps an input's classes (not its wrapper's) and rejects style
   * attributes written as text, so each color gets a class and one small
   * style sheet sets their colors.
   */
  public static function swatches(array $element): array {
    $rules = [];
    foreach ($element['#meck_hex'] ?? [] as $ref => $hex) {
      if (!isset($element[$ref])) {
        continue;
      }
      $class = 'meck-canvas-swatch--' . strtolower(substr($hex, 1));
      $element[$ref]['#attributes']['class'][] = 'meck-canvas-swatch';
      $element[$ref]['#attributes']['class'][] = $class;
      $rules[$class] = 'input.' . $class . ' { background-color: ' . $hex . '; }';
    }
    foreach ([self::NONE, self::EMPTY] as $none) {
      if (isset($element[$none])) {
        $element[$none]['#attributes']['class'][] = 'meck-canvas-swatch';
        $element[$none]['#attributes']['class'][] = 'meck-canvas-swatch--none';
      }
    }
    if ($rules) {
      $element['swatch_styles'] = [
        '#type' => 'html_tag',
        '#tag' => 'style',
        '#value' => implode(' ', $rules),
        '#weight' => -100,
      ];
    }
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      $picked = (string) ($value['value'] ?? '');
      $value['value'] = in_array($picked, ['', '0', 'undefined', self::EMPTY], TRUE) ? NULL : $picked;
    }
    return $values;
  }

}
