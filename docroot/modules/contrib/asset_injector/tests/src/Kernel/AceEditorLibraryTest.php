<?php

namespace Drupal\Tests\asset_injector\Kernel;

use Drupal\asset_injector\Hook\AceEditorHooks;
use Drupal\Core\Asset\LibrariesDirectoryFileFinder;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests where the Ace editor library is loaded from.
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
class AceEditorLibraryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['asset_injector', 'system'];

  /**
   * Files the libraries directory file finder finds, keyed by search path.
   *
   * @var array<string, string>
   */
  protected array $libraryFiles = [];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $finder = $this->createStub(LibrariesDirectoryFileFinder::class);
    $finder->method('find')
      ->willReturnCallback(fn(string $path): string|false => $this->libraryFiles[$path] ?? FALSE);
    $container->set('library.libraries_directory_file_finder', $finder);
  }

  /**
   * Gets the Ace editor library definition.
   *
   * @return array
   *   The library definition.
   */
  protected function getAceEditorLibrary(): array {
    $library_discovery = $this->container->get('library.discovery');
    $library_discovery->clear();
    $library = $library_discovery->getLibraryByName('asset_injector', 'ace-editor');
    $this->assertIsArray($library);
    return $library;
  }

  /**
   * Tests that the Ace editor is loaded from the CDN without a local copy.
   */
  public function testCdn(): void {
    $library = $this->getAceEditorLibrary();

    $external = array_values(array_filter($library['js'], fn(array $js) => $js['type'] === 'external'));
    $this->assertCount(3, $external);
    foreach ($external as $js) {
      $this->assertStringStartsWith('https://cdnjs.cloudflare.com/ajax/libs/ace/' . $library['version'] . '/', $js['data']);
      $this->assertStringStartsWith('sha512-', $js['attributes']['integrity']);
    }
    $this->assertSame(['useWorker' => FALSE], $library['drupalSettings']['assetInjector']['ace']);

    $requirements = $this->container->get(AceEditorHooks::class)->runtimeRequirements();
    $this->assertSame('CDN', (string) $requirements['asset_injector_ace']['value']);
    $this->assertSame(RequirementSeverity::Info, $requirements['asset_injector_ace']['severity']);
  }

  /**
   * Tests that a local copy replaces the CDN files.
   */
  public function testLocalLibrary(): void {
    $module_path = $this->container->get('extension.list.module')->getPath('asset_injector');
    $ace = "$module_path/tests/fixtures/libraries/ace/src-min-noconflict/ace.js";
    $ace_builds = "$module_path/tests/fixtures/libraries/ace-builds/src-min-noconflict/ace.js";

    // Each supported location is found. When several exist, the earlier one
    // in AceEditorHooks::LOCAL_SCRIPTS wins.
    $cases = [
      'ace/ace.js' => [['ace/ace.js' => $ace], $ace],
      'vardot/ace' => [['ace/src-min-noconflict/ace.js' => $ace], $ace],
      'ace-builds' => [['ace-builds/src-min-noconflict/ace.js' => $ace_builds], $ace_builds],
      'all' => [
        [
          'ace/ace.js' => $ace,
          'ace/src-min-noconflict/ace.js' => $ace,
          'ace-builds/src-min-noconflict/ace.js' => $ace_builds,
        ],
        $ace_builds,
      ],
    ];
    foreach ($cases as $case => [$library_files, $expected]) {
      $this->libraryFiles = $library_files;
      $library = $this->getAceEditorLibrary();

      $this->assertSame([$expected, "$module_path/js/asset_injector.ace_editor.js"], array_column($library['js'], 'data'), $case);
      $this->assertSame('file', $library['js'][0]['type'], $case);
      $this->assertSame(substr(hash_file('xxh128', $expected), 0, 12), $library['version'], $case);
      $this->assertSame([
        'basePath' => dirname($expected),
        'useWorker' => TRUE,
      ], $library['drupalSettings']['assetInjector']['ace'], $case);
    }

    $requirements = $this->container->get(AceEditorHooks::class)->runtimeRequirements();
    $this->assertSame('Local library', (string) $requirements['asset_injector_ace']['value']);
    $this->assertStringContainsString('/' . dirname($ace_builds), (string) $requirements['asset_injector_ace']['description']);
  }

}
