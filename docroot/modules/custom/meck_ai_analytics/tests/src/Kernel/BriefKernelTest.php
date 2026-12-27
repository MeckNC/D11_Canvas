<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_analytics\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_analytics\Brief;
use Drupal\meck_ai_analytics\Controller\BriefController;
use Drupal\meck_ai_analytics\Form\TasksForm;
use Drupal\meck_ai_core\Model;
use Drupal\meck_ai_quality\Speed;
use Drupal\meck_hero_search\Ga4\Ga4Client;
use Drupal\meck_hero_search\Ga4\Ga4Credentials;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\RequestInterface;

/**
 * A brief from a pretend Google Analytics and a scripted model.
 */
#[Group('meck_ai_analytics')]
#[RunTestsInSeparateProcesses]
final class BriefKernelTest extends KernelTestBase {

  use UserCreationTrait;

  protected $strictConfigSchema = FALSE;

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'file', 'image', 'media', 'path_alias', 'meck_component_base', 'meck_colors', 'meck_keys', 'meck_ai_core', 'meck_ai_quality', 'meck_hero_search', 'meck_page_feedback', 'meck_not_found_feedback', 'meck_ai_analytics'];

  /**
   * Requests to Google, and whether it refuses.
   */
  private array $asked = [];
  private bool $refuse = FALSE;

  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installSchema('meck_ai_analytics', ['meck_ai_brief']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('meck_page_feedback', ['meck_page_feedback']);
    $this->installSchema('meck_not_found_feedback', ['meck_404_hit']);
    $this->installConfig(['system', 'meck_ai_core', 'meck_ai_analytics']);
    $this->config('system.site')->set('name', 'Mecklenburg County')->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    Node::create(['type' => 'page', 'title' => 'Park shelters', 'status' => 1])->save();
    \Drupal::entityTypeManager()->getStorage('path_alias')->create(['path' => '/node/1', 'alias' => '/Parks/shelters', 'langcode' => 'en'])->save();
    \Drupal::service('meck_keys.store')->set(Speed::HOST, 'www.mecknc.gov');

    $handler = HandlerStack::create(function (RequestInterface $request) {
      if (!str_contains((string) $request->getUri(), ':runReport')) {
        return \GuzzleHttp\Promise\Create::promiseFor(new Response(200, [], '{"access_token":"t"}'));
      }
      $body = json_decode((string) $request->getBody(), TRUE);
      $this->asked[] = $body;
      if ($this->refuse) {
        return \GuzzleHttp\Promise\Create::rejectionFor(new \GuzzleHttp\Exception\ClientException('no', $request, new Response(403, [], '{"error":{"status":"PERMISSION_DENIED","message":"No access"}}')));
      }
      $row = static fn(array $d, array $m): array => ['dimensionValues' => array_map(static fn($v) => ['value' => $v], $d), 'metricValues' => array_map(static fn($v) => ['value' => (string) $v], $m)];
      $json = json_encode($body);
      $rows = match (TRUE) {
        str_contains($json, 'bounceRate') => [
          $row(['/parks/shelters', 'month'], [1200, 1500, 0.3]), $row(['/parks/shelters/', 'month'], [100, 100, 0.3]), $row(['/parks/shelters', 'before'], [900, 1000, 0.3]),
          $row(['/contact', 'month'], [500, 500, 0.9]),
        ],
        str_contains($json, 'pagePath') && !str_contains($json, 'bounceRate') && !str_contains($json, 'eventName') => [$row(['/parks/shelters'], [3]), $row(['/parks/shelters/'], [4]), $row(['/contact'], [900])],
        str_contains($json, 'searchTerm') && !str_contains($json, 'pageReferrer') => [
          $row(['Tax Bill', 'month'], [40]), $row(['tax bill ', 'month'], [5]), $row(['tax bill', 'before'], [12]),
          $row(['dog licence', 'month'], [9]), $row(['pay taxes', 'month'], [8]), $row(['zzqx', 'month'], [4]),
          $row(['jane.doe@example.com', 'month'], [7]), $row(['once', 'month'], [1]), $row(['(not set)', 'month'], [70]),
        ],
        str_contains($json, 'searchTerm') => [$row(['https://www.mecknc.gov/parks/shelters', 'shelter cost'], [4]), $row(['https://www.google.com/', 'x'], [50])],
        str_contains($json, '"click"') => [$row(['mobile', 'month'], [110]), $row(['desktop', 'month'], [200]), $row(['mobile', 'before'], [90])],
        default => [$row(['mobile', 'month'], [800]), $row(['desktop', 'month'], [400]), $row(['desktop', 'before'], [300])],
      };
      return \GuzzleHttp\Promise\Create::promiseFor(new Response(200, [], json_encode(['rows' => $rows])));
    });
    $this->container->set('meck_hero_search.ga4_client', new Ga4Client(new Client(['handler' => $handler]), \Drupal::time()));
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $private);
    \Drupal::service('meck_keys.store')->set(Ga4Credentials::STORE_ID, json_encode(['type' => 'service_account', 'client_email' => 'reader@example.iam.gserviceaccount.com', 'private_key' => $private]));
    $model = new class(\Drupal::service('meck_ai_core.gate')) extends Model {

      public array $asked = [];

      public function available(): bool {
        return TRUE;
      }

      public function json(string $agent, string $system, string $user, array $context = [], array $schema = []): array {
        $this->asked[] = $user;
        if ($agent === 'A09') {
          return ['topics' => [['topic' => 'Pay a tax bill', 'terms' => [1, 3, 99]], ['topic' => 'Alone', 'terms' => [2]]], 'words' => [['term' => 2, 'other' => 'Pet license'], ['term' => 4, 'other' => 'nothing either'], ['term' => 1, 'other' => 'taxes']]];
        }
        return ['themes' => [['theme' => "People can't find the price.", 'comments' => [1, 2, 3]]], 'reason' => 'The price is likely hard to find. It is $75.', 'try' => 'Add the fee table above the "Reserve" button.', 'tell' => 'More people click through next month.'];
      }

    };
    $this->container->set('meck_ai_core.model', $model);

    $when = strtotime('2026-11-15');
    foreach (range(1, 12) as $i) {
      \Drupal::database()->insert('meck_page_feedback')->fields(['entity_type' => 'node', 'entity_id' => 1, 'path' => '/parks/shelters', 'langcode' => 'en', 'helpful' => $i > 9 ? 1 : 0, 'reasons' => $i > 9 ? '' : 'not_found', 'comment' => $i <= 4 ? "What does it cost? Call 704-555-0100 $i" : '', 'created' => $when])->execute();
    }
    $this->config('meck_ai_analytics.settings')->set('tasks', [
      ['on' => TRUE, 'label' => 'Reserve a park shelter', 'department' => 'Park and Recreation', 'start' => '/parks/shelters', 'finish' => 'https://reserve.example.com/shelters'],
      ['on' => FALSE, 'label' => 'Not measured', 'department' => '', 'start' => '/x', 'finish' => '/y'],
    ])->save();
  }

  public function testBrief(): void {
    $brief = \Drupal::service('meck_ai_analytics.brief');
    try {
      $brief->make('2026-11');
      $this->fail('A11 is off.');
    }
    catch (\RuntimeException $e) {
      $this->assertSame('A11 is turned off', $e->getMessage());
    }
    \Drupal::service('meck_ai_core.gate')->setEnabled('A11', TRUE);
    $b = $brief->make('2026-11');
    $this->assertSame('', $b['google']);
    $this->assertSame(1800, $b['people']['month']);
    $this->assertCount(4, $this->asked, 'Pages, searches, and two for the one task that is on.');
    $this->assertSame(1200, $b['tasks'][0]['starts']['month']);
    $this->assertSame(310, $b['tasks'][0]['finishes']['month']);

    // One page has three signs. The contact page has only one.
    $this->assertSame(['Park and Recreation'], array_keys($b['departments']));
    $page = $b['departments']['Park and Recreation'][0];
    $this->assertSame('Park shelters', $page['title']);
    $this->assertSame(1300, $page['users']);
    $this->assertCount(4, $page['facts']);
    $this->assertSame([['theme' => "People can't find the price.", 'count' => 3]], $page['themes']);
    $this->assertSame('The price is likely hard to find.', $page['reason'], 'The invented fee is dropped.');
    $this->assertStringNotContainsString('704-555-0100', \Drupal::service('meck_ai_core.model')->asked[0]);
    $this->assertSame(3, $b['said'][0]['count']);

    $this->setCurrentUser($this->createUser(['administer meck ai', 'view meck analytics briefs', 'access content'], NULL, FALSE, ['uid' => 5]));
    $build = BriefController::create($this->container)->page();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    foreach (['Analytics brief' => FALSE, 'Reserve a park shelter' => TRUE, '26%' => TRUE, '3 comments' => TRUE, 'Add the fee table' => TRUE, 'could not be read' => FALSE] as $text => $expected) {
      $this->assertSame($expected, str_contains($html, $text), $text);
    }

    // December: what changed.
    $b = $brief->make('2026-12');
    $this->assertSame([], $b['changed']);
    $data = $brief->load('2026-11');
    $data['tasks'][0]['finishes']['month'] = 120;
    \Drupal::database()->update('meck_ai_brief')->fields(['data' => json_encode($data)])->condition('month', '2026-11')->execute();
    $this->assertSame(['Reserve a park shelter: 26% clicked through, up from 10%.'], $brief->make('2026-12')['changed']);
    $this->assertSame(['2026-12', '2026-11'], $brief->months());
  }

  /**
   * A09: counts, privacy, searches without results, and words that work.
   */
  public function testSearches(): void {
    $gate = \Drupal::service('meck_ai_core.gate');
    $gate->setEnabled('A09', TRUE);
    $terms = \Drupal::service('meck_ai_analytics.terms');
    // Without the search token: counts and topics only.
    $data = $terms->make('2026-11');
    $this->assertSame(['tax bill', 'dog licence', 'pay taxes', 'zzqx'], array_keys($data['terms']));
    $this->assertSame([45, 12, TRUE], array_values(array_intersect_key($data['terms']['tax bill'], ['month' => 1, 'before' => 1, 'rising' => 1])));
    $this->assertSame([['topic' => 'Pay a tax bill', 'terms' => ['tax bill', 'pay taxes'], 'month' => 53]], $data['topics']);
    $this->assertFalse($data['checked']);
    $this->assertStringNotContainsString('example.com', end(\Drupal::service('meck_ai_core.model')->asked));

    // With it.
    $settings = $this->createMock(\Drupal\meck_search_suggest\SuggestSettings::class);
    $settings->method('endpoint')->willReturn('https://searchcloud-1.searchstax.com/1/x-1/emsuggest');
    $settings->method('token')->willReturn('abc');
    $sent = [];
    $down = FALSE;
    $http = new Client(['handler' => HandlerStack::create(function (RequestInterface $r) use (&$sent, &$down) {
      parse_str($r->getUri()->getQuery(), $q);
      $sent[$q['q']] = $r->getUri()->getPath() . ' ' . $r->getHeaderLine('Authorization');
      $found = ['tax bill' => 80, 'pay taxes' => 12, 'pet license' => 3];
      return \GuzzleHttp\Promise\Create::promiseFor($down ? new Response(500) : new Response(200, [], json_encode(['response' => ['numFound' => $found[$q['q']] ?? 0]])));
    })]);
    $make = fn() => (new \Drupal\meck_ai_analytics\Terms(\Drupal::service('keyvalue'), \Drupal::time(), $gate, \Drupal::service('meck_ai_quality.speed'), \Drupal::service('meck_ai_analytics.google'), \Drupal::service('meck_ai_core.model'), $http, \Drupal::service('logger.factory'), $settings))->make('2026-11');
    $data = $make();
    $this->assertSame('/1/x-1/emselect Token abc', $sent['tax bill']);
    $this->assertTrue($data['checked']);
    $this->assertSame([80, 0, 12, 0], array_column($data['terms'], 'found'));
    $this->assertSame(['words' => 'pet license', 'found' => 3], $data['terms']['dog licence']['other']);
    $this->assertArrayNotHasKey('other', $data['terms']['zzqx'], 'Its other words find nothing.');
    $this->assertArrayNotHasKey('other', $data['terms']['tax bill']);

    $this->setCurrentUser($this->createUser(['administer meck ai', 'view meck analytics briefs'], NULL, FALSE, ['uid' => 5]));
    $build = \Drupal\meck_ai_analytics\Controller\TermsController::create($this->container)->page();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    foreach (['"pet license" finds 3 results', 'Check whether the county has this', 'Pay a tax bill', 'Searched much more', '67 searches'] as $text) {
      $this->assertStringContainsString($text, $html);
    }

    // Search is down: no half list.
    $down = TRUE;
    $data = $make();
    $this->assertFalse($data['checked']);
    $this->assertSame([], array_column($data['terms'], 'found'));
  }

  /**
   * A08: a year of visits.
   */
  public function testVisits(): void {
    \Drupal::service('meck_ai_core.gate')->setEnabled('A08', TRUE);
    $this->assertSame(1, _meck_ai_analytics_visits('2026-11'));
    $this->assertSame(['startDate' => '2025-12-01', 'endDate' => '2026-11-30'], end($this->asked)['dateRanges'][0]);
    $node = Node::load(1);
    $this->assertSame([], \Drupal\meck_canvas\Upkeep::quiet(), 'The page is new.');
    $node->setCreatedTime(time() - 400 * 86400)->save();
    $this->assertSame([1 => 7], \Drupal\meck_canvas\Upkeep::quiet());
  }

  public function testGoogleRefuses(): void {
    \Drupal::service('meck_ai_core.gate')->setEnabled('A11', TRUE);
    $this->refuse = TRUE;
    $b = \Drupal::service('meck_ai_analytics.brief')->make('2026-11');
    $this->assertStringContainsString('add the service account as a Viewer', $b['google']);
    $this->assertSame([], $b['tasks']);
    $this->assertSame([], $b['departments'], 'Feedback alone is one sign.');
    $this->assertSame(4, $b['comments']);
  }

  public function testTasksForm(): void {
    $this->config('meck_ai_analytics.settings')->set('tasks', [])->save();
    $state = (new \Drupal\Core\Form\FormState())->setValues(['tasks' => [
      ['on' => 1, 'label' => 'Pay a tax bill', 'department' => 'Tax', 'start' => 'https://example.com/tax', 'finish' => 'pay'],
    ]]);
    \Drupal::formBuilder()->submitForm(TasksForm::class, $state);
    $this->assertSame(['tasks][0][start', 'tasks][0][finish'], array_keys($state->getErrors()));
    $state = (new \Drupal\Core\Form\FormState())->setValues(['tasks' => [['on' => 1, 'label' => 'Pay a tax bill', 'department' => 'Tax', 'start' => 'https://tax.mecknc.gov/', 'finish' => 'https://taxbill.co.mecklenburg.nc.us/']]]);
    \Drupal::formBuilder()->submitForm(TasksForm::class, $state);
    $this->assertSame([], $state->getErrors());
    $this->assertCount(1, \Drupal::service('meck_ai_analytics.brief')->tasks());
  }

}
