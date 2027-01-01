<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\Core\Render\Markup;
use Drupal\Core\Serialization\Yaml;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The Drupal Canvas components show the Layout Builder blocks' templates.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class CanvasComponentsTest extends CanvasKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'taxonomy'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The County's time zone, as on the sites.
    $this->config('system.date')->set('timezone.default', 'America/New_York')->save();
    date_default_timezone_set('America/New_York');
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['node', 'filter']);
    \Drupal::service('module_installer')->install(['meck_canvas']);
  }

  /**
   * Renders a component by its machine name.
   */
  private function component(string $name, array $props): string {
    $build = ['#type' => 'component', '#component' => 'meck_canvas:' . $name, '#props' => $props];
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

  /**
   * Renders a Twig snippet.
   */
  private function twig(string $template, array $context): string {
    $build = ['#type' => 'inline_template', '#template' => $template, '#context' => $context];
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

  /**
   * Canvas's rules for component settings.
   */
  public function testSettingsFollowCanvasRules(): void {
    $files = glob(dirname(__DIR__, 3) . '/components/*/*.component.yml');
    $this->assertCount(26, $files);
    foreach ($files as $file) {
      $props = Yaml::decode((string) file_get_contents($file))['props'];
      foreach (($props["properties"] ?? []) as $name => $prop) {
        $where = basename($file) . ' ' . $name;
        $this->assertNotEmpty($prop['title'] ?? '', $where);
        if (in_array($name, $props['required'] ?? [], TRUE)) {
          $this->assertNotEmpty($prop['examples'] ?? [], $where);
        }
        if (isset($prop['enum'])) {
          $this->assertNotContains('', $prop['enum'], $where);
          $this->assertSame(array_map('strval', $prop['enum']), array_map('strval', array_keys($prop['meta:enum'])), $where);
          $this->assertContains($prop['default'], $prop['enum'], $where);
        }
      }
    }
  }

  /**
   * The News title band.
   */
  public function testNewsHeader(): void {
    $html = $this->component('news_header', [
      'title' => 'Library <opens>',
      'date' => '2025-04-02',
      'button_1_label' => 'Sign up',
      'button_1_url' => 'https://example.org/a',
      'button_2_label' => 'No link',
      'button_3_label' => 'Bad',
      'button_3_url' => 'javascript:alert(1)',
    ]);
    $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
    $this->assertStringContainsString('Library &lt;opens&gt;', $html);
    $this->assertStringContainsString('datetime="2025-04-02"', $html);
    $this->assertStringContainsString('Wednesday, April 2, 2025', $html);
    $this->assertStringContainsString('href="https://example.org/a"', $html);
    $this->assertStringNotContainsString('No link', $html);
    $this->assertStringNotContainsString('alert(1)', $html);
    $this->assertStringNotContainsString('<time', $this->component('news_header', ['title' => 'Evergreen']));
  }

  /**
   * Renders Tabs with tabs inside, as Canvas nests them.
   */
  private function tabs(array $tabs, array $props = [], string $query = ''): string {
    $request = Request::create('/page' . $query);
    $request->setSession(new Session(new MockArraySessionStorage()));
    \Drupal::requestStack()->push($request);
    $markup = '';
    foreach ($tabs as $tab) {
      $markup .= $this->twig('{{ meck_canvas_tab(p) }}', ['p' => ['content_slot' => Markup::create($tab['content'] ?? '')] + $tab + ['preview' => $props['preview'] ?? FALSE]]);
    }
    return $this->twig('{{ meck_canvas_tabs(p) }}', ['p' => ['tabs_slot' => Markup::create($markup)] + $props]);
  }

  /**
   * Tabs build their row from the tabs inside.
   */
  public function testTabs(): void {
    $three = [
      ['label' => 'Get "help" & more', 'content' => '<p>One</p>', 'link_text' => 'All help', 'link_url' => 'https://example.org/help'],
      ['label' => 'Pay', 'content' => '<p>Two</p>', 'open' => TRUE, 'link_url' => 'javascript:alert(1)'],
      ['label' => 'Pay', 'content' => ''],
    ];
    $html = $this->tabs($three, ['heading' => 'How <b>can</b> we help?']);
    $page = new \DOMXPath(\Drupal\Component\Utility\Html::load($html));
    $this->assertSame('How can we help?', $page->evaluate('string(//h2)'));
    $this->assertSame(3, $page->query('//*[@role="tablist"]/a[@role="tab"]')->length);
    $this->assertSame(3, $page->query('//*[@role="tabpanel"]')->length);
    $this->assertSame('Get "help" & more', $page->evaluate('string(//a[@role="tab"][1])'));
    foreach ($page->query('//a[@role="tab"]') as $tab) {
      $panel = $page->query('//*[@id="' . $tab->getAttribute('aria-controls') . '"]')->item(0);
      $this->assertSame($tab->getAttribute('id'), $panel->getAttribute('aria-labelledby'));
      $this->assertSame($tab->getAttribute('aria-selected') !== 'true', $panel->hasAttribute('hidden'));
    }
    // The tab set to open is open; tabs of the same name have their own links.
    $this->assertSame(['get-help-and-more', 'pay', 'pay-2'], array_map(static fn(\DOMElement $a): string => $a->getAttribute('data-slug'), iterator_to_array($page->query('//a[@role="tab"]'))));
    $this->assertSame('pay', $page->evaluate('string(//a[@aria-selected="true"]/@data-slug)'));
    $this->assertSame('https://example.org/help', $page->evaluate('string(//a[contains(@class, "meck-tabs__more")]/@href)'));
    $this->assertStringNotContainsString('alert(1)', $html);
    $this->assertStringNotContainsString('data-meck-tab=', $html);
    $this->assertStringContainsString('Nothing to show here right now.', $html);
    // A link can open any tab.
    $this->assertMatchesRegularExpression('/aria-selected="true"[^>]*data-slug="pay-2"/', $this->tabs($three, [], '?tab=pay-2'));
    // One tab is plain content.
    $html = $this->tabs([['label' => 'County', 'content' => '<p>List</p>']], ['heading' => 'Subscribe']);
    $this->assertStringNotContainsString('role="tab', $html);
    $this->assertStringNotContainsString('hidden', $html);
    $this->assertStringContainsString('<p>List</p>', $html);
    // In the editor every tab is open, with its name, and nothing switches.
    $html = $this->tabs($three, ['preview' => TRUE]);
    $this->assertStringNotContainsString(' hidden>', $html);
    $this->assertStringNotContainsString('data-meck-tabs', $html);
    $this->assertSame(3, substr_count($html, 'meck-canvas-tabs__name'));
    // Each link is in its own tab there, and only there.
    $page = new \DOMXPath(\Drupal\Component\Utility\Html::load($html));
    $this->assertSame(1, $page->query('//a[contains(@class, "meck-tabs__more")]')->length);
    $this->assertSame('https://example.org/help', $page->evaluate('string((//div[@class="meck-tabs__panel"])[1]//a[contains(@class, "meck-tabs__more")]/@href)'));
    // Tabs inside a tab keep their own tabs.
    $html = $this->tabs([['label' => 'Outer', 'content' => $this->tabs($three)], ['label' => 'Other', 'content' => 'x']]);
    $page = new \DOMXPath(\Drupal\Component\Utility\Html::load($html));
    $this->assertSame(5, $page->query('//*[@role="tab"]')->length);
    $this->assertSame(5, $page->query('//*[@role="tabpanel"]')->length);
    // "None" in the color picker keeps the usual colors.
    $this->assertStringNotContainsString('style="', $this->tabs([['label' => 'A', 'color' => 'meck/none'], ['label' => 'B']], ['heading' => 'X', 'heading_color' => 'meck/none', 'accent_color' => 'meck/none']));
    // Without tabs yet, only the heading shows.
    $this->assertStringNotContainsString('tablist', $this->tabs([], ['heading' => 'Soon']));
  }

  /**
   * The Share button needs Meck Event Page and can be turned off.
   */
  public function testShare(): void {
    $this->assertStringNotContainsString('meck-event-share__open', $this->component('news_header', ['title' => 'Story']));
    \Drupal::service('module_installer')->install(['meck_event_page']);
    $html = $this->component('news_header', ['title' => 'Story']);
    $this->assertMatchesRegularExpression('/aria-controls="(meck-news-share-[\w-]+)".*<dialog id="\1"/s', $html);
    $this->assertStringNotContainsString('meck-event-share__open', $this->component('news_header', ['title' => 'Story', 'show_share' => FALSE]));
  }

  /**
   * The News story.
   */
  public function testNewsStory(): void {
    $html = $this->twig('{{ meck_canvas_news_story(p) }}', ['p' => [
      'title' => 'Library opens',
      'body' => Markup::create('<p>Hello</p><iframe src="https://example.org/v" width="300"></iframe>'),
      'image' => ['src' => '/files/a.jpg?w=10', 'alt' => 'A "new" branch', 'width' => 800, 'height' => 600],
      'image_title' => 'The branch',
      'image_caption' => 'Photo by the County',
    ]]);
    $this->assertStringContainsString('<p>Hello</p>', $html);
    $this->assertStringContainsString('title="Video: Library opens"', $html);
    $this->assertStringContainsString('src="/files/a.jpg?w=10"', $html);
    $this->assertStringContainsString('alt="A &quot;new&quot; branch"', $html);
    $this->assertStringContainsString('The branch', $html);
    $this->assertStringContainsString('Photo by the County', $html);

    // No photo: no photo title or caption. Plain strings are filtered.
    $html = $this->twig('{{ meck_canvas_news_story(p) }}', ['p' => [
      'title' => 'Library opens',
      'body' => '<p>Hi</p><script>alert(1)</script>',
      'image_caption' => 'Lost caption',
    ]]);
    $this->assertStringContainsString('<p>Hi</p>', $html);
    $this->assertStringNotContainsString('<script', $html);
    $this->assertStringNotContainsString('Lost caption', $html);
    $this->assertStringNotContainsString('<img', $html);
  }

  /**
   * The Text component.
   */
  public function testText(): void {
    $html = $this->component('text', [
      'text' => '<h2>Records</h2><table><caption>Fees</caption><tr><td>1</td></tr></table>',
      'width' => '67',
      'align' => 'center',
      'background' => 'county_2027/navy',
    ]);
    $this->assertStringContainsString('<h2>Records</h2>', $html);
    $this->assertStringContainsString('meck-text--w-67', $html);
    $this->assertStringContainsString('meck-text--place-center', $html);
    $this->assertStringContainsString('meck-text--has-bg', $html);
    $this->assertStringContainsString('--meck-text-bg: var(--meck-', $html);
    $this->assertStringContainsString('--meck-text-color:', $html);
    $this->assertStringContainsString('meck-text__table', $html);

    $plain = $this->component('text', ['text' => '<p>Hi</p>']);
    $this->assertStringContainsString('<p>Hi</p>', $plain);
    $this->assertStringNotContainsString('meck-text--has-bg', $plain);

    // Every background on offer is in the palette.
    $file = dirname(__DIR__, 3) . '/components/text/text.component.yml';
    foreach (Yaml::decode((string) file_get_contents($file))['props']['properties']['background']['enum'] as $ref) {
      if ($ref !== 'none') {
        $this->assertStringContainsString('meck-text--has-bg', $this->component('text', ['text' => '<p>Hi</p>', 'background' => $ref]), $ref);
      }
    }
  }

  /**
   * Renders a container component with items in its slot.
   */
  private function container(string $name, string $slot, array $props, string $items): string {
    $build = [
      '#type' => 'component',
      '#component' => 'meck_canvas:' . $name,
      '#props' => $props,
      '#slots' => [$slot => ['#markup' => Markup::create($items)]],
    ];
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

  /**
   * Heading.
   */
  public function testHeading(): void {
    $html = $this->component('heading', ['heading' => 'Parks & more', 'heading_level' => '3', 'anchor' => 'parks']);
    $this->assertMatchesRegularExpression('~<h3[^>]*id="parks"[^>]*>Parks &amp; more</h3>~', $html);
    $this->assertStringContainsString('meck-heading--h3', $html);
    $html = $this->component('heading', ['heading' => 'Plain', 'accent' => 'county_2027/teal']);
    $this->assertStringContainsString('--meck-heading-bar: var(--meck-', $html);
    $this->assertStringNotContainsString('--meck-heading-bar', $this->component('heading', ['heading' => 'Plain', 'accent' => 'none']));
  }

  /**
   * Hero: one H1, a photo from Canvas, safe links only.
   */
  public function testHero(): void {
    $html = $this->twig('{{ meck_canvas_hero(p) }}', ['p' => [
      'title' => 'Public Information',
      'heading_level' => '1',
      'heading_display' => '2',
      'text' => "One.\n\nTwo.",
      'image' => ['src' => '/files/h.jpg', 'alt' => 'Office', 'width' => 1600, 'height' => 900],
      'primary_text' => 'Contact us',
      'primary_url' => 'https://example.org/contact',
      'secondary_text' => 'Bad',
      'secondary_url' => 'javascript:alert(1)',
    ]]);
    $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
    $this->assertStringContainsString('src="/files/h.jpg"', $html);
    $this->assertStringContainsString('alt="Office"', $html);
    $this->assertStringContainsString('href="https://example.org/contact"', $html);
    $this->assertStringNotContainsString('alert(1)', $html);
    $this->assertSame(2, substr_count($html, '<p>'));
  }

  /**
   * Quick links: items come from the slot and balance the rows.
   */
  public function testQuickLinks(): void {
    $tile = $this->component('quick_link', ['label' => 'Pay <a> bill', 'url' => 'https://example.org/pay']);
    $this->assertMatchesRegularExpression('~^<li class="meck-quick-links__item">.*</li>$~s', trim($tile));
    $this->assertStringContainsString('Pay &lt;a&gt; bill', $tile);
    $html = $this->container('quick_links', 'links', ['heading' => 'Services', 'browse_label' => 'All', 'browse_link' => 'https://example.org'], str_repeat($tile, 4));
    $this->assertSame(4, substr_count($html, 'meck-quick-links__item'));
    $this->assertStringContainsString('meck-quick-links--row-2', $html, 'Four tiles are two rows of two.');
    $this->assertMatchesRegularExpression('~aria-labelledby="([\w-]+)".*<h2 id="\1"[^>]*>Services</h2>~s', $html);
    $this->assertStringContainsString('meck-quick-links__browse', $html);
    // The empty area still has its list, so an editor can drop a tile in it.
    $this->assertStringContainsString('meck-quick-links__grid', $this->container('quick_links', 'links', [], '<!-- empty -->'));
    $this->assertSame('', trim($this->component('quick_link', ['label' => 'Bad', 'url' => 'javascript:x'])));
  }

  /**
   * Image text and its items.
   */
  public function testImageText(): void {
    $item = $this->twig('{{ meck_canvas_image_text_item(p) }}', ['p' => [
      'title' => 'Records',
      'heading_level' => '3',
      'text' => 'Ask us.',
      'image' => ['src' => '/files/r.jpg', 'alt' => ''],
      'side' => 'right',
      'accent' => 'county_2027/teal',
      'button_1_label' => 'Request',
      'button_1_url' => 'https://example.org/r',
      'button_1_style' => 'white_teal',
    ]]);
    $this->assertStringContainsString('mit__item--image-right', $item);
    $this->assertMatchesRegularExpression('~<h3 class="mit__title mit__title--accent">Records</h3>~', $item);
    $this->assertStringContainsString('--mit-accent: var(--meck-', $item);
    $this->assertStringContainsString('meck-button--white', $item);
    $this->assertStringContainsString('meck-button--teal', $item);
    $html = $this->container('image_text', 'items', ['heading' => 'How to', 'split' => '40'], $item);
    $this->assertStringContainsString('mit--split-40', $html);
    $this->assertStringContainsString('Records</h3>', $html);
    $this->assertMatchesRegularExpression('~<h2[^>]*>How to</h2>~', $html);
  }

  /**
   * Image cards and their cards.
   */
  public function testImageCards(): void {
    $card = $this->twig('{{ meck_canvas_image_card(p) }}', ['p' => [
      'title' => 'Volunteer',
      'heading_level' => '3',
      'image' => ['src' => '/files/v.jpg', 'alt' => 'People', 'width' => 800, 'height' => 450],
      'link_style' => 'link',
      'link_1_url' => 'https://example.org/v',
    ]]);
    $this->assertStringContainsString('mitc__card--clickable', $card);
    $this->assertStringContainsString('Learn More', $card);
    $button = $this->twig('{{ meck_canvas_image_card(p) }}', ['p' => [
      'title' => 'Give',
      'link_style' => 'green',
      'link_1_label' => 'Give now',
      'link_1_url' => 'https://example.org/g',
    ]]);
    $this->assertStringContainsString('meck-button--green', $button);
    $this->assertStringNotContainsString('mitc__card--clickable', $button);
    $html = $this->container('image_cards', 'cards', ['columns' => '4', 'color' => 'county_2027/navy'], $card . $button);
    $this->assertStringContainsString('mitc--cols-4', $html);
    $this->assertSame(2, preg_match_all('/<li class="mitc__card/', $html));
    $this->assertStringContainsString('--mitc-color: var(--meck-', $html);
  }

}
