<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_canvas\Kernel;

use Drupal\ai_agents\Event\BuildSystemPromptEvent;
use Drupal\canvas\Entity\JavaScriptComponent;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A04: Canvas's own AI assistant follows the County styles.
 */
#[Group('meck_ai_canvas')]
#[RunTestsInSeparateProcesses]
final class CanvasAiTest extends CanvasKernelTestBase {

  protected $strictConfigSchema = FALSE;

  protected static $modules = ['node', 'field', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide'];

  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'media', 'file', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['node', 'filter', 'media', 'user']);
    \Drupal::service('module_installer')->install(['meck_canvas', 'meck_colors', 'ai', 'ai_agents', 'canvas_ai', 'meck_ai_core', 'meck_ai_canvas']);
  }

  private function violations(string $js, array $props = []): array {
    $component = JavaScriptComponent::createFromClientSide([
      'machineName' => 'fee_card', 'name' => 'Fee card', 'status' => FALSE, 'required' => [], 'slots' => [],
      'props' => $props, 'sourceCodeJs' => $js, 'sourceCodeCss' => '', 'compiledJs' => '', 'compiledCss' => '',
      'importedJsComponents' => [], 'dataDependencies' => [], 'translatableStrings' => [],
    ]);
    return array_map(static fn($v) => (string) $v->getMessage(), iterator_to_array($component->getTypedData()->validate()));
  }

  public function testCountyStyles(): void {
    // The palette is in the Brand Kit, and follows it.
    $colors = \Drupal::entityTypeManager()->getStorage('color');
    $blue = current($colors->loadByProperties(['cssVariable' => '--meck-county-2027-county-blue']));
    $this->assertSame('#283e79', $blue->get('value')['hex']);
    foreach ($colors->loadMultiple() as $color) {
      $this->assertCount(0, $color->getTypedData()->validate(), $color->label());
    }
    $this->assertSame(0, \Drupal::service('meck_ai_canvas.brand_kit')->sync());
    $source = \Drupal::entityTypeManager()->getStorage('meck_color')->load('county_2027__county_blue');
    $source->set('hex', '#203040')->save();
    $colors->resetCache();
    $this->assertSame('#203040', $colors->load($blue->id())->get('value')['hex']);

    // A component that breaks a rule is refused; a good one is not.
    $this->assertSame([], $this->violations('export default function A() { return <p style={{ color: "var(--meck-county-2027-county-blue)" }}>x</p>; }'));
    $bad = $this->violations('export default function A() { return <p className="text-center bg-blue-500">x</p>; }');
    $this->assertCount(2, $bad);
    $this->assertStringContainsString('Use a County color, not bg-blue-500', $bad[0]);

    // Canvas AI gets the rules; other agents do not.
    foreach (['canvas_component_agent' => TRUE, 'something_else' => FALSE] as $id => $expected) {
      $event = new BuildSystemPromptEvent('Original.', $id, []);
      \Drupal::service('event_dispatcher')->dispatch($event, BuildSystemPromptEvent::EVENT_NAME);
      $this->assertStringStartsWith('Original.', $event->getSystemPrompt());
      $this->assertSame($expected, str_contains($event->getSystemPrompt(), 'County Blue: var(--meck-county-2027-county-blue)'));
    }

    // Off until A04 is on, and for developers only.
    $gate = \Drupal::service('meck_ai_core.gate');
    $this->assertSame('A04 is turned off', $gate->check('A04', 'model.chat')[1]);
    $gate->setEnabled('A04', TRUE);
    $this->assertTrue($gate->check('A04', 'model.chat')[0]);
    foreach (['developer', 'webmaster'] as $id) {
      Role::create(['id' => $id, 'label' => $id])->save();
    }
    Role::load('webmaster')->grantPermission('use Drupal Canvas AI')->save();
    \Drupal::service('meck_canvas.roles')->apply(TRUE);
    $this->assertTrue(Role::load('developer')->hasPermission('use Drupal Canvas AI'));
    $this->assertFalse(Role::load('webmaster')->hasPermission('use Drupal Canvas AI'));
  }

}
