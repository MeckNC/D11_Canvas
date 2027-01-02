<?php

declare(strict_types=1);

namespace Drupal\responsive_table_builder\Element;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\FocusFirstCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Attribute\FormElement;
use Drupal\Core\Render\Element\FormElementBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\responsive_table_builder\FormattedText;
use Drupal\responsive_table_builder\TableData;
use Drupal\responsive_table_builder\TablePaste;
use Drupal\responsive_table_builder\TableSettings;
use Drupal\filter\FilterFormatInterface;
use Drupal\meck_component_base\ComponentColors;
use Drupal\meck_component_base\ImportBox;

/**
 * Accessible table builder form element.
 *
 * Shared by the Layout Builder block and the field widget. Every control is a
 * real, labelled form element; add/remove/move buttons are ordinary submit
 * buttons (they work without JavaScript) that are enhanced with AJAX. After an
 * AJAX change, focus moves to a sensible control and the change is announced.
 *
 * 1.5.0: the cells are a compact grid of plain text boxes, with row and
 * column buttons. Rich text (links, bold, lists) and the cell type are set
 * in "Edit cell", one cell at a time, with Drupal's text_format element
 * (CKEditor 5 where the format has an editor). Cells that already hold
 * formatting show a short preview in the grid and are changed only in "Edit
 * cell", so their formatting is never lost. Import uses the shared "Import
 * from Excel or CSV" group (meck_component_base ImportBox).
 *
 * Usage:
 * @code
 * $form['table'] = [
 *   '#type' => 'responsive_table_builder',
 *   '#default_value' => $table,
 *   '#require_content' => TRUE,
 * ];
 * @endcode
 *
 * The submitted value is a normalized table array (see TableData).
 */
#[FormElement('responsive_table_builder')]
class ResponsiveTableBuilder extends FormElementBase {

  /**
   * {@inheritdoc}
   */
  public function getInfo() {
    return [
      '#input' => TRUE,
      '#tree' => TRUE,
      '#default_value' => [],
      '#require_content' => FALSE,
      '#process' => [
        [static::class, 'processBuilder'],
      ],
      '#element_validate' => [
        [static::class, 'validateBuilder'],
      ],
      '#attached' => [
        'library' => [
          'responsive_table_builder/builder',
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function valueCallback(&$element, $input, FormStateInterface $form_state) {
    if ($input === FALSE) {
      return $element['#default_value'] ?? [];
    }
    return is_array($input) ? $input : [];
  }

  /**
   * Returns the form state storage key for one builder instance.
   */
  protected static function storageKey(array $parents): array {
    return ['responsive_table_builder', implode('][', $parents)];
  }

  /**
   * Builds the builder's child elements.
   */
  public static function processBuilder(array &$element, FormStateInterface $form_state, array &$complete_form): array {
    $key = static::storageKey($element['#parents']);
    $state = $form_state->get($key);
    if (!is_array($state) || !isset($state['table'])) {
      $default = $element['#default_value'] ?? [];
      $state = [
        'table' => TableData::normalize(is_array($default) && $default ? $default : TableData::defaults()),
        'message' => '',
        'focus' => '',
        'edit_cell' => NULL,
      ];
      $form_state->set($key, $state);
    }
    $table = $state['table'];
    // Show the last change once, then forget it.
    $element['#rtb_message'] = $state['message'] ?? '';
    $element['#rtb_focus'] = $state['focus'] ?? '';
    if ($element['#rtb_message'] !== '' || $element['#rtb_focus'] !== '') {
      $form_state->set($key, ['message' => '', 'focus' => ''] + $state);
    }
    $row_count = count($table['rows']);
    $col_count = count($table['rows'][0]);
    $edit_cell = static::editCell($state, $row_count, $col_count);
    $element['#rtb_edit_cell'] = $edit_cell;
    $has_content = TableData::hasCellContent($table);
    $formats = TableSettings::formatsForAccount(\Drupal::currentUser());
    $wrapper_id = 'rtb-builder-' . substr(hash('sha256', implode('-', $element['#array_parents'])), 0, 12);
    $name = 'rtb_' . substr(hash('sha256', implode('-', $element['#parents'])), 0, 8);

    $element['#rtb_wrapper_id'] = $wrapper_id;
    $element['#prefix'] = '<div id="' . $wrapper_id . '" class="rtb-builder">';
    $element['#suffix'] = '</div>';

    $button = static function (string $op, int $index, string|TranslatableMarkup $label, string $focus, array $classes = [], ?TranslatableMarkup $aria = NULL) use ($element, $wrapper_id, $name): array {
      $b = [
        '#type' => 'submit',
        '#value' => $label,
        '#name' => $name . '_' . $op . '_' . $index,
        '#submit' => [[static::class, 'submitOperation']],
        '#limit_validation_errors' => [$element['#parents']],
        '#ajax' => [
          'callback' => [static::class, 'ajaxRefresh'],
          'wrapper' => $wrapper_id,
          'progress' => ['type' => 'throbber', 'message' => NULL],
        ],
        '#rtb_op' => $op,
        '#rtb_index' => $index,
        '#rtb_parents' => $element['#parents'],
        '#rtb_array_parents' => $element['#array_parents'],
        '#attributes' => [
          'class' => array_merge(['button--small', 'rtb-builder__op'], $classes),
          'data-rtb-focus' => $focus,
        ],
      ];
      // Short visible text ("Up"); screen readers hear which row or column
      // (the name starts with the visible text, WCAG 2.5.3).
      if ($aria !== NULL) {
        $b['#attributes']['aria-label'] = Html::decodeEntities((string) $aria);
      }
      return $b;
    };

    // Visible note of the last change (AJAX also announces it).
    if ($element['#rtb_message'] !== '') {
      $element['status'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#plain_text' => $element['#rtb_message'],
        '#attributes' => [
          'class' => !empty($state['message_error']) ? ['rtb-builder__status', 'rtb-builder__status--error'] : ['rtb-builder__status'],
          'role' => 'status',
          'tabindex' => '-1',
          'data-rtb-focus' => 'status',
        ],
        '#weight' => -100,
      ];
    }
    $element['help'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => new TranslatableMarkup('Type in the cells as the table looks on a wide screen, or import it from Excel or CSV. HTML typed or pasted into a cell (for example a link) is kept. Use a cell\'s "Edit" button for links, bold, lists or a cell type. Keep headings short: they label every value in their column or row.'),
      '#attributes' => ['class' => ['rtb-builder__help']],
      '#weight' => -99,
    ];

    $element['caption'] = [
      '#type' => 'textfield',
      '#title' => new TranslatableMarkup('Table caption'),
      '#description' => new TranslatableMarkup('A short title that says what the table is about. Screen readers announce it when they reach the table.'),
      '#default_value' => $table['caption'],
      '#maxlength' => 300,
      '#attributes' => ['aria-required' => 'true', 'data-rtb-focus' => 'caption'],
      '#label_attributes' => ['class' => ['js-form-required', 'form-required']],
      '#weight' => -90,
    ];
    $element['caption_display'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Caption display'),
      '#options' => [
        'visible' => new TranslatableMarkup('Visible'),
        'hidden' => new TranslatableMarkup('Visually hidden (screen readers only)'),
      ],
      '#default_value' => $table['caption_display'],
      '#weight' => -89,
    ];
    $element['chart'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Chart above the table (optional)'),
      '#description' => new TranslatableMarkup('Drawn from the numbers in the table, so the two always match. Each row becomes a bar and each column a part of it. It needs a header row, two to six columns of numbers and a number in every cell.'),
      '#options' => [
        '' => new TranslatableMarkup('No chart'),
        'stacked' => new TranslatableMarkup('Bars split into parts'),
      ],
      '#default_value' => $table['chart'],
      '#weight' => -87,
    ];
    $element['description'] = [
      '#type' => 'textarea',
      '#title' => new TranslatableMarkup('Description (optional)'),
      '#description' => new TranslatableMarkup('Shown above the table and announced with it. Use it to explain how the table is organized or to summarize it.'),
      '#default_value' => $table['description'],
      '#rows' => 2,
      '#weight' => -88,
    ];

    // "Import from Excel or CSV" comes first for a new, empty table.
    $element['paste'] = static::buildPaste($state['paste'] ?? [], $has_content, $button, $row_count);
    $element['paste']['#weight'] = $has_content ? -55 : -95;

    $element['headers'] = [
      '#type' => 'fieldset',
      '#title' => new TranslatableMarkup('Headings'),
      '#weight' => -80,
    ];
    $element['headers']['header_row'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('Top row is headings'),
      '#default_value' => $table['header_row'],
    ];
    $element['headers']['header_col'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('First column is headings'),
      '#default_value' => $table['header_col'],
      '#description' => new TranslatableMarkup('Cells follow these two settings. To make one cell a heading or a data cell, use "Edit cell".'),
    ];

    $styles = TableSettings::headerStyles();
    $style_options = ['' => new TranslatableMarkup('Default (theme)')];
    foreach ($styles as $style_key => $style) {
      $style_options[$style_key] = new TranslatableMarkup('@label (contrast @ratio:1)', [
        '@label' => $style['label'],
        '@ratio' => number_format($style['ratio'], 1),
      ]);
    }
    $element['appearance'] = [
      '#type' => 'fieldset',
      '#title' => new TranslatableMarkup('Header colors'),
      '#weight' => -75,
      '#access' => count($style_options) > 1,
    ];
    $element['appearance']['header_style'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Header style'),
      '#description' => new TranslatableMarkup('Background and text colors for header cells. Every style has at least 4.5:1 text contrast.'),
      '#options' => $style_options,
      '#default_value' => isset($styles[TableSettings::styleKey($table['header_style'])]) ? TableSettings::styleKey($table['header_style']) : '',
    ];
    // 1.6.0: the MeckNC Colors picker (button + dialog) shows the header
    // styles as swatches (background with its text color); the saved value
    // is still the style key. Without meck_colors this stays the select.
    if (ComponentColors::available()) {
      $swatches = [];
      foreach ($styles as $style_key => $style) {
        $swatches[$style_key] = [
          'label' => (string) $style_options[$style_key],
          'hex' => (string) $style['background'],
          'text' => (string) $style['text'],
        ];
      }
      $select = $element['appearance']['header_style'];
      $element['appearance']['header_style'] = [
        '#type' => 'meck_color_picker',
        '#title' => $select['#title'],
        '#description' => $select['#description'],
        '#default_value' => $select['#default_value'],
        '#empty_option' => $style_options[''],
        '#refs' => [],
        '#shades' => FALSE,
        '#extra' => $swatches,
        '#extra_title' => new TranslatableMarkup('Header styles'),
        '#attributes' => ['class' => ['meck-component-color']],
      ];
    }
    $style_name = $element['#name'] . '[appearance][header_style]';
    $element['appearance']['header_style_target'] = [
      '#type' => 'radios',
      '#title' => new TranslatableMarkup('Apply the header style to'),
      '#options' => [
        'both' => new TranslatableMarkup('Column and row headers'),
        'col' => new TranslatableMarkup('Column headers only (the header row)'),
        'row' => new TranslatableMarkup('Row headers only (the header column)'),
      ],
      '#default_value' => $table['header_style_target'],
      '#states' => [
        'invisible' => [':input[name="' . $style_name . '"]' => ['value' => '']],
      ],
    ];

    $element['size'] = [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Table size'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['rtb-builder__size']],
      '#weight' => -50,
    ];
    $element['size']['rows'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Number of rows'),
      '#default_value' => $row_count,
      '#min' => 1,
      '#max' => TableData::MAX_ROWS,
      '#description' => new TranslatableMarkup('Including the header row. Maximum @max.', ['@max' => TableData::MAX_ROWS]),
    ];
    $element['size']['cols'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Number of columns'),
      '#default_value' => $col_count,
      '#min' => 1,
      '#max' => TableData::MAX_COLS,
      '#description' => new TranslatableMarkup('Maximum @max.', ['@max' => TableData::MAX_COLS]),
    ];
    $element['size']['apply'] = $button('resize', 0, new TranslatableMarkup('Update table size'), 'resize');
    $element['size']['note'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => new TranslatableMarkup('Making the table smaller removes rows from the bottom and columns from the right.'),
      '#attributes' => ['class' => ['description']],
    ];

    $element['grid'] = static::buildGrid($table, $edit_cell, $button);
    if ($edit_cell !== NULL) {
      $element['cell_editor'] = static::buildCellEditor($table, $edit_cell, $formats, $button);
    }

    $element['mobile'] = [
      '#type' => 'fieldset',
      '#title' => new TranslatableMarkup('Small screens and narrow columns'),
      '#weight' => -40,
    ];
    $element['mobile']['mobile_mode'] = [
      '#type' => 'radios',
      '#title' => new TranslatableMarkup('When the table is narrower than the breakpoint'),
      '#options' => [
        'stack' => new TranslatableMarkup('Stacked cards: each row becomes a card, each value is labelled with its column header'),
        'scroll' => new TranslatableMarkup('Horizontal scroll: keep the table layout in a scrollable, keyboard-focusable area'),
      ],
      '#default_value' => $table['mobile_mode'],
    ];
    $preset = in_array($table['breakpoint'], TableData::BREAKPOINTS, TRUE) ? (string) $table['breakpoint'] : 'custom';
    $element['mobile']['breakpoint'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Breakpoint'),
      '#description' => new TranslatableMarkup('Measured on the space the table has (for example its Layout Builder column), not the whole screen.'),
      '#options' => [
        '480' => new TranslatableMarkup('480 px (small phones)'),
        '640' => new TranslatableMarkup('640 px (phones, default)'),
        '768' => new TranslatableMarkup('768 px (small tablets)'),
        '1024' => new TranslatableMarkup('1024 px (tablets)'),
        'custom' => new TranslatableMarkup('Custom'),
      ],
      '#default_value' => $preset,
    ];
    $breakpoint_name = $element['#name'] . '[mobile][breakpoint]';
    $element['mobile']['custom'] = [
      '#type' => 'number',
      '#title' => new TranslatableMarkup('Custom breakpoint in pixels'),
      '#description' => new TranslatableMarkup('Between 240 and 1920. Custom values need JavaScript; the presets work with CSS alone.'),
      '#default_value' => $table['breakpoint'],
      '#min' => 240,
      '#max' => 1920,
      '#states' => [
        'visible' => [':input[name="' . $breakpoint_name . '"]' => ['value' => 'custom']],
      ],
    ];
    return $element;
  }

  /**
   * Converts the submitted child values into a normalized table.
   */
  protected static function valuesToTable(array $values, array $current, ?array $edit_cell = NULL): array {
    $table = [
      'caption' => $values['caption'] ?? $current['caption'],
      'caption_display' => $values['caption_display'] ?? $current['caption_display'],
      'description' => $values['description'] ?? $current['description'],
      'chart' => $values['chart'] ?? $current['chart'] ?? '',
      'header_row' => !empty($values['headers']['header_row']),
      'header_col' => !empty($values['headers']['header_col']),
      'mobile_mode' => $values['mobile']['mobile_mode'] ?? $current['mobile_mode'],
      'header_style' => $values['appearance']['header_style'] ?? $current['header_style'],
      'header_style_target' => $values['appearance']['header_style_target'] ?? $current['header_style_target'],
      'rows' => [],
    ];
    if (!isset($values['headers'])) {
      $table['header_row'] = $current['header_row'];
      $table['header_col'] = $current['header_col'];
    }
    $breakpoint = $values['mobile']['breakpoint'] ?? NULL;
    $table['breakpoint'] = $breakpoint === 'custom' ? ($values['mobile']['custom'] ?? $current['breakpoint']) : ($breakpoint ?? $current['breakpoint']);
    // The stored table holds the structure; the grid submits plain text for
    // plain cells only (formatted cells are changed in "Edit cell").
    $grid = is_array($values['grid']['scroll']['rows'] ?? NULL) ? $values['grid']['scroll']['rows'] : [];
    foreach ($current['rows'] as $r => $row) {
      foreach ($row as $c => $stored) {
        $cell = $stored;
        $plain = $grid[$r]["c$c"]['plain'] ?? NULL;
        if (is_string($plain) && TableData::isPlain($stored) && trim($plain) !== TableData::plainValue($stored)) {
          $cell = static::plainCell($plain, $stored);
        }
        $table['rows'][$r][$c] = $cell;
      }
    }
    // "Edit cell" is applied whenever it is open (also when the block is
    // saved with it open).
    if ($edit_cell !== NULL && isset($table['rows'][$edit_cell[0]][$edit_cell[1]]) && is_array($values['cell_editor'] ?? NULL)) {
      [$r, $c] = $edit_cell;
      $text = $values['cell_editor']['text'] ?? NULL;
      $type = (string) ($values['cell_editor']['type'] ?? 'auto');
      [$type, $scope] = str_contains($type, ':') ? explode(':', $type, 2) : [$type, 'auto'];
      $table['rows'][$r][$c] = [
        'text' => is_array($text) ? (string) ($text['value'] ?? '') : $table['rows'][$r][$c]['text'],
        'format' => is_array($text) ? (string) ($text['format'] ?? '') : $table['rows'][$r][$c]['format'],
        'type' => $type,
        'scope' => $scope,
        'align' => $table['rows'][$r][$c]['align'] ?? '',
        'valign' => $table['rows'][$r][$c]['valign'] ?? '',
      ];
    }
    // The row alignment menus (1.5.2) set every cell of their row.
    foreach ($table['rows'] as $r => $row) {
      $menu = $grid[$r]['align'] ?? NULL;
      if (is_array($menu)) {
        $table['rows'][$r] = TableData::withRowAlign($row, [
          'align' => (string) ($menu['h'] ?? ''),
          'valign' => (string) ($menu['v'] ?? ''),
        ]);
      }
    }
    return TableData::normalize($table);
  }

  /**
   * Default paste state.
   *
   * @return array<string, mixed>
   *   Text, options, preview and error.
   */
  protected static function pasteDefaults(): array {
    return [
      'text' => '',
      'header_row' => TRUE,
      'header_col' => FALSE,
      'mode' => ImportBox::ADD,
      'open' => FALSE,
      'preview' => NULL,
      'error' => NULL,
    ];
  }

  /**
   * Builds the shared "Import from Excel or CSV" group.
   *
   * Choose file (read in the browser, never uploaded) or paste cells, Sheet,
   * "First row is headings", "First column is headings", Preview, Add or
   * Replace, Import (meck_component_base ImportBox).
   *
   * @param array<string, mixed> $paste
   *   Paste state.
   * @param bool $has_content
   *   Whether the table already has cell content.
   * @param callable $button
   *   Builds an operation button.
   * @param int $row_count
   *   Rows in the table now.
   *
   * @return array<string, mixed>
   *   The details element.
   */
  protected static function buildPaste(array $paste, bool $has_content, callable $button, int $row_count): array {
    $paste += static::pasteDefaults();
    $error = is_array($paste['error']) ? $paste['error'] : NULL;
    $section = [
      '#type' => 'details',
      '#title' => ImportBox::title(),
      '#open' => !$has_content || $paste['open'] || $paste['text'] !== '' || $error || $paste['preview'],
      '#attributes' => ['class' => ['rtb-builder__paste']],
    ];
    // Errors are shown in the field's description, which Drupal links to the
    // field with aria-describedby, and the field is marked invalid.
    $describe = static function (string $field, string|TranslatableMarkup $text) use ($error): array {
      if (!$error || $error['field'] !== $field) {
        return ['#description' => $text];
      }
      return [
        '#description' => Markup::create('<span class="form-item--error-message rtb-builder__paste-error"><strong>' . new TranslatableMarkup('Error:') . '</strong> ' . Html::escape((string) $error['message']) . '</span> ' . Html::escape((string) $text)),
        '#attributes' => ['aria-invalid' => 'true', 'class' => ['error']],
      ];
    };
    // 1.6.2: the sample link sits right above "Choose file" and says it is
    // an .xlsx file and how big it is.
    $section['sample'] = static::sampleLink();
    $section['excel'] = ImportBox::fileChooser([], TableData::MAX_ROWS, (string) new TranslatableMarkup('rows'));
    $section['text'] = NestedArray::mergeDeep([
      '#type' => 'textarea',
      '#title' => ImportBox::labels()['paste'],
      '#default_value' => $paste['text'],
      '#rows' => 6,
      '#resizable' => 'vertical',
      '#attributes' => [
        'class' => ['rtb-builder__paste-text'],
        'data-rtb-paste' => '',
        'data-meck-import-paste' => 'true',
        'data-rtb-focus' => 'paste-text',
        'spellcheck' => 'false',
        'autocomplete' => 'off',
      ],
    ], $describe('text', new TranslatableMarkup('Copy cells from Excel, Google Sheets or a web page and paste them here. Choosing a file fills this box. Links, bold, italics, line breaks and lists are kept; other formatting is not. At most @rows rows and @cols columns.', [
      '@rows' => TableData::MAX_ROWS,
      '@cols' => TableData::MAX_COLS,
    ])));
    $section['header_row'] = [
      '#type' => 'checkbox',
      '#title' => ImportBox::labels()['headings'],
      '#description' => new TranslatableMarkup('The first row becomes the table\'s column headings.'),
      '#default_value' => (bool) $paste['header_row'],
    ];
    $section['header_col'] = [
      '#type' => 'checkbox',
      '#title' => new TranslatableMarkup('First column is headings'),
      '#default_value' => (bool) $paste['header_col'],
    ];
    $section['preview_op'] = $button('paste_preview', 0, ImportBox::labels()['preview'], 'paste_preview');
    if (is_array($paste['preview'])) {
      $section['preview'] = static::buildPreview($paste['preview'] + [
        'mode' => $paste['mode'],
        'current' => $row_count,
        'has_content' => $has_content,
      ]);
    }
    if ($has_content) {
      $section['mode'] = [
        '#type' => 'radios',
        '#title' => ImportBox::labels()['mode'],
        '#options' => [
          ImportBox::ADD => new TranslatableMarkup('Add the rows below the current table'),
          ImportBox::REPLACE => new TranslatableMarkup('Replace the current table'),
        ],
        '#default_value' => $paste['mode'] === ImportBox::REPLACE ? ImportBox::REPLACE : ImportBox::ADD,
        '#description' => new TranslatableMarkup('Replacing keeps the caption, description and display settings.'),
      ];
    }
    $section['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rtb-builder__ops']],
      'import' => $button('paste_import', 0, ImportBox::labels()['import'], 'paste_import', ['button--primary']),
    ];
    return $section;
  }

  /**
   * The sample workbook, relative to the module folder.
   */
  public const SAMPLE = 'assets/responsive-table-sample.xlsx';

  /**
   * The "Download a sample workbook (.xlsx)" link, with type and size.
   *
   * The link text is followed in the same link by "Excel workbook, N KB",
   * so the file type and size are part of its accessible name; a short line
   * says what is in it.
   *
   * @return array<string, mixed>
   *   A render array (a paragraph with the link and its description).
   */
  public static function sampleLink(): array {
    $path = \Drupal::service('extension.list.module')->getPath('responsive_table_builder') . '/' . self::SAMPLE;
    $size = is_file($path) ? (int) filesize($path) : 0;
    $meta = $size > 0
      ? new TranslatableMarkup('Excel workbook, @size', ['@size' => ByteSizeMarkup::create($size)])
      : new TranslatableMarkup('Excel workbook');
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['meck-import__template', 'rtb-builder__sample']],
      'link' => [
        '#type' => 'html_tag',
        '#tag' => 'a',
        '#attributes' => [
          'href' => \Drupal::service('file_url_generator')->generateString($path),
          'download' => basename(self::SAMPLE),
          'type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
          'data-rtb-sample' => '',
        ],
        'text' => ['#plain_text' => (string) new TranslatableMarkup('Download a sample workbook (.xlsx)')],
        'meta' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => ', ' . $meta,
          '#attributes' => ['class' => ['meck-import__file-meta']],
        ],
      ],
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => ' ' . new TranslatableMarkup('A Table sheet laid out the way the table looks (headings in the first row and column) and a How to use this sheet. Choose it below to see how an import works.'),
        '#attributes' => ['class' => ['meck-import__template-about']],
      ],
    ];
  }

  /**
   * Builds the plain-text preview of pasted rows.
   *
   * @param array<string, mixed> $preview
   *   Rows, counts, header options and the import mode.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  protected static function buildPreview(array $preview): array {
    $rows = [];
    foreach ($preview['rows'] as $r => $row) {
      $cells = [];
      foreach ($row as $c => $text) {
        // 1.7.1: cells with (already filtered) HTML preview as they will look.
        $cell = ['data' => static::looksLikeHtml($text)
          ? ['#markup' => Xss::filter($text, TablePaste::HTML_TAGS)]
          : ['#plain_text' => $text]];
        if ($r === 0 && $preview['header_row'] && !$preview['skip_header']) {
          $cell += ['header' => TRUE, 'scope' => 'col'];
        }
        elseif ($c === 0 && $preview['header_col']) {
          $cell += ['header' => TRUE, 'scope' => 'row'];
        }
        $cells[] = $cell;
      }
      $rows[] = $cells;
    }
    $args = [
      '@rows' => $preview['row_count'],
      '@cols' => $preview['col_count'],
      '@current' => $preview['current'],
    ];
    if (!$preview['has_content']) {
      $summary = new TranslatableMarkup('Preview: the table will be @rows rows × @cols columns. Nothing has changed yet.', $args);
    }
    elseif ($preview['mode'] === ImportBox::REPLACE) {
      $summary = new TranslatableMarkup('Preview: @rows rows × @cols columns will replace the @current rows in the table now. Nothing has changed yet.', $args);
    }
    else {
      $summary = new TranslatableMarkup('Preview: @rows rows × @cols columns will be added below the @current rows in the table now. Nothing has changed yet.', $args);
    }
    $build = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['rtb-builder__paste-preview', 'meck-import__preview'],
        'tabindex' => '-1',
        'data-rtb-focus' => 'paste-preview',
      ],
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $summary,
        '#attributes' => ['class' => ['rtb-builder__paste-summary', 'meck-import__summary']],
      ],
    ];
    foreach ($preview['notes'] ?? [] as $i => $note) {
      $build['note_' . $i] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $note,
        '#attributes' => ['class' => ['description']],
      ];
    }
    $build['table'] = [
      '#type' => 'table',
      '#caption' => count($preview['rows']) < $preview['row_count']
        ? new TranslatableMarkup('First @shown of @count rows', [
          '@shown' => count($preview['rows']),
          '@count' => $preview['row_count'],
        ])
        : new TranslatableMarkup('Rows to import'),
      '#rows' => $rows,
      '#attributes' => ['class' => ['rtb-builder__paste-table']],
    ];
    return $build;
  }

  /**
   * The text format for imported cells: the editor's default allowed format.
   *
   * @return array{0: string, 1: bool}
   *   The format ID and whether the format escapes HTML (text is then stored
   *   as-is instead of HTML-escaped).
   */
  protected static function pasteFormat(): array {
    $formats = TableSettings::formatsForAccount(\Drupal::currentUser());
    $id = (string) reset($formats);
    $entity = \Drupal::entityTypeManager()->getStorage('filter_format')->load($id);
    $escapes = FALSE;
    if ($entity instanceof FilterFormatInterface) {
      $filters = $entity->filters();
      $escapes = $filters->has('filter_html_escape') && !empty($filters->get('filter_html_escape')->getConfiguration()['status']);
    }
    return [$id, $escapes];
  }

  /**
   * TRUE when text holds HTML tags (an opening or closing tag, or <br>).
   */
  public static function looksLikeHtml(string $text): bool {
    return (bool) preg_match('#</?[a-z][a-z0-9]*(\s[^<>]*)?/?>#i', $text);
  }

  /**
   * A cell from plain text typed in the grid or imported.
   *
   * @return array{text: string, format: string, type: string, scope: string, align: string, valign: string}
   *   The cell.
   */
  public static function plainCell(string $text, array $keep = []): array {
    $text = trim($text);
    [$format, $escapes] = static::pasteFormat();
    // 1.7.0 (Mike, Dec. 7, 2026): HTML typed, pasted or imported into a cell
    // (for example <a href="…">Form</a>) is kept as HTML in the cell's text
    // format (Full HTML here) and filtered by it on output, instead of
    // showing the tags as text. Other text is escaped as before.
    if (!$escapes && static::looksLikeHtml($text)) {
      $stored = $text;
    }
    else {
      // Quotes need no escaping in element text; keep them readable.
      $stored = $escapes ? $text : htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    return [
      'text' => $stored,
      'format' => $stored === '' ? '' : $format,
      'type' => $keep['type'] ?? 'auto',
      'scope' => $keep['scope'] ?? 'auto',
      'align' => $keep['align'] ?? '',
      'valign' => $keep['valign'] ?? '',
    ];
  }

  /**
   * Handles "Preview" and "Import".
   *
   * @param string $op
   *   The operation: paste_preview or paste_import.
   * @param array<string, mixed> $input
   *   Raw paste input.
   * @param array<string, mixed> $table
   *   The current table, updated on import.
   *
   * @return array{paste: array<string, mixed>, message: string|TranslatableMarkup, focus: string, imported: bool}
   *   The new paste state, status message, focus target and import result.
   */
  protected static function pasteOperation(string $op, array $input, array &$table): array {
    $has_content = TableData::hasCellContent($table);
    $paste = [
      'text' => is_string($input['text'] ?? NULL) ? $input['text'] : '',
      'header_row' => !empty($input['header_row']),
      'header_col' => !empty($input['header_col']),
      'mode' => ($input['mode'] ?? '') === ImportBox::REPLACE || !$has_content ? ImportBox::REPLACE : ImportBox::ADD,
      'open' => TRUE,
    ] + static::pasteDefaults();
    $fail = static function (string $field, TranslatableMarkup $message) use ($paste): array {
      $paste['error'] = ['field' => $field, 'message' => (string) $message];
      return [
        'paste' => $paste,
        'message' => new TranslatableMarkup('Error: @message', ['@message' => $message]),
        'focus' => 'paste-text',
        'imported' => FALSE,
      ];
    };

    if (strlen($paste['text']) > TablePaste::MAX_INPUT) {
      return $fail('text', new TranslatableMarkup('The pasted text is too long. Paste at most @rows rows and @cols columns.', [
        '@rows' => TableData::MAX_ROWS,
        '@cols' => TableData::MAX_COLS,
      ]));
    }
    $grid = TablePaste::parse($paste['text'])['rows'];
    if (!$grid) {
      return $fail('text', new TranslatableMarkup('Choose a file or paste at least one cell. Nothing was found to import.'));
    }
    $notes = [];
    $append = $has_content && $paste['mode'] === ImportBox::ADD;
    // Adding below a table: its headings are already there.
    $skip_header = $append && $paste['header_row'] && count($grid) > 1;
    if ($skip_header) {
      array_shift($grid);
      $notes[] = (string) new TranslatableMarkup('The first row (headings) is skipped: the table already has its headings.');
    }
    $row_count = count($grid);
    $col_count = count($grid[0]);
    $current_rows = count($table['rows']);
    $total_rows = $append ? $current_rows + $row_count : $row_count;
    $total_cols = $append ? max($col_count, count($table['rows'][0])) : $col_count;
    if ($total_rows > TableData::MAX_ROWS || $total_cols > TableData::MAX_COLS) {
      return $fail('text', new TranslatableMarkup('That makes @rows rows and @cols columns. A table can have at most @max_rows rows and @max_cols columns. Import fewer rows or columns, or replace the table.', [
        '@rows' => $total_rows,
        '@cols' => $total_cols,
        '@max_rows' => TableData::MAX_ROWS,
        '@max_cols' => TableData::MAX_COLS,
      ]));
    }
    $cells = [];
    foreach ($grid as $r => $row) {
      foreach ($row as $c => $text) {
        $cell = static::plainCell($text);
        if (mb_strlen($cell['text']) > TableData::MAX_TEXT) {
          return $fail('text', new TranslatableMarkup('Row @r, Column @c of the pasted data is too long (@count characters). The maximum is @max.', [
            '@r' => $r + 1,
            '@c' => $c + 1,
            '@count' => mb_strlen($cell['text']),
            '@max' => TableData::MAX_TEXT,
          ]));
        }
        $cells[$r][$c] = $cell;
      }
    }

    if ($op === 'paste_preview') {
      $paste['preview'] = [
        'rows' => array_slice($grid, 0, TablePaste::PREVIEW_ROWS),
        'row_count' => $row_count,
        'col_count' => $col_count,
        'header_row' => $paste['header_row'],
        'header_col' => $paste['header_col'],
        'skip_header' => $skip_header,
        'notes' => $notes,
      ];
      return [
        'paste' => $paste,
        'message' => new TranslatableMarkup('Preview: @rows rows × @cols columns. Nothing has changed yet. Check it, then select "Import".', [
          '@rows' => $row_count,
          '@cols' => $col_count,
        ]),
        'focus' => 'paste-preview',
        'imported' => FALSE,
      ];
    }

    if ($append) {
      foreach ($table['rows'] as &$row) {
        while (count($row) < $total_cols) {
          $row[] = TableData::emptyCell();
        }
      }
      unset($row);
      foreach ($cells as $row) {
        while (count($row) < $total_cols) {
          $row[] = TableData::emptyCell();
        }
        $table['rows'][] = $row;
      }
      $message = new TranslatableMarkup('@rows rows added below the table. It now has @total rows. Formatting was not kept.', [
        '@rows' => $row_count,
        '@total' => $total_rows,
      ]);
    }
    else {
      $table['rows'] = $cells;
      $table['header_row'] = $paste['header_row'];
      $table['header_col'] = $paste['header_col'];
      $message = new TranslatableMarkup('Imported @rows rows × @cols columns. Formatting was not kept.', [
        '@rows' => $row_count,
        '@cols' => $col_count,
      ]);
    }
    return [
      'paste' => static::pasteDefaults(),
      'message' => $message,
      'focus' => 'status',
      'imported' => TRUE,
    ];
  }

  /**
   * The cell open in "Edit cell", or NULL.
   *
   * @return array{0: int, 1: int}|null
   *   Row and column.
   */
  protected static function editCell(array $state, int $row_count, int $col_count): ?array {
    $cell = $state['edit_cell'] ?? NULL;
    if (!is_array($cell) || count($cell) !== 2) {
      return NULL;
    }
    [$r, $c] = array_map('intval', array_values($cell));
    return $r >= 0 && $r < $row_count && $c >= 0 && $c < $col_count ? [$r, $c] : NULL;
  }

  /**
   * Builds the grid: one plain text box per cell, row and column buttons.
   *
   * @param array<string, mixed> $table
   *   The table.
   * @param array{0: int, 1: int}|null $edit_cell
   *   The cell open in "Edit cell".
   * @param callable $button
   *   Builds an operation button.
   *
   * @return array<string, mixed>
   *   The grid fieldset.
   */
  protected static function buildGrid(array $table, ?array $edit_cell, callable $button): array {
    $row_count = count($table['rows']);
    $col_count = count($table['rows'][0]);
    $grid = [
      '#type' => 'fieldset',
      '#title' => new TranslatableMarkup('Table cells (@rows rows × @cols columns)', [
        '@rows' => $row_count,
        '@cols' => $col_count,
      ]),
      '#attributes' => ['class' => ['rtb-builder__grid-wrap']],
      '#weight' => -60,
    ];
    $header = [
      [
        'data' => [
          '#markup' => '<span class="visually-hidden">' . new TranslatableMarkup('Row') . '</span>',
        ],
        'class' => ['rtb-grid__corner'],
      ],
    ];
    // Column buttons are a first body row: buttons in #header would not be
    // processed as form elements.
    $colops = [
      'label' => [
        '#markup' => '<span class="visually-hidden">' . new TranslatableMarkup('Column buttons') . '</span>',
        '#wrapper_attributes' => ['class' => ['rtb-grid__rowhead']],
      ],
    ];
    for ($c = 0; $c < $col_count; $c++) {
      $cn = $c + 1;
      $header[] = ['data' => new TranslatableMarkup('Column @n', ['@n' => $cn]), 'scope' => 'col'];
      $ops = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rtb-grid__ops']],
      ];
      if ($c > 0) {
        $ops['left'] = $button('col_left', $c, new TranslatableMarkup('Left'), "col_left-$c", ['rtb-grid__op'], new TranslatableMarkup('Left: move column @n left', ['@n' => $cn]));
      }
      if ($c < $col_count - 1) {
        $ops['right'] = $button('col_right', $c, new TranslatableMarkup('Right'), "col_right-$c", ['rtb-grid__op'], new TranslatableMarkup('Right: move column @n right', ['@n' => $cn]));
      }
      if ($col_count > 1) {
        $ops['remove'] = $button(
          'col_remove',
          $c,
          new TranslatableMarkup('Remove'),
          "col_remove-$c",
          ['rtb-grid__op', 'rtb-builder__op--remove'],
          new TranslatableMarkup('Remove column @n', ['@n' => $cn]),
        );
      }
      $colops["c$c"] = $ops;
    }
    $colops['align'] = ['#markup' => ''];
    $colops['ops'] = ['#markup' => ''];
    $header[] = ['data' => new TranslatableMarkup('Row alignment')];
    $header[] = ['data' => new TranslatableMarkup('Row buttons')];
    $grid['scroll'] = [
      '#type' => 'container',
      // Wide tables scroll inside the tray; the region can be scrolled with
      // the keyboard.
      '#attributes' => [
        'class' => ['rtb-grid__scroll'],
        'role' => 'region',
        'tabindex' => '0',
        'aria-label' => new TranslatableMarkup('Table cells, scrolls sideways'),
      ],
    ];
    $grid['scroll']['rows'] = [
      '#type' => 'table',
      '#header' => $header,
      '#attributes' => ['class' => ['rtb-grid']],
      'colops' => $colops,
    ];
    foreach ($table['rows'] as $r => $row) {
      $rn = $r + 1;
      $grid['scroll']['rows'][$r]['label'] = [
        '#markup' => '<span class="rtb-grid__label">' . new TranslatableMarkup('Row @n', ['@n' => $rn]) . '</span>',
        '#wrapper_attributes' => ['class' => ['rtb-grid__rowhead']],
      ];
      foreach ($row as $c => $cell) {
        $cn = $c + 1;
        [$tag] = TableData::resolveCell($table, $r, $c);
        $marks = [];
        if ($tag === 'th') {
          $marks[] = (string) new TranslatableMarkup('heading');
        }
        $item = [
          '#type' => 'container',
          '#attributes' => ['class' => array_merge(['rtb-grid__cell'], $tag === 'th' ? ['rtb-grid__cell--th'] : [])],
        ];
        if ($edit_cell === [$r, $c]) {
          $item['editing'] = [
            '#markup' => '<span class="rtb-grid__editing">' . new TranslatableMarkup('Row @r, Column @c: being edited below', [
              '@r' => $rn,
              '@c' => $cn,
            ]) . '</span>',
          ];
        }
        elseif (TableData::isPlain($cell)) {
          $item['plain'] = [
            '#type' => 'textfield',
            '#title' => new TranslatableMarkup('Row @r, Column @c', ['@r' => $rn, '@c' => $cn]),
            '#title_display' => 'invisible',
            '#default_value' => TableData::plainValue($cell),
            '#maxlength' => TableData::MAX_TEXT,
            '#size' => 14,
            '#attributes' => ['data-rtb-focus' => "cell-$r-$c", 'class' => ['rtb-grid__input']],
          ];
        }
        else {
          $plain = TableData::plainOf($cell['text']);
          $marks[] = (string) new TranslatableMarkup('formatted');
          $item['preview'] = [
            '#markup' => '<span class="rtb-grid__preview" data-rtb-focus="cell-' . $r . '-' . $c . '" tabindex="-1"><span class="visually-hidden">'
              . new TranslatableMarkup('Row @r, Column @c:', [
                '@r' => $rn,
                '@c' => $cn,
              ])
              . ' </span>'
              . Html::escape(mb_strlen($plain) > 60
                ? mb_substr($plain, 0, 59) . '…'
                : ($plain === '' ? (string) new TranslatableMarkup('(image or other content)') : $plain))
              . '</span>',
          ];
        }
        if ($marks) {
          $item['marks'] = [
            '#markup' => '<span class="rtb-grid__marks">(' . Html::escape(implode(', ', $marks)) . ')</span>',
          ];
        }
        // 1.7.0 (Mike, Dec. 7, 2026): every cell has its own "Edit" button
        // that opens the rich text editor (links, bold, lists) for it, so
        // formatting is not hidden behind the "Cell to edit" picker.
        if ($edit_cell !== [$r, $c]) {
          $item['edit'] = $button('cell_edit_at', $r * 1000 + $c, new TranslatableMarkup('Edit'), 'cell-editor', ['rtb-grid__edit'], new TranslatableMarkup('Edit Row @r, Column @c (links, bold, lists)', ['@r' => $rn, '@c' => $cn]));
        }
        $grid['scroll']['rows'][$r]["c$c"] = $item;
      }
      // Row alignment (1.5.2): applies to every cell in the row. The visible
      // labels are short; the hidden part names the row for screen readers.
      $row_align = TableData::rowAlign($row);
      $grid['scroll']['rows'][$r]['align'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rtb-grid__align']],
        'h' => [
          '#type' => 'select',
          '#title' => new TranslatableMarkup('Horizontal<span class="visually-hidden">, row @n</span>', ['@n' => $rn]),
          '#options' => static::alignOptions(),
          '#default_value' => $row_align['align'],
          '#attributes' => ['data-rtb-focus' => "align-$r", 'class' => ['rtb-grid__align-select']],
        ],
        'v' => [
          '#type' => 'select',
          '#title' => new TranslatableMarkup('Vertical<span class="visually-hidden">, row @n</span>', ['@n' => $rn]),
          '#options' => static::valignOptions(),
          // "Top" is the theme default, stored as ''.
          '#default_value' => $row_align['valign'] === 'top' ? '' : $row_align['valign'],
          '#attributes' => ['data-rtb-focus' => "valign-$r", 'class' => ['rtb-grid__align-select']],
        ],
      ];
      $ops = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rtb-grid__ops']],
      ];
      if ($r > 0) {
        $ops['up'] = $button('row_up', $r, new TranslatableMarkup('Up'), "row_up-$r", ['rtb-grid__op'], new TranslatableMarkup('Up: move row @n up', ['@n' => $rn]));
      }
      if ($r < $row_count - 1) {
        $ops['down'] = $button('row_down', $r, new TranslatableMarkup('Down'), "row_down-$r", ['rtb-grid__op'], new TranslatableMarkup('Down: move row @n down', ['@n' => $rn]));
      }
      if ($row_count > 1) {
        $ops['remove'] = $button(
          'row_remove',
          $r,
          new TranslatableMarkup('Remove'),
          "row_remove-$r",
          ['rtb-grid__op', 'rtb-builder__op--remove'],
          new TranslatableMarkup('Remove row @n', ['@n' => $rn]),
        );
      }
      $grid['scroll']['rows'][$r]['ops'] = $ops;
    }
    $grid['add'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rtb-builder__ops']],
      'row' => $button('row_add', 0, new TranslatableMarkup('Add row'), 'row_add', ['rtb-builder__op--add']),
      'col' => $button('col_add', 0, new TranslatableMarkup('Add column'), 'col_add', ['rtb-builder__op--add']),
    ];
    $grid['add']['row']['#access'] = $row_count < TableData::MAX_ROWS;
    $grid['add']['col']['#access'] = $col_count < TableData::MAX_COLS;
    // "Edit cell": rich text and the cell type, one cell at a time.
    $options = [];
    foreach ($table['rows'] as $r => $row) {
      foreach ($row as $c => $cell) {
        $plain = TableData::plainOf($cell['text']);
        $options["$r:$c"] = new TranslatableMarkup('Row @r, Column @c: @text', [
          '@r' => $r + 1,
          '@c' => $c + 1,
          '@text' => $plain === '' ? (string) new TranslatableMarkup('(empty)') : (mb_strlen($plain) > 40 ? mb_substr($plain, 0, 39) . '…' : $plain),
        ]);
      }
    }
    $grid['edit'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rtb-builder__edit-pick']],
      'cell' => [
        '#type' => 'select',
        '#title' => new TranslatableMarkup('Cell to edit'),
        '#description' => new TranslatableMarkup('For links, bold, lists or line breaks, or to make one cell a heading or a data cell.'),
        '#options' => $options,
        '#default_value' => $edit_cell !== NULL ? implode(':', $edit_cell) : '0:0',
      ],
      'go' => $button('cell_edit', 0, new TranslatableMarkup('Edit cell'), 'cell_edit'),
    ];
    return $grid;
  }

  /**
   * Horizontal alignment options for the row menus.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Options keyed by stored value; '' follows the theme.
   */
  public static function alignOptions(): array {
    return [
      '' => new TranslatableMarkup('Theme default'),
      'left' => new TranslatableMarkup('Left'),
      'center' => new TranslatableMarkup('Center'),
      'right' => new TranslatableMarkup('Right'),
    ];
  }

  /**
   * Vertical alignment options for the row menus.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Options keyed by stored value; '' is the theme default (top).
   */
  public static function valignOptions(): array {
    return [
      '' => new TranslatableMarkup('Top (default)'),
      'middle' => new TranslatableMarkup('Middle'),
      'bottom' => new TranslatableMarkup('Bottom'),
    ];
  }

  /**
   * Builds "Edit cell": one rich-text editor and the cell type.
   *
   * @param array<string, mixed> $table
   *   The table.
   * @param array{0: int, 1: int} $edit_cell
   *   Row and column.
   * @param string[] $formats
   *   The formats the editor may use.
   * @param callable $button
   *   Builds an operation button.
   *
   * @return array<string, mixed>
   *   The fieldset.
   */
  protected static function buildCellEditor(array $table, array $edit_cell, array $formats, callable $button): array {
    [$r, $c] = $edit_cell;
    $cell = $table['rows'][$r][$c];
    $rn = $r + 1;
    $cn = $c + 1;
    [$tag] = TableData::resolveCell($table, $r, $c);
    $hint = [];
    if ($tag === 'th') {
      $hint[] = (string) new TranslatableMarkup('Heading cell: keep it short, a few words. It labels every value in its column or row and is repeated in the stacked mobile view.');
      $plain = TableData::plainOf($cell['text']);
      if (mb_strlen($plain) > TableData::HEADER_HINT) {
        $hint[] = (string) new TranslatableMarkup('This heading is @count characters long; consider shortening it to @max or fewer.', [
          '@count' => mb_strlen($plain),
          '@max' => TableData::HEADER_HINT,
        ]);
      }
    }
    $cell_formats = $formats;
    // A saved format that no longer exists or is disabled is dropped: the
    // cell then gets the editor's default format.
    $cell_format = FormattedText::usable($cell['format']);
    if ($cell_format !== NULL && !in_array($cell_format, $cell_formats, TRUE)) {
      // Keep the cell's own format so core can apply its access rules (an
      // editor without access to it gets a disabled field).
      $cell_formats[] = $cell_format;
    }
    $text = $cell['text'];
    $editor = [
      '#type' => 'fieldset',
      '#title' => new TranslatableMarkup('Edit cell: Row @r, Column @c', ['@r' => $rn, '@c' => $cn]),
      '#attributes' => ['class' => ['rtb-builder__cell-editor']],
      '#weight' => -58,
    ];
    $editor['focus'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => new TranslatableMarkup('Editing Row @r, Column @c. Select "Done" to put the change in the table.', [
        '@r' => $rn,
        '@c' => $cn,
      ]),
      '#attributes' => ['class' => ['rtb-builder__editing'], 'tabindex' => '-1', 'data-rtb-focus' => 'cell-editor'],
    ];
    $editor['text'] = [
      '#type' => 'text_format',
      '#title' => new TranslatableMarkup('Cell content'),
      '#default_value' => $text,
      '#format' => $cell_format ?? reset($formats),
      '#allowed_formats' => $cell_formats,
      '#rows' => 4,
      '#description' => $hint ? implode(' ', $hint) : NULL,
    ];
    $editor['type'] = [
      '#type' => 'select',
      '#title' => new TranslatableMarkup('Cell type'),
      '#options' => [
        'auto' => new TranslatableMarkup('Automatic (follows "Top row is headings" and "First column is headings")'),
        'td' => new TranslatableMarkup('Data cell'),
        'th:col' => new TranslatableMarkup('Column heading'),
        'th:row' => new TranslatableMarkup('Row heading'),
      ],
      '#default_value' => $cell['type'] === 'th' ? 'th:' . ($cell['scope'] === 'auto' ? ($r === 0 ? 'col' : 'row') : $cell['scope']) : $cell['type'],
    ];
    $editor['ops'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rtb-builder__ops']],
      'done' => $button('cell_done', 0, new TranslatableMarkup('Done'), 'cell_done', ['button--primary']),
      'cancel' => $button('cell_cancel', 0, new TranslatableMarkup('Cancel'), 'cell_cancel'),
    ];
    return $editor;
  }

  /**
   * Validates the builder and sets its value to the normalized table.
   */
  public static function validateBuilder(array &$element, FormStateInterface $form_state, array &$complete_form): void {
    $state = $form_state->get(static::storageKey($element['#parents']));
    $current = $state['table'] ?? TableData::defaults();
    $values = $form_state->getValue($element['#parents']);
    $edit_cell = static::editCell(is_array($state) ? $state : [], count($current['rows']), count($current['rows'][0]));
    $table = static::valuesToTable(is_array($values) ? $values : [], $current, $edit_cell);

    $trigger = $form_state->getTriggeringElement();
    $is_own_op = isset($trigger['#rtb_op']) && ($trigger['#rtb_parents'] ?? NULL) === $element['#parents'];
    if (!$is_own_op) {
      $has_cells = TableData::hasCellContent($table);
      if ($has_cells && $table['caption'] === '') {
        $form_state->setError($element['caption'], new TranslatableMarkup('Table caption is required.'));
      }
      elseif (!$has_cells && (!empty($element['#require_content']) || !empty($element['#required']) || $table['caption'] !== '')) {
        $target = $element['grid']['scroll']['rows'][0]['c0']['plain'] ?? $element['grid'] ?? $element;
        $form_state->setError($target, new TranslatableMarkup('Add content to at least one table cell.'));
      }
      $text = $values['cell_editor']['text']['value'] ?? NULL;
      if (is_string($text) && mb_strlen($text) > TableData::MAX_TEXT && isset($element['cell_editor']['text']['value'])) {
        $form_state->setError($element['cell_editor']['text']['value'], new TranslatableMarkup('The cell is too long (@count characters, including formatting). The maximum is @max.', [
          '@count' => mb_strlen($text),
          '@max' => TableData::MAX_TEXT,
        ]));
      }
      $bp = $values['mobile']['breakpoint'] ?? NULL;
      $custom = $values['mobile']['custom'] ?? '';
      if ($bp === 'custom' && (!is_numeric($custom) || $custom < 240 || $custom > 1920)) {
        $form_state->setError($element['mobile']['custom'], new TranslatableMarkup('Custom breakpoint must be a number between 240 and 1920.'));
      }
    }
    $form_state->setValueForElement($element, $table);
  }

  /**
   * Submit handler for add/remove/move/resize buttons.
   */
  public static function submitOperation(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $parents = $trigger['#rtb_parents'];
    $key = static::storageKey($parents);
    $table = $form_state->getValue($parents);
    if (!is_array($table) || !isset($table['rows'])) {
      $table = $form_state->get($key)['table'] ?? TableData::defaults();
    }
    $i = (int) $trigger['#rtb_index'];
    $old_state = $form_state->get($key) ?? [];
    $edit = static::editCell(is_array($old_state) ? $old_state : [], count($table['rows']), count($table['rows'][0]));
    $rows = $table['rows'];
    $row_count = count($rows);
    $col_count = count($rows[0]);
    $message = '';
    $focus = '';
    // Keep pasted text across other operations; drop stale errors.
    $paste = ['error' => NULL] + ($form_state->get($key)['paste'] ?? static::pasteDefaults());

    switch ($trigger['#rtb_op']) {
      case 'paste_preview':
      case 'paste_import':
        $input = NestedArray::getValue($form_state->getUserInput(), array_merge($parents, ['paste'])) ?? [];
        $result = static::pasteOperation($trigger['#rtb_op'], is_array($input) ? $input : [], $table);
        $paste = $result['paste'];
        $message = $result['message'];
        $focus = $result['focus'];
        if ($result['imported']) {
          $rows = $table['rows'];
          $edit = NULL;
        }
        break;

      case 'cell_edit':
        $pick = (string) (NestedArray::getValue(
          $form_state->getUserInput(),
          array_merge($parents, ['grid', 'edit', 'cell']),
        ) ?? '0:0');
        [$r, $c] = array_map('intval', explode(':', $pick . ':0'));
        if (isset($rows[$r][$c])) {
          $edit = [$r, $c];
          $message = new TranslatableMarkup('Editing Row @r, Column @c below the table.', [
            '@r' => $r + 1,
            '@c' => $c + 1,
          ]);
          $focus = 'cell-editor';
        }
        break;

      case 'cell_edit_at':
        [$r, $c] = [intdiv($i, 1000), $i % 1000];
        if (isset($rows[$r][$c])) {
          $edit = [$r, $c];
          $message = new TranslatableMarkup('Editing Row @r, Column @c below the table.', [
            '@r' => $r + 1,
            '@c' => $c + 1,
          ]);
          $focus = 'cell-editor';
        }
        break;

      case 'cell_done':
        if ($edit !== NULL) {
          $message = new TranslatableMarkup('Row @r, Column @c updated.', ['@r' => $edit[0] + 1, '@c' => $edit[1] + 1]);
          $focus = TableData::isPlain($rows[$edit[0]][$edit[1]]) ? 'cell-' . $edit[0] . '-' . $edit[1] : 'cell_edit';
          $edit = NULL;
        }
        break;

      case 'cell_cancel':
        if ($edit !== NULL) {
          // Put the cell back as it was before "Edit cell".
          $before = $old_state['table']['rows'][$edit[0]][$edit[1]] ?? NULL;
          if (is_array($before)) {
            // Keep the row's current alignment (the row menu may have changed).
            $rows[$edit[0]][$edit[1]] = array_intersect_key($rows[$edit[0]][$edit[1]], ['align' => 1, 'valign' => 1]) + $before;
          }
          $message = new TranslatableMarkup('Edit canceled. Row @r, Column @c is unchanged.', [
            '@r' => $edit[0] + 1,
            '@c' => $edit[1] + 1,
          ]);
          $focus = 'cell_edit';
          $edit = NULL;
        }
        break;

      case 'row_add':
        $rows[] = array_fill(0, $col_count, TableData::emptyCell());
        $message = new TranslatableMarkup('Row @n added.', ['@n' => count($rows)]);
        $focus = 'cell-' . (count($rows) - 1) . '-0';
        break;

      case 'row_remove':
        array_splice($rows, $i, 1);
        $edit = $edit !== NULL && $edit[0] !== $i ? [$edit[0] > $i ? $edit[0] - 1 : $edit[0], $edit[1]] : NULL;
        $message = new TranslatableMarkup('Row @n removed. The table now has @count rows.', [
          '@n' => $i + 1,
          '@count' => count($rows),
        ]);
        $focus = count($rows) > 1 ? 'row_remove-' . min($i, count($rows) - 1) : 'row_add';
        break;

      case 'row_up':
      case 'row_down':
        $to = $trigger['#rtb_op'] === 'row_up' ? $i - 1 : $i + 1;
        if ($to >= 0 && $to < $row_count) {
          [$rows[$i], $rows[$to]] = [$rows[$to], $rows[$i]];
          if ($edit !== NULL) {
            $edit[0] = $edit[0] === $i ? $to : ($edit[0] === $to ? $i : $edit[0]);
          }
          $message = new TranslatableMarkup('Row @from moved to position @to.', ['@from' => $i + 1, '@to' => $to + 1]);
          $op = $trigger['#rtb_op'];
          $edge = $op === 'row_up' ? $to === 0 : $to === $row_count - 1;
          $focus = $edge ? ($op === 'row_up' ? 'row_down' : 'row_up') . "-$to" : "$op-$to";
        }
        break;

      case 'col_add':
        foreach ($rows as &$row) {
          $row[] = TableData::emptyCell();
        }
        unset($row);
        $message = new TranslatableMarkup('Column @n added.', ['@n' => $col_count + 1]);
        $focus = "cell-0-$col_count";
        break;

      case 'col_remove':
        foreach ($rows as &$row) {
          array_splice($row, $i, 1);
        }
        unset($row);
        $edit = $edit !== NULL && $edit[1] !== $i ? [$edit[0], $edit[1] > $i ? $edit[1] - 1 : $edit[1]] : NULL;
        $message = new TranslatableMarkup('Column @n removed. The table now has @count columns.', [
          '@n' => $i + 1,
          '@count' => $col_count - 1,
        ]);
        $focus = $col_count - 1 > 1 ? 'col_remove-' . min($i, $col_count - 2) : 'col_add';
        break;

      case 'col_left':
      case 'col_right':
        $to = $trigger['#rtb_op'] === 'col_left' ? $i - 1 : $i + 1;
        if ($to >= 0 && $to < $col_count) {
          foreach ($rows as &$row) {
            [$row[$i], $row[$to]] = [$row[$to], $row[$i]];
          }
          unset($row);
          if ($edit !== NULL) {
            $edit[1] = $edit[1] === $i ? $to : ($edit[1] === $to ? $i : $edit[1]);
          }
          $message = new TranslatableMarkup('Column @from moved to position @to.', [
            '@from' => $i + 1,
            '@to' => $to + 1,
          ]);
          $op = $trigger['#rtb_op'];
          $edge = $op === 'col_left' ? $to === 0 : $to === $col_count - 1;
          $focus = $edge ? ($op === 'col_left' ? 'col_right' : 'col_left') . "-$to" : "$op-$to";
        }
        break;

      case 'resize':
        $input = NestedArray::getValue($form_state->getUserInput(), array_merge($parents, ['size'])) ?? [];
        $new_rows = max(1, min(TableData::MAX_ROWS, (int) ($input['rows'] ?? $row_count)));
        $new_cols = max(1, min(TableData::MAX_COLS, (int) ($input['cols'] ?? $col_count)));
        $rows = array_slice($rows, 0, $new_rows);
        while (count($rows) < $new_rows) {
          $rows[] = [];
        }
        foreach ($rows as &$row) {
          $row = array_slice($row, 0, $new_cols);
          while (count($row) < $new_cols) {
            $row[] = TableData::emptyCell();
          }
        }
        unset($row);
        $message = new TranslatableMarkup('The table is now @rows rows by @cols columns.', [
          '@rows' => $new_rows,
          '@cols' => $new_cols,
        ]);
        $focus = 'resize';
        if ($edit !== NULL && ($edit[0] >= $new_rows || $edit[1] >= $new_cols)) {
          $edit = NULL;
        }
        break;
    }

    $table['rows'] = $rows;
    $form_state->set($key, [
      'table' => TableData::normalize($table),
      'message' => (string) $message,
      'focus' => $focus,
      'edit_cell' => $edit,
      'paste' => $paste,
      'message_error' => !empty($paste['error']),
    ]);
    // Clear the submitted input so the rebuilt form shows the new structure
    // instead of re-applying old values to shifted rows/columns.
    $input = $form_state->getUserInput();
    NestedArray::unsetValue($input, $parents);
    $form_state->setUserInput($input);
    $form_state->setRebuild();
  }

  /**
   * AJAX callback: re-renders the builder, moves focus, announces the change.
   */
  public static function ajaxRefresh(array &$form, FormStateInterface $form_state): AjaxResponse {
    $trigger = $form_state->getTriggeringElement();
    $element = NestedArray::getValue($form, $trigger['#rtb_array_parents']);
    $state = [
      'message' => $element['#rtb_message'] ?? '',
      'focus' => $element['#rtb_focus'] ?? '',
    ];
    $wrapper = '#' . $element['#rtb_wrapper_id'];
    $response = new AjaxResponse();
    $response->addCommand(new ReplaceCommand($wrapper, $element));
    if (!empty($state['message'])) {
      $response->addCommand(new AnnounceCommand($state['message']));
    }
    if (!empty($state['focus'])) {
      $response->addCommand(new FocusFirstCommand($wrapper . ' [data-rtb-focus="' . $state['focus'] . '"]'));
    }
    return $response;
  }

}
