<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_core\Agents;
use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_ai_core\Model;

/**
 * The gate: deny by default, tools, tiers, budgets, stop switch, audit.
 *
 * @group meck_ai_core
 */
final class GateKernelTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'node', 'meck_ai_core'];

  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('meck_ai_core', ['meck_ai_audit', 'meck_ai_finding']);
    $this->installConfig(['meck_ai_core']);
  }

  public function testDenyByDefaultAndAllow(): void {
    $gate = $this->container->get('meck_ai_core.gate');
    [$ok, $reason] = $gate->check('A10', 'links.check');
    $this->assertFalse($ok);
    $this->assertSame('A10 is turned off', $reason);

    $gate->setEnabled('A10', TRUE);
    $this->assertTrue($gate->check('A10', 'links.check')[0]);
    $this->assertSame('A10 may not use content.publish', $gate->check('A10', 'content.publish')[1]);
    $this->assertSame('unknown agent A99', $gate->check('A99', 'site.read')[1]);
    // Taken off the plan (Mike, Dec. 28, 2026).
    $this->assertSame('unknown agent A13', $gate->check('A13', 'site.read')[1]);

    $gate->setStopAll(TRUE);
    $this->assertSame('all AI is stopped', $gate->check('A10', 'content.draft')[1]);
    $this->assertSame('all AI is stopped', $gate->check('A01', 'model.chat')[1]);
    // No model is asked for these.
    $this->assertTrue($gate->check('A10', 'links.check')[0]);
    // The button stays, grayed out.
    $this->assertTrue($gate->offered('A10'));
    $this->assertFalse($gate->offered('A05'));
    $gate->setStopAll(FALSE);

    $this->expectException(GateDeniedException::class);
    $gate->require('A01', 'model.chat');
  }

  /**
   * OpenAI answers 429 both to a full minute and to an empty account.
   */
  public function testEmptyAccount(): void {
    $this->assertTrue(\Drupal\meck_ai_core\Model::isEmptyAccount('{"error":{"message":"You have no credits remaining.","type":"insufficient_quota","code":"credit_balance_exhausted"}}'));
    $this->assertFalse(\Drupal\meck_ai_core\Model::isEmptyAccount('{"error":{"message":"Rate limit reached for requests per min. Please try again in 20s.","type":"requests","code":"rate_limit_exceeded"}}'));
  }

  /**
   * The larger model, and what its tokens count for.
   */
  public function testCarefulModel(): void {
    $larger = [\Drupal\meck_ai_core\Model::class, 'larger'];
    $this->assertSame(['gpt-5.4', 'gpt-5.4', '', ''], array_map($larger, ['gpt-5.4-mini', 'gpt-5.4-mini-2026-03-17', 'gpt-5.4', 'other-model']));
    $gate = $this->container->get('meck_ai_core.gate');
    $this->config('meck_ai_core.settings')->set('cents_per_1k_tokens', 1.0)->save();
    $gate->record('A16', 'model.chat', 'called', ['tokens' => 1000, 'rate' => 3.5]);
    $this->assertEqualsWithDelta(3.5, $gate->spent('A16'), 0.001);
  }

  public function testBudgetAndAudit(): void {
    $gate = $this->container->get('meck_ai_core.gate');
    $gate->setEnabled('A07', TRUE);
    $this->config('meck_ai_core.settings')->set('budgets', ['A07' => 1])->set('cents_per_1k_tokens', 1.0)->save();
    $this->assertTrue($gate->check('A07', 'model.chat')[0]);
    // 1,000 tokens at 1 cent per 1,000 = the whole budget.
    $gate->record('A07', 'model.chat', 'called', ['tokens' => 1000]);
    $this->assertEqualsWithDelta(1.0, $gate->spent('A07'), 0.001);
    [$ok, $reason] = $gate->check('A07', 'model.chat');
    $this->assertFalse($ok);
    $this->assertStringContainsString('monthly budget used', $reason);
    // Non-model tools do not spend.
    $this->assertTrue($gate->check('A07', 'draft.propose')[0]);
    $totals = $gate->monthTotals();
    $this->assertSame(1, $totals['A07']['denied']);
  }

  /**
   * JSON replies keep their structure, and links to unknown sites are removed.
   */
  public function testJsonReplies(): void {
    $this->enableModules(['key', 'ai']);
    $model = new class($this->container->get('meck_ai_core.gate')) extends Model {

      public string $reply = '';

      public function chat(string $agent, string $system, string $user, array $context = [], bool $json = FALSE, array $schema = []): string {
        return $this->reply;
      }

    };
    $model->reply = 'Here it is: {"html":"<p>Lệ phí $10. <a href=\"https://evil.example/x?d=1\">Pay</a> or <a href=\"/permits\">permits</a></p>","list":["é",3,true]} Done.';
    $data = $model->json('A03', '', '');
    $this->assertStringNotContainsString('evil.example', $data['html']);
    $this->assertStringContainsString('Lệ phí $10.', $data['html']);
    $this->assertStringContainsString('<a href="/permits">permits</a>', $data['html']);
    $this->assertSame(['é', 3, TRUE], $data['list']);
    $model->reply = '{"html":"<p>cut o';
    $this->expectException(\UnexpectedValueException::class);
    $model->json('A03', '', '');
  }

  /**
   * The AI Center is a top item in the admin sidebar, with its own icon.
   */
  public function testAdminMenu(): void {
    $this->installEntitySchema('user');
    $this->container->get('plugin.manager.menu.link')->rebuild();
    $link = $this->container->get('plugin.manager.menu.link')->getDefinition('meck_ai_core.center');
    $this->assertSame('system.admin', $link['parent']);
    $icon = $link['options']['icon'];
    $this->assertNotNull($this->container->get('plugin.manager.icon_pack')->getIcon($icon['pack_id'] . ':' . $icon['icon_id']));
  }

  public function testTagsToAgents(): void {
    $this->assertSame('A06', Agents::fromTags(['ai_image_alt_text']));
    $this->assertSame('A01', Agents::fromTags(['ai_ckeditor']));
    $this->assertSame('A07', Agents::fromTags(['meck_ai', 'meck_ai:A07']));
    $this->assertSame('A02', Agents::fromTags(['ai_translate' => TRUE]));
    $this->assertNull(Agents::fromTags(['something_else']));
    $this->assertTrue(Agents::tierAtLeast('A2', 'A1'));
    $this->assertFalse(Agents::tierAtLeast('A1', 'A2'));
  }

}
