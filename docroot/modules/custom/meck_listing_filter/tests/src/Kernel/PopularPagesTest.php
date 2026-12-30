<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_listing_filter\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\meck_listing_filter\PopularPages;
use Drupal\meck_listing_filter\Sites;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * The Popular pages block (2.0.0).
 */
#[Group('meck_listing_filter')]
#[RunTestsInSeparateProcesses]
class PopularPagesTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'block', 'path_alias', 'meck_listing_filter'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'meck_listing_filter']);
    Role::load('anonymous')->grantPermission('access content')->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    foreach (['Pay taxes now' => 1, 'Draft page' => 0, 'Jobs' => 1, 'Holidays' => 1] as $title => $status) {
      Node::create(['type' => 'page', 'title' => $title, 'status' => $status])->save();
    }
    foreach ([1 => '/taxes', 2 => '/draft', 3 => '/jobs', 4 => '/holidays'] as $nid => $alias) {
      $this->container->get('entity_type.manager')->getStorage('path_alias')->create(['path' => '/node/' . $nid, 'alias' => $alias])->save();
    }
  }

  /**
   * Analytics rows for [host, path, title, views].
   */
  protected static function rows(array $rows): array {
    return array_map(static fn(array $r): array => ['dimensions' => [$r[0], $r[1], $r[2] ?? ''], 'metrics' => [(float) ($r[3] ?? 1)]], $rows);
  }

  /**
   * What the fake Analytics saw.
   */
  protected static function views(): array {
    return self::rows([
      ['www.mecknc.gov', '/', 'Home | Mecklenburg County', 9000],
      ['www.mecknc.gov', '/search', 'Search', 8000],
      ['health.mecknc.gov', '/clinics', 'Clinics | Public Health', 500],
      ['www.mecknc.gov', '/taxes', 'Pay taxes | Mecklenburg County', 300],
      ['www.mecknc.gov', '/taxonomy/term/1036', 'WWW Service (Top Level)', 800],
      ['www.mecknc.gov', '/Taxes?x=1', 'Pagar impuestos', 250],
      ['www.mecknc.gov', '/draft', 'Draft page', 400],
      ['www.mecknc.gov', '/jobs', 'Jobs', 200],
      ['www.mecknc.gov', '/node/3', 'Jobs', 90],
      ['www.mecknc.gov', '/gone', 'Gone', 190],
      ['www.mecknc.gov', '/oops', 'Page not found | Mecklenburg County', 700],
      ['www.mecknc.gov', '/es/jobs', 'Empleos', 600],
      ['health.mecknc.gov', '/old', 'Old page', 450],
      ['health-stage.mecknc.gov', '/clinics', 'Clinics', 999],
      ['www.mecknc.gov', '/node/3/edit', 'Edit', 999],
      ['www.mecknc.gov', '/holidays', 'Holidays', 10],
      ['tax.mecknc.gov', '/lookup', 'Look up a bill', 350],
    ]);
  }

  /**
   * Titles, skipped pages and order.
   */
  public function testRank(): void {
    $pages = PopularPages::rank(self::views(), self::rows([['health.mecknc.gov', '/old']]), ['/search'], ['es']);
    $this->assertSame(['/taxes', '/clinics', '/draft', '/lookup', '/jobs', '/gone', '/node/3', '/holidays'], array_column($pages, 'path'));
    // Both titles' views count; the usual title wins, without the site name.
    $this->assertSame('Pay taxes', $pages[0]['title']);
    $many = [];
    for ($i = 0; $i < 100; $i++) {
      $many[] = ['www.mecknc.gov', "/p$i", "P $i", 1000 - $i];
    }
    $many[] = ['tax.mecknc.gov', '/lookup', 'Look up', 1];
    $pages = PopularPages::rank(self::rows($many), []);
    $this->assertCount(PopularPages::PER_SITE + 1, $pages);
    $this->assertSame('A | B', PopularPages::title('A | B | Mecklenburg County'));
  }

  /**
   * The block with a fake Analytics.
   */
  public function testBlock(): void {
    $client = new class(self::views(), self::rows([['health.mecknc.gov', '/old']])) {

      /**
       * Fails when TRUE.
       */
      public bool $down = FALSE;

      /**
       * Requests made.
       */
      public int $calls = 0;

      public function __construct(protected array $views, protected array $gone) {}

      /**
       * A report.
       */
      public function report(array $key, string $property, array $body): array {
        $this->calls++;
        if ($this->down) {
          throw new \RuntimeException('down');
        }
        return isset($body['dimensionFilter']['andGroup']) ? $this->gone : $this->views;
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
    $popular = $this->container->get('meck_listing_filter.popular_pages');
    // Nothing is read until a block uses a period.
    $popular->refreshDue();
    $this->assertSame(0, $client->calls);
    $this->assertSame([], $this->links([]));
    $this->assertSame(0, $client->calls);
    $popular->refreshDue();
    $this->assertSame(2, $client->calls);
    $popular->refreshDue();
    $this->assertSame(2, $client->calls);

    // This site: published pages only, with today's titles, once each.
    $own = ['Pay taxes now', 'Jobs', 'Holidays'];
    $this->assertSame($own, $this->links([]));
    // The sandbox is a copy of www.
    $this->assertSame($own, $this->links([], 'f3f36719-1854-45b9-a3ab-a651163ea487.web.ahdev.cloud'));
    $this->assertSame(['Pay taxes now', 'Clinics Public Health'], array_map(static fn($t) => str_replace('health.mecknc.gov', 'Public Health', $t), $this->links(['sites_from' => 'all', 'count' => 2])));
    $this->assertSame(['Look up a bill tax.mecknc.gov'], $this->links(['sites_from' => 'chosen', 'sites' => ['tax.mecknc.gov']]));
    // Pinned first and once; a draft pin and hidden pages are left out.
    $this->assertSame(['Holidays', 'Pay taxes now'], $this->links(['pins' => [4, 2], 'hides' => ['/jobs', '/node/3']]));
    $this->assertSame(['Look up a bill tax.mecknc.gov'], $this->links(['sites_from' => 'chosen', 'sites' => ['tax.mecknc.gov', 'health.mecknc.gov'], 'hides' => ['https://health.mecknc.gov/clinics']]));

    // Unpublishing takes a page off at once; a failure keeps the last list.
    Node::load(3)->setUnpublished()->save();
    $client->down = TRUE;
    $this->assertFalse($popular->refresh(30));
    $this->assertSame(['Pay taxes now', 'Holidays'], $this->links([]));

    // The form: saved values, checks, and a first reading for a new period.
    $client->down = FALSE;
    $block = $this->container->get('plugin.manager.block')->createInstance('meck_popular_pages', []);
    $form = $block->blockForm([], new FormState());
    $this->assertSame(Sites::AUTO, $form['sites_from']['#default_value']);
    $this->assertCount(3, $form['sites']['#options']);
    $state = (new FormState())->setValues(['sites_from' => 'chosen', 'sites' => [], 'hides' => "contact us\n/ok"]);
    $block->blockValidate([], $state);
    $this->assertSame(['sites', 'hides'], array_keys($state->getErrors()));
    $calls = $client->calls;
    $block->blockSubmit([], (new FormState())->setValues(['sites_from' => 'auto', 'days' => '7', 'count' => '4', 'columns' => '2', 'hides' => "/a\n\n/b", 'pins' => [['target_id' => '4']]]));
    $this->assertSame($calls + 2, $client->calls);
    $config = $block->getConfiguration();
    $this->assertSame([7, 4, 2, ['/a', '/b'], [4]], [$config['days'], $config['count'], $config['columns'], $config['hides'], $config['pins']]);
  }

  /**
   * The links a block shows.
   */
  protected function links(array $settings, string $host = 'www.mecknc.gov'): array {
    $this->container->get('request_stack')->push(Request::create('https://' . $host . '/'));
    $build = $this->container->get('plugin.manager.block')->createInstance('meck_popular_pages', $settings)->build();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->container->get('request_stack')->pop();
    preg_match_all('#<a class="mlx__popular-link"[^>]*>(.*?)</a>#s', $html, $m);
    return array_map(static fn(string $t): string => trim(html_entity_decode((string) preg_replace('/\s+/', ' ', strip_tags($t)))), $m[1]);
  }

}
