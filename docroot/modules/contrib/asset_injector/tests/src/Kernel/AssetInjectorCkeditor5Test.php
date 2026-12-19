<?php

namespace Drupal\Tests\asset_injector\Kernel;

use Drupal\asset_injector\Entity\AssetInjectorCss;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests adding CSS assets to CKEditor 5.
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
class AssetInjectorCkeditor5Test extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'asset_injector',
    'ckeditor5',
    'editor',
    'filter',
    'path_alias',
    'system',
    'user',
  ];

  /**
   * Gets the CSS files of the CKEditor 5 stylesheets library.
   *
   * @return string[]
   *   The CSS file paths.
   */
  protected function editorStylesheets(): array {
    $library = $this->container->get('library.discovery')
      ->getLibraryByName('ckeditor5', 'internal.drupal.ckeditor5.stylesheets');
    $this->assertIsArray($library);
    return array_column($library['css'], 'data');
  }

  /**
   * Tests that only enabled assets that opted in are added.
   */
  public function testEditorStylesheets(): void {
    $this->installConfig(['system']);
    $this->container->get('theme_installer')->install(['stark']);
    $assets = [];
    foreach ([
      'included' => [TRUE, TRUE],
      'not_included' => [TRUE, FALSE],
      'disabled' => [FALSE, TRUE],
    ] as $id => [$status, $ckeditor]) {
      $assets[$id] = AssetInjectorCss::create([
        'id' => $id,
        'label' => $id,
        'code' => ".ck-content .$id {}",
        'status' => $status,
        'ckeditor' => $ckeditor,
        // Conditions don't apply to the editor stylesheets.
        'conditions' => [
          'request_path' => [
            'id' => 'request_path',
            'pages' => '/does-not-match',
            'negate' => FALSE,
          ],
        ],
      ]);
      $assets[$id]->save();
    }

    $stylesheets = $this->editorStylesheets();
    $this->assertSame([ltrim($assets['included']->filePathRelativeToDrupalRoot(), '/')], $stylesheets);
    $this->assertFileExists($assets['included']->internalFileUri());

    // Saving an asset invalidates the cached library. Drop the copy kept in
    // memory for this request, as a new request would.
    $assets['not_included']->ckeditor = TRUE;
    $assets['not_included']->save();
    $assets['included']->disable()->save();
    $this->container->get('library.discovery')->reset();
    $this->assertSame([ltrim($assets['not_included']->filePathRelativeToDrupalRoot(), '/')], $this->editorStylesheets());
  }

}
