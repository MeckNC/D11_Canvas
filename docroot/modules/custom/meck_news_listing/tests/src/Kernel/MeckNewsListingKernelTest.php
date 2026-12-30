<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_news_listing\Kernel;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_listings_date\ListingSearch;
use Drupal\meck_news_listing\NewsSource;
use Drupal\meck_news_listing\Plugin\Block\MeckNewsListingBlock;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Core\Cache\MemoryBackend;
use Drupal\meck_news_listing\RemoteCategories;
use Drupal\views\ResultRow;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;

/**
 * Meck News Listing: Datum settings, live vocabulary, card data, ids.
 *
 * @group meck_news_listing
 */
#[Group('meck_news_listing')]
class MeckNewsListingKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'taxonomy', 'text', 'field', 'filter', 'views'];

  /**
   * Config names, entity types and node field storages before the install.
   */
  protected array $before = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['system', 'node', 'filter', 'taxonomy']);
    \Drupal::service('module_installer')->install(['meck_component_base', 'meck_colors', 'meck_fontawesome', 'meck_buttons']);
    $this->before = $this->snapshot();
    \Drupal::service('module_installer')->install(['meck_news_listing']);
    $this->container = \Drupal::getContainer();
    $this->config('system.date')->set('timezone.default', 'America/New_York')->save();
    date_default_timezone_set('America/New_York');
    Html::resetSeenIds();
  }

  /**
   * Config names, entity type ids and node field storage names.
   */
  protected function snapshot(): array {
    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
    \Drupal::entityTypeManager()->clearCachedDefinitions();
    return [
      'config' => \Drupal::service('config.storage')->listAll(),
      'entity_types' => array_keys(\Drupal::entityTypeManager()->getDefinitions()),
      'node_fields' => array_keys(\Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node')),
    ];
  }

  /**
   * A block instance.
   */
  protected function block(array $config = []): MeckNewsListingBlock {
    return \Drupal::service('plugin.manager.block')->createInstance('meck_news_listing', $config);
  }

  /**
   * Defaults and settings are the Datum "Latest News listing" ones.
   */
  public function testDatumDefaults(): void {
    $c = $this->block()->getConfiguration();
    $this->assertTrue($c['display_title']);
    $this->assertSame('2', $c['title_tag']);
    $this->assertSame('2', $c['title_tag_style']);
    $this->assertSame('block_2', $c['layout']);
    $this->assertFalse($c['display_images']);
    $this->assertSame('4', $c['teaser_title_tag']);
    $this->assertSame('4', $c['teaser_title_tag_style']);
    // The Datum displays: 2x2 = 4 items, 3x2 = 6, News listing = 10 + pager.
    $this->assertSame([4, FALSE], NewsSource::DISPLAYS['block_2']);
    $this->assertSame([6, FALSE], NewsSource::DISPLAYS['block_3']);
    $this->assertSame([10, TRUE], NewsSource::DISPLAYS['block_1']);
    $this->assertSame('block_2', MeckNewsListingBlock::normalize(['layout' => 'page_1'])['layout']);
    $this->assertSame('2', MeckNewsListingBlock::normalize(['title_tag' => '9'])['title_tag']);
    $u = '33333333-3333-4333-8333-333333333333';
    $this->assertSame([$u, 'all'], MeckNewsListingBlock::viewArguments(MeckNewsListingBlock::normalize(['news_categories' => [$u]])));
  }

  /**
   * Card-grid columns: 2, 3 or 4, default 3.
   */
  public function testColumns(): void {
    $this->assertSame(3, $this->block()->getConfiguration()['columns']);
    $this->assertSame(2, MeckNewsListingBlock::normalize(['columns' => '2'])['columns']);
    $this->assertSame(4, MeckNewsListingBlock::normalize(['columns' => 4])['columns']);
    $this->assertSame(3, MeckNewsListingBlock::normalize(['columns' => 6])['columns']);
    $form = $this->block()->blockForm([], new FormState());
    $this->assertSame([2, 3, 4], array_keys($form['columns']['#options']));
    $this->assertSame(3, $form['columns']['#default_value']);
  }

  /**
   * The module adds no config, no fields and no entity types (Mike, Nov 21).
   */
  public function testNoNewConfigOrFields(): void {
    $after = $this->snapshot();
    $this->assertSame([], array_values(array_diff($after['config'], $this->before['config'])), 'No config objects installed.');
    $this->assertSame([], array_values(array_diff($after['entity_types'], $this->before['entity_types'])), 'No entity types.');
    $this->assertSame([], array_values(array_diff($after['node_fields'], $this->before['node_fields'])), 'No node fields.');
    $dir = \Drupal::service('extension.list.module')->getPath('meck_news_listing');
    $this->assertDirectoryDoesNotExist($dir . '/config/install');
    $this->assertDirectoryDoesNotExist($dir . '/config/optional');
    $this->assertFileDoesNotExist($dir . '/meck_news_listing.install');
  }

  /**
   * News Category options come from the real vocabulary at form time.
   */
  public function testVocabularyIsReadLive(): void {
    Vocabulary::create(['vid' => 'news_category', 'name' => 'News Category'])->save();
    $air = Term::create(['vid' => 'news_category', 'name' => 'Air Quality']);
    $air->save();
    $form = $this->block()->blockForm([], new FormState());
    $this->assertSame([$air->uuid() => 'Air Quality'], $form['news_categories']['#options']);
    $parks = Term::create(['vid' => 'news_category', 'name' => 'Parks']);
    $parks->save();
    $form = $this->block()->blockForm([], new FormState());
    $this->assertArrayHasKey($parks->uuid(), $form['news_categories']['#options']);
    $keys = [
      'display_title', 'title', 'title_tag', 'title_tag_style', 'layout',
      'facilities', 'display_images', 'link', 'teaser_title_tag', 'teaser_title_tag_style',
    ];
    foreach ($keys as $key) {
      $this->assertArrayHasKey($key, $form);
    }
    $this->assertSame(['block_2', 'block_3', 'grid_3x3', 'block_1'], array_keys($form['layout']['#options']));
  }

  /**
   * Card data from raw values (UTC datetime storage, AP date).
   */
  public function testCardData(): void {
    $source = \Drupal::service('meck_news_listing.source');
    $card = $source->card([
      'title' => 'Burn ban lifted',
      'url' => '/news/burn-ban',
      'date' => '2026-11-19T14:00:00',
      'summary' => '<p>Open burning is allowed again.</p>',
      'categories' => ['Air Quality'],
    ]);
    $this->assertSame('2026-11-19', $card['iso']);
    $year = $this->container->get('meck_listings_date.formatter')->currentYear();
    $this->assertSame('Thursday, Nov. 19' . ($year === '2026' ? '' : ', 2026'), $card['date_text'], 'AP date format.');
    $this->assertSame('Open burning is allowed again.', $card['summary'], '1.4.0: the summary as plain text (list cards).');
    $this->assertSame('Air Quality', $card['category']);
    $this->assertNull($card['image'], 'Empty Image field: no image area.');
    $this->assertNull($source->card(['title' => 'No link']));
    $pic = $source->card([
      'title' => 'With image',
      'url' => '/n',
      'image' => ['src' => 'https://example.widen.net/content/x/web/a.png', 'alt' => 'Buses', 'srcset' => 'https://example.widen.net/content/x/web/a.png?w=480 480w', 'tags' => ['media:9']],
    ]);
    $this->assertSame('Buses', $pic['image']['alt']);
    $this->assertStringEndsWith('?w=480 480w', $pic['image']['srcset']);
    $build = ['#type' => 'component', '#component' => 'meck_news_listing:meck_news_listing', '#props' => ['cards' => [$pic], 'columns' => 3, 'card_layout' => 'grid', 'card_level' => 3]];
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('srcset="https://example.widen.net/content/x/web/a.png?w=480 480w" sizes="(min-width: 80em) 28rem, (min-width: 64.01em) 32vw, (min-width: 48.01em) 48vw, calc(100vw - 2rem)"', $html);
    $this->assertSame(['media:9'], $pic['cache_tags']);
  }

  /**
   * News from another county site shows its category.
   *
   * The names come from the index field news_category_name; the term does
   * not exist on this site.
   */
  public function testCategoryFromIndex(): void {
    $source = \Drupal::service('meck_news_listing.source');
    $field = new class {

      /**
       * The stored names.
       */
      public function getValues(): array {
        return ['Health', ' Parks ', 'Health', ''];
      }

    };
    $item = new class($field) {

      public function __construct(protected object $field) {}

      /**
       * The index field, or NULL.
       */
      public function getField(string $id, bool $create = TRUE): ?object {
        return $id === 'news_category_name' ? $this->field : NULL;
      }

    };
    $row = new ResultRow([
      'entity:node/title' => ['Flu shots at the park'],
      'search_api_url|url' => ['https://news.mecknc.gov/news/flu-shots'],
      'entity:node/field_published_date' => ['2026-11-19T14:00:00'],
      'entity:node/field_news_category:entity:uuid' => ['3f1d5c3e-0000-4000-8000-000000000001'],
    ]);
    $row->_item = $item;
    $card = $source->rowToCard($row);
    $this->assertSame('Health, Parks', $card['category']);
    $this->assertSame('Flu shots at the park', $card['title']);
    // No index field and no term here: tagged "News Release" (1.0.7).
    $plain = new ResultRow(['entity:node/title' => ['X'], 'search_api_url|url' => ['/x']]);
    $this->assertSame('News Release', $source->rowToCard($plain)['category']);
  }

  /**
   * A RemoteCategories reading from a fake news site.
   */
  protected function remote(array $responses, ?array &$history = NULL): RemoteCategories {
    $history = [];
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));
    return new RemoteCategories(new Client(['handler' => $stack]), new MemoryBackend(\Drupal::service('datetime.time')), \Drupal::service('logger.factory'));
  }

  /**
   * One JSON:API page of terms.
   */
  protected static function page(array $terms, ?string $next = NULL): Response {
    $data = [];
    foreach ($terms as $id => $name) {
      $data[] = ['type' => 'taxonomy_term--news_category', 'id' => $id, 'attributes' => ['name' => $name]];
    }
    $body = ['data' => $data, 'links' => $next ? ['next' => ['href' => $next]] : []];
    return new Response(200, ['Content-Type' => 'application/vnd.api+json'], json_encode($body));
  }

  /**
   * News Category names from the news site: pages, cache, failure, host.
   */
  public function testRemoteCategories(): void {
    $a = '25f9bfb5-22e4-4c18-8615-2c8313dc73a4';
    $b = 'e8e0bb76-d11c-436f-9f93-4c63a41ed597';
    $remote = $this->remote([
      self::page([$a => 'Child, Family and Adult Services'], 'https://news.mecknc.gov/jsonapi/taxonomy_term/news_category?page%5Boffset%5D=50'),
      self::page([$b => 'Health']),
    ], $history);
    $this->assertSame(['Child, Family and Adult Services', 'Health'], $remote->names([strtoupper($a), $b, 'not-known']));
    $this->assertCount(2, $history, 'Both pages read.');
    $this->assertSame('news.mecknc.gov', $history[0]['request']->getUri()->getHost());
    $this->assertStringContainsString('/jsonapi/taxonomy_term/news_category', (string) $history[0]['request']->getUri());
    // Cached for this request: no more calls.
    $this->assertSame(['Health'], $remote->names([$b]));
    $this->assertCount(2, $history);
    // The site is down: no names, no exception.
    $down = $this->remote([new Response(503)]);
    $this->assertSame([], $down->names([$a]));
    // A "next" link to another host is not followed.
    $other = $this->remote([self::page([$a => 'One'], 'https://evil.example/next')], $history);
    $this->assertSame(['One'], $other->names([$a]));
    $this->assertCount(1, $history);
  }

  /**
   * A card for news from another site gets its tag from the news site.
   */
  public function testCardCategoryFromNewsSite(): void {
    $a = '25f9bfb5-22e4-4c18-8615-2c8313dc73a4';
    $remote = $this->remote([self::page([$a => 'Child, Family and Adult Services'])]);
    $source = new NewsSource(
      \Drupal::entityTypeManager(),
      \Drupal::service('entity.repository'),
      \Drupal::service('meck_news_listing.card_image'),
      \Drupal::service('meck_listings_date.formatter'),
      $remote,
    );
    $field = new class($a) {

      public function __construct(protected string $uuid) {}

      /**
       * The stored UUIDs.
       */
      public function getValues(): array {
        return [$this->uuid];
      }

    };
    $item = new class($field) {

      public function __construct(protected object $field) {}

      /**
       * Only uuid_6 is on this row.
       */
      public function getField(string $id, bool $create = TRUE): ?object {
        return $id === 'uuid_6' ? $this->field : NULL;
      }

    };
    $row = new ResultRow([
      'entity:node/title' => ['Adoption Day'],
      'search_api_url|url' => ['https://news.mecknc.gov/news/x'],
    ]);
    $row->_item = $item;
    $this->assertSame('Child, Family and Adult Services', $source->rowToCard($row)['category']);
  }

  /**
   * Existing placements render White and saved County Blue renders dark.
   */
  public function testCardStyle(): void {
    $form = $this->block()->blockForm([], new FormState());
    $this->assertSame('meck_color_picker', $form['card_style']['#type']);
    $this->assertSame('county_2027/white', $form['card_style']['#default_value']);
    $this->assertSame(['county_2027/white', 'county_2027/county_blue'], $form['card_style']['#refs']);
    $this->assertFalse($form['card_style']['#shades']);
    $this->assertSame('county_2027/white', MeckNewsListingBlock::normalize(['card_style' => 'county_2027/teal'])['card_style']);

    $source = $this->createMock(NewsSource::class);
    $source->method('page')->willReturn([
      'items' => [[
        'title' => 'Sample news title',
        'url' => '/news/sample',
        'date_text' => 'Monday, April 13, 2026',
        'iso' => '2026-04-13',
        'category' => 'Sample category',
        'summary' => 'Summary must stay out of the card.',
        'image' => NULL,
      ],
      ],
      'total' => 1,
      'pager' => FALSE,
    ]);
    $this->container->set('meck_news_listing.source', $source);

    foreach ([[], ['card_style' => 'county_2027/county_blue']] as $config) {
      $block = $this->block($config);
      $block->setInstanceId($config['card_style'] ?? 'existing-placement');
      $build = $block->build();
      $html = (string) $this->container->get('renderer')->renderInIsolation($build);
      $this->assertStringContainsString($config ? 'news-card news-card--dark' : 'class="news-card"', $html);
      $this->assertStringContainsString('<time datetime="2026-04-13">Monday, April 13, 2026</time>', $html);
      $this->assertStringContainsString('aria-hidden="true"', $html);
      $this->assertStringContainsString('<p class="news-card__tag">Sample category</p>', $html);
      $this->assertStringNotContainsString('Summary must stay out of the card.', $html);
      $this->assertStringNotContainsString('<hr', $html);
      $this->assertStringNotContainsString('divider', $html);
    }
  }

  /**
   * Empty results render nothing; placements get their own ids.
   */
  public function testEmptyAndUniqueIds(): void {
    $build = $this->block()->build();
    $this->assertArrayNotHasKey('#theme', $build);
    $a = $this->block();
    $a->setInstanceId('one');
    $b = $this->block();
    $b->setInstanceId('two');
    $this->assertNotSame($a->htmlId(), $b->htmlId());
    $this->assertMatchesRegularExpression('/^meck-nl-[0-9a-f]{10}$/', $a->htmlId());
  }

  /**
   * Inside Meck Tabbed, headings start where the tabs say (1.0.8).
   */
  public function testHeadingBase(): void {
    $source = $this->createMock(NewsSource::class);
    $source->method('page')->willReturn([
      'items' => [[
        'title' => 'Sample news title',
        'url' => '/news/sample',
        'date_text' => 'Monday, April 13, 2026',
        'iso' => '2026-04-13',
        'category' => 'News Release',
        'summary' => '',
        'image' => NULL,
      ],
      ],
      'total' => 1,
      'pager' => FALSE,
    ]);
    $this->container->set('meck_news_listing.source', $source);
    // Outside tabs: the H-tag settings, but never a skipped level (1.4.2):
    // an H2 title with the default H4 cards makes the cards H3, styled H4.
    $build = $this->block(['display_title' => TRUE, 'title' => 'News'])->build();
    $this->assertSame(2, $build['#title_level']);
    $this->assertSame(3, $build['#card_level']);
    $this->assertSame('meckco-heading-4', $build['#card_style']);
    // Title hidden: the default H4 cards take the title's level (1.7.4), and
    // H3 cards stay.
    $build = $this->block(['display_title' => FALSE])->build();
    $this->assertSame(2, $build['#card_level']);
    $this->assertSame('meckco-heading-4', $build['#card_style']);
    $build = $this->block(['display_title' => FALSE, 'teaser_title_tag' => '3'])->build();
    $this->assertSame(3, $build['#card_level']);
    // Under an H2 tabs heading: the title is an H3 and the cards H4.
    $build = $this->block(['display_title' => TRUE, 'title' => 'News', 'meck_heading_base' => 3])->build();
    $this->assertSame(3, $build['#title_level']);
    $this->assertSame(4, $build['#card_level']);
    // Title hidden: the cards are the H3s, not H4s after an H2.
    $build = $this->block(['display_title' => FALSE, 'meck_heading_base' => 3])->build();
    $this->assertSame(3, $build['#card_level']);
    // The look stays as set.
    $this->assertSame('meckco-heading-4', $build['#card_style']);
  }

  /**
   * The 3x3 layout: 9 cards, no pager, the block_1 view display (1.0.8).
   */
  public function testThreeByThree(): void {
    $this->assertSame([9, FALSE], NewsSource::DISPLAYS['grid_3x3']);
    $this->assertSame('block_1', NewsSource::VIEW_DISPLAY['grid_3x3']);
    $this->assertSame('grid_3x3', MeckNewsListingBlock::normalize(['layout' => 'grid_3x3'])['layout']);
    $form = $this->block()->blockForm([], new FormState());
    $this->assertArrayHasKey('grid_3x3', $form['layout']['#options']);
    // The view (block_1) is read with 9 per page and no pager.
    $view = \Drupal\views\Views::getView(NewsSource::VIEW);
    if ($view && $view->setDisplay('block_1')) {
      $result = \Drupal::service('meck_news_listing.source')->page('grid_3x3', ['all', 'all']);
      $this->assertFalse($result['pager']);
    }
  }

  /**
   * 1.4.0: the search row and the list cards (Figma News Listing).
   */
  public function testSearchRowAndListCards(): void {
    $c = $this->block()->getConfiguration();
    $this->assertFalse($c['show_search'], 'Off by default: existing placements are unchanged.');
    $this->assertSame('grid', $c['card_layout']);
    $this->assertSame('grid', MeckNewsListingBlock::normalize(['card_layout' => 'carousel'])['card_layout']);

    // No results: the row still shows, and says so.
    $request = \Symfony\Component\HttpFoundation\Request::create('/news', 'GET', ['news_search' => ' <b>burn</b>  ban ', 'news_sort' => 'bogus']);
    $request->setSession(new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
    \Drupal::requestStack()->push($request);
    $this->assertSame('<b>burn</b> ban', \Drupal\meck_listings_date\ListingSearch::keys('news_search'), '1.4.2: typed text kept as text, spaces collapsed.');
    $this->assertSame('relevance', \Drupal\meck_listings_date\ListingSearch::sort('news_sort', NewsSource::SORTS, 'relevance'), 'Unknown sort: the default.');
    $build = $this->block(['show_search' => TRUE, 'card_layout' => 'list', 'layout' => 'block_1'])->build();
    $this->assertSame('meck_news_listing', $build['#theme']);
    $this->assertContains('url.query_args:news_search', $build['#cache']['contexts']);
    $this->assertContains('url.query_args:news_sort', $build['#cache']['contexts']);
    $this->assertContains('meck_listings_date/search', $build['#attached']['library']);
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('role="search"', $html);
    $this->assertStringContainsString('name="news_search" value="&lt;b&gt;burn&lt;/b&gt; ban"', $html, 'Escaped, shown as typed.');
    $this->assertStringNotContainsString('<b>burn</b>', $html);
    $this->assertStringContainsString('<label class="meck-listing-search__field-label" for="', $html, 'Visible keyword label.');
    $this->assertStringContainsString('>Search news</label>', $html);
    $this->assertStringContainsString('meck-button meck-button--solid meck-button--blue', $html);
    $this->assertStringContainsString('name="news_sort"', $html);
    $this->assertStringContainsString('>Sort by<', $html);
    $this->assertStringContainsString('No results for “&lt;b&gt;burn&lt;/b&gt; ban”', $html);
    // One row: keywords, Search, Sort by all inside the same row element.
    $this->assertMatchesRegularExpression('/meck-listing-search__row">.*meck-listing-search__input.*meck-listing-search__submit.*meck-listing-search__sort.*<\/form>/s', $html);

    // List cards: summary, full-width list class, no grid column class.
    $source = $this->createMock(NewsSource::class);
    $source->method('page')->willReturn([
      'items' => [[
        'title' => 'Burn ban lifted', 'url' => '/news/burn', 'iso' => '2026-11-19',
        'date_text' => 'Thursday, Nov. 19', 'category' => 'Air Quality',
        'summary' => 'Open burning is allowed again.', 'image' => NULL, 'cache_tags' => [],
      ]],
      'total' => 36,
      'pager' => TRUE,
      'range' => ['start' => 11, 'end' => 20, 'total' => 36],
    ]);
    $block = new MeckNewsListingBlock(['show_search' => TRUE, 'card_layout' => 'list', 'layout' => 'block_1'], 'meck_news_listing', ['provider' => 'meck_news_listing'], $source, $this->container->get('meck_news_listing.term_options'));
    $html = (string) \Drupal::service('renderer')->renderInIsolation($block->build());
    $this->assertStringContainsString('news-list--list', $html);
    $this->assertStringContainsString('news-card--list', $html);
    $this->assertStringContainsString('<p class="news-card__summary">Open burning is allowed again.</p>', $html);
    $this->assertStringContainsString('11 - 20 of 36 Results', $html);
    \Drupal::requestStack()->pop();
  }

  /**
   * 1.5.0: per_page (Meck Tabbed) pages through 3 or 6 with a pager, and
   * "Displaying 1 - 6 of 36".
   */
  public function testPerPageAndCount(): void {
    $this->assertSame(0, MeckNewsListingBlock::normalize(['per_page' => 5])['per_page']);
    $source = $this->createMock(NewsSource::class);
    $source->expects($this->once())->method('page')
      ->with('block_1', $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), 6)
      ->willReturn([
        'items' => [['title' => 'A story', 'url' => '/news/a', 'date_text' => 'Monday, Dec. 14', 'iso' => '2026-12-14', 'category' => '', 'image' => NULL]],
        'total' => 36,
        'pager' => TRUE,
        'range' => ['start' => 1, 'end' => 6, 'total' => 36],
      ]);
    $this->container->set('meck_news_listing.source', $source);
    $build = $this->block(['layout' => 'block_1', 'per_page' => 6, 'show_count' => TRUE, 'show_link' => TRUE])->build();
    $this->assertSame('pager', $build['#pager']['#type']);
    $this->assertNull($build['#link'], 'Paged: no View all link (the tab has its own).');
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<p class="meck-listing-count">Displaying 1 - 6 of 36</p>', $html);
  }

  /**
   * The "View all" checkbox is saved, on and off.
   */
  public function testShowLinkIsSaved(): void {
    foreach ([0 => FALSE, 1 => TRUE] as $value => $expected) {
      $block = $this->block(['show_link' => !$expected]);
      $form_state = (new FormState())->setValues([
        'link' => ['show_link' => $value, 'link_title' => '', 'link_url' => ''],
      ]);
      $block->blockSubmit([], $form_state);
      $this->assertSame($expected, $block->getConfiguration()['show_link']);
    }
  }

  /**
   * With no search server: the count is right and there is no stray error.
   */
  public function testLocalRange(): void {
    $this->assertSame(['start' => 1, 'end' => 4, 'total' => 9], ListingSearch::localRange(9, 4, 4, FALSE));
    $this->assertSame(['start' => 0, 'end' => 0, 'total' => 0], ListingSearch::localRange(0, 0, 4, FALSE));
    $messenger = \Drupal::messenger();
    $messenger->addError('An error occurred while searching, try again later.');
    $messenger->addError('Something else.');
    ListingSearch::clearServerError();
    $this->assertSame(['Something else.'], array_map('strval', $messenger->messagesByType('error')));
  }

}
