<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_core\Form\AiCenterForm;
use Drupal\meck_ai_quality\Health;
use Drupal\meck_ai_quality\Speed;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A12 daily health checks.
 */
#[Group('meck_ai_quality')]
#[RunTestsInSeparateProcesses]
final class HealthKernelTest extends KernelTestBase {

  use UserCreationTrait;

  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter', 'path_alias', 'dblog', 'meck_ai_core', 'meck_ai_quality', 'meck_component_base', 'meck_keys'];

  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installSchema('meck_ai_quality', ['meck_ai_speed']);
    $this->installConfig(['system', 'meck_ai_core', 'dblog']);
    \Drupal::state()->set('system.cron_last', time() - 600);
  }

  /**
   * The service with a pretend search server and certificate.
   */
  private function health(): Health {
    $c = $this->container;
    return new class($c->get('database'), $c->get('state'), $c->get('datetime.time'), $c->get('module_handler'), $c->get('meck_ai_core.gate'), $c->get('meck_ai_quality.findings'), $c->get('meck_ai_quality.speed')) extends Health {

      protected int $pause = 0;
      public array $search = [];
      public int $asked = 0;
      public ?int $expires = NULL;

      protected function search(): array {
        $this->asked++;
        return array_shift($this->search) ?? ['status' => self::OK, 'note' => '', 'problems' => []];
      }

      protected function certificate(string $host): ?int {
        return $this->expires;
      }

    };
  }

  private function open(): array {
    return \Drupal::database()->query("SELECT rule, target FROM {meck_ai_finding} WHERE status = 'open' ORDER BY rule")->fetchAllKeyed();
  }

  /**
   * One finding for a lost connection, resolved when it is back.
   */
  public function testConnection(): void {
    $health = $this->health();
    try {
      $health->run();
      $this->fail('A12 is off.');
    }
    catch (\RuntimeException $e) {
      $this->assertSame('A12 is turned off', $e->getMessage());
    }
    \Drupal::service('meck_ai_core.gate')->setEnabled('A12', TRUE);
    $down = ['status' => 'problem', 'note' => '', 'problems' => [['key' => 'search:x', 'problem' => 'Search is down.', 'try' => 'Look.', 'url' => '/admin', 'severity' => 'high']]];

    // One miss is not a problem.
    $health->search = [$down];
    $this->assertSame('ok', $health->run()['checks']['search']['status']);
    $this->assertSame(2, $health->asked);
    $this->assertSame([], $this->open());

    // Two in a row are, and the next day it is still one finding.
    foreach ([1, 2] as $ignored) {
      $health->search = [$down, $down];
      $this->assertSame('problem', $health->run()['checks']['search']['status']);
      $this->assertSame(['health-search' => 'Search is down.'], $this->open());
    }
    // Not checked says nothing about it.
    $health->search = [['status' => 'skipped', 'note' => '', 'problems' => []]];
    $health->run();
    $this->assertCount(1, $this->open());
    $health->run();
    $this->assertSame([], $this->open());
  }

  /**
   * Scheduled tasks, waiting work, errors, certificate and slow pages.
   */
  public function testChecks(): void {
    \Drupal::service('meck_ai_core.gate')->setEnabled('A12', TRUE);
    \Drupal::service('meck_keys.store')->set(Speed::HOST, 'www.mecknc.gov');
    $health = $this->health();
    $health->expires = time() + 90 * 86400;
    $checks = $health->run()['checks'];
    $this->assertSame([], $this->open());
    $this->assertSame('ok', $checks['certificate']['status']);
    $this->assertSame('skipped', $checks['updates']['status']);
    $this->assertStringContainsString('Still learning', $checks['errors']['note']);

    $health->expires = time() + 10 * 86400;
    \Drupal::state()->set('system.cron_last', time() - 4 * 3600);
    $db = \Drupal::database();
    \Drupal::queue(Speed::QUEUE)->createItem(['nid' => 1]);
    $db->update('queue')->fields(['created' => time() - 2 * 86400])->execute();
    foreach (['Reduce unused JavaScript', 'Reduce unused JavaScript', 'Properly size images'] as $i => $cause) {
      $db->insert('meck_ai_speed')->fields(['nid' => $i + 1, 'checked' => time(), 'level' => Speed::SLOW, 'data' => json_encode(['causes' => [$cause]])])->execute();
    }
    $saved = \Drupal::state()->get(Health::STATE);
    for ($i = 1; $i <= 10; $i++) {
      $saved['history']['errors'][date('Y-m-d', time() - $i * 86400)] = 15;
    }
    \Drupal::state()->set(Health::STATE, $saved);
    for ($i = 0; $i < 31; $i++) {
      $db->insert('watchdog')->fields(['uid' => 0, 'type' => 'php', 'message' => 'x', 'variables' => 'a:0:{}', 'severity' => 3, 'location' => '', 'hostname' => '', 'timestamp' => time() - 60])->execute();
    }
    $checks = $health->run()['checks'];
    $this->assertSame('ok', $checks['queue']['status'], 'Two days is fine for page speed.');
    $this->assertStringContainsString('Most come from: php.', $checks['errors']['problems'][0]['problem']);
    $this->assertCount(2, $checks['speed']['problems']);
    $this->assertStringStartsWith('2 pages are slow', $checks['speed']['problems'][0]['problem']);
    $this->assertEqualsCanonicalizing(['health-certificate', 'health-cron', 'health-errors', 'health-speed'], array_keys($this->open()));

    $db->update('queue')->fields(['created' => time() - 8 * 86400])->execute();
    $this->assertStringContainsString('has one item waiting', $health->run()['checks']['queue']['problems'][0]['problem']);
  }

  /**
   * Once each morning, and shown in the AI Center.
   */
  public function testDueAndPage(): void {
    $this->createUser();
    $this->setCurrentUser($this->createUser(['administer meck ai', 'view meck ai center']));
    $page = function (): string {
      $form = \Drupal::formBuilder()->getForm(AiCenterForm::class);
      return (string) \Drupal::service('renderer')->renderInIsolation($form['health']);
    };
    $this->assertStringContainsString('A12 is off', $page());
    $this->assertStringNotContainsString('Check now', $page());
    \Drupal::service('meck_ai_core.gate')->setEnabled('A12', TRUE);
    $health = $this->health();
    $health->search = array_fill(0, 2, ['status' => 'problem', 'note' => '', 'problems' => [['key' => 'a', 'problem' => 'Search <b>is</b> down.', 'try' => 'Look.', 'url' => '/admin', 'severity' => 'high']]]);
    $this->assertSame((int) date('G') >= 5, $health->due());
    $health->run();
    $this->assertFalse($health->due());
    $html = $page();
    $this->assertStringContainsString('Site health (1 problem)', $html);
    $this->assertStringContainsString('Search &lt;b&gt;is&lt;/b&gt; down.', $html);
    $this->assertStringContainsString('Check now', $html);
  }

}
