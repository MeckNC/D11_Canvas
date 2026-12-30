<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_fontawesome\Kernel;

use Drupal\meck_fontawesome\Element\IconPicker;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_fontawesome\AllowedList;
use Drupal\meck_fontawesome\Controller\FeedController;
use Drupal\meck_fontawesome\Form\AllowedIconsForm;
use Drupal\meck_fontawesome\Icon;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Catalog, drawing, roles, the feed, reading it, and the picker.
 *
 * @group meck_fontawesome
 */
#[Group('meck_fontawesome')]
final class FontAwesomeKernelTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * Mocked answers for the http client.
   */
  protected MockHandler $mock;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    \Drupal::service('module_installer')->install(['meck_fontawesome']);
    $this->mock = new MockHandler();
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($this->mock)]));
    $this->container->set('meck_fontawesome.allowed', NULL);
  }

  /**
   * The allowed-list service (fresh, so it sees the mocked client).
   */
  protected function allowed(): AllowedList {
    return \Drupal::service('meck_fontawesome.allowed');
  }

  /**
   * A saved list as current() gives it: plus the county icons (1.1.0).
   */
  protected function withCounty(array $icons): array {
    return array_values(array_unique(array_merge($icons, \Drupal::service('meck_fontawesome.catalog')->county())));
  }

  /**
   * Shield on Dev: the feed path is added at runtime only; Prod is untouched.
   */
  public function testShieldDevExclusion(): void {
    $paths = "/acquia-contenthub/*\r\n/meck_regions/*\r\n/mo*";
    // Raw write: Shield itself is not needed to prove the override.
    \Drupal::service('config.storage')->write('shield.settings', [
      'shield_enable' => TRUE,
      'method' => 0,
      'paths' => $paths,
    ]);
    $before = getenv('AH_SITE_ENVIRONMENT');
    try {
      $envs = [
        '01dev' => TRUE,
        'dev' => TRUE,
        '01test' => FALSE,
        '01live' => FALSE,
        'prod' => FALSE,
        'ide' => FALSE,
        '' => FALSE,
      ];
      foreach ($envs as $env => $on) {
        putenv($env === '' ? 'AH_SITE_ENVIRONMENT' : "AH_SITE_ENVIRONMENT=$env");
        $this->container->get('kernel')->rebuildContainer();
        $this->container = \Drupal::getContainer();
        $config = \Drupal::config('shield.settings');
        $this->assertSame($on ? $paths . "\r\n/meck-fontawesome/allowed.json" : $paths, $config->get('paths'), "'$env'");
        $this->assertSame($paths, $config->getOriginal('paths', FALSE), "'$env' stored");
        $this->assertSame($paths, \Drupal::service('config.storage')->read('shield.settings')['paths']);
        $this->assertSame($paths, \Drupal::configFactory()->getEditable('shield.settings')->get('paths'), "'$env' editable");
      }
      // No Shield: nothing appears.
      putenv('AH_SITE_ENVIRONMENT=01dev');
      \Drupal::service('config.storage')->delete('shield.settings');
      $this->container->get('kernel')->rebuildContainer();
      $this->container = \Drupal::getContainer();
      $this->assertTrue(\Drupal::config('shield.settings')->isNew());
      $this->assertNull(\Drupal::config('shield.settings')->get('paths'));
    }
    finally {
      putenv($before === FALSE ? 'AH_SITE_ENVIRONMENT' : "AH_SITE_ENVIRONMENT=$before");
    }
  }

  /**
   * Shipped files: Free stand-in, its 3 styles, glyphs, duotone layer.
   */
  public function testCatalogAndMarkup(): void {
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    $this->assertContains($catalog->edition(), ['free', 'pro']);
    $this->assertArrayHasKey('solid', $catalog->styles());
    $this->assertTrue($catalog->has('house', 'solid'));
    $html = Icon::markup('house', 'solid');
    $this->assertStringContainsString('class="meck-fa meck-fa--solid" aria-hidden="true" data-icon="house"', $html);
    $this->assertStringContainsString(mb_chr(0xf015), $html);
    // A style the files do not have (Pro light on Free) draws in a style the
    // icon has, so a saved pick still shows.
    if (!isset($catalog->styles()['light'])) {
      $this->assertStringContainsString('meck-fa--solid', Icon::markup('tree', 'light'));
    }
    $this->assertSame('', Icon::markup('not-an-icon', 'solid'));
    $build = Icon::build('house', 'solid');
    $this->assertSame(['meck_fontawesome/webfont'], $build['#attached']['library']);
    $css = file_get_contents(DRUPAL_ROOT . '/' . \Drupal::service('extension.list.module')->getPath('meck_fontawesome') . '/css/meck-fa-fonts.css');
    $this->assertSame(substr_count($css, '@font-face'), substr_count($css, 'font-display: swap;'));
    $this->assertStringNotContainsString('http', str_replace('Generated', '', $css));
    // County icons (from the Kit) are part of the Font Awesome styles and
    // allowed on every site, whatever the list says.
    foreach ($catalog->county() as $name) {
      $this->assertTrue($catalog->has($name, 'solid'));
      $this->assertContains($name, $this->allowed()->current()['icons']);
      $this->assertStringContainsString('meck-fa--solid', Icon::markup($name, 'solid'));
    }
    // Font Awesome 7 duotone: the secondary layer is one character in ss01.
    $styles = $catalog->styles();
    if (!empty($styles['duotone']['duotone']) && $styles['duotone']['layer'] === 'ss01') {
      $html = Icon::markup('tree', 'duotone');
      $this->assertStringContainsString('meck-fa--duo', $html);
      $this->assertStringContainsString('<span class="meck-fa__s meck-fa__s--ss01">' . mb_chr(0xf1bb) . '</span>', $html);
    }
  }

  /**
   * The list is State, never config; only the www address is config.
   */
  public function testListIsNotConfig(): void {
    $this->assertSame(['meck_fontawesome.settings'], \Drupal::configFactory()->listAll('meck_fontawesome.'));
    $this->assertSame(['source_url', 'source_hosts', 'cache_ttl'], array_keys(array_diff_key(\Drupal::config('meck_fontawesome.settings')->getRawData(), ['_core' => 1])));
  }

  /**
   * Www edits and publishes; other sites cannot save and get a 404 feed.
   */
  public function testRolesAndFeed(): void {
    $this->setSetting('meck_fontawesome_role', 'subscriber');
    $this->assertFalse($this->allowed()->isSource());
    $this->assertSame('starter', $this->allowed()->current()['origin']);
    $this->assertFalse($this->allowed()->save(['solid'], ['phone']));
    $controller = FeedController::create($this->container);
    $this->assertSame(404, $controller->feed()->getStatusCode());

    $this->setSetting('meck_fontawesome_role', 'source');
    $this->container->set('meck_fontawesome.allowed', NULL);
    $this->assertTrue($this->allowed()->isSource());
    $this->assertTrue($this->allowed()->save(['solid', 'regular'], ['phone', 'briefcase', 'bad name']));
    $list = $this->allowed()->current();
    $this->assertSame('www', $list['origin']);
    $this->assertSame($this->withCounty(['briefcase', 'phone']), $list['icons']);
    $response = FeedController::create($this->container)->feed();
    $this->assertSame(200, $response->getStatusCode());
    $body = json_decode((string) $response->getContent(), TRUE);
    $this->assertSame(AllowedList::FORMAT, $body['format']);
    $this->assertSame($this->withCounty(['briefcase', 'phone']), $body['icons']);
    $this->assertSame(['solid', 'regular'], $body['styles']);
    $this->assertContains(AllowedList::CACHE_TAG, $response->getCacheableMetadata()->getCacheTags());
    // adopt(): icons already in use are added on www.
    $added = $this->allowed()->adopt([['tree', 'light'], ['phone', 'solid']]);
    $this->assertSame([['tree', 'light']], $added);
    $this->assertContains('tree', $this->allowed()->current()['icons']);
    $this->assertContains('light', $this->allowed()->current()['styles']);
  }

  /**
   * Other sites: a good read is kept; any failure keeps the last good list.
   */
  public function testRefresh(): void {
    $this->setSetting('meck_fontawesome_role', 'subscriber');
    $this->setSetting('meck_fontawesome_source_url', 'https://www.example.gov');
    $json = ['Content-Type' => 'application/json'];
    $good = json_encode([
      'format' => AllowedList::FORMAT,
      'updated' => 1,
      'styles' => ['solid'],
      'icons' => ['phone', 'house'],
    ]);
    $this->mock->append(new Response(200, $json, $good));
    $this->assertTrue($this->allowed()->refresh());
    $this->assertSame($this->withCounty(['house', 'phone']), $this->allowed()->current()['icons']);
    $this->assertSame('feed', $this->allowed()->current()['origin']);
    $this->assertSame('https://www.example.gov/meck-fontawesome/allowed.json', $this->allowed()->status()['url']);
    foreach ([
      new Response(500, $json, $good),
      new Response(302, ['Location' => 'https://evil.example/x.json'] + $json, ''),
      new Response(200, ['Content-Type' => 'text/html'], $good),
      new Response(200, $json, '{not json'),
      new Response(200, $json, json_encode(['format' => AllowedList::FORMAT, 'styles' => ['solid'], 'icons' => ['<b>']])),
      new Response(200, $json, str_repeat(' ', AllowedList::MAX_BYTES + 10)),
    ] as $i => $bad) {
      $this->mock->append($bad);
      $this->assertFalse($this->allowed()->refresh(), "bad answer $i");
      $this->assertSame($this->withCounty(['house', 'phone']), $this->allowed()->current()['icons'], "last good list kept after bad answer $i");
      $this->assertFalse($this->allowed()->status()['ok']);
    }
    // Plain http is refused unless the box-only setting allows it.
    $this->setSetting('meck_fontawesome_source_url', 'http://www.example.gov');
    $this->assertFalse($this->allowed()->refresh());
    $this->assertStringContainsString('https', $this->allowed()->status()['message']);
    $this->assertSame($this->withCounty(['house', 'phone']), $this->allowed()->current()['icons']);
    // refreshIfStale() does nothing while the copy is fresh.
    $count = $this->mock->count();
    $this->allowed()->refreshIfStale();
    $this->assertSame($count, $this->mock->count());
  }

  /**
   * The picker offers allowed icons only (plus a saved one); checks styles.
   */
  public function testPicker(): void {
    $this->setSetting('meck_fontawesome_role', 'source');
    $this->allowed()->save(['solid', 'regular'], ['phone', 'house', 'credit-card']);
    $element = [
      '#type' => 'meck_fa_icon_picker',
      '#title' => 'Icon',
      '#default_value' => ['icon' => 'tree', 'style' => 'solid'],
      '#parents' => ['icon'],
      '#array_parents' => ['icon'],
      '#value' => ['icon' => 'tree', 'style' => 'solid'],
    ];
    $form = [];
    $state = new FormState();
    $built = IconPicker::processPicker($element, $state, $form);
    $names = array_keys($built['icon']['#options']);
    $this->assertSame($this->sorted($this->withCounty(['', 'credit-card', 'house', 'phone', 'tree'])), array_map('strval', $names) === $names ? $this->sorted($names) : $this->sorted(array_map('strval', $names)));
    // Regular is no longer shipped: the list still names it, Solid is offered.
    $this->assertSame(['solid'], array_keys($built['style']['#options']));
    $this->assertStringContainsString('meck-fa--solid', Icon::markup('house', 'regular'));
    $old = ['#default_value' => ['icon' => 'house', 'style' => 'regular']] + $element;
    $this->assertSame(['icon' => 'house', 'style' => 'solid'], IconPicker::valueCallback($old, FALSE, new FormState()));
    $this->assertSame(['solid'], array_keys(IconPicker::styleOptions($old)));
    $this->assertStringContainsString('(saved)', (string) $built['icon']['#options']['tree']);
    $cases = [
      ['house', 'solid', FALSE],
      ['credit-card', 'regular', TRUE],
      ['phone', 'thin', TRUE],
    ];
    foreach ($cases as [$icon, $style, $error]) {
      $state = new FormState();
      $state->setValue('icon', ['icon' => $icon, 'style' => $style]);
      $form = [];
      IconPicker::validatePicker($built, $state, $form);
      $this->assertSame($error, $state->getErrors() !== [], "$icon $style: " . implode(" | ", array_map("strval", $state->getErrors())));
    }
  }

  /**
   * The www admin browse loads the full catalog in pages of 240 (1.0.3).
   *
   * The paging, the filters and the count are client side (tested in the
   * browser); here: version, library, the settings the script needs, and
   * that the catalog it pages through has every shipped icon.
   */
  public function testAdminBrowseLoadMore(): void {
    $this->setSetting('meck_fontawesome_role', 'source');
    $this->installEntitySchema('user');
    $this->setUpCurrentUser([], ['administer meck fontawesome']);
    $info = \Drupal::service('extension.list.module')->getExtensionInfo('meck_fontawesome');
    // At least the version that added this (exact pins broke on every bump).
    $this->assertTrue(version_compare($info['version'], '1.1.0', '>='), 'Version ' . $info['version'] . ' is at least 1.1.0.');
    $lib = \Drupal::service('library.discovery')->getLibraryByName('meck_fontawesome', 'admin');
    $this->assertSame('1.4.0', $lib['version']);
    $js = file_get_contents(\Drupal::service('extension.list.module')->getPath('meck_fontawesome') . '/js/meck-fa-admin.js');
    $this->assertStringContainsString('const PAGE_SIZE = 240;', $js);
    $this->assertStringNotContainsString('MAX_SHOWN', $js, 'No hard cap on the icons shown.');
    $needles = [
      'meck-fa-admin__more',
      'data-meck-fa-filter-style',
      'data-meck-fa-filter-list',
      'aria-live="polite"',
      'Showing @shown of @total icons.',
      '1 more icon loaded. Showing @shown of @total.',
      '@count more icons loaded. Showing @shown of @total.',
      'firstNew.focus();',
      'append(true)',
    ];
    foreach ($needles as $needle) {
      $this->assertStringContainsString($needle, $js);
    }
    $form = \Drupal::formBuilder()->getForm(AllowedIconsForm::class);
    $this->assertContains('meck_fontawesome/admin', $form['#attached']['library']);
    $this->assertArrayHasKey('catalog', $form['#attached']['drupalSettings']['meckFa']);
    $this->assertNotEmpty($form['#attached']['drupalSettings']['meckFa']['styles']);
    $this->assertStringContainsString('data-meck-fa-browse', (string) $form['icons_wrap']['browse']['#markup']);
    $response = FeedController::create($this->container)->catalog();
    $this->assertSame(200, $response->getStatusCode());
    $catalog = json_decode((string) file_get_contents($response->getFile()->getPathname()), TRUE);
    $this->assertGreaterThan(240, count($catalog['icons']), 'More icons than one page.');
    $this->assertSame(count(\Drupal::service('meck_fontawesome.catalog')->icons()), count($catalog['icons']));
  }

  /**
   * A Brands icon (android) added on the www admin form (1.0.2).
   *
   * Pasted as fontawesome.com shows it, it is saved (1.0.1 refused the
   * style word as an unknown name). Saved while Brands is not ticked, the
   * form warns that pickers will not offer it; with Brands ticked the
   * picker offers it in Brands, and only in Brands.
   */
  public function testBrandsIcon(): void {
    $this->setSetting('meck_fontawesome_role', 'source');
    $this->installEntitySchema('user');
    $this->setUpCurrentUser([], ['administer meck fontawesome', IconPicker::SOCIAL]);
    $this->assertTrue(\Drupal::service('meck_fontawesome.catalog')->has('android', 'brands'));
    $this->assertFalse(\Drupal::service('meck_fontawesome.catalog')->has('android', 'solid'));
    $submit = function (array $styles, string $icons): FormState {
      $state = new FormState();
      $state->setValues([
        'styles' => array_combine($styles, $styles),
        'icons' => $icons,
        'op' => 'Save the list for all sites',
      ]);
      \Drupal::formBuilder()->submitForm(AllowedIconsForm::class, $state);
      return $state;
    };
    foreach (['fa-brands fa-android', 'fab fa-android', '<i class="fa-brands fa-android"></i>'] as $pasted) {
      $state = $submit(['solid'], "house\n" . $pasted);
      $this->assertSame([], array_map('strval', $state->getErrors()), $pasted);
      $this->assertEqualsCanonicalizing($this->withCounty(['house', 'android']), $this->allowed()->current()['icons'], $pasted);
    }
    $warnings = array_map('strval', \Drupal::messenger()->messagesByType('warning'));
    $this->assertNotEmpty($warnings);
    $this->assertStringContainsString('Android (tick Brands)', end($warnings));
    \Drupal::messenger()->deleteAll();
    // Not offered while Brands is not allowed.
    $element = [
      '#type' => 'meck_fa_icon_picker',
      '#title' => 'Icon',
      '#parents' => ['icon'],
      '#array_parents' => ['icon'],
      '#value' => ['icon' => '', 'style' => 'solid'],
    ];
    $form = [];
    $built = IconPicker::processPicker($element, new FormState(), $form);
    $this->assertArrayNotHasKey('android', $built['icon']['#options']);
    // Brands ticked: no warning, offered in Brands, refused in Solid.
    $submit(['solid', 'brands'], "house\nandroid");
    $this->assertSame([], \Drupal::messenger()->messagesByType('warning'));
    $this->assertSame(['solid', 'brands'], $this->allowed()->current()['styles']);
    $feed = json_decode((string) FeedController::create($this->container)->feed()->getContent(), TRUE);
    $this->assertContains('android', $feed['icons']);
    $this->assertContains('brands', $feed['styles']);
    $form = [];
    $built = IconPicker::processPicker($element, new FormState(), $form);
    $this->assertArrayHasKey('android', $built['icon']['#options']);
    $this->assertSame('brands', $built['icon']['#meck_fa_styles']['android']);
    $this->assertStringContainsString('meck-fa-picker__in', (string) $built['icon']['#options']['android']);
    foreach ([['brands', FALSE], ['solid', TRUE]] as [$style, $error]) {
      $state = new FormState();
      $state->setValue('icon', ['icon' => 'android', 'style' => $style]);
      $form = [];
      IconPicker::validatePicker($built, $state, $form);
      $this->assertSame($error, $state->getErrors() !== [], "android $style");
    }
  }

  /**
   * Sorted copy.
   */
  protected function sorted(array $a): array {
    sort($a);
    return $a;
  }

  /**
   * The County icon set: the starter list, its small fonts, its button.
   */
  public function testCountySet(): void {
    $catalog = \Drupal::service('meck_fontawesome.catalog');
    $set = $catalog->set();
    $this->assertCount(201, $set);
    foreach ($set as $name) {
      $this->assertTrue($catalog->has($name, 'solid'), $name);
    }
    $this->assertEqualsCanonicalizing($this->withCounty($set), $this->allowed()->current()['icons']);
    // Both small fonts are declared after the full ones, so they are tried
    // first, and hold what the code itself draws.
    $css = file_get_contents(\Drupal::service('extension.list.module')->getPath('meck_fontawesome') . '/css/meck-fa-fonts.css');
    $this->assertGreaterThan(strpos($css, 'fa-solid-900.woff2'), strpos($css, 'fa-set-solid.woff2'));
    $this->assertGreaterThan(strpos($css, 'fa-brands-400.woff2'), strpos($css, 'fa-set-brands.woff2'));
    $this->assertGreaterThan(strpos($css, 'fa-solid-900.woff2'), strpos($css, 'fa-custom-solid.woff'));
    foreach (['magnifying-glass', 'universal-access', 'calendar', 'facebook-f', 'x-twitter'] as $name) {
      $this->assertStringContainsString('U+' . strtoupper($catalog->icon($name)[1]), $css, $name);
    }
    // One button turns it on where the list is another one.
    $this->setSetting('meck_fontawesome_role', 'source');
    $this->installEntitySchema('user');
    $this->setUpCurrentUser([], ['administer meck fontawesome']);
    $this->allowed()->save(['solid', 'brands'], ['phone', 'rocket']);
    $form = \Drupal::formBuilder()->getForm(AllowedIconsForm::class);
    $this->assertArrayHasKey('use', $form['set']);
    $state = new FormState();
    $built = [];
    AllowedIconsForm::create($this->container)->useSet($built, $state);
    $this->assertSame(['solid', 'brands'], $this->allowed()->current()['styles']);
    $this->assertEqualsCanonicalizing($this->withCounty($set), $this->allowed()->current()['icons']);
    $form = \Drupal::formBuilder()->getForm(AllowedIconsForm::class);
    $this->assertArrayNotHasKey('use', $form['set']);
  }

  /**
   * Brand icons: for Department Webmasters, not for other editors.
   */
  public function testSocialIcons(): void {
    $this->installEntitySchema('user');
    \Drupal\user\Entity\Role::create(['id' => 'webmaster', 'label' => 'Department Webmaster'])->save();
    \Drupal::moduleHandler()->loadInclude('meck_fontawesome', 'install');
    meck_fontawesome_update_10401();
    $this->assertTrue(\Drupal\user\Entity\Role::load('webmaster')->hasPermission(IconPicker::SOCIAL));
    $this->setSetting('meck_fontawesome_role', 'source');
    $element = ['#default_value' => ['icon' => '', 'style' => 'solid']];
    $saved = ['#default_value' => ['icon' => 'instagram', 'style' => 'brands']];

    // An editor: none, even where www's list allows Brands...
    $this->setUpCurrentUser([], ['access content']);
    $this->allowed()->save(['solid', 'brands'], ['phone', 'facebook-f']);
    $this->assertSame(['solid'], array_keys(IconPicker::styleOptions($element)));
    $this->assertArrayNotHasKey('facebook-f', IconPicker::iconOptions($element, ['solid', 'brands']));
    // ...but one that is already on the page stays.
    $this->assertSame(['solid', 'brands'], array_keys(IconPicker::styleOptions($saved)));
    $icons = IconPicker::iconOptions($saved, ['solid', 'brands']);
    $this->assertArrayHasKey('instagram', $icons);
    $this->assertArrayNotHasKey('facebook-f', $icons);

    // A webmaster: the social media ones, even where Brands is not ticked.
    $this->setUpCurrentUser([], [IconPicker::SOCIAL]);
    $this->allowed()->save(['solid'], ['phone']);
    $this->assertSame(['solid', 'brands'], array_keys(IconPicker::styleOptions($element)));
    $icons = IconPicker::iconOptions($element, ['solid', 'brands']);
    $this->assertArrayHasKey('facebook-f', $icons);
    $this->assertArrayNotHasKey('android', $icons);
    $this->assertArrayNotHasKey('facebook-f', IconPicker::iconOptions($element, ['solid']));
  }

}
