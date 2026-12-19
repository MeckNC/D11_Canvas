<?php

namespace Drupal\Tests\asset_injector\Kernel;

use Drupal\asset_injector\AssetInjectorManager;
use Drupal\asset_injector\Entity\AssetInjectorCss;
use Drupal\asset_injector\Entity\AssetInjectorJs;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the asset entities, their files and the asset manager.
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
class AssetInjectorEntityTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['asset_injector', 'system', 'user'];

  /**
   * Tests that deleting an asset removes only its own files.
   */
  public function testFileDeletion(): void {
    // "foo-bar" can't be entered in the form, but config import accepts it.
    $foo = AssetInjectorCss::create([
      'id' => 'foo',
      'label' => 'Foo',
      'code' => '.foo {}',
    ]);
    $foo->save();
    $foo_bar = AssetInjectorCss::create([
      'id' => 'foo-bar',
      'label' => 'Foo bar',
      'code' => '.foo-bar {}',
    ]);
    $foo_bar->save();

    $foo_file = $foo->internalFileUri();
    $foo_bar_file = $foo_bar->internalFileUri();
    $this->assertFileExists($foo_file);
    $this->assertFileExists($foo_bar_file);
    $this->assertMatchesRegularExpression('#/css/foo-[0-9a-f]{32}\.css$#', $foo_file);

    // A file with an older md5 name is removed too.
    $legacy_file = dirname($foo_file) . '/foo-' . md5('old') . '.css';
    file_put_contents($legacy_file, '.old {}');

    // Delete through the storage, which skips EntityInterface::delete().
    $this->container->get('entity_type.manager')
      ->getStorage('asset_injector_css')
      ->delete([$foo]);
    $this->assertFileDoesNotExist($foo_file);
    $this->assertFileDoesNotExist($legacy_file);
    $this->assertFileExists($foo_bar_file);

    // Changing the code removes the file for the old code.
    $foo_bar->code = '.foo-bar { color: red; }';
    $foo_bar->save();
    $this->assertFileDoesNotExist($foo_bar_file);
    $new_file = $foo_bar->internalFileUri();
    $this->assertNotSame($foo_bar_file, $new_file);
    $this->assertSame('.foo-bar { color: red; }', file_get_contents($new_file));
  }

  /**
   * Tests the link templates of both entity types.
   */
  public function testLinkTemplates(): void {
    $entity_type_manager = $this->container->get('entity_type.manager');
    foreach ([
      'css' => 'asset_injector_css',
      'js' => 'asset_injector_js',
    ] as $extension => $entity_type_id) {
      $entity_type = $entity_type_manager->getDefinition($entity_type_id);
      $base = "/admin/config/development/asset-injector/$extension";
      $this->assertSame($base, $entity_type->getLinkTemplate('collection'));
      $this->assertSame("$base/{{$entity_type_id}}", $entity_type->getLinkTemplate('canonical'));
      $this->assertSame("$base/{{$entity_type_id}}/duplicate", $entity_type->getLinkTemplate('duplicate-form'));
    }

    $asset = AssetInjectorJs::create([
      'id' => 'links',
      'label' => 'Links',
      'code' => 'var links;',
    ]);
    $asset->save();
    $this->assertSame('/admin/config/development/asset-injector/js/links/duplicate', $asset->toUrl('duplicate-form')
      ->toString());
    $this->assertSame('/admin/config/development/asset-injector/js', $asset->toUrl('collection')
      ->toString());
  }

  /**
   * Tests the getters on the asset interfaces.
   */
  public function testGetters(): void {
    $css = AssetInjectorCss::create([
      'id' => 'getters',
      'label' => 'Getters',
      'code' => 'a {}',
    ]);
    $this->assertTrue($css->requiresAllConditions());
    $this->assertFalse($css->includeInEditor());
    $css->conditions_require_all = FALSE;
    $css->ckeditor = TRUE;
    $this->assertFalse($css->requiresAllConditions());
    $this->assertTrue($css->includeInEditor());

    $js = AssetInjectorJs::create([
      'id' => 'getters',
      'label' => 'Getters',
      'code' => 'var a;',
    ]);
    $this->assertSame('', $js->getNoscript());
    $this->assertNull($js->getNoscriptRegion('stark'));

    $js->noscript = '<img src="/pixel.gif">';
    $js->noscriptRegion = ['stark' => 'content', 'olivero' => ''];
    $this->assertSame('<img src="/pixel.gif">', $js->getNoscript());
    $this->assertSame('content', $js->getNoscriptRegion('stark'));
    $this->assertNull($js->getNoscriptRegion('olivero'));
    $this->assertNull($js->getNoscriptRegion('claro'));

    // Older configuration stores one region for every theme.
    $js->noscriptRegion = 'footer';
    $this->assertSame('footer', $js->getNoscriptRegion('stark'));
    $this->assertSame('footer', $js->getNoscriptRegion('claro'));
    $js->noscriptRegion = NULL;
    $this->assertNull($js->getNoscriptRegion('stark'));
  }

  /**
   * Tests the asset manager.
   */
  public function testAssetManager(): void {
    AssetInjectorCss::create([
      'id' => 'enabled',
      'label' => 'Enabled',
      'code' => 'a {}',
    ])->save();
    AssetInjectorJs::create([
      'id' => 'disabled',
      'label' => 'Disabled',
      'code' => 'var a;',
      'status' => FALSE,
    ])->save();

    $manager = $this->container->get(AssetInjectorManager::class);
    $this->assertEqualsCanonicalizing([
      'asset_injector_css',
      'asset_injector_js',
    ], array_keys($manager->getEntityTypes()));
    $this->assertSame(['asset_injector_js'], array_keys($manager->getEntityTypes(['asset_injector_js'])));

    $ids = fn(array $assets) => array_map(fn($asset) => $asset->id(), $assets);
    $this->assertEqualsCanonicalizing([
      'enabled',
      'disabled',
    ], $ids($manager->getAssets()));
    $this->assertSame(['enabled'], $ids($manager->getAssets(TRUE)));
    $this->assertSame(['disabled'], $ids($manager->getAssets(FALSE)));
    $this->assertSame([], $ids($manager->getAssets(TRUE, ['asset_injector_js'])));

    // Saving an asset clears the results evaluated for the request.
    $disabled = AssetInjectorJs::load('disabled');
    $disabled->enable()->save();
    $this->assertEqualsCanonicalizing([
      'enabled',
      'disabled',
    ], $ids($manager->getAssets(TRUE)));
  }

  /**
   * Tests the deprecated procedural wrappers around the asset manager.
   *
   * @see https://www.drupal.org/node/3645680
   */
  #[IgnoreDeprecations]
  public function testLegacyProceduralWrappers(): void {
    $this->expectUserDeprecationMessage('asset_injector_get_assets() is deprecated in asset_injector:8.x-2.25 and is removed from asset_injector:3.0.0. Use \Drupal\asset_injector\AssetInjectorManager::getAssets() instead. See https://www.drupal.org/node/3645680');
    $this->expectUserDeprecationMessage('asset_injector_get_entity_types() is deprecated in asset_injector:8.x-2.25 and is removed from asset_injector:3.0.0. Use \Drupal\asset_injector\AssetInjectorManager::getEntityTypes() instead. See https://www.drupal.org/node/3645680');

    AssetInjectorCss::create([
      'id' => 'enabled',
      'label' => 'Enabled',
      'code' => 'a {}',
    ])->save();
    AssetInjectorJs::create([
      'id' => 'disabled',
      'label' => 'Disabled',
      'code' => 'var a;',
      'status' => FALSE,
    ])->save();

    $ids = fn(array $assets) => array_map(fn($asset) => $asset->id(), $assets);
    $this->assertSame(['enabled'], $ids(asset_injector_get_assets(TRUE)));
    $this->assertSame(['disabled'], $ids(asset_injector_get_assets(FALSE)));
    // The old function accepted any value for $active.
    $this->assertSame(['enabled'], $ids(asset_injector_get_assets(1)));
    $this->assertEqualsCanonicalizing([
      'enabled',
      'disabled',
    ], $ids(asset_injector_get_assets()));
    $this->assertSame(['asset_injector_css'], array_keys(asset_injector_get_entity_types(['asset_injector_css'])));
  }

}
