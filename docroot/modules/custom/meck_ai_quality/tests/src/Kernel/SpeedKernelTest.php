<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_quality\PageHealth;
use Drupal\meck_ai_quality\Plugin\views\field\HealthColumn;
use Drupal\meck_ai_quality\Plugin\views\field\PageSpeed;
use Drupal\meck_ai_quality\Speed;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A12 page speed: reading Google's answer, the key and the column.
 */
#[Group('meck_ai_quality')]
#[RunTestsInSeparateProcesses]
final class SpeedKernelTest extends KernelTestBase {

  use UserCreationTrait;

  private const SECRET = 'AAAAAAAAAAAAAAAAAAAAAAAAtest';

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'views', 'path_alias', 'meck_ai_core', 'meck_ai_quality', 'meck_component_base', 'meck_keys'];

  /**
   * Requests sent to Google.
   */
  private array $sent = [];

  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('node', ['node_access']);
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installSchema('meck_ai_quality', ['meck_ai_speed']);
    $this->installConfig(['system', 'node', 'filter', 'meck_ai_core']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->createUser();
  }

  private function answers(array $responses): Speed {
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->sent));
    return new Speed(new Client(['handler' => $stack]), \Drupal::database(), \Drupal::service('meck_ai_core.gate'), \Drupal::entityTypeManager(), \Drupal::service('path_alias.manager'), \Drupal::time());
  }

  private static function google(?string $visits, float $score, bool $fallback = FALSE): Response {
    $data = ['lighthouseResult' => ['categories' => ['performance' => ['score' => $score]], 'audits' => [
      'largest-contentful-paint' => ['title' => 'LCP', 'score' => 0.2, 'numericValue' => 5200.4],
      'a' => ['title' => 'Improve image delivery', 'score' => 0, 'metricSavings' => ['LCP' => 1800]],
      'b' => ['title' => 'Reduce unused JavaScript', 'score' => 0, 'details' => ['overallSavingsMs' => 900]],
      'c' => ['title' => 'Small thing', 'score' => 0, 'details' => ['overallSavingsMs' => 20]],
      'd' => ['title' => 'Already fine', 'score' => 1, 'details' => ['overallSavingsMs' => 5000]],
    ]]];
    if ($visits) {
      $data['loadingExperience'] = ['overall_category' => $visits, 'origin_fallback' => $fallback, 'metrics' => ['LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 2100], 'INTERACTION_TO_NEXT_PAINT' => ['percentile' => 150], 'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['percentile' => 5]]];
    }
    return new Response(200, [], json_encode($data));
  }

  /**
   * The IDE's host name is an ID: it stands for the County's main site.
   */
  public function testIdeAddress(): void {
    \Drupal::requestStack()->push(\Symfony\Component\HttpFoundation\Request::create('https://f3f36719-1854-45b9-a3ab-a651163ea487.web.ahdev.cloud/'));
    $speed = \Drupal::service('meck_ai_quality.speed');
    $this->assertSame('www.mecknc.gov', $speed->host());
    $this->setSetting('meck_keys', [Speed::HOST => 'parks.mecknc.gov']);
    $this->assertSame('parks.mecknc.gov', $speed->host(), 'A saved address wins.');
    \Drupal::requestStack()->pop();
  }

  public function testSpeed(): void {
    $nodes = [];
    foreach (['Visits good', 'Test slow', 'Site numbers only', 'Not live', 'Never checked'] as $title) {
      $nodes[$title] = Node::create(['type' => 'page', 'title' => $title, 'status' => 1, 'uid' => 1]);
      $nodes[$title]->save();
    }
    $speed = $this->answers([
      self::google('FAST', 0.4),
      self::google(NULL, 0.31),
      self::google('FAST', 0.7, TRUE),
      new Response(500, [], json_encode(['error' => ['message' => 'Lighthouse returned error: ERRORED_DOCUMENT_REQUEST. (Status code: 404)']])),
      new Response(403, [], json_encode(['error' => ['message' => 'Requests are blocked for ' . self::SECRET]])),
    ]);
    $try = function (string $title) use ($speed, $nodes): string {
      try {
        return Speed::label($speed->check($nodes[$title])['level']);
      }
      catch (\RuntimeException $e) {
        return $e->getMessage();
      }
    };
    $this->assertSame('A12 is turned off', $try('Visits good'));
    \Drupal::service('meck_ai_core.gate')->setEnabled('A12', TRUE);
    $this->assertStringContainsString('no Google key', $try('Visits good'));
    $this->assertSame([], $this->sent, 'Nothing is sent without the switch and a key.');

    $this->assertNotNull(Speed::validateKey('short'));
    $this->assertNull(Speed::validateKey(self::SECRET));
    $this->assertNull(Speed::validateHost('www.mecknc.gov'));
    $this->assertNotNull(Speed::validateHost('https://example.com'));
    $this->setSetting('meck_keys', [Speed::KEY => self::SECRET, Speed::HOST => 'www.mecknc.gov']);

    // Real visits win over the test; the whole site's numbers do not count.
    $this->assertSame('Good', $try('Visits good'));
    $this->assertSame('Slow', $try('Test slow'));
    $this->assertSame('Fair', $try('Site numbers only'));
    $this->assertSame('No data', $try('Not live'));
    $message = $try('Never checked');
    $this->assertStringContainsString('Google refused', $message);
    $this->assertStringNotContainsString(self::SECRET, $message);
    $request = $this->sent[0]['request'];
    $this->assertStringNotContainsString(self::SECRET, (string) $request->getUri());
    $this->assertStringContainsString(rawurlencode('https://www.mecknc.gov/node/1'), (string) $request->getUri());

    $slow = $speed->results([2])[2];
    $this->assertSame(['Improve image delivery', 'Reduce unused JavaScript'], $slow['causes']);
    $this->assertStringContainsString('Main content shows in 5.2 seconds', implode("\n", Speed::explain($slow)));
    $this->assertSame([5], array_slice($speed->due(5), 0, 1), 'The page never checked is next.');

    // The column, slowest first, pages without data last.
    $path = \Drupal::service('extension.list.module')->getPath('node') . '/config/optional/views.view.content.yml';
    View::load('content') ?? View::create(Yaml::decode(file_get_contents($path)))->save();
    $this->assertStringContainsString('Added', PageSpeed::addColumn());
    $this->assertStringContainsString('already', PageSpeed::addColumn());
    $this->setCurrentUser($this->createUser(['access content', 'access content overview', 'bypass node access']));
    \Drupal::request()->query->set('order', 'meck_page_speed');
    \Drupal::request()->query->set('sort', 'asc');
    $view = Views::getView('content');
    $view->setDisplay('page_1');
    $view->execute();
    $view->render();
    $cells = [];
    foreach ($view->result as $i => $row) {
      $cells[$row->_entity->label()] = trim(strip_tags((string) $view->style_plugin->getField($i, 'meck_page_speed')));
    }
    $this->assertSame(['Test slow' => 'Slow', 'Site numbers only' => 'Fair', 'Visits good' => 'Good'], array_slice($cells, 0, 3));
    $this->assertSame('No data', $cells['Never checked']);

    // The Health column: worst first, in words, and nothing called good that
    // nobody checked.
    \Drupal::service('meck_ai_core.gate')->setEnabled('A05', TRUE);
    $check = static fn(array $a11y, ?array $links, int $time = 100) => ['time' => $time, 'vid' => 1, 'a11y' => array_map(static fn($s) => ['severity' => $s], $a11y), 'links' => $links];
    $store = \Drupal::keyValue('meck_ai_quality_check');
    $store->set('1', $check([], []));
    $store->set('2', $check([], []));
    $store->set('3', $check(['critical', 'minor'], [['status' => 'broken'], ['status' => 'redirect']]));
    $store->set('4', $check([], NULL));
    // The newer link check counts.
    \Drupal::keyValue('meck_canvas_page_checks')->set('3', ['time' => 200, 'broken' => []]);
    $this->assertStringContainsString('Added', HealthColumn::addColumn());
    $this->assertStringContainsString('already', HealthColumn::addColumn());
    $view = Views::getView('content');
    $view->setDisplay('page_1');
    $view->execute();
    $view->render();
    $cells = [];
    foreach ($view->result as $i => $row) {
      $cells[$row->_entity->label()] = trim((string) preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', (string) $view->style_plugin->getField($i, 'meck_page_health')))));
    }
    ksort($cells);
    $this->assertSame([
      'Never checked' => 'Not checked',
      'Not live' => 'Good Links not checked yet',
      'Site numbers only' => 'Poor 1 accessibility error 1 accessibility warning',
      'Test slow' => 'Fair Slow on phones',
      'Visits good' => 'Good',
    ], $cells);
    $this->assertSame([5], array_slice(PageHealth::due(9), 0, 1), 'The page never checked is next.');
    _meck_ai_quality_queue_checks();
    $this->assertSame(5, \Drupal::queue(PageHealth::QUEUE)->numberOfItems());

    $nodes['Test slow']->delete();
    $this->assertSame([], $speed->results([2]));
  }

}
