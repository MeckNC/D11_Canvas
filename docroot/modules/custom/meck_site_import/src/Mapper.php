<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

use Drupal\Component\Uuid\Php as Uuid;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\meck_component_base\AltText;
use Drupal\meck_component_base\StaffEmail;

/**
 * Turns one old page into Meck sections and components.
 *
 * Every old component is written down with what it became, for the review
 * screen. Nothing is dropped without a line there.
 */
final class Mapper {

  /**
   * Names of the old components, for people.
   */
  public const OLD = [
    'alert-banner' => 'Alert banner',
    'card-icon-cta' => 'Icon card with a button',
    'card-icon-text' => 'Icon card',
    'card-icon-with-list' => 'Icon card with a list of links',
    'card-image-cta' => 'Image card with a button',
    'card-image-information' => 'Image card with text only',
    'card-image-text' => 'Image card',
    'card-title-with-text' => 'Link card',
    'cta-banner' => 'Banner with a button',
    'cta-with-image' => 'Call to action with a picture',
    'hero' => 'Hero',
    'hero-with-textbox' => 'Hero with a text box',
    'image' => 'Picture',
    'image-text' => 'Picture beside text',
    'js-widget' => 'Custom script',
    'link' => 'Link',
    'link-list-banner' => 'List of links',
    'meck-accordion' => 'Accordion',
    'page-title' => 'Title band',
    'quick-link-button' => 'Quick link button',
    'resources-component' => 'Resources',
    'site-search' => 'Search box',
    'subheading' => 'Heading',
    'text' => 'Text',
    'text-banner' => 'Text banner',
    'two-column-cards' => 'Two cards side by side',
    'event_components_views_block' => 'Events listing',
    'events_views_block' => 'Events listing',
    'latest_news_views_block' => 'News listing',
    'news_views_block' => 'News listing',
  ];

  private const BACKGROUNDS = [
    'purple' => 'county_2020/purple',
    'blue' => 'county_2020/blue',
    'red' => 'county_2020/poppy_red_adjusted',
    'poppy-red' => 'county_2020/poppy_red_adjusted',
    'poppy-red-adjusted' => 'county_2020/poppy_red_adjusted',
    'teal' => 'county_2020/teal',
    'gold' => 'county_2020/gold',
    'green' => 'county_2020/green',
    'logo-blue' => 'county_2020/logo_blue',
    'overlay-gray' => 'county_2020/overlay_gray',
  ];

  private const COLUMNS = [
    '50/50' => ['meck_two_column', '50/50'],
    '67/33' => ['meck_two_column', '67/33'],
    '33/67' => ['meck_two_column', '33/67'],
    '75/25' => ['meck_two_column', '75/25'],
    '25/75' => ['meck_two_column', '25/75'],
    '33/33/33' => ['meck_three_column', '33/33/33'],
    '25/50/25' => ['meck_three_column', '25/50/25'],
    '50/25/25' => ['meck_three_column', '50/25/25'],
    '25/25/50' => ['meck_three_column', '25/25/50'],
    '25/25/25/25' => ['meck_four_column', '25/25/25/25'],
  ];

  /**
   * The bar beside a title in Image text, by its live color.
   */
  private const ACCENTS = [
    'blue' => 'county_2027/bright_blue',
    'purple' => 'county_2027/purple',
    'teal' => 'county_2027/teal',
    'green' => 'county_2027/green',
    'gold' => 'county_2027/gold',
  ];

  /**
   * Cards that merge into one component when they stand together.
   */
  private const CARDS = [
    'card-icon-text' => 'icon',
    'card-icon-cta' => 'icon',
    'card-icon-with-list' => 'list',
    'card-image-text' => 'image',
    'card-image-cta' => 'image',
    'card-image-information' => 'image',
    'card-title-with-text' => 'quick',
    'quick-link-button' => 'quick',
  ];

  /**
   * Stands for items that go side by side: a list of items for each column.
   */
  private const BESIDE = '@beside';

  private array $map = [];
  private array $notes = [];
  private array $page = [];
  private int $level = 1;
  private array $outline = [];
  private ?int $tables = NULL;
  private string $heading = '';
  private array $loose = [];
  private array $made = [];
  private Cleaner $cleaner;
  private Uuid $uuid;

  /**
   * @param \Drupal\meck_site_import\Source $source
   *   The copied site.
   * @param \Closure $media
   *   Gives the UUID here of an old media item, or NULL.
   * @param \Closure $term
   *   Gives the UUID here of a term by vocabulary and name, or NULL.
   */
  public function __construct(
    private readonly Source $source,
    private readonly \Closure $media,
    private readonly \Closure $term,
    // The title YouTube has for a video's address, or "".
    private readonly ?\Closure $videoTitle = NULL,
  ) {
    $this->cleaner = new Cleaner($source);
    $this->uuid = new Uuid();
  }

  /**
   * Maps a page.
   *
   * @return array{sections: \Drupal\layout_builder\Section[], map: array, notes: string[], hero: bool}
   *   The new sections, one row for each old component, and what a person
   *   should look at.
   */
  public function map(array $page): array {
    $this->page = $page;
    $this->cleaner->labels = Answers::labels($this->source->key, (string) ($page['title'] ?? ''));
    $official = in_array($page['type'] ?? '', ['policy', 'ordinance', 'news'], TRUE) || preg_match('/\b(policy|policies|ordinances?|resolution|by-?laws|charter|code of (?:ethics|conduct))$/i', trim((string) ($page['title'] ?? '')));
    $this->cleaner->plain = !$official && !Answers::tables($this->source->key);
    $this->map = $this->notes = $this->loose = $this->made = [];
    $this->level = 1;
    $this->outline = [];
    $this->tables = NULL;
    $this->heading = '';
    $made = [];
    foreach ($page['layout'] as $old) {
      foreach ($this->section($old) as $new) {
        $last = array_key_last($made);
        if ($last !== NULL && $this->belongs($made[$last], $new)) {
          $made[$last]['regions']['column_one'] = $this->joinAccordions([...$made[$last]['regions']['column_one'], ...$new['regions']['column_one']]);
          continue;
        }
        $made[] = $new;
      }
    }
    // A first heading that only repeats the page title above it.
    $first = $made[0]['regions']['column_one'][0] ?? NULL;
    if ($first && $first[0] === 'meck_heading' && $first[1]['anchor'] === '' && $this->same($first[1]['heading'], (string) ($page['title'] ?? ''))) {
      array_shift($made[0]['regions']['column_one']);
      if ($made[0]['regions']['column_one'] === [] && count($made[0]['regions']) === 1) {
        array_shift($made);
      }
    }
    $made = array_merge(...array_map($this->split(...), $made) ?: [[]]);
    $sections = [];
    foreach ($made as $s) {
      $settings = ['label' => '', 'bg_color' => $s['bg'], 'spacing_outer' => $s['layout'] === 'meck_full_width' ? 'remove' : 'sm', 'spacing_inner' => $s['bg'] === '' ? 'remove' : 'md'];
      if (isset($s['columns'])) {
        $settings['columns'] = $s['columns'];
      }
      $section = new Section($s['layout'], $settings);
      if (!in_array($page['type'] ?? '', ['policy', 'ordinance'], TRUE)) {
        // County emails: First.Last@MeckNC.gov (Mike's rule, Jan. 1, 2027).
        array_walk_recursive($s['regions'], static function (mixed &$value): void {
          $value = is_string($value) ? StaffEmail::format($value) : $value;
        });
      }
      foreach ($s['regions'] as $region => $items) {
        foreach ($this->joinTexts($items) as $w => [$plugin, $config]) {
          $c = new SectionComponent($this->uuid->generate(), $region, ['id' => $plugin, 'label' => $plugin, 'label_display' => '0', 'provider' => $plugin] + $config);
          $section->appendComponent($c->setWeight($w));
        }
      }
      $sections[] = $section;
    }
    $notes = [...$this->notes, ...$this->cleaner->notes];
    $this->cleaner->notes = [];
    foreach ($this->loose as $id) {
      $notes[] = "A link goes to the spot \"#$id\" on this page, which has no place now";
    }
    return ['sections' => $sections, 'map' => $this->map, 'notes' => array_values(array_unique($notes))];
  }

  /**
   * Whether a section goes on in the next one.
   *
   * Colored sections in a row are one, so that no white shows between them. So
   * are a heading and what it is about, and accordions.
   */
  private function belongs(array $a, array $b): bool {
    if ($a['layout'] !== 'meck_one_column' || $b['layout'] !== 'meck_one_column' || $a['bg'] !== $b['bg']) {
      return FALSE;
    }
    $end = end($a['regions']['column_one'])[0];
    $start = $b['regions']['column_one'][0][0];
    return $a['bg'] !== '' || ($end === 'meck_heading' && $start !== 'meck_heading') || ($end === $start && in_array($end, ['meck_accordion', 'meck_image_text', 'staff_directory'], TRUE));
  }

  /**
   * A heading further down a white section starts a section, for its space.
   */
  private function split(array $s): array {
    if ($s['layout'] !== 'meck_one_column' || $s['bg'] !== '') {
      return [$s];
    }
    $out = [];
    $items = [];
    foreach ($s['regions']['column_one'] as $item) {
      if ($item[0] === 'meck_heading' && $items && end($items)[0] !== 'meck_heading') {
        $out[] = ['regions' => ['column_one' => $items]] + $s;
        $items = [];
      }
      $items[] = $item;
    }
    $out[] = ['regions' => ['column_one' => $items]] + $s;
    return $out;
  }

  /**
   * Maps one old section: none, one or a few new ones.
   */
  private function section(array $old): array {
    $values = $this->json($old['layoutSettings']['values'] ?? []);
    $kind = (string) preg_replace('/^datum_section:/', '', (string) $old['layoutId']);
    $bg = self::BACKGROUNDS[(string) preg_replace('/^(?:(?:primary|secondary)-)?color-/', '', (string) ($values['bgColor'] ?? ''))] ?? '';
    $bg = Answers::white($this->source->key) ? '' : $bg;
    $regions = [];
    $components = array_values($old['components'] ?? []);
    usort($components, static fn(array $a, array $b): int => (int) $a['weight'] <=> (int) $b['weight']);
    foreach ($components as $c) {
      $regions[(string) $c['region']][] = $c;
    }
    $order = ['row_one' => 0, 'column_one' => 1, 'row_two' => 2, 'column_two' => 3, 'column_three' => 4, 'column_four' => 5, 'row_three' => 6];
    uksort($regions, static fn(string $a, string $b): int => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));
    $per_row = (int) ($values['desktopDisplay']['numberOfColumns'] ?? 3);
    $split = self::COLUMNS[str_replace([' ', '-'], ['', '/'], (string) ($values['layout'] ?? ''))] ?? NULL;
    if ($regions && preg_grep('/^grid_\d_\d$/', array_keys($regions), PREG_GREP_INVERT) === []) {
      return $this->grid($regions, $bg);
    }
    $only_links = $components !== [] && array_filter($components, static fn(array $c): bool => !str_ends_with((string) $c['configuration']['id'], ':quick-link-button')) === [];
    if (!$split || str_contains($kind, 'card_container') || count($regions) < 2 || $only_links) {
      // One column, from top to bottom.
      $all = array_merge(...array_values($regions) ?: [[]]);
      $out = [];
      $items = [];
      foreach ($this->items($all, $per_row) as $item) {
        if (in_array($item[0], ['meck_hero', 'meck_hero_dept'], TRUE)) {
          if ($items) {
            $out[] = ['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => $items]];
            $items = [];
          }
          $out[] = ['layout' => 'meck_full_width', 'bg' => '', 'regions' => ['column_one' => [$item]]];
          continue;
        }
        if ($item[0] === self::BESIDE) {
          if ($items) {
            $out[] = ['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => $items]];
            $items = [];
          }
          $out[] = ['layout' => 'meck_two_column', 'columns' => '50/50', 'bg' => $bg, 'regions' => array_filter(['column_one' => $item[1][0], 'column_two' => $item[1][1] ?? []])];
          continue;
        }
        if ($item[0] === 'meck_banner_cta') {
          // A banner stands in a section of its own, with space around it.
          if ($items) {
            $out[] = ['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => $items]];
            $items = [];
          }
          $out[] = ['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => [$item]]];
          continue;
        }
        $items[] = $item;
      }
      if ($items) {
        $out[] = ['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => $items]];
      }
      return $out;
    }
    $new = [];
    foreach ($regions as $region => $list) {
      if ($items = $this->flat($this->items($list, 1))) {
        $new[$region] = $items;
      }
    }
    if ($new === []) {
      return [];
    }
    if (count($new) === 1 && $split[1] !== '33/33/33') {
      return [['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => reset($new)]]];
    }
    return [['layout' => $split[0], 'columns' => $split[1], 'bg' => $bg, 'regions' => $new]];
  }

  /**
   * Maps a grid: each row is a section, with a column for each cell.
   */
  private function grid(array $regions, string $bg): array {
    ksort($regions);
    $rows = [];
    foreach ($regions as $region => $list) {
      if ($items = $this->flat($this->items($list, 1))) {
        $rows[substr($region, 5, 1)][] = $items;
      }
    }
    $out = [];
    foreach ($rows as $cells) {
      if (count($cells) === 2 || count($cells) === 3) {
        $names = ['column_one', 'column_two', 'column_three'];
        $out[] = [
          'layout' => count($cells) === 2 ? 'meck_two_column' : 'meck_three_column',
          'columns' => count($cells) === 2 ? '50/50' : '33/33/33',
          'bg' => $bg,
          'regions' => array_combine(array_slice($names, 0, count($cells)), $cells),
        ];
        continue;
      }
      $out[] = ['layout' => 'meck_one_column', 'bg' => $bg, 'regions' => ['column_one' => array_merge(...$cells)]];
    }
    return $out;
  }

  /**
   * Items in one column, also those that would go side by side.
   */
  private function flat(array $items): array {
    $out = [];
    foreach ($items as $item) {
      array_push($out, ...($item[0] === self::BESIDE ? array_merge(...$item[1]) : [$item]));
    }
    return $out;
  }

  /**
   * Maps the components of a region, cards of one kind together.
   *
   * @return array<int, array{0: string, 1: array}>
   *   Block IDs with their settings.
   */
  private function items(array $components, int $per_row): array {
    $out = [];
    $cards = [];
    $family = '';
    $flush = function () use (&$out, &$cards, &$family, $per_row): void {
      if ($cards) {
        array_push($out, ...$this->cards($family, $cards, $per_row));
        // What follows is not about the heading above the cards.
        $this->heading = '';
      }
      $cards = [];
    };
    foreach ($components as $c) {
      $conf = (array) $c['configuration'];
      $id = (string) $conf['id'];
      $kind = (string) preg_replace('/^datum_block:/', '', $id);
      $v = $this->json($conf['values'] ?? $conf['filters']['value'] ?? []);
      $instead = Answers::instead($this->source->key, (int) ($this->page['nid'] ?? 0), (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
      if ($instead) {
        $flush();
        [$name, $blocks] = $instead;
        // Two old pieces can make one new component: it goes in once.
        $key = serialize($blocks);
        if ($blocks && isset($this->made[$key])) {
          $blocks = [];
        }
        elseif ($blocks) {
          $this->made[$key] = TRUE;
        }
        $this->row($kind, $name, $blocks ? '' : ($instead[2] ?? 'Left out: it is part of another component now'), Cleaner::words((string) ($v['text']['value'] ?? $v['text'] ?? '')));
        array_push($out, ...$blocks);
        foreach ($blocks as [, $config]) {
          $this->level = max($this->level, (int) ($config['heading_level'] ?? 0));
        }
        continue;
      }
      if (isset(self::CARDS[$kind])) {
        if ($cards && $family !== self::CARDS[$kind]) {
          $flush();
        }
        $family = self::CARDS[$kind];
        $cards[] = [$kind, $v];
        continue;
      }
      $flush();
      array_push($out, ...$this->one($kind, $id, $v, $conf));
    }
    $flush();
    return $this->joinAccordions($out);
  }

  /**
   * Maps one component that stands by itself.
   */
  private function one(string $kind, string $id, array $v, array $conf): array {
    $words = static fn(mixed $x): string => Cleaner::words((string) (is_array($x) ? ($x['value'] ?? '') : $x));
    switch ($kind) {
      case 'text':
        return $this->text((string) ($v['text']['value'] ?? ''), 'text');

      case 'subheading':
        $text = $words($v['text'] ?? '');
        if ($text === '') {
          $this->row($kind, '', 'Left out: it was empty');
          return [];
        }
        $out = [$this->headingItem($text, (string) ($v['heading'] ?? '2'), (string) ($v['displayHeading'] ?? ''))];
        $this->row($kind, 'Meck Heading', '', $text);
        $link = $this->link($v['link'] ?? []);
        if ($link['url'] !== '') {
          $out[] = $this->textItem('<p><a href="' . htmlspecialchars($link['url']) . '">' . htmlspecialchars($link['title'] ?: $text) . '</a></p>');
          $this->notes[] = "The heading \"$text\" was a link. The link is under it now";
        }
        return $out;

      case 'page-title':
        $title = $words($v['title'] ?? '');
        $note = '';
        if ($title !== '' && mb_strtolower($title) !== mb_strtolower($this->page['title'])) {
          $note = "The band said \"$title\". The new page shows its own name, \"{$this->page['title']}\", so that each page has its own title";
        }
        $this->row($kind, 'Page title', $note, $title ?: $this->page['title']);
        return [];

      case 'hero':
      case 'hero-with-textbox':
        return $this->hero($v);

      case 'image':
        return $this->image($v);

      case 'meck-accordion':
        return $this->accordion($v);

      case 'text-banner':
        $out = [];
        $head = $words($v['header'] ?? '');
        if ($head !== '') {
          $out[] = $this->headingItem($head, (string) ($v['heading'] ?? '2'), (string) ($v['displayHeading'] ?? ''));
        }
        $n = count($this->map);
        // One text, so that its paragraphs keep their space.
        array_push($out, ...$this->text(($v['topText']['value'] ?? '') . ($v['bottomText']['value'] ?? ''), ''));
        array_splice($this->map, $n);
        $this->row($kind, 'Meck Heading and Meck Text', '', $head ?: $words($v['topText'] ?? ''));
        return $out;

      case 'alert-banner':
        $parts = $this->cleaner->parts((string) ($v['text']['value'] ?? ''), FALSE);
        $html = self::tableLines(implode('', array_column($parts, 'html')));
        $head = $words($v['heading'] ?? '');
        if (preg_match('/^[1-6]$/', $head)) {
          $head = '';
        }
        $this->row($kind, 'Page alert', '', $head ?: $words($html));
        return [['meck_page_alert', ['type' => ['error' => 'warning', 'warning' => 'warning_yellow', 'success' => 'success'][(string) ($v['type'] ?? '')] ?? 'info', 'heading' => $head ?: 'Notice', 'heading_level' => 'h2', 'heading_display' => '', 'text' => ['value' => $html, 'format' => 'simple']]]];

      case 'cta-with-image':
        $uuid = $this->photo($v['image'][0] ?? []);
        $link = $this->link($v['button'] ?? []);
        $title = $words($v['title'] ?? '') ?: $link['title'];
        $this->row($kind, 'Image text', '', $title);
        $this->level = max($this->level, 2);
        return [['meck_image_text', ['data' => ['item_level' => '2', 'items' => [
          ['media_uuid' => $uuid, 'side' => 'left', 'title' => $title, 'text' => $words($v['details'] ?? $v['text'] ?? ''), 'link' => $link['url'], 'action_text' => $link['title'] ?: 'Learn more'],
        ]]]]];

      case 'cta-banner':
        $link = $this->link($v['button'] ?? []);
        $title = $words($v['title'] ?? '') ?: $link['title'];
        $this->row($kind, 'Banner CTA', '', $title);
        $level = $this->fit(preg_match('/^[2-6]$/', (string) ($v['heading'] ?? '')) ? (int) $v['heading'] : 2);
        // What follows is not about the banner.
        array_pop($this->outline);
        return [['meck_banner_cta', ['data' => [
          'heading' => $title,
          'heading_level' => (string) $level,
          'heading_display' => '3',
          'subheading' => $words($v['text'] ?? $v['details'] ?? ''),
          'button_text' => $this->action($link['title'], $title),
          'link' => $link['url'],
          'button_style' => 'white',
          'bg_color' => 'county_2027/teal',
        ]]]];

      case 'link':
        $link = $this->link($v['link'] ?? []);
        $title = $link['title'] ?: $words($v['text'] ?? $v['title'] ?? '');
        if ($link['url'] === '' || $title === '') {
          $this->row($kind, '', 'Left out: it was empty, so visitors did not see it');
          return [];
        }
        $this->row($kind, 'Meck Text', '', $title);
        return [$this->textItem('<p><a href="' . htmlspecialchars($link['url']) . '">' . htmlspecialchars($title) . '</a></p>')];

      case 'link-list-banner':
        $title = $words($v['title'] ?? $v['header'] ?? '');
        $out = $title !== '' ? [$this->headingItem($title, (string) ($v['heading'] ?? '3'), '')] : [];
        $list = $this->linkList((array) ($v['links'] ?? []));
        $this->row($kind, 'Meck Text', $list === '' ? 'Left out: it was empty' : '', $title);
        return $list === '' ? [] : [...$out, $this->textItem($list)];

      case 'two-column-cards':
        $sides = [];
        foreach (['left', 'right'] as $side) {
          $card = (array) ($v[$side] ?? []);
          $title = $words($card['title'] ?? '');
          $link = $this->link($card['button'] ?? []);
          $n = count($this->map);
          $items = $title !== '' ? [$this->headingItem($title, (string) ($card['heading'] ?? $v['heading'] ?? '3'), '')] : [];
          array_push($items, ...$this->text((string) ($card['details']['value'] ?? ''), ''));
          array_splice($this->map, $n);
          if ($link['url'] !== '') {
            $items[] = $this->textItem($this->button($link, $title));
          }
          $this->row($kind, 'Meck Heading and Meck Text, side by side', '', $title);
          $sides[] = $items;
        }
        return [[self::BESIDE, $sides]];

      case 'image-text':
        $link = $this->link($v['button'] ?? []);
        $title = $words($v['title'] ?? '') ?: $link['title'];
        $color = (string) preg_replace('/^(?:(?:primary|secondary)-)?color-/', '', (string) ($v['highlight'] ?? ''));
        $this->row($kind, 'Image text', '', $title);
        $this->level = max($this->level, 2);
        return [['meck_image_text', ['data' => ['item_level' => '2', 'items' => [
          [
            'media_uuid' => $this->photo($v['image'][0] ?? []),
            'side' => ($v['imagePosition'] ?? '') === 'right' ? 'right' : 'left',
            'title' => $title,
            'accent' => self::ACCENTS[$color] ?? 'park_and_rec/light_orange_darker',
            'text' => $words($v['details'] ?? ''),
            'link' => $link['url'],
            'action_text' => $link['url'] !== '' ? ($link['title'] ?: 'Learn more') : '',
          ],
        ]]]]];

      case 'resources-component':
        $cards = [];
        foreach ((array) ($v['card'] ?? []) as $card) {
          $link = $this->link($card['link'] ?? []);
          $cards[] = ['title' => $link['title'], 'link' => $link['url'], 'icon' => $this->icon($card['icon'] ?? []), 'description' => $words($card['details'] ?? '')];
        }
        $title = $words($v['title'] ?? '');
        $level = preg_match('/^[2-6]$/', (string) ($v['heading'] ?? '')) ? (string) $v['heading'] : '2';
        $this->row($kind, 'Icon cards', '', $title ?: ($cards[0]['title'] ?? ''));
        $this->level = (int) $level;
        return [['meck_icon_card', ['data' => ['heading' => $title, 'heading_level' => $level, 'intro' => $words($v['subText'] ?? ''), 'show_all' => FALSE, 'cards' => $cards]]]];

      case 'event_components_views_block':
      case 'events_views_block':
      case 'latest_news_views_block':
      case 'news_views_block':
        return $this->listing($kind, $v);

      case 'js-widget':
        if (Answers::dropScript($this->source->key, (string) json_encode($v))) {
          $this->row($kind, '', 'Left out: it is no longer needed', mb_substr(trim((string) ($v['js_code'] ?? '')), 0, 80));
          return [];
        }
        $this->row($kind, '', 'Left out: this page has a script made just for it. It needs a person', mb_substr(trim((string) ($v['js_code'] ?? '')), 0, 80));
        $this->notes[] = 'A script made just for this page was left out';
        return [];
    }
    if (preg_match('/^field_block:node:\w+:(\w+)$/', $id, $m)) {
      $used = $this->page['fields'][$m[1]] ?? [];
      $this->row($m[1], $used ? 'A field of the page' : '', $used ? 'The page has the field' : 'Left out: it was empty');
      return [];
    }
    $this->row($kind, '', 'No match yet. It needs a person');
    $this->notes[] = 'No match yet for: ' . (self::OLD[$kind] ?? $kind);
    return [];
  }

  /**
   * Text, with its videos, maps, tables and forms as their own components.
   */
  private function text(string $html, string $kind): array {
    $out = [];
    $new = [];
    $this->cleaner->mark = TRUE;
    $parts = $this->cleaner->parts($html);
    $this->cleaner->mark = FALSE;
    $this->loose = [...$this->loose, ...$this->cleaner->loose];
    foreach ($parts as $part) {
      switch ($part['type']) {
        case 'html':
          if ($this->loose && preg_match('/^<(p|h[2-6]|ul|ol)>/', $part['html'])) {
            $part['html'] = preg_replace('/^<(\w+)>/', '<$1 id="' . array_shift($this->loose) . '">', $part['html'], 1);
          }
          $part['html'] = (string) preg_replace_callback('~<h([2-6])\b([^>]*>.*?)</h\1>~s', function (array $m): string {
            $made = str_contains(strstr($m[2], '>', TRUE), ' data-made="1"');
            $level = $made ? $this->fitMade() : $this->fit((int) $m[1]);
            return "<h$level" . ($made ? str_replace(' data-made="1"', '', $m[2]) : $m[2]) . "</h$level>";
          }, $part['html']);
          if (preg_match_all('~<h([2-6])[^>]*>(.*?)</h\1>~s', $part['html'], $m)) {
            $this->level = (int) end($m[1]);
            $this->heading = Cleaner::words((string) end($m[2]));
          }
          $out[] = $this->textItem($this->pictures($part['html']));
          $new['Meck Text'] = TRUE;
          break;

        case 'video':
          $out[] = $this->video($part, $this->heading);
          $new['Responsive YouTube'] = TRUE;
          break;

        case 'map':
          // A map copied from a video's code keeps the video's title.
          $title = preg_match('/video player$/i', $part['title']) ? '' : $part['title'];
          $title = $title ?: ($this->heading !== '' ? "Map: $this->heading" : "Map: {$this->page['title']}");
          $out[] = ['responsive_google_map', ['map' => ['source' => $part['src'], 'title' => $title], 'width' => 'full', 'heading_none' => TRUE]];
          $new['Responsive Google Map'] = TRUE;
          break;

        case 'table':
          if ($staff = $this->staff($part)) {
            $out[] = $staff;
            $new['Staff directory'] = TRUE;
            break;
          }
          if ($list = $this->dates($part)) {
            $out[] = $this->headingItem($part['title'], (string) min(6, $this->level + 1), '', FALSE);
            $out[] = $this->textItem($list);
            $new['Meck Heading'] = $new['Meck Text'] = TRUE;
            break;
          }
          if (str_ends_with($part['title'], '.')) {
            // A sentence over the table, not its title.
            $out[] = $this->textItem('<p>' . htmlspecialchars($part['title']) . '</p>');
            $part['data']['caption'] = $part['data']['caption'] ?: $this->heading;
          }
          elseif ($part['title'] !== '') {
            // Tables in a row have titles of one level.
            $this->tables ??= min(6, $this->level + 1);
            $level = $this->tables;
            $out[] = $this->headingItem($part['title'], (string) $level, '', FALSE);
            $this->tables = $level;
            $part['data']['caption'] = $part['data']['caption'] ?: $part['title'];
            $new['Meck Heading'] = TRUE;
          }
          $out[] = ['responsive_table_builder', ['table' => $part['data'], 'width' => 'full', 'heading_none' => TRUE]];
          $new['Responsive table'] = TRUE;
          break;

        case 'form':
          $out[] = ['meck_embed_code', ['code' => '<script src="https://go.mecknc.gov/form/generate.js?id=' . $part['id'] . '"></script>', 'note' => '']];
          $new['County form'] = TRUE;
          break;

        case 'frame':
          if (Answers::frame($part['src'])) {
            $title = $part['title'] ?: ($this->heading ?: $this->page['title']);
            $out[] = ['meck_embed_code', ['code' => '<iframe class="border-0" src="' . htmlspecialchars($part['src']) . '" title="' . htmlspecialchars($title) . '" width="100%" height="' . $part['height'] . '" loading="lazy"></iframe>', 'note' => '']];
            $new['Embed code'] = TRUE;
            break;
          }
          $this->notes[] = "An embedded frame was left out and needs a person: $part[src]";
          break;

        case 'script':
          $this->notes[] = 'A script in the text was left out and needs a person: ' . mb_substr($part['code'], 0, 120);
          break;
      }
    }
    if ($kind !== '') {
      $words = Cleaner::words((string) ($parts[0]['html'] ?? ''));
      $this->row($kind, implode(', ', array_keys($new)), $new ? '' : ($parts ? 'It needs a person' : 'Left out: it held no words, only space or old styles'), $words);
    }
    return $out;
  }

  /**
   * A table of people with their titles and phones, as a staff directory.
   *
   * Mike, Jan. 1, 2027. The table's title is their division.
   */
  private function staff(array $table): ?array {
    $rows = $table['data']['rows'];
    $head = array_map(static fn(array $c): string => mb_strtolower(Cleaner::words($c['text'])), $rows[0] ?? []);
    if (Answers::tables($this->source->key) || count($rows) < 2 || count($head) !== 3 || $head[0] !== 'name' || !in_array($head[1], ['title', 'job title', 'position'], TRUE) || !str_starts_with($head[2], 'phone')) {
      return NULL;
    }
    $people = [];
    foreach (array_slice($rows, 1) as $row) {
      [$name, $title, $phone] = array_map(static fn(array $c): string => Cleaner::words($c['text']), $row);
      $names = explode(' ', $name);
      if ($name === '' || count($names) < 2) {
        return NULL;
      }
      $people[] = [
        'first' => array_shift($names),
        'last' => implode(' ', $names),
        'title' => $title,
        'division' => $table['title'],
        'phone' => $phone,
        'email' => preg_match('/href="mailto:([^"?]+)/i', $row[0]['text'], $m) ? StaffEmail::format(trim($m[1]), $name) : '',
      ];
    }
    $this->level = max($this->level, 2);
    return ['staff_directory', ['data' => [
      'heading' => 'Staff Directory',
      'heading_level' => '2',
      'organize' => 'division',
      'show_division' => TRUE,
      'people' => $people,
    ]]];
  }

  /**
   * A table with a title and no headings: a list, one column after the other.
   */
  private function dates(array $table): string {
    $cells = [];
    foreach ($table['data']['rows'] as $row) {
      foreach ($row as $c => $cell) {
        if ($cell['type'] === 'th' || mb_strlen(Cleaner::words($cell['text'])) > 60) {
          return '';
        }
        $cells[$c][] = $cell['text'];
      }
    }
    if ($table['title'] === '' || str_ends_with($table['title'], '.') || count($cells) > 3) {
      return '';
    }
    $cells = array_filter(array_merge(...$cells), static fn(string $html): bool => Cleaner::words($html) !== '');
    return '<ul><li>' . implode('</li><li>', $cells) . '</li></ul>';
  }

  /**
   * Sets the pictures in text to this site's copies.
   */
  private function pictures(string $html): string {
    return (string) preg_replace_callback('~<drupal-media\b[^>]*data-entity-uuid="([^"]+)"[^>]*>(?:\s*</drupal-media>)?~', function (array $m): string {
      $uuid = ($this->media)($m[1]);
      if (!$uuid) {
        $this->notes[] = 'A picture in the text could not be linked: ' . $m[1];
      }
      return $uuid ? $this->media($uuid, $m[1]) : '';
    }, $html);
  }

  /**
   * A picture in text, with alt text when someone wrote it for the DAM's.
   */
  private function media(string $uuid, string $old, string $live = ''): string {
    $external = str_starts_with($old, 'dam:') ? explode(':', $old)[1] : (string) ($this->source->media($old)['fields']['acquia_dam_asset_id'][0]['external_id'] ?? '');
    $alt = Answers::alt($external);
    $alt = $alt ?: Answers::alt((string) ($this->source->media($old)['fields']['acquia_dam_asset_id'][0]['asset_id'] ?? ''));
    // The words of the live page, when they say what the picture shows.
    $live = trim($live);
    $alt = $alt ?: (mb_strlen($live) >= 15 && str_contains($live, ' ') && !AltText::isFileName($live) ? $live : '');
    return '<drupal-media ' . ($alt !== '' ? 'alt="' . htmlspecialchars($alt) . '" ' : '') . 'data-entity-type="media" data-entity-uuid="' . $uuid . '"></drupal-media>';
  }

  /**
   * A role and short facts as one line: "Chair, appointed in 2018".
   *
   * "First elected in 2018" is left out (Mike, Jan. 1, 2027).
   */
  private function role(array $pieces): string {
    $line = '';
    foreach ($pieces as $piece) {
      $piece = rtrim($piece, '. ');
      if (preg_match('/^first elected\b/i', $piece)) {
        continue;
      }
      $line .= $line === '' ? $piece : ', ' . (preg_match('/^(First|Elected|Appointed|Since)\b/', $piece) ? lcfirst($piece) : $piece);
    }
    return $line;
  }

  /**
   * A heading level that does not skip one.
   *
   * Headings that were side by side stay side by side.
   */
  private function fit(int $old): int {
    while ($this->outline && end($this->outline)[0] >= $old) {
      array_pop($this->outline);
    }
    $new = min($old, ($this->outline ? end($this->outline)[1] : 1) + 1);
    $this->outline[] = [$old, $new];
    return $new;
  }

  /**
   * The level of a heading made from a bold line: one below the last real one.
   */
  private function fitMade(): int {
    while ($this->outline && isset(end($this->outline)[2])) {
      array_pop($this->outline);
    }
    $new = $this->fit(min(6, ($this->outline ? end($this->outline)[0] : 1) + 1));
    $this->outline[array_key_last($this->outline)][2] = TRUE;
    return $new;
  }

  private function hero(array $v): array {
    $title = Cleaner::words((string) ($v['title'] ?? '')) ?: $this->page['title'];
    $text = (string) ($v['text']['value'] ?? '');
    if (stripos($text, '<a ') !== FALSE) {
      $this->notes[] = 'The words in the hero had a link. Heroes take links as buttons only';
    }
    $first = $this->link($v['primaryLink'] ?? []);
    $second = $this->link($v['secondaryLink'] ?? []);
    $level = preg_match('/^[1-6]$/', (string) ($v['heading'] ?? '')) ? (string) $v['heading'] : '1';
    $this->level = max(1, (int) $level);
    $this->heading = $title;
    if ((int) $this->page['nid'] === (int) ($this->source->front()['nid'] ?? 0)) {
      $this->row('hero', 'Hero, department home', '', $title);
      return [['meck_hero_dept', ['data' => [
        'heading' => $title,
        'heading_level' => $level,
        'intro' => Cleaner::words($text),
        'bg_media' => $this->photo($v['image'][0] ?? []),
        'button1_text' => $first['url'] !== '' ? $first['title'] : '',
        'button1_link' => $first['url'],
        'button2_text' => $second['url'] !== '' ? $second['title'] : '',
        'button2_link' => $second['url'],
      ]]]];
    }
    $this->row('hero', 'Hero', '', $title);
    return [['meck_hero', [
      'title' => $title,
      'heading_level' => $level,
      'heading_display' => preg_match('/^[1-6]$/', (string) ($v['displayHeading'] ?? '')) ? (string) $v['displayHeading'] : '2',
      'text' => Cleaner::words($text),
      'media_uuid' => $this->photo($v['image'][0] ?? []),
      'primary_text' => $first['url'] !== '' ? $first['title'] : '',
      'primary_url' => $first['url'],
      'secondary_text' => $second['url'] !== '' ? $second['title'] : '',
      'secondary_url' => $second['url'],
    ]]];
  }

  private function image(array $v): array {
    $uuid = $this->photo($v['srcref'][0] ?? $v['image'][0] ?? []);
    $name = trim((string) ($v['alt'] ?? '')) ?: trim((string) ($v['title'] ?? ''));
    if ($uuid === '') {
      $this->row('image', '', 'Left out: the picture was not found', $name);
      return [];
    }
    $this->row('image', 'Meck Text with the picture from the DAM', '', $name);
    $old = $v['srcref'][0] ?? $v['image'][0] ?? [];
    return [$this->textItem($this->media($uuid, (string) ($old['uuid'] ?? $old['id'] ?? ''), (string) ($v['alt'] ?? '')))];
  }

  /**
   * Texts that follow each other are one, so that their paragraphs keep their
   * space.
   */
  private function joinTexts(array $items): array {
    $out = [];
    foreach ($items as $item) {
      $last = array_key_last($out);
      if ($item[0] === 'meck_text' && $last !== NULL && $out[$last][0] === 'meck_text') {
        $out[$last][1]['data']['text']['value'] .= "\n" . $item[1]['data']['text']['value'];
        continue;
      }
      $out[] = $item;
    }
    return $out;
  }

  /**
   * A video is always the Responsive YouTube component (Mike, Jan. 1, 2027).
   */
  private function video(array $part, string $about): array {
    $title = preg_match('/^youtube video player$/i', $part['title']) ? '' : $part['title'];
    $title = $title ?: trim((string) preg_replace('/^video:\s*/i', '', $about));
    $title = $title ?: trim((string) ($this->videoTitle ? ($this->videoTitle)($part['url']) : ''));
    return ['responsive_youtube', ['video' => ['url' => $part['url'], 'title' => $title ?: $this->page['title'] . (str_contains($part['url'], 'list=') ? ' videos' : ' video')], 'display' => [], 'width' => 'full', 'heading_none' => TRUE]];
  }

  private function same(string $a, string $b): bool {
    $plain = static fn(string $t): string => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($t));
    return $plain($a) !== '' && $plain($a) === $plain($b);
  }

  /**
   * A small table in an alert, which takes text only: one line for each row.
   */
  private static function tableLines(string $html): string {
    return (string) preg_replace_callback('~<table\b.*?</table>~s', static function (array $t): string {
      preg_match_all('~<tr\b.*?</tr>~s', $t[0], $rows);
      $out = '';
      foreach ($rows[0] as $row) {
        preg_match_all('~<t[hd]\b[^>]*>(.*?)</t[hd]>~s', $row, $cells);
        $cells = array_values(array_filter(array_map(static fn(string $c): string => trim(strip_tags($c, '<a><strong><em>')), $cells[1]), static fn(string $c): bool => $c !== ''));
        if ($cells !== []) {
          $first = (string) preg_replace('/(?:\x{00A0}|&nbsp;|[:\s])+$/u', '', array_shift($cells));
          $out .= '<li>' . $first . ($cells ? ': ' . implode(', ', $cells) : '') . '</li>';
        }
      }
      return $out === '' ? '' : "<ul>$out</ul>";
    }, $html);
  }

  private function accordion(array $v): array {
    $panels = [];
    $videos = [];
    $items = (array) ($v['subitems'] ?? []);
    foreach (Answers::panels($this->source->key, (int) ($this->page['nid'] ?? 0), Cleaner::words((string) (array_values($items)[0]['title'] ?? ''))) as $title => $html) {
      $added[] = ['title' => $title, 'text' => ['value' => $html]];
    }
    foreach ([...$added ?? [], ...array_values($items)] as $item) {
      $this->cleaner->about = Cleaner::words((string) ($item['title'] ?? ''));
      $parts = $this->cleaner->parts((string) ($item['text']['value'] ?? ''), FALSE);
      $this->cleaner->about = '';
      $html = '';
      foreach ($parts as $part) {
        if ($part['type'] === 'html') {
          $html .= $this->pictures($part['html']);
          continue;
        }
        if ($part['type'] === 'video') {
          // A panel holds text only, so its video goes right below.
          $html .= '<p>The video is below.</p>';
          $videos[] = $this->video($part, Cleaner::words((string) ($item['title'] ?? '')));
          continue;
        }
        $this->notes[] = "An accordion panel held a $part[type], which needs a person: " . Cleaner::words((string) ($item['title'] ?? ''));
      }
      $panels[] = ['title' => Cleaner::words((string) ($item['title'] ?? '')), 'body' => ['value' => $html, 'format' => 'full_html']];
    }
    $out = [];
    $level = preg_match('/^[2-6]$/', (string) ($v['heading'] ?? '')) ? (int) $v['heading'] : 3;
    $head = Cleaner::words((string) ($v['header'] ?? ''));
    if ($head !== '') {
      $out[] = $this->headingItem($head, (string) $level, (string) ($v['displayHeading'] ?? ''));
      $level = min(6, $this->level + 1);
    }
    else {
      $level = $this->fit($level);
    }
    $this->row('meck-accordion', $panels ? 'Accordion' : '', $panels ? '' : 'Left out: it was empty', $head ?: ($panels[0]['title'] ?? ''));
    if ($panels) {
      $out[] = ['meck_accordion', ['data' => ['heading_level' => (string) $level, 'panels' => $panels]]];
    }
    return [...$out, ...$videos];
  }

  /**
   * Accordions, and pictures beside text, that follow each other are one.
   */
  private function joinAccordions(array $items): array {
    $out = [];
    foreach ($items as $item) {
      $last = array_key_last($out);
      if ($item[0] === 'meck_image_text' && $last !== NULL && $out[$last][0] === 'meck_image_text') {
        array_push($out[$last][1]['data']['items'], ...$item[1]['data']['items']);
        continue;
      }
      if ($item[0] === 'staff_directory' && $last !== NULL && $out[$last][0] === 'staff_directory') {
        array_push($out[$last][1]['data']['people'], ...$item[1]['data']['people']);
        continue;
      }
      if ($item[0] === 'meck_accordion' && $last !== NULL && $out[$last][0] === 'meck_accordion' && $out[$last][1]['data']['heading_level'] === $item[1]['data']['heading_level'] && count($out[$last][1]['data']['panels']) + count($item[1]['data']['panels']) <= 25) {
        array_push($out[$last][1]['data']['panels'], ...$item[1]['data']['panels']);
        continue;
      }
      $out[] = $item;
    }
    return $out;
  }

  /**
   * Cards or buttons of one kind, in one component.
   */
  private function cards(string $family, array $cards, int $per_row): array {
    $words = static fn(mixed $x): string => Cleaner::words((string) (is_array($x) ? ($x['value'] ?? '') : $x));
    $level = (string) min(6, max(2, $this->level + 1));
    $columns = (string) max(2, min(4, $per_row));
    if ($family === 'list') {
      $sides = [];
      foreach ($cards as [$kind, $v]) {
        $title = $words($v['title'] ?? '');
        $list = $this->linkList((array) ($v['links'] ?? []));
        $this->row($kind, 'Meck Heading and Meck Text, side by side', '', $title);
        $sides[] = array_filter([
          $title !== '' ? $this->headingItem($title, (string) ($v['heading'] ?? $level), '') : NULL,
          $list !== '' ? $this->textItem($list) : NULL,
        ]);
      }
      return array_map(static fn(array $two): array => [self::BESIDE, $two], array_chunk(array_filter($sides), 2));
    }
    if ($family === 'quick') {
      // Quick links have no room for a description. Icon cards do.
      if (array_filter($cards, static fn(array $c): bool => $words($c[1]['text'] ?? $c[1]['details'] ?? '') !== '')) {
        $family = 'icon';
        $columns = (string) max(2, min(4, count($cards)));
      }
    }
    if ($family === 'quick') {
      $tiles = [];
      foreach ($cards as [$kind, $v]) {
        $link = $this->link($v['link'] ?? []);
        $label = $kind === 'card-title-with-text' ? ($words($v['title'] ?? '') ?: $link['title']) : $link['title'];
        // Link cards have no icon of their own. Those to a document say so.
        $icon = $this->icon($v['icon'] ?? []) ?: (str_contains($link['url'], '.widen.net/') ? 'file-lines' : '');
        $tiles[] = ['label' => $label, 'link' => $link['url'], 'icon' => $icon, 'icon_style' => 'solid'];
        $this->row($kind, 'Quick links', '', $label);
      }
      return [['meck_quick_links', ['data' => ['heading' => '', 'columns' => 'auto', 'tiles' => $tiles, 'browse_enabled' => FALSE], 'width' => 'full']]];
    }
    if ($family === 'icon') {
      $new = [];
      foreach ($cards as [$kind, $v]) {
        $link = $this->link($v['link'] ?? $v['button'] ?? []);
        $title = $words($v['title'] ?? '') ?: $link['title'];
        $new[] = ['title' => $title, 'link' => $link['url'], 'icon' => $this->icon($v['icon'] ?? []), 'description' => $words($v['details'] ?? $v['text'] ?? $v['cardText'] ?? '')];
        $this->row($kind, 'Icon cards', $link['url'] === '' ? 'The card has no link, and icon cards need one' : '', $title);
      }
      $out = [];
      foreach (array_chunk($new, 12) as $some) {
        $out[] = ['meck_icon_card', ['data' => ['heading' => '', 'card_level' => $level, 'show_all' => FALSE, 'columns' => count($some) < 3 ? '2' : $columns, 'cards' => $some]]];
      }
      return $out;
    }
    // Commissioners: every card names a district or "At Large".
    $people = [];
    foreach ($cards as [$kind, $v]) {
      $name = $words($v['cardName'] ?? $v['title'] ?? '');
      $about = $words($v['details'] ?? '');
      if ($kind !== 'card-image-text' || !preg_match('/\b(District\s+\d+|At[\s-]Large)\b/i', "$name, $about", $m)) {
        $people = [];
        break;
      }
      $rest = array_values(array_filter(array_map('trim', preg_split('/,|\band\b/i', preg_replace('/\b(District\s+\d+|At[\s-]Large)\b/i', '', "$name, $about")) ?: [])));
      $link = $this->link($v['link'] ?? [])['url'];
      $people[] = [
        'name' => $rest[0] ?? $name,
        'role' => $this->role(array_slice($rest, 1)),
        'district' => $m[1],
        'party' => Answers::party($rest[0] ?? $name),
        'photo' => $this->photo($v['image'][0] ?? []),
        'link' => $link,
        'chair' => (bool) preg_match('/^chair/i', $rest[1] ?? ''),
      ] + $this->source->contact($link) + Answers::contact($rest[0] ?? $name);
    }
    if ($people) {
      foreach ($people as $p) {
        $this->row('card-image-text', 'Commissioner cards', '', $p['name']);
      }
      return [['meck_commissioner_cards', ['data' => ['cards' => $people, 'columns' => count($people) % 4 === 0 ? '4' : '3', 'heading_level' => $level]]]];
    }
    $new = [];
    foreach ($cards as [$kind, $v]) {
      $link = $this->link($v['button'] ?? $v['link'] ?? []);
      $name = $words($v['cardName'] ?? $v['title'] ?? '') ?: $link['title'];
      $text = $words($v['details'] ?? '');
      if ($kind === 'card-image-information') {
        // These have only words, and maybe a link in them.
        if (preg_match('~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', (string) ($v['details']['value'] ?? ''), $m)) {
          $link = $this->link(['url' => html_entity_decode($m[1]), 'title' => ucfirst(rtrim(Cleaner::words($m[2]), ',. '))]);
        }
        $name = Answers::cardTitle($this->source->key, $text);
        if ($name === '') {
          $name = mb_strimwidth($text, 0, 40, '…');
          $this->notes[] = "An image card had no title, and needs one: \"$name\"";
        }
      }
      $new[] = [
        'media_uuid' => $this->photo($v['image'][0] ?? []),
        'title' => $name,
        'text' => $text,
        'link' => $link['url'],
        'action_text' => in_array($kind, ['card-image-cta', 'card-image-information'], TRUE) && $link['title'] !== '' ? $link['title'] : 'Learn More',
      ];
      if ($kind !== 'card-image-information' && stripos((string) ($v['details']['value'] ?? ''), '<a ') !== FALSE) {
        $this->notes[] = "The words on the card \"$name\" had a link. Image cards take links as buttons only";
      }
      $this->row($kind, 'Image cards', '', $name);
    }
    $out = [];
    foreach (array_chunk($new, 12) as $some) {
      $out[] = ['meck_image_text_card', ['data' => ['heading' => '', 'card_level' => $level, 'columns' => $columns, 'cards' => $some]]];
    }
    return $out;
  }

  /**
   * News and events listings, with the same categories.
   */
  private function listing(string $kind, array $v): array {
    $news = str_ends_with($kind, 'news_views_block');
    require_once dirname(__DIR__, 5) . '/scripts/lib/MeckImportRules.php';
    $ids = [];
    foreach ((array) ($v[$news ? 'news_categories' : 'event_categories'] ?? []) as $t) {
      $name = trim((string) preg_replace('/\s*\(\d+\)$/', '', (string) ($t['label'] ?? '')));
      if ($name === '' && isset($t['id'])) {
        $name = (string) ($this->source->term((int) $t['id'])['name'] ?? '');
      }
      $uuid = $name !== '' ? ($this->term)($news ? 'news_category' : 'events_category', $name) : NULL;
      if ($uuid) {
        $ids[] = $uuid;
      }
      else {
        $this->notes[] = "The category \"$name\" is not on this site yet, so the listing can't filter by it";
      }
    }
    // The live listings always show a title, their own or this one. The full
    // list of events has none: the page's title is enough.
    $full = in_array($kind, ['events_views_block', 'news_views_block'], TRUE);
    $title = Cleaner::words((string) ($v['title'] ?? '')) ?: ($full ? '' : ($news ? 'Latest News' : 'Events'));
    $shown = $title !== '';
    $level = (string) min(6, max(2, $this->level));
    $this->row($kind, $news ? 'News listing' : 'Events listing', '', $title ?: ($news ? 'All news' : 'All events'));
    // The site's own page of news, or the County's.
    $all = $this->source->link('/news')[0];
    if ($news && $full) {
      return [['meck_news_listing', ['display_title' => FALSE, 'title' => '', 'layout' => 'block_1', 'news_categories' => $ids, 'show_link' => FALSE, 'display_images' => TRUE, 'card_layout' => 'list', 'teaser_title_tag' => '2', 'per_page' => 9, 'show_count' => TRUE]]];
    }
    if ($news) {
      return [['meck_news_listing', ['display_title' => $shown, 'title' => $title, 'layout' => 'block_2', 'news_categories' => $ids, 'link_title' => 'View All News', 'link_url' => str_starts_with($all, '/') ? $all : \MeckImportRules::INSTEAD['news'], 'display_images' => !empty($v['display_images'])]]];
    }
    return [['meck_events_listing', [
      'display_title' => $shown,
      'title' => $title,
      'heading_level' => $level,
      'num_display' => max(1, (int) ($v['num_display'] ?? 4)),
      'event_categories' => $ids,
      // Some live pages hide the cards' pictures with CSS of their own.
      'display_images' => ($full || !empty($v['display_images'])) && !preg_match('/\.meckco-card__img\s*\{\s*display:\s*none/', (string) json_encode($this->page['layout'] ?? [], JSON_UNESCAPED_SLASHES)),
      'display_address' => $full || !empty($v['display_address']),
      'empty_text' => Answers::noEvents($this->source->key),
      // The site's own list of events, or the County calendar.
      'link_title' => 'View All Events',
      'link_url' => str_starts_with($all = $this->source->link('/events')[0], '/') ? $all : \MeckImportRules::INSTEAD['event'],
    ] + ($full ? ['pagination' => 'pager', 'show_count' => TRUE] : [])]];
  }

  private function headingItem(string $text, string $level, string $display, bool $fit = TRUE): array {
    $this->tables = NULL;
    $level = preg_match('/^[2-6]$/', $level) ? $level : '2';
    $level = (string) (Answers::level($this->source->key, (int) ($this->page['nid'] ?? 0), trim($text)) ?? $level);
    if ($fit && ($new = (string) $this->fit((int) $level)) !== $level) {
      // It keeps its look.
      $display = $display !== '' ? $display : $level;
      $level = $new;
    }
    $this->level = (int) $level;
    $this->heading = $text;
    return ['meck_heading', [
      'heading' => $text,
      'heading_level' => $level,
      'heading_display' => preg_match('/^[1-6]$/', $display) && $display !== $level ? $display : '',
      'anchor' => (string) array_shift($this->loose),
    ]];
  }

  /**
   * A banner's button: "View Air Quality Regulations" and not "Learn More".
   */
  private function action(string $words, string $about): string {
    if ($words !== '' && !preg_match('/^(learn|read|view|see) more$/i', $words)) {
      return $words;
    }
    if (preg_match('/\bnewsletter\b/i', $about)) {
      return 'Read the Newsletter';
    }
    return mb_strlen($about) <= 35 && $about !== '' ? "View $about" : ($words ?: 'Learn more');
  }

  /**
   * A list of saved links.
   */
  private function linkList(array $rows): string {
    $html = '';
    foreach ($rows as $row) {
      $link = $this->link((array) ($row['link'] ?? $row));
      if ($link['url'] !== '') {
        $html .= '<li><a href="' . htmlspecialchars($link['url']) . '">' . htmlspecialchars($link['title']) . '</a></li>';
      }
    }
    return $html === '' ? '' : "<ul>$html</ul>";
  }

  /**
   * A Meck button. Its name says what a short word such as "Report" is about.
   */
  private function button(array $link, string $about): string {
    $name = $about !== '' && !str_contains($link['title'], ' ') ? ' aria-label="' . htmlspecialchars("$link[title]: $about") . '"' : '';
    return '<p><a class="meck-button meck-button--solid meck-button--orange" href="' . htmlspecialchars($link['url']) . '"' . $name . '>' . htmlspecialchars($link['title'] ?: 'Learn more') . '</a></p>';
  }

  private function textItem(string $html): array {
    return ['meck_text', ['data' => ['text' => ['value' => $html, 'format' => 'full_html']]]];
  }

  /**
   * A saved link: its address here and its words.
   *
   * @return array{url: string, title: string}
   *   Empty strings when there is no link.
   */
  private function link(array $v): array {
    $l = (array) ($v['link'] ?? $v);
    $title = Cleaner::words((string) ($l['title'] ?? $v['title'] ?? ''));
    $entity = (array) ($l['entity'] ?? []);
    if (isset($entity[0]) && is_array($entity[0])) {
      $entity = $entity[0];
    }
    if ($entity === [] && isset($l['id'], $l['type'])) {
      $entity = $l;
    }
    if (!empty($entity['id']) && empty($l['url'])) {
      $title = $title ?: Cleaner::words((string) ($entity['label'] ?? ''));
      if (($entity['type'] ?? 'node') === 'media') {
        $this->notes[] = "The link \"$title\" goes to a file. Check it";
        return ['url' => "https://{$this->source->host}/media/" . (int) $entity['id'], 'title' => $title];
      }
      $nid = $this->source->linkedNode($entity);
      if ($nid === NULL) {
        [$url, $note] = $this->source->link('/node/' . (int) $entity['id']);
        if ($note === '') {
          return ['url' => $url, 'title' => $title];
        }
        $this->notes[] = "The link \"$title\" goes to a page that is not published";
        return ['url' => "https://{$this->source->host}/node/" . (int) $entity['id'], 'title' => $title];
      }
      return ['url' => $this->source->link("/node/$nid")[0], 'title' => $title];
    }
    $href = (string) ($l['url'] ?? $l['uri'] ?? '');
    if (trim($href) === '') {
      return ['url' => '', 'title' => $title];
    }
    [$url, $note] = $this->source->link($href);
    if ($note !== '') {
      $this->notes[] = "$note: $url";
    }
    return ['url' => $url, 'title' => $title];
  }

  private function icon(array $v): string {
    return trim((string) preg_replace('/^fa-/', '', (string) ($v['faIcon'] ?? '')));
  }

  /**
   * The UUID here of a picture on the live site, or "".
   */
  private function photo(array $v): string {
    $id = (string) ($v['uuid'] ?? $v['id'] ?? '');
    if ($id === '') {
      return '';
    }
    $uuid = ($this->media)($id) ?? (isset($v['id']) ? ($this->media)((string) $v['id']) : NULL);
    if (!$uuid) {
      $this->notes[] = 'A picture could not be linked: ' . ($v['label'] ?? $id);
    }
    return (string) $uuid;
  }

  /**
   * Writes down what an old component became.
   */
  private function row(string $old, string $new, string $note = '', string $find = ''): void {
    $this->map[] = [
      'old' => self::OLD[$old] ?? ucfirst(str_replace(['field_', '_', '-'], ['', ' ', ' '], $old)),
      'new' => $new,
      'note' => $note,
      'find' => mb_substr($find, 0, 60),
    ];
  }

  private function json(mixed $v): array {
    return is_array($v) ? $v : ((array) (json_decode((string) $v, TRUE) ?: []));
  }

}
