<?php

declare(strict_types=1);

namespace Drupal\meck_component_base;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Component colors from the MeckNC Colors palette (meck_colors).
 *
 * One table for every Mecklenburg component (1.4.2). It replaces the color
 * lists that were pasted into each component (the 11 Button colors, the 4
 * Backgrounds, the 12 Highlights and the components' own names).
 *
 * Saved values. A color the meck theme already styles is saved, as before,
 * as its theme class name ("primary-color-purple", "color-faded-purple"),
 * so every block that is already saved renders exactly as it did. Each name
 * has a palette ref with the same hex in the County 2020 group
 * (meck_colors 1.0.2), and the picker shows and saves through that ref. A
 * palette color the theme has no class for (only offered for buttons, which
 * are colored with CSS custom properties) is saved as its palette ref, for
 * example "county_2027/teal".
 *
 * Reading. key() maps anything a component ever saved (theme names, the
 * components' own short names like "purple" or "faded-purple", bg-meckco-
 * classes, "none", palette refs) to the saved form above. Renderers that call
 * it, or the classes that use it (ButtonStyles, DisplayOptions, Heading,
 * HeadingSettingsTrait), render old and new values the same way.
 *
 * Without meck_colors (for example a site that has not enabled it yet) the
 * hex values below are used and the editor forms keep their select lists.
 *
 * Rendering (1.5.0, theme-independent components). Components no longer
 * need the meck theme's color classes. Each component stylesheet resets its
 * --meck-block-* variables on its root class, with a literal fallback; a
 * block that picked a non-default color prints only that variable inline
 * on its root (blockStyle()), for example
 * style="--meck-block-accent: var(--meck-county-2027-teal, #337687)".
 */
final class ComponentColors {

  /**
   * Theme color name => palette ref, label and hex (the theme's own hex).
   */
  public const COLORS = [
    'primary-color-purple' => ['ref' => 'county_2020/purple', 'label' => 'Purple', 'hex' => '#211746'],
    'primary-color-teal' => ['ref' => 'county_2020/teal', 'label' => 'Teal', 'hex' => '#00768a'],
    'primary-color-poppy-red' => ['ref' => 'county_2020/poppy_red', 'label' => 'Poppy red', 'hex' => '#ef3e3d'],
    'primary-color-poppy-red-adjusted' => [
      'ref' => 'county_2020/poppy_red_adjusted',
      'label' => 'Poppy red (adjusted)',
      'hex' => '#d93838',
    ],
    'secondary-color-logo-blue' => ['ref' => 'county_2020/logo_blue', 'label' => 'Logo blue', 'hex' => '#001e62'],
    'secondary-color-blue' => ['ref' => 'county_2020/blue', 'label' => 'Blue', 'hex' => '#5aa3d2'],
    'secondary-color-gold' => ['ref' => 'county_2020/gold', 'label' => 'Gold', 'hex' => '#c1962e'],
    'secondary-color-green' => ['ref' => 'county_2020/green', 'label' => 'Green', 'hex' => '#b0d239'],
    'secondary-color-cool-gray' => ['ref' => 'county_2020/cool_grey', 'label' => 'Cool gray', 'hex' => '#a1a1a4'],
    'text-color-black' => ['ref' => 'county_2020/black', 'label' => 'Black', 'hex' => '#333333'],
    'text-color-adjusted-cool-gray' => [
      'ref' => 'county_2020/dark_grey',
      'label' => 'Adjusted cool gray',
      'hex' => '#5d594d',
    ],
    'text-color-white' => ['ref' => 'county_2020/white', 'label' => 'White', 'hex' => '#ffffff'],
    'color-white' => ['ref' => 'county_2020/white', 'label' => 'White', 'hex' => '#ffffff'],
    'color-faded-purple' => ['ref' => 'county_2020/faded_purple', 'label' => 'Faded purple', 'hex' => '#f5f5fa'],
    'color-overlay-gray' => ['ref' => 'county_2020/overlay_gray', 'label' => 'Overlay gray', 'hex' => '#f5f5f6'],
  ];

  /**
   * Role => theme color names offered, in the order the lists had.
   *
   * - button: ButtonStyles::COLORS (the 10 with readable button text).
   * - background: the standard section backgrounds.
   * - highlight: Heading::HIGHLIGHTS (the heading bar).
   * - accent: solid accent colors (bars, borders, tiles). Each component
   *   narrows it to the colors it offered (see the $names arguments).
   */
  public const ROLES = [
    'button' => [
      'primary-color-purple',
      'primary-color-teal',
      'primary-color-poppy-red-adjusted',
      'secondary-color-logo-blue',
      'secondary-color-blue',
      'secondary-color-gold',
      'secondary-color-green',
      'secondary-color-cool-gray',
      'text-color-black',
      'text-color-adjusted-cool-gray',
    ],
    'background' => [
      'color-white',
      'color-faded-purple',
      'color-overlay-gray',
    ],
    'highlight' => [
      'primary-color-teal',
      'primary-color-poppy-red',
      'primary-color-poppy-red-adjusted',
      'primary-color-purple',
      'text-color-black',
      'text-color-adjusted-cool-gray',
      'text-color-white',
      'secondary-color-cool-gray',
      'secondary-color-gold',
      'secondary-color-blue',
      'secondary-color-green',
      'secondary-color-logo-blue',
    ],
    'accent' => [
      'primary-color-purple',
      'primary-color-teal',
      'primary-color-poppy-red',
      'primary-color-poppy-red-adjusted',
      'secondary-color-logo-blue',
      'secondary-color-blue',
      'secondary-color-gold',
      'secondary-color-green',
      'secondary-color-cool-gray',
      'text-color-black',
      'text-color-adjusted-cool-gray',
    ],
  ];

  /**
   * Label of the "no color" choice per role.
   */
  public const EMPTY_LABELS = [
    'button' => 'Theme color (no override)',
    'background' => 'None (use the section background)',
    'highlight' => 'None',
    'accent' => '',
  ];

  /**
   * Roles where any palette color (not only the theme names) may be picked.
   *
   * 1.5.0 (theme-independent components): every role. Components color
   * themselves with --meck-block-* custom properties (blockStyle()), so any
   * visible palette color that passes the role's contrast check
   * (roleColorOk()) works, in every group. Saved theme names are still
   * returned as theme names by key(), so saved blocks render as before.
   */
  public const OPEN_ROLES = ['button', 'background', 'highlight', 'accent'];

  /**
   * The installed MeckNC Colors hex of every palette color, lower case.
   *
   * From meck_colors config/install. Only the literal fallback inside var()
   * (rule 4): a block saved with a palette ref still renders that color
   * while meck_colors is off. The live hex always comes from the --meck-*
   * token.
   */
  public const PALETTE_HEX = [
    'county_2020/black' => '#333333',
    'county_2020/blue' => '#5aa3d2',
    'county_2020/cool_grey' => '#a1a1a4',
    'county_2020/dark_grey' => '#5d594d',
    'county_2020/faded_purple' => '#f5f5fa',
    'county_2020/gold' => '#c1962e',
    'county_2020/green' => '#b0d239',
    'county_2020/logo_blue' => '#001e62',
    'county_2020/overlay_gray' => '#f5f5f6',
    'county_2020/poppy_red' => '#ef3e3d',
    'county_2020/poppy_red_adjusted' => '#d93838',
    'county_2020/purple' => '#211746',
    'county_2020/teal' => '#00768a',
    'county_2020/white' => '#ffffff',
    'county_2027/amber' => '#ecab3b',
    'county_2027/black' => '#000000',
    'county_2027/blush' => '#f1c0b4',
    'county_2027/bright_blue' => '#2058ca',
    'county_2027/burgundy' => '#602138',
    'county_2027/county_blue' => '#283e79',
    'county_2027/county_dark_blue' => '#213f7d',
    'county_2027/dark_teal' => '#1b3b3b',
    'county_2027/gold' => '#b69542',
    'county_2027/green' => '#357320',
    'county_2027/light_orange' => '#df663d',
    'county_2027/light_turquoise' => '#4da7b4',
    'county_2027/lime_green' => '#b5cf55',
    'county_2027/midnight_navy' => '#0f1b33',
    'county_2027/navy' => '#001e62',
    'county_2027/periwinkle' => '#c0cfe9',
    'county_2027/purple' => '#3b1d6c',
    'county_2027/teal' => '#337687',
    'county_2027/white' => '#ffffff',
    'park_and_rec/blue_50' => '#337687',
    'park_and_rec/bright_blue_300' => '#2058ca',
    'park_and_rec/county_blue_50' => '#283e79',
    'park_and_rec/county_blue_600' => '#a9b2c9',
    'park_and_rec/county_dark_blue_200' => '#172c58',
    'park_and_rec/county_dark_blue_400' => '#182549',
    'park_and_rec/dark' => '#0a142f',
    'park_and_rec/dark_gray_400' => '#333333',
    'park_and_rec/light_orange_darker' => '#bf472d',
    'park_and_rec/light_turquoise_200' => '#94cad2',
    'park_and_rec/light_turquoise_50' => '#b8dce1',
    'park_and_rec/park_green' => '#1b3a10',
    'park_and_rec/white' => '#ffffff',
  ];

  /**
   * Default muted/secondary text (dates, counts, notes).
   *
   * Palette County 2020 Dark Grey (county_2020/dark_grey) since 1.5.5; it
   * was USWDS gray-50, which is not a MeckNC Colors palette color.
   */
  public const MUTED_TEXT = '#5d594d';

  /**
   * Darker muted text (USWDS gray-60) used when MUTED_TEXT misses 4.5:1.
   */
  public const MUTED_TEXT_ON_TINT = '#3d4551';

  /**
   * Mid-tone background refs that need MUTED_TEXT_ON_TINT (1.5.1).
   */
  public const BACKGROUND_TINTS = [
    'county_2020/green',
    'county_2027/amber',
    'county_2027/blush',
    'county_2027/lime_green',
    'county_2027/periwinkle',
    'park_and_rec/county_blue_600',
    'park_and_rec/light_turquoise_200',
  ];

  /**
   * Text the components print on a section background (contrast check).
   *
   * Body text #1b1b1b, the link blue #1a4480 and muted text (MUTED_TEXT, or
   * MUTED_TEXT_ON_TINT on a mid-tone tint) must keep 4.5:1 on a background
   * picked from the palette.
   */
  public const BACKGROUND_TEXT = ['#1b1b1b', '#1a4480', self::MUTED_TEXT];

  /**
   * Other names components saved for the same colors => theme name.
   *
   * The components' own short names (Due Date Reminder, Language Access
   * Notice, Tournament Bracket, Interactive Timeline, Project Status Tracker,
   * Plain Language), the theme's "cool-black" highlight, underscores, and
   * "neutral" (Photo Gallery). "none" is the empty choice.
   */
  public const ALIASES = [
    'purple' => 'primary-color-purple',
    'teal' => 'primary-color-teal',
    'logo-blue' => 'secondary-color-logo-blue',
    'gold' => 'secondary-color-gold',
    'blue' => 'secondary-color-blue',
    'green' => 'secondary-color-green',
    'poppy' => 'primary-color-poppy-red',
    'poppy-red' => 'primary-color-poppy-red',
    'poppy-red-adjusted' => 'primary-color-poppy-red-adjusted',
    'black' => 'text-color-black',
    'neutral' => 'text-color-black',
    'text-color-cool-black' => 'text-color-black',
    'white' => 'color-white',
    'faded-purple' => 'color-faded-purple',
    'faded_purple' => 'color-faded-purple',
    'overlay-gray' => 'color-overlay-gray',
    'overlay_gray' => 'color-overlay-gray',
    'none' => '',
  ];

  /**
   * A palette ref: "group/color" or "group/color:dark-1".. "light-6".
   */
  public const REF_PATTERN = '/^[a-z0-9_]+\/[a-z0-9_]+(:(dark|light)-[1-6])?$/';

  /**
   * The theme names of a role, narrowed to $names when given.
   *
   * @return string[]
   *   Theme names, in the order of $names when given, else the role order.
   */
  public static function names(string $role, ?array $names = NULL): array {
    $all = self::ROLES[$role] ?? [];
    return $names === NULL ? $all : array_values(array_intersect($names, $all));
  }

  /**
   * TRUE when the meck_colors palette service can be used.
   */
  public static function available(): bool {
    return \Drupal::hasContainer()
      && \Drupal::hasService('meck_colors.palette')
      && \Drupal::moduleHandler()->moduleExists('meck_colors');
  }

  /**
   * The palette service, or NULL.
   */
  public static function palette(): ?object {
    return static::available() ? \Drupal::service('meck_colors.palette') : NULL;
  }

  /**
   * TRUE for a string shaped like a palette ref.
   */
  public static function isRef(mixed $value): bool {
    return is_string($value) && preg_match(self::REF_PATTERN, $value) === 1;
  }

  /**
   * The palette ref of a theme color name (or alias), or NULL.
   */
  public static function ref(string $name): ?string {
    $name = static::canonical($name);
    return self::COLORS[$name]['ref'] ?? NULL;
  }

  /**
   * A theme name, alias or bg-meckco- class as a theme name ('' if none).
   *
   * Palette refs and unknown values are returned unchanged.
   */
  public static function canonical(string $value): string {
    $value = trim($value);
    // "No color" as Canvas saves it (meck_canvas ColorWidget::EMPTY), and the
    // values a broken pick could leave.
    if (in_array($value, ['meck/none', '0', 'undefined'], TRUE)) {
      return '';
    }
    $value = (string) preg_replace('/^bg-meckco-/', '', $value);
    if (array_key_exists($value, self::ALIASES)) {
      return self::ALIASES[$value];
    }
    return $value;
  }

  /**
   * The value to save and render for a role.
   *
   * @param mixed $value
   *   Anything a component saved or the form submitted: a theme name, an
   *   alias, a bg-meckco- class or a palette ref.
   * @param string $role
   *   A ROLES key.
   * @param bool $aliases
   *   Also read the components' own short names (ALIASES). Off by default
   *   so the shared classes never start coloring a value they ignored
   *   before; the components that saved short names turn it on.
   * @param string[]|null $names
   *   Only these theme names (a subset of the role), or NULL for the role.
   * @param bool|null $open
   *   Also accept palette refs: NULL (default) for the OPEN_ROLES, FALSE
   *   for a fixed list (for example the tournament bracket's Poppy).
   *
   * @return string
   *   The theme name (when the role offers it), a palette ref (open roles
   *   only, when it exists or no palette is installed to check it), or ''.
   */
  public static function key(mixed $value, string $role, bool $aliases = FALSE, ?array $names = NULL, ?bool $open = NULL): string {
    if (!is_string($value) || trim($value) === '') {
      return '';
    }
    $names = static::names($role, $names);
    $value = trim($value);
    if ($aliases) {
      $value = static::canonical($value);
    }
    elseif ($role === 'background') {
      // DisplayOptions::background() always read bg-meckco- classes.
      $value = (string) preg_replace('/^bg-meckco-/', '', $value);
    }
    // White is "text-color-white" on a heading bar, "color-white" elsewhere.
    if ($value === 'color-white' && !in_array('color-white', $names, TRUE) && in_array('text-color-white', $names, TRUE)) {
      $value = 'text-color-white';
    }
    if ($value === 'text-color-white' && !in_array('text-color-white', $names, TRUE) && in_array('color-white', $names, TRUE)) {
      $value = 'color-white';
    }
    if (in_array($value, $names, TRUE)) {
      return $value;
    }
    if (!static::isRef($value)) {
      return '';
    }
    // A ref with a theme name in this role is saved as that name.
    foreach ($names as $name) {
      if (self::COLORS[$name]['ref'] === $value) {
        return $name;
      }
    }
    if (!($open ?? in_array($role, self::OPEN_ROLES, TRUE))) {
      return '';
    }
    $palette = static::palette();
    if ($palette && $palette->resolve($value) === NULL) {
      return '';
    }
    if (!$palette && !isset(self::PALETTE_HEX[$value])) {
      // No palette to check it: only the installed colors are known.
      return '';
    }
    // 1.5.0: the roles opened in 1.5.0 keep the picker's contrast filter
    // when a value is read, so a color the picker never offers is dropped.
    // Buttons keep their 1.4 rule (ButtonStyles checks the text color).
    if ($role !== 'button') {
      $hex = static::hex($value);
      if ($hex === NULL || !static::roleColorOk($role, $hex)) {
        return '';
      }
    }
    return $value;
  }

  /**
   * TRUE for a theme color name (or alias) in COLORS.
   */
  public static function isThemeName(string $value): bool {
    return isset(self::COLORS[static::canonical($value)]);
  }

  /**
   * The CSS custom property of a palette ref: "--meck-county-2027-teal".
   *
   * "group/key:dark-2" gives "--meck-group-key-dark-2" (the meck_colors
   * token names). NULL for anything that is not a ref.
   */
  public static function token(string $ref): ?string {
    if (!static::isRef($ref)) {
      return NULL;
    }
    [$base, $variant] = array_pad(explode(':', $ref, 2), 2, '');
    [$group, $key] = explode('/', $base, 2);
    $slug = static fn(string $id): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($id)), '-');
    return '--meck-' . $slug($group) . '-' . $slug($key) . ($variant !== '' ? '-' . $variant : '');
  }

  /**
   * The CSS value of a saved color: "var(--meck-county-2020-teal, #00768a)".
   *
   * Theme names use their County 2020 token and the theme hex as the
   * literal fallback, so they look exactly as the theme class did. Refs use
   * their token and the palette hex (or the installed hex) as fallback.
   * NULL for '' and unknown values.
   */
  public static function cssValue(string $value): ?string {
    $value = static::canonical($value);
    if ($value === '') {
      return NULL;
    }
    if (isset(self::COLORS[$value])) {
      $ref = self::COLORS[$value]['ref'];
      return 'var(' . static::token($ref) . ', ' . strtolower(self::COLORS[$value]['hex']) . ')';
    }
    if (!static::isRef($value)) {
      return NULL;
    }
    $hex = NULL;
    $palette = static::palette();
    if ($palette) {
      $hex = $palette->hex($value);
    }
    $hex = is_string($hex) && $hex !== '' ? $hex : (self::PALETTE_HEX[$value] ?? NULL);
    if ($hex === NULL || !preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
      return NULL;
    }
    return 'var(' . static::token($value) . ', ' . strtolower($hex) . ')';
  }

  /**
   * The inline style for a component root: only the non-default picks.
   *
   * @param array<string, string> $picks
   *   Block role (accent, bg, highlight...) => saved value. Pass '' for a
   *   role left on its default; it is skipped, so a default block carries
   *   no inline style (rule 3).
   *
   * @return string
   *   For example "--meck-block-accent: var(--meck-county-2027-teal,
   *   #337687)", or ''.
   */
  public static function blockStyle(array $picks): string {
    $out = [];
    foreach ($picks as $role => $value) {
      if (!is_string($value) || $value === '' || !preg_match('/^[a-z0-9-]+$/', (string) $role)) {
        continue;
      }
      $css = static::cssValue($value);
      if ($css !== NULL) {
        $out[] = '--meck-block-' . $role . ': ' . $css;
        // A picked background carries the muted/secondary text color it was
        // checked with: MUTED_TEXT, or the darker MUTED_TEXT_ON_TINT on a
        // mid-tone tint (1.5.1). Since 1.5.5 it is set for every picked
        // background, because other component roots still reset
        // --meck-block-muted to the pre-1.5.5 USWDS gray. The root reset
        // keeps a nested copy from inheriting this value.
        if ($role === 'bg') {
          $hex = static::hex($value);
          if ($hex !== NULL) {
            $out[] = '--meck-block-muted: ' . static::mutedText($hex);
          }
        }
      }
    }
    return implode('; ', $out);
  }

  /**
   * The muted text color used on a section background.
   *
   * MUTED_TEXT (#5d594d) when it already reaches 4.5:1; otherwise
   * MUTED_TEXT_ON_TINT (#3d4551).
   */
  public static function mutedText(string $background_hex): string {
    $background_hex = strtolower($background_hex);
    return ButtonStyles::ratio(self::MUTED_TEXT, $background_hex) >= 4.5
      ? self::MUTED_TEXT
      : self::MUTED_TEXT_ON_TINT;
  }

  /**
   * Body, link and muted text colors checked against a background.
   *
   * @return string[]
   *   Hex colors.
   */
  public static function backgroundTexts(string $hex): array {
    $hex = strtolower($hex);
    return ['#1b1b1b', '#1a4480', static::mutedText($hex)];
  }

  /**
   * TRUE when a palette color passes the contrast check of a role.
   *
   * - button: readable button text (4.5:1) and 3:1 on a white page.
   * - accent: 3:1 on white (bars, borders, markers; WCAG 1.4.11).
   * - highlight: 3:1 on white (the heading bar).
   * - background: body text #1b1b1b, links #1a4480 and muted text
   *   (MUTED_TEXT, or MUTED_TEXT_ON_TINT on a mid-tone tint) keep 4.5:1.
   */
  public static function roleColorOk(string $role, string $hex): bool {
    $hex = strtolower($hex);
    return match ($role) {
      'button' => static::buttonColorOk($hex),
      'accent', 'highlight' => ButtonStyles::ratio($hex, '#ffffff') >= 3.0,
      'background' => min(array_map(static fn(string $t): float => ButtonStyles::ratio($t, $hex), static::backgroundTexts($hex))) >= 4.5,
      default => FALSE,
    };
  }

  /**
   * The hex (#rrggbb, lower case) of a theme name, alias or ref, or NULL.
   *
   * The palette is read first, so a County 2020 color changed on the MeckNC
   * Colors page flows into buttons; the theme hex is the fallback.
   */
  public static function hex(string $value): ?string {
    $value = static::canonical($value);
    $ref = static::isRef($value) ? $value : (self::COLORS[$value]['ref'] ?? NULL);
    $palette = static::palette();
    if ($ref !== NULL && $palette) {
      $hex = $palette->hex($ref);
      if (is_string($hex) && $hex !== '') {
        return strtolower($hex);
      }
    }
    return self::COLORS[$value]['hex'] ?? (self::PALETTE_HEX[$value] ?? NULL);
  }

  /**
   * A label for a saved value: the theme label, or the palette label.
   */
  public static function label(string $value): string {
    $value = static::canonical($value);
    if (isset(self::COLORS[$value])) {
      return self::COLORS[$value]['label'];
    }
    $palette = static::palette();
    if ($palette && static::isRef($value)) {
      return (string) ($palette->resolve($value)['label'] ?? $value);
    }
    return $value;
  }

  /**
   * Select options for a role: theme name => label (no empty choice).
   *
   * Used where the picker cannot be (no meck_colors) and by modules that
   * still render a select.
   *
   * @return array<string, string>
   *   Options.
   */
  public static function options(string $role, ?array $names = NULL): array {
    $out = [];
    foreach (static::names($role, $names) as $name) {
      $out[$name] = self::COLORS[$name]['label'];
    }
    return $out;
  }

  /**
   * The refs the picker offers for a role.
   *
   * @return string[]
   *   Palette refs.
   */
  public static function refs(string $role, ?array $names = NULL, ?bool $open = NULL): array {
    $refs = [];
    foreach (static::names($role, $names) as $name) {
      $refs[] = self::COLORS[$name]['ref'];
    }
    $palette = static::palette();
    // 1.5.0: every visible group (County 2020, County 2027, Park and Rec)
    // for the open roles, also when a component narrows the theme names
    // (those stay first, as before).
    if ($palette && ($open ?? in_array($role, self::OPEN_ROLES, TRUE))) {
      foreach ($palette->groups() as $gid => $group) {
        foreach ($palette->colors($gid) as $key => $color) {
          if (static::roleColorOk($role, (string) $color->getHex())) {
            $refs[] = $gid . '/' . $key;
          }
        }
      }
    }
    return array_values(array_unique($refs));
  }

  /**
   * Refs for a color used as text (or under white text): 4.5:1 with white.
   *
   * For accents that color links or carry white text (1.5.0). The role's
   * theme names come first, as in refs(); every visible palette color that
   * reaches 4.5:1 against white follows.
   *
   * @return string[]
   *   Palette refs ("group/key").
   */
  public static function textRefs(string $role, ?array $names = NULL): array {
    $refs = [];
    foreach (static::names($role, $names) as $name) {
      $refs[] = self::COLORS[$name]['ref'];
    }
    foreach (static::refs($role, $names, TRUE) as $ref) {
      if (static::textOk($ref)) {
        $refs[] = $ref;
      }
    }
    return array_values(array_unique($refs));
  }

  /**
   * The saved value when it is a usable palette ref (not a theme name).
   *
   * For a component's own pick variables: theme names keep their classes, so
   * only a ref becomes an inline --meck-block-* value (rule 3).
   *
   * @param mixed $value
   *   The saved value.
   * @param bool $text
   *   TRUE when the color needs 4.5:1 on white (see textOk()).
   *
   * @return string
   *   The ref, or ''.
   */
  public static function refPick(mixed $value, bool $text = FALSE): string {
    if (!is_string($value) || !static::isRef($value) || static::cssValue($value) === NULL) {
      return '';
    }
    return !$text || static::textOk($value) ? $value : '';
  }

  /**
   * The refPick() of a role: '' for a ref of one of the role's theme names.
   *
   * A ref of a theme color the role lists ("county_2020/teal" for a list
   * with Teal) keeps that theme name's class, exactly as before; only other
   * palette colors become an inline pick.
   *
   * @param mixed $value
   *   The saved value.
   * @param string $role
   *   A ROLES key.
   * @param string[]|null $names
   *   Only these theme names (a subset of the role), or NULL for the role.
   * @param bool $text
   *   TRUE when the color needs 4.5:1 on white (see textOk()).
   *
   * @return string
   *   The ref, or ''.
   */
  public static function refPickFor(mixed $value, string $role, ?array $names = NULL, bool $text = FALSE): string {
    $ref = static::refPick($value, $text);
    if ($ref === '') {
      return '';
    }
    return in_array(static::key($ref, $role, TRUE, $names), static::names($role, $names), TRUE) ? '' : $ref;
  }

  /**
   * Whether a saved color reaches 4.5:1 against white (text on white).
   */
  public static function textOk(string $value): bool {
    $hex = static::hex($value);
    return $hex !== NULL && ButtonStyles::ratio(strtolower($hex), '#ffffff') >= 4.5;
  }

  /**
   * TRUE when a palette color (not a theme name) works as a button color.
   *
   * The button text must pass 4.5:1 on it, and the button itself 3:1 on a
   * white page, so very light colors (faded purple, white) are not offered.
   */
  public static function buttonColorOk(string $hex): bool {
    return ButtonStyles::textOn($hex) !== NULL && ButtonStyles::ratio($hex, '#ffffff') >= 3.0;
  }

  /**
   * The ref to preselect in the picker for a saved value ('' for none).
   */
  public static function pickerValue(mixed $value, string $role, ?array $names = NULL, ?bool $open = NULL): string {
    $key = static::key($value, $role, TRUE, $names, $open);
    if ($key === '') {
      return '';
    }
    return self::COLORS[$key]['ref'] ?? $key;
  }

  /**
   * A meck_color_picker element for a role, or NULL without meck_colors.
   *
   * @param string $role
   *   A ROLES key.
   * @param mixed $value
   *   The saved value (any shape key() reads).
   * @param array $element
   *   Extra element properties (#title, #description, #required...).
   * @param bool $empty
   *   Offer the role's "no color" choice.
   * @param string[]|null $names
   *   Only these theme names (a subset of the role), or NULL for the role.
   * @param bool|null $open
   *   Offer every visible group (NULL: the OPEN_ROLES), or FALSE for only
   *   the theme names.
   */
  public static function element(string $role, mixed $value, array $element = [], bool $empty = TRUE, ?array $names = NULL, ?bool $open = NULL): ?array {
    if (!static::available()) {
      return NULL;
    }
    $label = self::EMPTY_LABELS[$role] ?? '';
    return $element + [
      '#type' => 'meck_color_picker',
      '#default_value' => static::pickerValue($value, $role, $names, $open),
      '#refs' => static::refs($role, $names, $open),
      '#shades' => FALSE,
      // Labels are the fixed strings in EMPTY_LABELS.
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
      '#empty_option' => $empty && $label !== '' ? new TranslatableMarkup($label) : FALSE,
      '#attributes' => ['class' => ['meck-component-color', 'meck-component-color--' . $role]],
    ];
  }

  /**
   * A spec-builder field for a role (a select with a 'color_role').
   *
   * Spec builders that know 'color_role' (1.4.2 components) show the
   * palette picker; older ones keep showing the same select.
   *
   * @param string $role
   *   A ROLES key.
   * @param array $def
   *   The rest of the field definition (title, group, description...).
   * @param bool $empty
   *   Offer the role's "no color" choice ('' value) first.
   * @param string[]|null $names
   *   Only these theme names (a subset of the role), or NULL for the role.
   */
  public static function specField(string $role, array $def, bool $empty = TRUE, ?array $names = NULL): array {
    $options = static::options($role, $names);
    if ($empty && (self::EMPTY_LABELS[$role] ?? '') !== '') {
      $options = ['' => self::EMPTY_LABELS[$role]] + $options;
    }
    // Choices that are styles, not palette colors (for example "White with
    // a gold edge"). The select keeps them (fallback without meck_colors);
    // the picker shows them in its own "Styles" group (1.5.0).
    $options += (array) ($def['color_extra'] ?? []);
    return array_merge(['default' => $empty ? '' : (string) array_key_first($options)], $def, [
      'type' => 'select',
      'color_role' => $role,
      'color_names' => $names,
      'options' => $options,
    ]);
  }

  /**
   * The form element for a spec field with a 'color_role', or NULL.
   *
   * @param array $def
   *   The field definition.
   * @param mixed $value
   *   The saved value.
   */
  public static function specElement(array $def, mixed $value): ?array {
    $role = (string) ($def['color_role'] ?? '');
    if ($role === '') {
      return NULL;
    }
    $empty = array_key_exists('', $def['options'] ?? []);
    $value = $value ?? ($def['default'] ?? '');
    // 1.5.0: 'color_text' => TRUE keeps the palette colors to those with
    // 4.5:1 on white (the color carries white text or is link text).
    $extra = empty($def['color_text']) ? [] : ['#refs' => static::textRefs($role, $def['color_names'] ?? NULL)];
    // 1.5.0: choices that are styles, not palette colors ('color_extra'),
    // show in the picker's own "Styles" group and save their own value.
    // 'color_extra_swatches' gives each one a swatch (hex, edge).
    if (!empty($def['color_extra'])) {
      $swatches = (array) ($def['color_extra_swatches'] ?? []);
      foreach ((array) $def['color_extra'] as $key => $label) {
        $extra['#extra'][$key] = ['label' => (string) $label] + ($swatches[$key] ?? []) + ['hex' => '#ffffff'];
      }
      if (is_string($value) && isset($def['color_extra'][$value])) {
        $extra['#default_value'] = $value;
      }
      if (!empty($def['color_extra_title'])) {
        $extra['#extra_title'] = (string) $def['color_extra_title'];
      }
    }
    if ($empty && !empty($def['color_empty_label'])) {
      $extra['#empty_option'] = (string) $def['color_empty_label'];
    }
    return static::element($role, $value, $extra, $empty, $def['color_names'] ?? NULL, $def['color_open'] ?? NULL);
  }

  /**
   * Cleans a spec field value with a 'color_role' (for the Data classes).
   *
   * @param array $def
   *   The field definition.
   * @param mixed $value
   *   Saved or submitted value.
   *
   * @return string
   *   The value to save, or the field default.
   */
  public static function clean(array $def, mixed $value): string {
    $role = (string) ($def['color_role'] ?? '');
    $options = $def['options'] ?? [];
    $empty = array_key_exists('', $options);
    $names = $def['color_names'] ?? NULL;
    if (is_string($value) && isset($def['color_extra'][$value])) {
      return $value;
    }
    $key = static::key($value, $role, !empty($def['color_aliases']), $names, $def['color_open'] ?? NULL);
    if ($key !== '' && !empty($def['color_text']) && static::isRef($key) && !static::textOk($key)) {
      // Under 4.5:1 on white where the field needs it: the default.
      $key = '';
      $value = $def['default'] ?? '';
    }
    if ($key !== '') {
      return $key;
    }
    $chosen_none = !is_string($value) || static::canonical($value) === '';
    if ($chosen_none && $empty) {
      return '';
    }
    // Unknown value (or none where a color is required): the default, as
    // the select lists did.
    $default = static::key($def['default'] ?? '', $role, TRUE, $names);
    if ($default !== '' || $empty) {
      return $default;
    }
    return (string) array_key_first($options);
  }

  /**
   * Rewrites saved color values to theme names (for update hooks).
   *
   * @param array $values
   *   Saved settings (one level).
   * @param array $fields
   *   Setting key => [role, names (or NULL)].
   *
   * @return array
   *   The settings; a value that maps to nothing known is left as it was,
   *   so an update never drops a color it does not recognize.
   */
  public static function migrateValues(array $values, array $fields): array {
    foreach ($fields as $field => [$role, $names]) {
      if (!array_key_exists($field, $values) || !is_string($values[$field])) {
        continue;
      }
      $old = $values[$field];
      $new = static::key($old, $role, TRUE, $names);
      if ($new === '' && trim(static::canonical($old)) !== '') {
        continue;
      }
      $values[$field] = $new;
    }
    return $values;
  }

}
