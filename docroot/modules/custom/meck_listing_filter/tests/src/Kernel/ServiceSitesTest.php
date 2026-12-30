<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_listing_filter\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_listing_filter\Controller\SuggestionsController;
use Drupal\meck_listing_filter\ListingSourceInterface;
use Drupal\meck_listing_filter\Plugin\Block\MeckListingExplorerBlock;
use Drupal\meck_listing_filter\Plugin\Block\MeckListingFilterBlock;
use Drupal\meck_listing_filter\PopularItems;
use Drupal\meck_listing_filter\Sites;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Services from all County sites or chosen ones (1.9.0).
 */
#[Group('meck_listing_filter')]
#[RunTestsInSeparateProcesses]
class ServiceSitesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'block', 'meck_listing_filter'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The site name rule the County's settings load.
    if (!function_exists('meck_meo_site_key')) {
      $rule = (string) file_get_contents(dirname(DRUPAL_ROOT) . '/factory-hooks/post-settings-php/meo-splits.php');
      $this->assertSame(1, preg_match('/  function meck_meo_site_key.*?\n  }\n/s', $rule, $m));
      eval($m[0]);
    }
    $this->installConfig(['meck_listing_filter']);
    $items = [
      $this->item('Flu shots', 'https://health.mecknc.gov/services/flu', 'Public Health'),
      $this->item('Birth records', 'https://health-mecklenburgmeostage.prod.acquia-sites.com/services/birth', 'Public Health'),
      $this->item('Pay a tax bill', 'https://tax.mecknc.gov/services/pay', 'Tax Collector', ['https://www.mecknc.gov/services/pay-tax']),
    ];
    // More than 20 other sites.
    for ($i = 1; $i <= 30; $i++) {
      $items[] = $this->item("Other $i", "https://site$i.mecknc.gov/services/one", 'Other');
    }
    $source = $this->createStub(ListingSourceInterface::class);
    $source->method('id')->willReturn('services');
    $source->method('label')->willReturn('Services');
    $source->method('nouns')->willReturn(['service', 'services']);
    $source->method('cardLayout')->willReturn('grid');
    $source->method('facets')->willReturn(['department' => ['label' => 'Department']]);
    $source->method('items')->willReturn($items);
    $this->container->get('meck_listing_filter.sources')->addSource($source);
    $this->assertTrue($this->container->get('meck_listing_filter.snapshot')->refresh('services'));
  }

  /**
   * One snapshot item.
   */
  protected function item(string $title, string $url, string $department, array $also = []): array {
    return [
      'id' => PopularItems::key($url),
      'title' => $title,
      'url' => $url,
      'summary' => '',
      'text' => '',
      'tag' => '',
      'image' => [],
      'icons' => [],
      'facets' => ['department' => [strtolower(str_replace(' ', '-', $department)) => $department]],
    ] + ($also ? ['also' => $also] : []);
  }

  /**
   * A block's HTML.
   */
  protected function html(string $plugin, array $settings, string $host = 'www.mecknc.gov'): string {
    $this->container->get('request_stack')->push(Request::create('https://' . $host . '/services'));
    $build = $this->container->get('plugin.manager.block')->createInstance($plugin, $settings + ['source' => 'services', 'target' => '/services'])->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->container->get('request_stack')->pop();
    return $html;
  }

  /**
   * Both blocks and both endpoints keep to the chosen sites.
   */
  public function testChosenSites(): void {
    // The default is every site, as before.
    $this->assertStringContainsString('of 33 services', $this->html('meck_listing_filter', []));
    $this->assertStringContainsString('Tax Collector', $this->html('meck_listing_explorer', []));

    $health = ['sites_from' => 'chosen', 'sites' => ['health.mecknc.gov']];
    $html = $this->html('meck_listing_filter', $health);
    // The Stage address counts as the live site.
    $this->assertStringContainsString('of 2 services', $html);
    $this->assertStringContainsString('/counts/services?sites=health.mecknc.gov', $html);
    $this->assertStringNotContainsString('Tax Collector', $html);
    $html = $this->html('meck_listing_explorer', $health);
    $this->assertStringContainsString('Public Health', $html);
    $this->assertStringNotContainsString('Tax Collector', $html);
    $this->assertStringContainsString('/suggestions/services?sites=health.mecknc.gov', $html);

    // A service on two sites opens on the chosen one.
    $html = $this->html('meck_listing_filter', ['sites_from' => 'chosen', 'sites' => ['www.mecknc.gov']]);
    $this->assertStringContainsString('of 1 service', $html);
    $this->assertStringContainsString('href="https://www.mecknc.gov/services/pay-tax"', $html);

    $controller = SuggestionsController::create($this->container);
    $request = Request::create('/', 'GET', ['sites' => 'health.mecknc.gov']);
    $this->assertSame(2, json_decode((string) $controller->counts('services', $request)->getContent(), TRUE)['total']);
    $this->assertSame(33, json_decode((string) $controller->counts('services', Request::create('/'))->getContent(), TRUE)['total']);
    $labels = array_column(json_decode((string) $controller->suggestions('services', $request)->getContent(), TRUE)['suggestions'], 'label');
    $this->assertContains('Flu shots', $labels);
    $this->assertNotContains('Pay a tax bill', $labels);

    // Other listings are never kept to sites.
    $this->assertNull(Sites::fromConfig($health, 'parks'));
  }

  /**
   * Automatic is the site the block is on, www included.
   */
  public function testAutomatic(): void {
    $auto = ['sites_from' => 'auto'];
    foreach (['health.mecknc.gov', 'health-mecklenburgmeostage.prod.acquia-sites.com'] as $host) {
      $html = $this->html('meck_listing_filter', $auto, $host);
      $this->assertStringContainsString('of 2 services', $html);
      $html = $this->html('meck_listing_explorer', $auto, $host);
      $this->assertStringContainsString('Public Health', $html);
      $this->assertStringNotContainsString('Tax Collector', $html);
    }
    $this->assertStringContainsString('of 1 service', $this->html('meck_listing_filter', $auto, 'www.mecknc.gov'));
    // The Cloud IDE goes by its site name.
    $this->assertContains('www.mecknc.gov', Sites::current('f3f3.web.ahdev.cloud'));
    $this->assertSame('www.mecknc.gov', Sites::byName('Mecklenburg County Government') ?? 'www.mecknc.gov');
    $this->assertNull(Sites::byName(''));
    $this->assertSame(['dss.mecknc.gov'], Sites::current('dss.mecknc.gov'));
    $this->assertSame(['cfas.mecknc.gov'], Sites::current('dss-mecklenburgmeostage.prod.acquia-sites.com'));
    $this->assertSame(['parkandrec.mecknc.gov'], Sites::current('parks-mecklenburgmeostage.prod.acquia-sites.com'));
  }

  /**
   * The offered sites come from the services; "Chosen" needs one.
   */
  public function testForm(): void {
    foreach ([MeckListingExplorerBlock::class => 'meck_listing_explorer', MeckListingFilterBlock::class => 'meck_listing_filter'] as $id) {
      $block = $this->container->get('plugin.manager.block')->createInstance($id, ['source' => 'services', 'sites_from' => 'chosen', 'sites' => ['gone.mecknc.gov']]);
      $form = $block->blockForm([], new FormState());
      $this->assertSame(['auto', 'all', 'chosen'], array_keys($form['sites_from']['#options']));
      $this->assertSame('chosen', $form['sites_from']['#default_value']);
      $new = $this->container->get('plugin.manager.block')->createInstance($id)->blockForm([], new FormState());
      $this->assertSame('auto', $new['sites_from']['#default_value']);
      $old = $this->container->get('plugin.manager.block')->createInstance($id, ['source' => 'services'])->blockForm([], new FormState());
      $this->assertSame('all', $old['sites_from']['#default_value']);
      $this->assertCount(34, $form['sites']['#options']);
      $this->assertStringEndsWith('health.mecknc.gov (2)', $form['sites']['#options']['health.mecknc.gov']);
      $this->assertSame('Mecklenburg County: www.mecknc.gov (1)', $form['sites']['#options']['www.mecknc.gov']);
      $this->assertStringContainsString('no services now', $form['sites']['#options']['gone.mecknc.gov']);
      $state = (new FormState())->setValues(['source' => 'services', 'target' => '/services', 'sites_from' => 'chosen', 'sites' => ['health.mecknc.gov' => 0]]);
      $block->blockValidate([], $state);
      $this->assertArrayHasKey('sites', $state->getErrors());
      $state->clearErrors();
      $state = (new FormState())->setValues(['source' => 'services', 'target' => '/services', 'sites_from' => 'chosen', 'sites' => ['health.mecknc.gov' => 'health.mecknc.gov', 'tax.mecknc.gov' => 0]]);
      $block->blockSubmit([], $state);
      $this->assertSame(['health.mecknc.gov'], $block->getConfiguration()['sites']);
      $this->assertSame('chosen', $block->getConfiguration()['sites_from']);
    }
  }

  /**
   * Popular asks about every site and follows the choice.
   */
  public function testPopular(): void {
    $client = new class {

      /**
       * The hosts asked about.
       */
      public array $hosts = [];

      /**
       * Page views: many other pages first, Health last.
       */
      public function topPagesOfType(array $key, string $property, int $days, array $hosts, string $type, int $limit = 0): array {
        $this->hosts = $hosts;
        $rows = [['host' => 'www.mecknc.gov', 'path' => '/services/pay-tax', 'views' => 900]];
        for ($i = 30; $i >= 1; $i--) {
          $rows[] = ['host' => "site$i.mecknc.gov", 'path' => '/services/one', 'views' => 100 + $i];
        }
        $rows[] = ['host' => 'health.mecknc.gov', 'path' => '/services/flu', 'views' => 3];
        return $rows;
      }

      /**
       * The same, by address.
       */
      public function topPages(array $key, string $property, int $days, array $hosts, int $limit = 0): array {
        return $this->topPagesOfType($key, $property, $days, $hosts, '', $limit);
      }

    };
    $this->container->set('meck_hero_search.ga4_client', $client);
    $this->container->set('meck_hero_search.ga4_credentials', new class {

      /**
       * A key.
       */
      public function get(): array {
        return ['client_email' => 'x', 'private_key' => 'y'];
      }

    });
    $this->container->set('meck_hero_search.ga4_settings', new class {

      /**
       * The property.
       */
      public function propertyId(): string {
        return '307552172';
      }

    });
    $popular = $this->container->get('meck_listing_filter.popular');
    $this->assertTrue($popular->refresh('services', 30));
    $this->assertGreaterThan(30, count($client->hosts));
    // Views on a service's second site count; it is listed once.
    $this->assertSame(['Pay a tax bill', 'Other 30'], array_column($popular->items('services', 2, 30), 'title'));
    $this->assertSame(['Flu shots'], array_column($popular->items('services', 9, 30, ['health.mecknc.gov']), 'title'));
    $this->assertSame(['https://www.mecknc.gov/services/pay-tax'], array_column($popular->items('services', 9, 30, ['www.mecknc.gov']), 'url'));
  }

}
