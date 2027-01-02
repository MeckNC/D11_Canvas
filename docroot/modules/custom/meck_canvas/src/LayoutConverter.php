<?php

declare(strict_types=1);

namespace Drupal\meck_canvas;

use Drupal\block\BlockInterface;
use Drupal\canvas\Entity\ComponentInterface;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\TypedData\Plugin\DataType\BooleanData;
use Drupal\Core\TypedData\Plugin\DataType\Email;
use Drupal\Core\TypedData\Plugin\DataType\FloatData;
use Drupal\Core\TypedData\Plugin\DataType\IntegerData;
use Drupal\Core\TypedData\Plugin\DataType\StringData;
use Drupal\Core\TypedData\Plugin\DataType\Uri;
use Drupal\layout_builder\Entity\LayoutEntityDisplayInterface;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\meck_accordion\AccordionData;
use Drupal\meck_component_base\ComponentColors;
use Drupal\meck_buttons\Plugin\Block\MeckButtonBlock;
use Drupal\meck_component_base\FormattedText;
use Drupal\meck_component_base\LinkField;
use Drupal\meck_cta\CtaData;
use Drupal\meck_icon_card\IconCardData;
use Drupal\meck_component_base\AltText;
use Drupal\meck_image_text\ImageTextData;
use Drupal\meck_image_text_card\ImageTextCardData;
use Drupal\meck_layouts\BlockStyle;
use Drupal\meck_layouts\SectionSettings;
use Drupal\meck_quick_links\QuickLinksData;
use Drupal\meck_tabs\TabsColors;
use Drupal\meck_tabs\TabsData;
use Drupal\meck_tabs\TabsListing;
use Drupal\meck_text\TextData;
use Drupal\node\NodeInterface;

/**
 * Turns a page's Layout Builder sections into Drupal Canvas components.
 *
 * Only builds the list: nothing is saved here. Anything that has no exact
 * Canvas match is a problem, so a caller can leave that page alone rather
 * than lose content.
 */
final class LayoutConverter {

  /**
   * Classes that bring older saved data up to date, by block.
   */
  private const BLOCK_DATA = ['meck_tabs' => TabsData::class];

  /**
   * Sections with a Canvas component of the same name and settings.
   */
  public const SECTIONS = [
    'meck_full_width',
    'meck_one_column',
    'meck_two_column',
    'meck_three_column',
    'meck_four_column',
  ];

  /**
   * Content types whose new pages start with the standard sections.
   */
  public const STARTERS = ['meck_facility', 'meck_historic_property'];

  /**
   * Content types whose new pages start with a heading and a paragraph.
   */
  public const STARTER_SECTION = ['meck_page', 'meck_global', 'meck_service'];

  /**
   * The components built so far.
   */
  private array $tree = [];

  /**
   * Why the page can't be converted exactly.
   *
   * @var string[]
   */
  private array $problems = [];

  /**
   * Things to know that don't stop the conversion.
   *
   * @var string[]
   */
  private array $notes = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly UuidInterface $uuid,
    private readonly BlockManagerInterface $blockManager,
    private readonly TypedConfigManagerInterface $typedConfig,
  ) {}

  /**
   * Converts a page's own layout.
   *
   * @return array{tree: array, problems: string[], notes: string[]}
   *   The Canvas components, what stops the conversion, and notes.
   */
  public function convert(NodeInterface $node): array {
    $field = $node->hasField('layout_builder__layout') ? $node->get('layout_builder__layout') : NULL;
    $sections = $field && !$field->isEmpty() ? $field->getSections() : [];
    $bundle = $node->bundle();
    if ($sections === [] && in_array($bundle, self::STARTERS, TRUE)) {
      // Without sections of its own, a page shows its type's standard ones.
      // The template has the title already.
      $sections = array_filter($this->standardSections($bundle), static fn(Section $section): bool => self::blocks($section) !== ['meck_layouts_page_title']);
    }
    if ($sections !== [] && in_array($bundle, TemplateBuilder::STANDARD, TRUE)) {
      // The template has the standard sections; keep only the page's own.
      $standard = array_map(self::blocks(...), $this->standardSections($bundle));
      if (array_map(self::blocks(...), array_slice($sections, 0, count($standard))) !== $standard) {
        return ['tree' => [], 'problems' => ["it changes the standard $bundle layout"], 'notes' => []];
      }
      $sections = array_filter(array_slice($sections, count($standard)), static fn(Section $section): bool => $section->getComponents() !== []);
    }
    return $this->convertSections($sections);
  }

  /**
   * The sections every page of a content type starts with.
   *
   * @return \Drupal\layout_builder\Section[]
   *   The sections of the Layout Builder display.
   */
  public function standardSections(string $bundle): array {
    $displays = $this->entityTypeManager->getStorage('entity_view_display');
    foreach (['full', 'default'] as $mode) {
      $display = $displays->load("node.$bundle.$mode");
      if ($display instanceof LayoutEntityDisplayInterface && $display->status() && $display->isLayoutBuilderEnabled()) {
        return $display->getSections();
      }
    }
    return [];
  }

  /**
   * The blocks of a section that visitors see, in order.
   */
  private static function blocks(Section $section): array {
    $components = $section->getComponents();
    uasort($components, static fn(SectionComponent $a, SectionComponent $b): int => [$a->getRegion(), $a->getWeight()] <=> [$b->getRegion(), $b->getWeight()]);
    $ids = array_map(static fn(SectionComponent $component): string => $component->getPluginId(), array_values($components));
    return array_values(array_filter($ids, static fn(string $id): bool => !self::editorsOnly($id)));
  }

  /**
   * Whether a block only shows to editors: the moderation form.
   */
  private static function editorsOnly(string $id): bool {
    return str_starts_with($id, 'extra_field_block:node:') && str_ends_with($id, ':content_moderation_control');
  }

  /**
   * Converts a list of sections.
   *
   * @param \Drupal\layout_builder\Section[] $sections
   *   The sections.
   *
   * @return array{tree: array, problems: string[], notes: string[]}
   *   See convert().
   */
  public function convertSections(array $sections): array {
    $this->tree = $this->problems = $this->notes = [];
    foreach ($sections as $section) {
      $this->section($section);
    }
    return [
      'tree' => $this->tree,
      'problems' => array_values(array_unique($this->problems)),
      'notes' => array_values(array_unique($this->notes)),
    ];
  }

  /**
   * Adds a component and returns its ID.
   */
  private function add(string $component_id, array $inputs, ?string $parent = NULL, ?string $slot = NULL): string {
    $uuid = $this->uuid->generate();
    $component = $this->entityTypeManager->getStorage('component')->load($component_id);
    if (!$component instanceof ComponentInterface || !$component->status()) {
      $this->problems[] = "Canvas does not offer $component_id on this site";
      return $uuid;
    }
    $this->tree[] = [
      'uuid' => $uuid,
      'component_id' => $component_id,
      'component_version' => $component->getActiveVersion(),
      'parent_uuid' => $parent,
      'slot' => $slot,
      'inputs' => $inputs,
    ];
    return $uuid;
  }

  /**
   * Converts one section with its blocks.
   */
  private function section(Section $section): void {
    $layout = $section->getLayoutId();
    if (!in_array($layout, self::SECTIONS, TRUE)) {
      $this->problems[] = "section $layout has no Canvas match yet";
      return;
    }
    $components = $section->getComponents();
    uasort($components, static fn(SectionComponent $a, SectionComponent $b): int => $a->getWeight() <=> $b->getWeight());
    $settings = SectionSettings::normalize(substr($layout, 5), $section->getLayoutSettings());
    $inputs = array_filter(array_intersect_key($settings, array_flip([
      'bg_color', 'spacing_outer', 'spacing_inner', 'columns', 'gap',
    ])), static fn(mixed $value): bool => $value !== '');
    $parent = $this->add('sdc.meck_layouts.' . $layout, $inputs);
    foreach ($components as $component) {
      $this->component($component, $parent);
    }
  }

  /**
   * Converts one block.
   */
  private function component(SectionComponent $component, string $parent): void {
    $id = $component->getPluginId();
    if (self::editorsOnly($id)) {
      return;
    }
    $third_party = $component->get('third_party_settings');
    if (!empty($third_party['meck_lb_hide']['hidden'])) {
      $this->notes[] = "a hidden $id block was left out";
      return;
    }
    if (!BlockStyle::isDefault((array) ($component->get(BlockStyle::KEY) ?? []))) {
      $this->problems[] = "$id has its own background or spacing";
    }
    // With the block's defaults filled in, as when the page is shown: settings
    // added after a block was saved are not in its saved settings.
    $saved = (array) $component->get('configuration');
    $c = $this->blockManager->createInstance($id, $saved)->getConfiguration();
    if (!empty($c['label_display']) && $c['label_display'] !== '0' && trim((string) ($c['label'] ?? '')) !== '') {
      $this->problems[] = "$id shows its block title";
    }
    $slot = $component->getRegion();
    match ($id) {
      'meck_layouts_page_title' => $this->add('sdc.meck_canvas.page_title', [], $parent, $slot),
      'meck_text' => $this->text($c, $parent, $slot),
      'meck_heading' => $this->heading($c, $parent, $slot),
      'meck_hero' => $this->hero($c, $parent, $slot),
      'meck_gradient_hero' => $this->gradientHero($c, $parent, $slot),
      'meck_button_block' => $this->buttons($c, $parent, $slot),
      'meck_embed_code' => $this->embedCode($c, $parent, $slot),
      'meck_icon_card' => $this->iconCards($c, $parent, $slot),
      'meck_cta' => $this->ctaCards($c, $parent, $slot),
      'meck_quick_links' => $this->quickLinks($c, $parent, $slot),
      'meck_image_text' => $this->imageText($c, $parent, $slot),
      'meck_image_text_card' => $this->imageCards($c, $parent, $slot),
      'meck_accordion' => $this->accordion($c, $parent, $slot),
      'meck_tabs' => $this->tabs($c, $parent, $slot),
      default => $this->block($id, $c, $parent, $slot),
    };
  }

  /**
   * Keeps a block as a block, with its saved settings.
   */
  private function block(string $id, array $c, string $parent, string $slot): void {
    $part = array_search($id, PagePart::BLOCKS, TRUE);
    if ($part !== FALSE) {
      if (($c['heading_level'] ?? 'h1') !== 'h1' || ($c['heading_display'] ?? '') !== '') {
        $this->problems[] = "$id has its own heading level or style";
      }
      $this->add('sdc.meck_canvas.page_part', ['part' => $part], $parent, $slot);
      return;
    }
    if (preg_match('/^field_block:node:\w+:(\w+)$/', $id, $match)) {
      foreach (PagePart::FIELDS as $part => $field) {
        $formatter = $c['formatter'] ?? [];
        if ($field['field'] === $match[1] && ($formatter['type'] ?? '') === $field['formatter']['type'] && ($formatter['label'] ?? '') === 'hidden') {
          $this->add('sdc.meck_canvas.page_part', ['part' => $part], $parent, $slot);
          return;
        }
      }
    }
    if (str_contains($id, ':') || !$this->entityTypeManager->getStorage('component')->load("block.$id")) {
      $this->problems[] = "block $id has no Canvas match yet";
      return;
    }
    $data = self::BLOCK_DATA[$id] ?? NULL;
    if ($data !== NULL && class_exists($data)) {
      $c['data'] = $data::normalize((array) ($c['data'] ?? []));
    }
    // Blocks saved with the title off have "", FALSE or 0 here.
    $c['label_display'] = empty($c['label_display']) ? '0' : 'visible';
    $settings = $this->described($c, $this->typedConfig->getDefinition("block.settings.$id"));
    unset($settings['id'], $settings['provider'], $settings['context_mapping']);
    $this->add("block.$id", $settings, $parent, $slot);
  }

  /**
   * Puts a choice in the inputs, or reports one that Canvas doesn't offer.
   */
  private function choice(array &$inputs, string $component, string $prop, string $value): void {
    if ($value === '') {
      return;
    }
    $component_id = "meck_canvas:$component";
    $schema = \Drupal::service('plugin.manager.sdc')->getDefinition($component_id)['props']['properties'][$prop] ?? [];
    if (!in_array($value, array_map('strval', $schema['enum'] ?? []), TRUE)) {
      $this->problems[] = "$component does not offer \"$value\" for " . strtolower((string) ($schema['title'] ?? $prop));
      return;
    }
    $inputs[$prop] = $value;
  }

  /**
   * Puts a link in the inputs when it is safe.
   */
  private function link(array &$inputs, string $prop, string $value): void {
    $safe = LinkField::safe($value);
    if ($safe !== NULL) {
      $inputs[$prop] = ['uri' => LinkField::toUrl($safe)->toUriString(), 'options' => []];
    }
    elseif (trim($value) !== '') {
      $this->problems[] = "a link could not be read: $value";
    }
  }

  /**
   * Puts a photo in the inputs.
   */
  private function photo(array &$inputs, string $prop, string $uuid): void {
    if ($uuid === '') {
      return;
    }
    $media = $this->entityTypeManager->getStorage('media')->loadByProperties(['uuid' => $uuid]);
    $media = reset($media);
    if (!$media) {
      $this->problems[] = "photo $uuid is missing";
      return;
    }
    $inputs[$prop] = ['target_id' => (string) $media->id()];
  }

  /**
   * Puts text in the inputs when there is some.
   */
  private static function words(array &$inputs, string $prop, mixed $value): void {
    $value = is_scalar($value) ? trim((string) $value) : '';
    if ($value !== '') {
      $inputs[$prop] = $value;
    }
  }

  /**
   * Meck Text.
   */
  private function text(array $c, string $parent, string $slot): void {
    $d = TextData::normalize((array) ($c['data'] ?? []));
    if (trim($d['text']['value']) === '') {
      $this->notes[] = 'an empty text block was left out';
      return;
    }
    if ($d['text']['format'] === NULL) {
      $this->problems[] = 'a text block has no text format';
      return;
    }
    if ($d['text_color'] !== '' || $d['use_palette_colors']) {
      $this->problems[] = 'a text block has its own text color';
    }
    $inputs = ['text' => ['value' => $d['text']['value'], 'format' => $d['text']['format']]];
    $this->choice($inputs, 'text', 'width', (string) $d['width']);
    $this->choice($inputs, 'text', 'align', (string) $d['align']);
    $this->choice($inputs, 'text', 'background', (string) $d['bg_color']);
    $this->add('sdc.meck_canvas.text', $inputs, $parent, $slot);
  }

  /**
   * Meck Heading.
   */
  private function heading(array $c, string $parent, string $slot): void {
    $inputs = [];
    static::words($inputs, 'heading', $c['heading'] ?? '');
    if ($inputs === []) {
      return;
    }
    if (($c['text_color'] ?? '') !== '') {
      $this->problems[] = 'a heading has its own text color';
    }
    $this->choice($inputs, 'heading', 'heading_level', (string) ($c['heading_level'] ?? '2'));
    $this->choice($inputs, 'heading', 'heading_display', (string) ($c['heading_display'] ?? '') ?: 'default');
    $this->choice($inputs, 'heading', 'accent', (string) ($c['accent'] ?? '') ?: 'none');
    $inputs['centered'] = !empty($c['heading_center']);
    static::words($inputs, 'anchor', $c['anchor'] ?? '');
    $this->add('sdc.meck_canvas.heading', $inputs, $parent, $slot);
  }

  /**
   * Meck Hero.
   */
  private function hero(array $c, string $parent, string $slot): void {
    $inputs = [];
    static::words($inputs, 'title', $c['title'] ?? '');
    if ($inputs === []) {
      return;
    }
    if (($c['band_color'] ?? '') !== '' || ($c['text_color'] ?? '') !== '') {
      $this->problems[] = 'a hero has its own band or text color';
    }
    if (!empty($c['decorative'])) {
      $this->problems[] = 'a hero photo is marked decorative';
    }
    if (($c['focus_mode'] ?? '') === 'manual') {
      $this->notes[] = "a hero photo's focus point is not kept (the middle is shown)";
    }
    $this->choice($inputs, 'hero', 'heading_level', (string) ($c['heading_level'] ?? '1'));
    $this->choice($inputs, 'hero', 'heading_display', (string) ($c['heading_display'] ?? '2'));
    static::words($inputs, 'text', $c['text'] ?? '');
    $this->photo($inputs, 'image', (string) ($c['media_uuid'] ?? ''));
    $this->choice($inputs, 'hero', 'gradient', (string) ($c['gradient'] ?? '') ?: 'default');
    $this->choice($inputs, 'hero', 'photo_layout', (string) ($c['photo_layout'] ?? '') ?: 'background');
    foreach (['primary', 'secondary'] as $button) {
      static::words($inputs, $button . '_text', $c[$button . '_text'] ?? '');
      $this->link($inputs, $button . '_url', (string) ($c[$button . '_url'] ?? ''));
    }
    $this->add('sdc.meck_canvas.hero', $inputs, $parent, $slot);
  }

  /**
   * Gradient hero.
   */
  private function gradientHero(array $c, string $parent, string $slot): void {
    $inputs = [];
    static::words($inputs, 'title', $c['title'] ?? '');
    if ($inputs === []) {
      $this->problems[] = 'a gradient hero has no title';
      return;
    }
    $this->choice($inputs, 'gradient_hero', 'heading_level', (string) ($c['heading_level'] ?? '2'));
    $this->choice($inputs, 'gradient_hero', 'heading_display', (string) ($c['heading_display'] ?? '') ?: 'default');
    static::words($inputs, 'text', $c['summary'] ?? '');
    $this->photo($inputs, 'image', (string) ($c['media_uuid'] ?? ''));
    // Heroes saved without a gradient show Dark Blue.
    $this->choice($inputs, 'gradient_hero', 'gradient', (string) ($c['gradient'] ?? '') ?: 'dark_blue');
    $this->choice($inputs, 'gradient_hero', 'side', (string) ($c['gradient_side'] ?? '') ?: 'left');
    foreach (['1' => '', '2' => '2'] as $n => $key) {
      $uri = trim((string) ($c["button{$key}_uri"] ?? ''));
      static::words($inputs, "button_{$n}_label", $c["button{$key}_label"] ?? '');
      if ($uri !== '') {
        $inputs["button_{$n}_url"] = ['uri' => $uri, 'options' => []];
      }
    }
    $this->add('sdc.meck_canvas.gradient_hero', $inputs, $parent, $slot);
  }

  /**
   * Meck Buttons.
   */
  private function buttons(array $c, string $parent, string $slot): void {
    $d = MeckButtonBlock::normalize($c);
    $inputs = [];
    $n = 0;
    foreach ($d['buttons'] as $button) {
      if ($button['text'] === '' || $button['link'] === '' || LinkField::safe($button['link']) === NULL) {
        continue;
      }
      $n++;
      static::words($inputs, "button_{$n}_label", $button['text']);
      $this->link($inputs, "button_{$n}_url", $button['link']);
      $this->choice($inputs, 'buttons', "button_{$n}_style", $button['style'] . '_' . $button['tone']);
    }
    if ($n === 0) {
      $this->notes[] = 'an empty buttons block was left out';
      return;
    }
    $this->choice($inputs, 'buttons', 'align', $d['align']);
    $this->add('sdc.meck_canvas.buttons', $inputs, $parent, $slot);
  }

  /**
   * Accordion and its panels (0.11.0): each panel is a component.
   */
  private function accordion(array $c, string $parent, string $slot): void {
    $d = AccordionData::normalize((array) ($c['data'] ?? []));
    if ($d['panels'] === []) {
      $this->notes[] = 'an empty accordion was left out';
      return;
    }
    $inputs = ['expand_all' => (bool) $d['expand_all']];
    // Colors move as palette refs (Datum names have one each).
    foreach (['header_color', 'panel_color'] as $key) {
      if ($d[$key] === '') {
        continue;
      }
      $ref = ComponentColors::isRef($d[$key]) ? $d[$key] : ComponentColors::ref($d[$key]);
      if ($ref === NULL) {
        $this->problems[] = "an accordion color ({$d[$key]}) has no palette color";
        return;
      }
      $inputs[$key] = $ref;
    }
    $this->choice($inputs, 'accordion', 'style', $d['style']);
    $uuid = $this->add('sdc.meck_canvas.accordion', $inputs, $parent, $slot);
    foreach ($d['panels'] as $panel) {
      $format = FormattedText::usable($panel['body']['format'] ?? NULL);
      if ($format === NULL && trim(strip_tags((string) $panel['body']['value'])) !== '') {
        $this->problems[] = 'an accordion panel has no text format';
        continue;
      }
      $inputs = ['open' => !empty($panel['open'])];
      static::words($inputs, 'title', $panel['title']);
      if (trim((string) $panel['body']['value']) !== '') {
        $inputs['body'] = ['value' => (string) $panel['body']['value'], 'format' => $format];
      }
      $this->icon($inputs, $panel);
      $this->choice($inputs, 'accordion_panel', 'heading_level', $d['heading_level']);
      $this->choice($inputs, 'accordion_panel', 'heading_display', $d['heading_display'] ?: 'default');
      static::words($inputs, 'anchor', $panel['anchor']);
      $this->add('sdc.meck_canvas.accordion_panel', $inputs, $uuid, 'panels');
    }
  }

  /**
   * Tabs (0.42.0): each tab is a component with its content inside.
   *
   * Tabs with content Canvas can't place by itself, such as a Views listing,
   * stay the older Tabs block, whole.
   */
  private function tabs(array $c, string $parent, string $slot): void {
    $d = TabsData::normalize((array) ($c['data'] ?? []));
    if ($d['tabs'] === []) {
      $this->notes[] = 'empty tabs were left out';
      return;
    }
    $before = [$this->tree, $this->problems, $this->notes];
    $this->problems = [];
    $inputs = [];
    static::words($inputs, 'heading', $d['heading']);
    static::words($inputs, 'intro', $d['intro']);
    $this->choice($inputs, 'tabs', 'heading_level', $d['heading_level']);
    $this->choice($inputs, 'tabs', 'heading_display', $d['heading_display'] ?: 'default');
    $this->choice($inputs, 'tabs', 'phone_mode', $d['phone_mode']);
    foreach (['selected_color' => 'heading_color', 'accent_color' => 'accent_color'] as $key => $prop) {
      if ($d[$key] !== TabsColors::DEFAULTS[$key]) {
        $inputs[$prop] = $d[$key];
      }
    }
    $uuid = $this->add('sdc.meck_canvas.tabs', $inputs, $parent, $slot);
    foreach ($d['tabs'] as $i => $tab) {
      $inputs = ['open' => $i > 0 && $tab['slug'] === $d['default_tab']];
      static::words($inputs, 'label', $tab['label']);
      static::words($inputs, 'intro', $tab['intro']);
      $this->icon($inputs, $tab);
      $this->link($inputs, 'link_url', $tab['view_all_link']);
      if (isset($inputs['link_url'])) {
        static::words($inputs, 'link_text', $tab['view_all_text']);
      }
      static::words($inputs, 'color', $tab['color']);
      // Links to ?tab=<name> keep working.
      if ($tab['slug'] !== TabsData::slugify($tab['label'])) {
        $inputs['link_name'] = $tab['slug'];
      }
      $inside = $this->add('sdc.meck_canvas.tab', $inputs, $uuid, 'tabs');
      if ($listing = TabsListing::configuration($tab['listing'])) {
        $this->tabContent($listing[0], $listing[1], $inside);
      }
      foreach ($tab['items'] as $ref) {
        [$type, $id] = explode(':', $ref, 2);
        if ($type === 'block_content') {
          $this->tabContent('meck_shared_block', ['item' => $id], $inside);
          continue;
        }
        $block = $type === 'block' ? $this->entityTypeManager->getStorage('block')->load($id) : NULL;
        if (!$block instanceof BlockInterface) {
          $this->problems[] = "a tab shows $ref";
          continue;
        }
        $this->tabContent($block->getPluginId(), (array) $block->get('settings'), $inside);
        $this->notes[] = "a tab has its own copy of the block $id";
      }
    }
    if ($this->problems === []) {
      $this->problems = $before[1];
      return;
    }
    $why = implode('; ', array_unique($this->problems));
    [$this->tree, $this->problems, $this->notes] = $before;
    $this->notes[] = "tabs stay the older Tabs: $why";
    $this->block('meck_tabs', $c, $parent, $slot);
  }

  /**
   * One component of a tab, without its title, as the older Tabs show it.
   */
  private function tabContent(string $id, array $settings, string $tab): void {
    if (!$this->blockManager->hasDefinition($id)) {
      $this->problems[] = "block $id is not on this site";
      return;
    }
    $settings = ['id' => $id, 'label_display' => '0'] + $settings;
    $this->component(new SectionComponent($this->uuid->generate(), 'content', $settings), $tab);
  }

  /**
   * Embed code: a go.mecknc.gov form, or a frame of an approved service.
   */
  private function embedCode(array $c, string $parent, string $slot): void {
    $code = trim((string) ($c['code'] ?? ''));
    if ($code === '') {
      $this->notes[] = 'an empty embed code block was left out';
      return;
    }
    // The Granicus boards directory, such as on Advisory Boards, and the Air
    // Quality Learning Station.
    if (preg_match('~^<iframe\b([^<>]*)>\s*</iframe>$~i', $code, $match)) {
      $get = static fn(string $name): string => preg_match('~\s' . $name . '="([^"]*)"~i', $match[1], $m) ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) : '';
      if (preg_match('~^https://(([a-z0-9-]+\.)*granicus\.com/\S*|meck-sus-aqls-web-tst\.azurewebsites\.net(/\S*)?)$~', $get('src')) && $get('title') !== '') {
        $inputs = ['title' => $get('title'), 'height' => max(200, min(2000, (int) $get('height') ?: 1000))];
        $this->link($inputs, 'url', (string) preg_replace('~^(https://[^/]+)$~', '$1/', $get('src')));
        $this->add('sdc.meck_canvas.web_frame', $inputs, $parent, $slot);
        return;
      }
    }
    $form = '~^(?:<div class="meck-embed">\s*)?<script(?: type="text/javascript")? src="(?:https:)?//go\.mecknc\.gov/form/generate\.js\?id=(\d+)"(?: type="text/javascript")?>\s*</script>(?:\s*</div>)?$~';
    if (!preg_match($form, $code, $match)) {
      $this->problems[] = 'its embed code is not a go.mecknc.gov form';
      return;
    }
    $this->add('sdc.meck_canvas.county_form', ['form_id' => (int) $match[1]], $parent, $slot);
  }

  /**
   * Icon cards, their cards and the links under them.
   */
  private function iconCards(array $c, string $parent, string $slot): void {
    $d = IconCardData::normalize((array) ($c['data'] ?? []));
    $inputs = [];
    static::words($inputs, 'heading', $d['heading']);
    $this->choice($inputs, 'icon_cards', 'heading_level', $d['heading_level']);
    $this->choice($inputs, 'icon_cards', 'heading_display', $d['heading_display'] ?: 'default');
    static::words($inputs, 'intro', $d['intro']);
    if ($d['show_all'] && $d['all_text'] !== '' && $d['all_link'] !== '') {
      static::words($inputs, 'all_text', $d['all_text']);
      $this->link($inputs, 'all_link', $d['all_link']);
    }
    $this->choice($inputs, 'icon_cards', 'columns', $d['columns']);
    static::words($inputs, 'also_label', $d['also_label']);
    $uuid = $this->add('sdc.meck_canvas.icon_cards', $inputs, $parent, $slot);
    foreach ($d['cards'] as $card) {
      if ($card['title'] === '' || LinkField::safe($card['link']) === NULL) {
        $this->notes[] = 'an icon card without a title or a link was left out (it does not show today)';
        continue;
      }
      $inputs = [];
      static::words($inputs, 'title', $card['title']);
      $this->link($inputs, 'url', $card['link']);
      $this->choice($inputs, 'icon_card', 'heading_level', IconCardData::cardLevel($d));
      $this->choice($inputs, 'icon_card', 'heading_display', $d['card_display'] ?: 'default');
      static::words($inputs, 'text', $card['description']);
      $this->icon($inputs, $card);
      $this->choice($inputs, 'icon_card', 'color', $card['color']);
      $this->add('sdc.meck_canvas.icon_card', $inputs, $uuid, 'cards');
    }
    foreach ($d['also_links'] as $row) {
      if ($row['text'] === '' || LinkField::safe($row['link']) === NULL) {
        continue;
      }
      $inputs = [];
      static::words($inputs, 'label', $row['text']);
      $this->link($inputs, 'url', $row['link']);
      $this->add('sdc.meck_canvas.extra_link', $inputs, $uuid, 'also');
    }
  }

  /**
   * CTA cards.
   */
  private function ctaCards(array $c, string $parent, string $slot): void {
    $d = CtaData::normalize((array) ($c['data'] ?? []));
    $inputs = [];
    $this->choice($inputs, 'cta_cards', 'columns', $d['columns']);
    $uuid = $this->add('sdc.meck_canvas.cta_cards', $inputs, $parent, $slot);
    foreach ($d['cards'] as $card) {
      if ($card['heading'] === '' || $card['button_text'] === '' || LinkField::safe($card['link']) === NULL) {
        $this->notes[] = 'a CTA card without a heading, button text or link was left out (it does not show today)';
        continue;
      }
      $inputs = [];
      foreach (['heading', 'button_text', 'text'] as $key) {
        static::words($inputs, $key, $card[$key]);
      }
      $this->link($inputs, 'url', $card['link']);
      $this->choice($inputs, 'cta_card', 'heading_level', $d['heading_level']);
      $this->choice($inputs, 'cta_card', 'heading_display', $d['heading_display'] ?: 'default');
      $this->icon($inputs, $card);
      foreach (['bg_color', 'trim_color', 'button_color'] as $key) {
        $this->choice($inputs, 'cta_card', $key, $card[$key]);
      }
      $this->add('sdc.meck_canvas.cta_card', $inputs, $uuid, 'cards');
    }
  }

  /**
   * TRUE when Canvas draws the icon as Layout Builder saved it.
   *
   * Canvas components draw icons in the solid style, and an icon with no
   * solid version (a brand logo such as Facebook) in its brand style.
   */
  private static function iconCarries(string $icon, string $style): bool {
    if ($icon === '' || $style === '' || $style === 'solid') {
      return TRUE;
    }
    return $style === 'brands' && \Drupal::service('meck_fontawesome.catalog')->drawStyle($icon, 'solid') === 'brands';
  }

  /**
   * A Font Awesome icon.
   */
  private function icon(array &$inputs, array $item): void {
    if (!static::iconCarries((string) ($item['icon'] ?? ''), (string) ($item['icon_style'] ?? 'solid'))) {
      $this->problems[] = 'an icon is not in the solid style';
    }
    static::words($inputs, 'icon', $item['icon'] ?? '');
  }

  /**
   * Quick links and their tiles.
   */
  private function quickLinks(array $c, string $parent, string $slot): void {
    $d = QuickLinksData::normalize((array) ($c['data'] ?? []));
    if (($c['width'] ?? 'full') !== 'full') {
      $this->problems[] = 'quick links have their own width';
    }
    $inputs = [];
    static::words($inputs, 'heading', $d['heading']);
    $this->choice($inputs, 'quick_links', 'heading_level', $d['heading_level']);
    $this->choice($inputs, 'quick_links', 'heading_display', $d['heading_display'] ?: 'default');
    static::words($inputs, 'intro', $d['intro']);
    $this->choice($inputs, 'quick_links', 'columns', $d['columns']);
    $this->choice($inputs, 'quick_links', 'trim_color', $d['trim_color']);
    if (QuickLinksData::browseShown($d)) {
      static::words($inputs, 'browse_label', $d['browse_label']);
      $this->link($inputs, 'browse_link', $d['browse_link']);
    }
    $uuid = $this->add('sdc.meck_canvas.quick_links', $inputs, $parent, $slot);
    foreach ($d['tiles'] as $tile) {
      if ($tile['label'] === '' || LinkField::safe($tile['link']) === NULL) {
        $this->notes[] = 'a quick link without text or a link was left out (it does not show today)';
        continue;
      }
      if (!static::iconCarries((string) ($tile['icon'] ?? ''), (string) ($tile['icon_style'] ?? 'solid'))) {
        $this->problems[] = 'a quick link icon is not in the solid style';
      }
      $inputs = [];
      static::words($inputs, 'label', $tile['label']);
      $this->link($inputs, 'url', $tile['link']);
      static::words($inputs, 'icon', $tile['icon'] ?? '');
      $this->add('sdc.meck_canvas.quick_link', $inputs, $uuid, 'links');
    }
  }

  /**
   * Image text and its items.
   */
  private function imageText(array $c, string $parent, string $slot): void {
    $d = ImageTextData::normalize((array) ($c['data'] ?? []));
    $inputs = [];
    static::words($inputs, 'heading', $d['heading']);
    $this->choice($inputs, 'image_text', 'heading_level', $d['heading_level']);
    $this->choice($inputs, 'image_text', 'heading_display', $d['heading_display'] ?: 'default');
    $this->choice($inputs, 'image_text', 'split', $d['split']);
    $this->choice($inputs, 'image_text', 'card', $d['card']);
    $uuid = $this->add('sdc.meck_canvas.image_text', $inputs, $parent, $slot);
    foreach ($d['items'] as $item) {
      $inputs = [];
      static::words($inputs, 'title', $item['title']);
      if ($inputs === []) {
        $this->problems[] = 'an image text item has no title';
        continue;
      }
      $this->choice($inputs, 'image_text_item', 'heading_level', $d['item_level']);
      $this->choice($inputs, 'image_text_item', 'heading_display', $d['item_display'] ?: 'default');
      static::words($inputs, 'tag', $item['tag']);
      static::words($inputs, 'text', $item['text']);
      $this->photo($inputs, 'image', $item['media_uuid']);
      $this->decorative($inputs, 'image_text_item', $item['media_uuid']);
      $this->choice($inputs, 'image_text_item', 'side', $item['side']);
      $this->choice($inputs, 'image_text_item', 'accent', $item['accent'] ?: 'none');
      foreach (ImageTextData::buttons($item) as $i => $button) {
        $n = $i + 1;
        static::words($inputs, "button_{$n}_label", $button['text']);
        $this->link($inputs, "button_{$n}_url", $button['link']);
        $this->choice($inputs, 'image_text_item', "button_{$n}_style", str_replace(':', '_', $button['style']));
      }
      $this->add('sdc.meck_canvas.image_text_item', $inputs, $uuid, 'items');
    }
  }

  /**
   * A photo with no alt text beside a title is decorative, as it was before.
   */
  private function decorative(array &$inputs, string $component, string $uuid): void {
    if (isset($inputs['image']) && AltText::mediaAlt(AltText::loadMedia($uuid)) === '') {
      $this->choice($inputs, $component, 'image_alt_mode', PhotoAlt::DECORATIVE);
    }
  }

  /**
   * Image cards.
   */
  private function imageCards(array $c, string $parent, string $slot): void {
    $d = ImageTextCardData::normalize((array) ($c['data'] ?? []));
    $inputs = [];
    static::words($inputs, 'heading', $d['heading']);
    $this->choice($inputs, 'image_cards', 'heading_level', $d['heading_level']);
    $this->choice($inputs, 'image_cards', 'heading_display', $d['heading_display'] ?: 'default');
    static::words($inputs, 'intro', $d['intro']);
    $this->choice($inputs, 'image_cards', 'columns', $d['columns']);
    $this->choice($inputs, 'image_cards', 'color', $d['color']);
    $this->choice($inputs, 'image_cards', 'phone', $d['phone']);
    if ($d['more_link'] !== '') {
      static::words($inputs, 'more_text', $d['more_text']);
      $this->link($inputs, 'more_link', $d['more_link']);
    }
    $uuid = $this->add('sdc.meck_canvas.image_cards', $inputs, $parent, $slot);
    foreach ($d['cards'] as $card) {
      $inputs = [];
      static::words($inputs, 'title', $card['title']);
      if ($inputs === []) {
        $this->problems[] = 'an image card has no title';
        continue;
      }
      $this->choice($inputs, 'image_card', 'heading_level', ImageTextCardData::cardLevel($d));
      $this->choice($inputs, 'image_card', 'heading_display', $d['card_display'] ?: 'default');
      static::words($inputs, 'tag', $card['tag']);
      static::words($inputs, 'text', $card['text']);
      $this->photo($inputs, 'image', $card['media_uuid'] ?: $d['default_image']);
      $this->decorative($inputs, 'image_card', $card['media_uuid'] ?: $d['default_image']);
      $this->choice($inputs, 'image_card', 'link_style', $d['buttons']);
      foreach (['1' => '', '2' => '2'] as $n => $key) {
        if ($card["link$key"] !== '') {
          static::words($inputs, "link_{$n}_label", $card["action_text$key"]);
          $this->link($inputs, "link_{$n}_url", $card["link$key"]);
        }
      }
      $this->add('sdc.meck_canvas.image_card', $inputs, $uuid, 'cards');
    }
  }

  /**
   * Settings exactly as their schema describes them.
   *
   * Canvas accepts a block only when every described setting is there, with
   * its type, and nothing else is. Settings added to a component after a page
   * was saved start empty; the page comparison reports it if that shows.
   */
  private function described(mixed $value, array $definition): mixed {
    if (!isset($definition['mapping']) && !isset($definition['sequence'])) {
      $definition = $this->typedConfig->getDefinition($definition['type'] ?? 'ignore') + $definition;
    }
    if (isset($definition['mapping'])) {
      $value = (array) $value;
      $out = [];
      foreach ($definition['mapping'] as $key => $item) {
        if (array_key_exists($key, $value) || ($item['requiredKey'] ?? TRUE)) {
          $out[$key] = $this->described($value[$key] ?? NULL, $item);
        }
      }
      return $out;
    }
    if (isset($definition['sequence'])) {
      return array_map(fn (mixed $item): mixed => $this->described($item, $definition['sequence']), (array) $value);
    }
    if ($value === NULL && ($definition['nullable'] ?? FALSE)) {
      return NULL;
    }
    if (in_array($definition['type'] ?? '', ['label', 'required_label'], TRUE)) {
      // Labels are one line.
      return trim((string) preg_replace('/\s*[\x00-\x1F\x7F]+\s*/', ' ', (string) $value));
    }
    return match ($definition['class'] ?? '') {
      BooleanData::class => (bool) $value,
      IntegerData::class => (int) $value,
      FloatData::class => (float) $value,
      StringData::class, Uri::class, Email::class => (string) $value,
      default => $value,
    };
  }

}
