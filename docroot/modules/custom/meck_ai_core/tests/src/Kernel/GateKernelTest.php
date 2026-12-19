<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_ai_core\Agents;
use Drupal\meck_ai_core\GateDeniedException;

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
    $this->assertSame('A04 is not built on this site', $gate->check('A04', 'site.read')[1]);

    $gate->setStopAll(TRUE);
    $this->assertSame('all AI is stopped', $gate->check('A10', 'links.check')[1]);
    $gate->setStopAll(FALSE);

    $this->expectException(GateDeniedException::class);
    $gate->require('A01', 'model.chat');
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
