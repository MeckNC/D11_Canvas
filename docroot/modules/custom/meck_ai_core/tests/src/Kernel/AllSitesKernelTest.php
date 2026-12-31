<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_core\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_core\AllSites;
use Drupal\meck_ai_core\Form\AiCenterForm;
use Drupal\meck_ai_core\Form\AllSitesForm;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * One switch on the parent site for the AI of every County site.
 *
 * @group meck_ai_core
 */
final class AllSitesKernelTest extends KernelTestBase {

  use UserCreationTrait;

  protected static $modules = ['system', 'user', 'node', 'meck_ai_core'];

  private object $source;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['meck_ai_core']);
    $this->source = new class() {

      public string $role = 'department';
      public ?array $answer = NULL;
      public int $reads = 0;

      public function role(): string {
        return $this->role;
      }

      public function baseUrl(): string {
        return 'https://www.mecknc.gov';
      }

      public function fetch(string $path, int $ttl = 600, bool $refresh = FALSE, int $max = 0): ?array {
        $this->reads++;
        return $path === AllSites::PATH ? $this->answer : NULL;
      }

    };
    $this->container->set('meck_regions.county_source', $this->source);
    $this->container->get('meck_ai_core.gate')->setEnabled('A01', TRUE);
    $this->config('meck_ai_core.settings')->set('budgets', ['A01' => 100])->save();
    $this->setUpCurrentUser(['uid' => 2], ['administer meck ai', 'view meck ai center', 'access content']);
  }

  /**
   * Lets the next read of the parent happen now.
   */
  private function minuteLater(): void {
    $this->container->get('state')->delete('meck_ai_core.all_sites_checked');
  }

  private function answer(bool $stopped): array {
    return ['format' => AllSites::FORMAT, 'stopped' => $stopped];
  }

  public function testChildFollows(): void {
    $gate = $this->container->get('meck_ai_core.gate');
    $this->source->answer = $this->answer(FALSE);
    $this->assertTrue($gate->check('A01', 'model.chat')[0]);

    // At most one read a minute.
    $this->source->answer = $this->answer(TRUE);
    $this->assertTrue($gate->check('A01', 'model.chat')[0]);
    $this->assertSame(1, $this->source->reads);

    $tags = $this->container->get('cache_tags.invalidator.checksum');
    $before = $tags->getCurrentChecksum([AllSites::TAG]);
    $this->minuteLater();
    $this->assertSame('all AI is stopped', $gate->check('A01', 'model.chat')[1]);
    $this->assertTrue($gate->stopped());
    $this->assertFalse($gate->running('A01'));
    $this->assertTrue($gate->offered('A01'));
    $this->assertNotSame($before, $tags->getCurrentChecksum([AllSites::TAG]));

    // The parent is down, or answers something else: the last answer stays.
    foreach ([NULL, [], ['format' => 'x', 'stopped' => FALSE], ['format' => AllSites::FORMAT, 'stopped' => 'no']] as $bad) {
      $this->source->answer = $bad;
      $this->minuteLater();
      $this->assertFalse($gate->check('A01', 'model.chat')[0]);
    }

    // On again, the same way.
    $this->source->answer = $this->answer(FALSE);
    $this->minuteLater();
    $this->assertTrue($gate->check('A01', 'model.chat')[0]);

    // A site's own switch is not touched from the parent.
    $gate->setStopAll(TRUE);
    $this->minuteLater();
    $this->assertFalse($gate->check('A01', 'model.chat')[0]);
  }

  public function testChildHasNoButton(): void {
    $this->assertFalse(AllSitesForm::access()->isAllowed());
    $this->assertSame(404, $this->request(AllSites::PATH)->getStatusCode());
    $this->assertSame(403, $this->request('/admin/config/meck-ai/all-sites/stop')->getStatusCode());
    $this->assertStringNotContainsString('role="switch" aria-checked', $this->request('/admin/config/meck-ai')->getContent());
    $this->source->answer = $this->answer(TRUE);
    $this->minuteLater();
    $this->container->get('meck_ai_core.all_sites')->refresh();
    $page = $this->request('/admin/config/meck-ai')->getContent();
    $this->assertStringContainsString('AI is stopped on all County sites, from the parent site (https://www.mecknc.gov).', $page);
    $this->assertStringNotContainsString('role="switch" aria-checked', $page);
    $this->expectException(\LogicException::class);
    $this->container->get('meck_ai_core.gate')->setStopAllSites(FALSE);
  }

  public function testParentButton(): void {
    $this->source->role = 'county';
    $gate = $this->container->get('meck_ai_core.gate');
    $this->assertSame($this->answer(FALSE), json_decode($this->request(AllSites::PATH)->getContent(), TRUE));
    $this->assertStringContainsString('role="switch" aria-checked="true"', $this->request('/admin/config/meck-ai')->getContent());

    $this->press('stop');
    $this->assertTrue($gate->stopped());
    $feed = $this->request(AllSites::PATH);
    $this->assertSame($this->answer(TRUE), json_decode($feed->getContent(), TRUE));
    $this->assertStringContainsString('no-store', $feed->headers->get('Cache-Control'));
    $this->assertStringContainsString('role="switch" aria-checked="false"', $this->request('/admin/config/meck-ai')->getContent());

    // Turning on also clears the parent's own switch.
    $gate->setStopAll(TRUE);
    $this->press('start');
    $this->assertFalse($gate->stopped());
    $this->assertSame($this->answer(FALSE), json_decode($this->request(AllSites::PATH)->getContent(), TRUE));
    $this->assertSame(0, $this->source->reads);
    $log = $this->container->get('database')->query("SELECT outcome FROM {meck_ai_audit} WHERE outcome LIKE '%all sites' ORDER BY id")->fetchCol();
    $this->assertSame(['stopped on all sites', 'turned on for all sites'], $log);
  }

  /**
   * "Enable AI Features": off stops this site, on starts it again.
   */
  public function testThisSite(): void {
    $gate = $this->container->get('meck_ai_core.gate');
    $this->assertMatchesRegularExpression('/<input[^>]*name="ai_on"[^>]*checked/', $this->request('/admin/config/meck-ai')->getContent());
    foreach ([NULL => TRUE, 1 => FALSE] as $on => $stopped) {
      $state = (new FormState())->setValues(['ai_on' => $on ?: NULL, 'op' => 'Save']);
      $this->container->get('form_builder')->submitForm(AiCenterForm::class, $state);
      $this->assertSame([], $state->getErrors());
      $this->assertSame($stopped, $gate->stopped());
      $this->assertSame($stopped, $this->config('meck_ai_core.settings')->get('stop_all'));
    }
  }

  private function press(string $action): void {
    $state = (new FormState())->addBuildInfo('args', [$action]);
    $this->container->get('form_builder')->submitForm(AllSitesForm::class, $state);
    $this->assertSame([], $state->getErrors());
  }

  private function request(string $path) {
    $user = $this->container->get('current_user')->getAccount();
    $request = Request::create($path);
    $request->setSession($this->container->get('request_stack')->getSession());
    $response = $this->container->get('http_kernel')->handle($request);
    $this->container->get('current_user')->setAccount($user);
    return $response;
  }

}
