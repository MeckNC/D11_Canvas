<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_translate\Kernel;

use Drupal\canvas_translate\Hook\RequirementsHooks;
use Drupal\canvas_translate\Install\Requirements\CanvasTranslateRequirements;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the install-time and status report requirements.
 */
#[RunTestsInSeparateProcesses]
#[CoversClass(CanvasTranslateRequirements::class)]
#[CoversClass(RequirementsHooks::class)]
#[Group('canvas')]
#[Group('canvas_translation')]
final class RequirementsTest extends CanvasKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    ...CanvasKernelTestBase::CANVAS_KERNEL_TEST_MINIMAL_MODULES,
    'language',
    'content_translation',
    'canvas_translate',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The translatability requirement links to the content language settings.
    $this->installEntitySchema('path_alias');
  }

  /**
   * Untranslatable pages are reported; Canvas Multilingual is not installed.
   */
  public function testRequirements(): void {
    self::assertSame([], CanvasTranslateRequirements::getRequirements());

    $requirements = $this->container->get('module_handler')->invoke('canvas_translate', 'runtime_requirements');
    self::assertSame(['canvas_translate_translatability'], \array_keys($requirements));
    // A monolingual site has unfinished setup, not a broken one.
    self::assertSame(RequirementSeverity::Warning, $requirements['canvas_translate_translatability']['severity']);
  }

}
