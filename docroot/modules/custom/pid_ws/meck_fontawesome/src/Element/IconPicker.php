<?php

declare(strict_types=1);

namespace Drupal\meck_fontawesome\Element;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Attribute\FormElement;
use Drupal\Core\Render\Element\FormElementBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_fontawesome\AllowedList;
use Drupal\meck_fontawesome\Icon;

/**
 * The visual icon picker: #type meck_fa_icon_picker.
 *
 * Like the MeckNC Colors swatch picker it is built from real radio buttons,
 * so it works with the keyboard (Tab into a group, arrow keys between icons)
 * and screen readers read each icon by name. Only the styles and icons www
 * allows are offered (see AllowedList). A value that is already saved is
 * always offered too, marked "saved", so an existing pick is never lost.
 * With JavaScript a "Search icons" box filters the grid and the grid redraws
 * in the chosen style; without it every allowed icon shows.
 *
 * 1.0.2: with JavaScript the form shows the current icon and a "Choose..."
 * button; the search, the styles and the grid open in the shared picker
 * dialog from meck_colors (X, Save, Cancel, Esc; focus kept inside). A search
 * also finds allowed icons that are only in another allowed style (Brands
 * icons such as android); picking one switches the style to it.
 *
 * Value: ['icon' => 'briefcase' or '', 'style' => 'solid'].
 *
 * Properties:
 * - #title: legend (required for accessibility).
 * - #default_value: ['icon' => ..., 'style' => ...].
 * - #empty_option: label of the "no icon" choice, or FALSE when an icon is
 *   required (default: "No icon").
 */
#[FormElement('meck_fa_icon_picker')]
class IconPicker extends FormElementBase {

  /**
   * {@inheritdoc}
   */
  public function getInfo(): array {
    return [
      '#input' => TRUE,
      '#tree' => TRUE,
      '#empty_option' => NULL,
      '#process' => [[static::class, 'processPicker']],
      '#element_validate' => [[static::class, 'validatePicker']],
      '#theme_wrappers' => ['fieldset'],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function valueCallback(&$element, $input, FormStateInterface $form_state) {
    $default = (array) ($element['#default_value'] ?? []);
    $source = is_array($input) ? $input : $default;
    $icon = Icon::cleanName((string) ($source['icon'] ?? ''));
    return ['icon' => $icon, 'style' => static::shownStyle($icon, (string) ($source['style'] ?? ''))];
  }

  /**
   * The style an icon is shown in: a style that is no longer shipped becomes
   * the one it is drawn in (Regular: Solid), so the form shows what visitors
   * see and saves that.
   */
  protected static function shownStyle(string $icon, string $style): string {
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    if ($style === '' || isset($catalog->styles()[$style])) {
      return $style;
    }
    return $catalog->drawStyle($icon, $style) ?? $style;
  }

  /**
   * The saved value.
   */
  protected static function saved(array $element): array {
    $d = (array) ($element['#default_value'] ?? []);
    $icon = Icon::cleanName((string) ($d['icon'] ?? ''));
    return ['icon' => $icon, 'style' => static::shownStyle($icon, (string) ($d['style'] ?? ''))];
  }

  /**
   * The permission to pick the social media icons.
   */
  public const SOCIAL = 'pick meck social media icons';

  /**
   * TRUE when this person may pick brand icons (Department Webmasters).
   */
  protected static function mayPickBrands(): bool {
    return \Drupal::currentUser()->hasPermission(self::SOCIAL);
  }

  /**
   * Offered styles: key => label.
   *
   * Brands (the social media icons) is offered to people with the permission,
   * and to nobody else, whatever the allowed list says.
   */
  public static function styleOptions(array $element): array {
    /** @var \Drupal\meck_fontawesome\Catalog $catalog */
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    $shipped = $catalog->styles();
    $options = [];
    foreach (\Drupal::service('meck_fontawesome.allowed')->styles() as $key) {
      // Font Awesome style names (Solid, Sharp Light...) are product names.
      $options[$key] = $shipped[$key]['label'];
    }
    unset($options['brands']);
    if (static::mayPickBrands() && isset($shipped['brands'])) {
      $options['brands'] = $shipped['brands']['label'];
    }
    $saved = static::saved($element);
    if ($saved['icon'] !== '' && $saved['style'] !== '' && !isset($options[$saved['style']]) && Icon::isValidStyle($saved['style'])) {
      $label = $shipped[$saved['style']]['label'] ?? ucfirst(str_replace('-', ' ', $saved['style']));
      $options[$saved['style']] = (string) new TranslatableMarkup('@style (saved, not on the allowed list)', ['@style' => $label]);
    }
    return $options;
  }

  /**
   * Labels of the shipped styles: key => label.
   */
  public static function styleLabels(): array {
    return array_map(static fn(array $s): string => (string) $s['label'], \Drupal::service('meck_fontawesome.catalog')->styles());
  }

  /**
   * Offered icons: name => [label, styles], sorted by label.
   */
  public static function iconOptions(array $element, array $styles): array {
    /** @var \Drupal\meck_fontawesome\Catalog $catalog */
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    $list = \Drupal::service('meck_fontawesome.allowed')->current();
    $out = [];
    $names = $list['icons'];
    if (static::mayPickBrands()) {
      $names = array_unique([...$names, ...(in_array('brands', $styles, TRUE) ? $catalog->setBrands() : [])]);
    }
    else {
      $styles = array_values(array_diff($styles, ['brands']));
    }
    foreach ($names as $name) {
      $icon = $catalog->icon($name);
      if ($icon === NULL) {
        continue;
      }
      $has = array_values(array_intersect($icon[2], $styles));
      // Other brands than the social media ones: where the list has Brands.
      if ($has === ['brands'] && !in_array('brands', $list['styles'], TRUE) && !in_array($name, $catalog->setBrands(), TRUE)) {
        continue;
      }
      if ($has !== []) {
        $out[$name] = [$icon[0], $has];
      }
    }
    $saved = static::saved($element);
    if ($saved['icon'] !== '' && !isset($out[$saved['icon']])) {
      $icon = $catalog->icon($saved['icon']);
      $out[$saved['icon']] = [($icon[0] ?? $saved['icon']) . ' ' . new TranslatableMarkup('(saved)'), $icon[2] ?? []];
    }
    uasort($out, static fn(array $a, array $b): int => strnatcasecmp($a[0], $b[0]));
    return $out;
  }

  /**
   * Builds the style radios, the filter box and the icon grid.
   */
  public static function processPicker(array &$element, FormStateInterface $form_state, array &$complete_form): array {
    $element['#attached']['library'][] = 'meck_fontawesome/picker';
    $element['#attributes']['class'][] = 'meck-fa-picker';
    $element['#attributes']['data-meck-fa-picker'] = '';
    // Duotone styles (key => layer method), so a style switch in the browser
    // can add or remove the secondary layer of each preview.
    $duo = [];
    foreach (\Drupal::service('meck_fontawesome.catalog')->styles() as $key => $style) {
      if (!empty($style['duotone'])) {
        $duo[$key] = $style['layer'] ?? 'liga';
      }
    }
    $element['#attributes']['data-meck-fa-duo'] = json_encode($duo, JSON_FORCE_OBJECT);
    // The allowed list lives in State and follows www: never cache the form.
    $element['#cache']['tags'][] = AllowedList::CACHE_TAG;
    $element['#cache']['max-age'] = 0;
    $value = (array) ($element['#value'] ?? []);
    $styles = static::styleOptions($element);
    $icons = static::iconOptions($element, array_keys($styles));
    $style = isset($styles[$value['style'] ?? '']) ? $value['style'] : (string) array_key_first($styles);
    $base = Html::getUniqueId(implode('-', $element['#parents']) . '-fa');
    $id = $base . '-filter';

    if ($styles === []) {
      $element['none'] = [
        '#markup' => '<p>' . new TranslatableMarkup('No icon styles are allowed yet. They are chosen on www, under Appearance > Font Awesome icons.') . '</p>',
      ];
      return $element;
    }
    // 1.0.2: the same pattern as the MeckNC Colors picker (the shared
    // meck_colors/picker_dialog): the form shows the current icon and a
    // "Choose..." button; the search, the styles and the grid open in a
    // dialog with X, Save and Cancel. Hidden until the script builds the
    // dialog, so without JavaScript everything shows inline as before.
    $title = trim(strip_tags((string) ($element['#title'] ?? new TranslatableMarkup('Icon'))));
    $element['field'] = [
      '#type' => 'container',
      '#weight' => -100,
      '#attributes' => ['class' => ['mpd-field', 'meck-fa-picker__field'], 'hidden' => 'hidden'],
      'current' => [
        '#markup' => Markup::create('<span class="mpd-field__preview meck-fa-picker__current" id="' . $base . '-current">'
          . '<span class="visually-hidden">' . new TranslatableMarkup('Current @title:', ['@title' => $title]) . ' </span>'
          . '<span class="meck-fa-picker__current-glyph" aria-hidden="true"></span>'
          . '<span class="mpd-field__name meck-fa-picker__current-name"></span> <span class="mpd-field__meta meck-fa-picker__current-style"></span></span>'),
      ],
      'trigger' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#attributes' => [
          'type' => 'button',
          'class' => ['mpd-open', 'meck-fa-picker__trigger'],
          'id' => $base . '-trigger',
          'aria-haspopup' => 'dialog',
          'aria-expanded' => 'false',
          'aria-controls' => $base . '-dialog',
          'aria-describedby' => $base . '-current',
          'data-title' => $title,
          'data-empty' => (string) ($element['#empty_option'] ?? new TranslatableMarkup('No icon')),
        ],
        'content' => [
          '#markup' => Markup::create(new TranslatableMarkup('Choose…') . '<span class="visually-hidden"> ' . Html::escape($title) . '</span>'),
        ],
      ],
    ];
    $element['style'] = [
      '#type' => 'radios',
      '#title' => new TranslatableMarkup('Icon style'),
      '#options' => $styles,
      '#default_value' => $style,
      '#attributes' => ['class' => ['meck-fa-picker__styles']],
      // 1.0.2: a plain wrapper (not #wrapper_attributes, which Gin Layout
      // Builder's templates drop) so the script can always find the group.
      '#prefix' => '<div class="meck-fa-picker__style-group">',
      '#suffix' => '</div>',
    ];
    $element['filter'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['meck-fa-picker__filter'], 'hidden' => 'hidden'],
      '#value' => Markup::create('<label for="' . $id . '">' . new TranslatableMarkup('Search icons') . '</label> <input type="search" id="' . $id . '" data-meck-fa-filter autocomplete="off" size="24" aria-describedby="' . $id . '-count"> <span class="meck-fa-picker__count" id="' . $id . '-count" aria-live="polite" data-meck-fa-count></span>'),
    ];
    $options = [];
    $empty = $element['#empty_option'] ?? new TranslatableMarkup('No icon');
    if ($empty !== FALSE) {
      $options[''] = Markup::create('<span class="meck-fa-picker__tile"><span class="meck-fa-picker__none" aria-hidden="true"></span><span class="meck-fa-picker__name">' . Html::escape((string) $empty) . '</span></span>');
    }
    $labels = static::styleLabels();
    foreach ($icons as $name => [$label, $has]) {
      $glyph = Icon::markup((string) $name, in_array($style, $has, TRUE) ? $style : ($has[0] ?? $style));
      // 1.0.2: the tile is a span inside the label, so a theme that forces
      // labels inline (Gin Layout Builder) cannot put the name over the
      // border. The style note shows when the icon is not in the chosen
      // style (a search finds icons in every allowed style).
      $only = implode(', ', array_map(static fn(string $k): string => $labels[$k] ?? $k, $has));
      $options[$name] = Markup::create('<span class="meck-fa-picker__tile">' . ($glyph !== '' ? $glyph : '<span class="meck-fa-picker__none" aria-hidden="true"></span>') . '<span class="meck-fa-picker__name">' . Html::escape($label) . '</span><span class="meck-fa-picker__in" hidden>' . Html::escape($only) . '</span></span>');
    }
    $element['icon'] = [
      '#type' => 'radios',
      '#title' => new TranslatableMarkup('Icon'),
      '#options' => $options,
      '#default_value' => isset($options[$value['icon'] ?? '']) ? $value['icon'] : ($empty !== FALSE ? '' : NULL),
      '#attributes' => ['class' => ['meck-fa-picker__grid']],
      '#prefix' => '<div class="meck-fa-picker__icons">',
      '#suffix' => '</div>',
      '#meck_fa_styles' => array_map(static fn(array $i): string => implode(' ', $i[1]), $icons),
      '#after_build' => [[static::class, 'decorateIcons']],
    ];
    return $element;
  }

  /**
   * Adds data-styles and data-name to each icon choice (for the filter).
   */
  public static function decorateIcons(array $element, FormStateInterface $form_state): array {
    foreach ($element['#meck_fa_styles'] ?? [] as $name => $styles) {
      if (isset($element[$name])) {
        $element[$name]['#wrapper_attributes']['class'][] = 'meck-fa-picker__choice';
        $element[$name]['#wrapper_attributes']['data-styles'] = $styles;
        $element[$name]['#wrapper_attributes']['data-name'] = (string) $name;
      }
    }
    if (isset($element[''])) {
      $element['']['#wrapper_attributes']['class'][] = 'meck-fa-picker__choice';
      $element['']['#wrapper_attributes']['data-name'] = '';
    }
    return $element;
  }

  /**
   * The icon must exist in the chosen style (a saved pick may stay as is).
   */
  public static function validatePicker(array &$element, FormStateInterface $form_state, array &$complete_form): void {
    $value = (array) $form_state->getValue($element['#parents']);
    $icon = Icon::cleanName((string) ($value['icon'] ?? ''));
    $style = (string) ($value['style'] ?? '');
    $form_state->setValueForElement($element, ['icon' => $icon, 'style' => $style]);
    if ($icon === '') {
      return;
    }
    $saved = static::saved($element);
    if ($icon === $saved['icon'] && $style === $saved['style']) {
      return;
    }
    /** @var \Drupal\meck_fontawesome\Catalog $catalog */
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    $styles = static::styleOptions($element);
    if (!isset($styles[$style])) {
      $form_state->setError($element, new TranslatableMarkup('@title: pick one of the icon styles shown.', ['@title' => $element['#title'] ?? '']));
      return;
    }
    if (!$catalog->has($icon, $style)) {
      $form_state->setError($element, new TranslatableMarkup('@title: that icon is not available in the @style style. Pick another style or another icon.', [
        '@title' => $element['#title'] ?? '',
        '@style' => $styles[$style],
      ]));
    }
  }

}
