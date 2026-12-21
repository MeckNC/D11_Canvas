<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\canvas\Entity\Pattern;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;

/**
 * Ready-made sections for the Canvas library's Patterns tab.
 *
 * Chosen from the sections editors build most on *.mecknc.gov (a crawl of
 * 1,336 pages on 47 sites, Dec. 18, 2026), ranked by how many sites use
 * them. Each pattern is written as Layout Builder sections and converted by
 * LayoutConverter, so it uses the same components and settings as a
 * converted page. Editors fill in the placeholder text and add or remove
 * cards, links and panels as they need.
 */
final class PatternBuilder {

  /**
   * A soft band color, like the gray bands on the live sites.
   */
  private const BAND = 'county_2020/overlay_gray';

  private const LINK = 'https://www.mecknc.gov/';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LayoutConverter $converter,
    private readonly UuidInterface $uuid,
  ) {}

  /**
   * The patterns: machine name => [label, sections].
   *
   * @return array<string, array{0: string, 1: \Drupal\layout_builder\Section[]}>
   */
  public function definitions(): array {
    return [
      'meck_hero_buttons' => ['Hero banner with buttons', [
        $this->section('meck_full_width', [], ['column_one' => [
          ['meck_hero', [
            'title' => 'Page or program name',
            'text' => 'One or two sentences that say what visitors can do here.',
            'primary_text' => 'Main action',
            'primary_url' => self::LINK,
            'secondary_text' => 'Second action',
            'secondary_url' => self::LINK,
          ]],
        ]]),
      ]],
      'meck_heading_cards' => ['Heading and cards', [
        $this->section('meck_full_width', [], ['column_one' => [
          ['meck_image_text_card', ['data' => [
            'heading' => 'Section heading',
            'intro' => '',
            'columns' => '3',
            'cards' => array_map(fn(int $n): array => [
              'title' => "Card $n title",
              'text' => 'A sentence about this item.',
              'link' => self::LINK,
            ], [1, 2, 3]),
          ]]],
        ]]),
      ]],
      'meck_call_to_action' => ['Call to action: heading, text and buttons', [
        $this->section('meck_full_width', [], ['column_one' => [
          $this->heading('Ask visitors to act'),
          $this->text('<p>Say what they get and what happens next, in a sentence or two.</p>'),
          ['meck_button_block', [
            'buttons' => [
              ['text' => 'Main action', 'link' => self::LINK, 'style' => 'solid', 'tone' => 'blue'],
              ['text' => 'Learn more', 'link' => self::LINK, 'style' => 'white', 'tone' => 'blue'],
            ],
            'align' => 'left',
          ]],
        ]]),
      ]],
      'meck_faq_accordion' => ['Questions and answers (accordion)', [
        $this->section('meck_full_width', ['bg_color' => self::BAND], ['column_one' => [
          $this->heading('Frequently asked questions'),
          ['meck_accordion', ['data' => [
            'panels' => array_map(fn(int $n): array => [
              'title' => "Question $n",
              'body' => ['value' => '<p>The answer.</p>', 'format' => 'filtered_html'],
            ], [1, 2, 3]),
          ]]],
        ]]),
      ]],
      'meck_band_heading_text' => ['Colored band: heading and text', [
        $this->section('meck_one_column', ['bg_color' => self::BAND], ['column_one' => [
          $this->heading('Section heading'),
          $this->text('<p>A short paragraph that stands out from the rest of the page.</p>'),
        ]]),
      ]],
      'meck_latest_news' => ['Latest news', [
        $this->section('meck_full_width', [], ['column_one' => [
          $this->heading('Latest news'),
          ['meck_news_listing', []],
        ]]),
      ]],
      // 0.15.6: upcoming events (the listing prints its own heading).
      'meck_upcoming_events' => ['Upcoming events', [
        $this->section('meck_full_width', [], ['column_one' => [
          ['meck_events_listing', ['title' => 'Upcoming Events']],
        ]]),
      ]],
      'meck_services' => ['Services', [
        $this->section('meck_full_width', [], ['column_one' => [
          $this->heading('Services'),
          ['meck_services_cards', []],
        ]]),
      ]],
      'meck_two_columns_text' => ['Two columns of text', [
        $this->section('meck_two_column', ['columns' => '50/50'], [
          'column_one' => [$this->heading('Left heading', '3'), $this->text('<p>Text for the left column.</p>')],
          'column_two' => [$this->heading('Right heading', '3'), $this->text('<p>Text for the right column.</p>')],
        ]),
      ]],
      'meck_text_quick_links' => ['Text with quick links beside it', [
        $this->section('meck_two_column', ['columns' => '67/33'], [
          'column_one' => [$this->heading('Section heading'), $this->text('<p>The main text of this section.</p>')],
          'column_two' => [['meck_quick_links', ['data' => [
            'heading' => 'Quick links',
            'columns' => '1',
            'tiles' => array_map(fn(int $n): array => ['label' => "Link $n", 'link' => self::LINK], [1, 2, 3]),
          ]]]],
        ]),
      ]],
      'meck_three_columns_text' => ['Three columns of text', [
        $this->section('meck_three_column', ['columns' => '33/33/33'], array_combine(
          ['column_one', 'column_two', 'column_three'],
          array_map(fn(int $n): array => [$this->heading("Heading $n", '3'), $this->text('<p>A few sentences.</p>')], [1, 2, 3]),
        )),
      ]],
      'meck_alert_text' => ['Alert above text', [
        $this->section('meck_one_column', [], ['column_one' => [
          ['meck_page_alert', [
            'type' => 'info',
            'heading' => 'Something visitors should know',
            'text' => ['value' => '<p>Closures, deadlines or changes.</p>', 'format' => 'simple'],
          ]],
          $this->text('<p>The rest of the section.</p>'),
        ]]),
      ]],
      'meck_cta_cards' => ['Action cards', [
        $this->section('meck_full_width', [], ['column_one' => [
          $this->heading('What would you like to do?'),
          ['meck_cta', ['data' => [
            'columns' => '3',
            'cards' => array_map(fn(int $n): array => [
              'heading' => "Action $n",
              'text' => 'One sentence about it.',
              'button_text' => 'Start',
              'link' => self::LINK,
            ], [1, 2, 3]),
          ]]],
        ]]),
      ]],
    ];
  }

  /**
   * Builds the patterns.
   *
   * @return array<string, string[]>
   *   Problems by pattern; empty when it was built.
   */
  public function build(bool $save): array {
    $storage = $this->entityTypeManager->getStorage(Pattern::ENTITY_TYPE_ID);
    $report = [];
    foreach ($this->definitions() as $id => [$label, $sections]) {
      $result = $this->converter->convertSections($sections);
      $problems = $result['problems'];
      if (!$problems && $result['tree'] === []) {
        $problems[] = 'nothing to add';
      }
      if (!$problems) {
        $pattern = $storage->load($id) ?? $storage->create(['id' => $id]);
        assert($pattern instanceof Pattern);
        $pattern->set('label', $label);
        $pattern->setComponentTree($result['tree']);
        foreach ($pattern->getTypedData()->validate() as $violation) {
          $problems[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
        }
        if (!$problems && $save) {
          $pattern->save();
        }
      }
      $report[$label] = array_values(array_unique($problems));
    }
    return $report;
  }

  /**
   * The starter section of a new page: a heading and a paragraph to replace.
   *
   * @return array
   *   A Canvas component tree, or [] when it cannot be built.
   */
  public function starter(): array {
    $result = $this->converter->convertSections([
      $this->section('meck_one_column', [], ['column_one' => [
        $this->heading('Section heading'),
        $this->text('<p>Replace this with the page’s opening paragraph. Add more sections from the library’s Patterns tab.</p>'),
      ]]),
    ]);
    return $result['problems'] === [] ? $result['tree'] : [];
  }

  /**
   * The sections of one pattern, or [] (0.34.0, page templates).
   *
   * @return \Drupal\layout_builder\Section[]
   */
  public function sections(string $id): array {
    return $this->definitions()[$id][1] ?? [];
  }

  /**
   * The label of one pattern, or the ID.
   */
  public function label(string $id): string {
    return $this->definitions()[$id][0] ?? $id;
  }

  /**
   * An opening section: a heading and a paragraph to replace (0.34.0).
   */
  public function intro(string $heading, string $html): \Drupal\layout_builder\Section {
    return $this->section('meck_one_column', [], ['column_one' => [
      $this->heading($heading),
      $this->text($html),
    ]]);
  }

  /**
   * A Layout Builder section.
   *
   * @param array<string, array<array{0: string, 1: array}>> $regions
   *   Blocks by region: [plugin ID, settings].
   */
  private function section(string $layout, array $settings, array $regions): Section {
    $components = [];
    foreach ($regions as $region => $blocks) {
      $weight = 0;
      foreach ($blocks as [$plugin, $config]) {
        $uuid = $this->uuid->generate();
        $component = new SectionComponent($uuid, $region, ['id' => $plugin, 'label_display' => '0'] + $config);
        $component->setWeight($weight++);
        $components[$uuid] = $component;
      }
    }
    return new Section($layout, $settings, $components);
  }

  /**
   * A Meck Heading block.
   */
  private function heading(string $text, string $level = '2'): array {
    return ['meck_heading', ['heading' => $text, 'heading_level' => $level]];
  }

  /**
   * A Meck Text block.
   */
  private function text(string $html): array {
    return ['meck_text', ['data' => ['text' => ['value' => $html, 'format' => 'filtered_html']]]];
  }

}
