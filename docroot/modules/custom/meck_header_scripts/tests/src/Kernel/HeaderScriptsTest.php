<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_header_scripts\Kernel;

use Drupal\Core\Site\Settings;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Global and site scripts, the loader, and the site key.
 *
 * @group meck_header_scripts
 */
final class HeaderScriptsTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'meck_header_scripts'];

  /**
   * The shared folder for this test.
   */
  protected string $shared;

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['meck_header_scripts']);
    $this->shared = sys_get_temp_dir() . '/meck-hs-' . bin2hex(random_bytes(4));
    mkdir($this->shared, 0775, TRUE);
    $settings = Settings::getAll();
    $settings['meck_shared_files'] = $this->shared;
    new Settings($settings);
    $this->container->get('request_stack')->push(Request::create('https://parks-mecklenburgmeostage.prod.acquia-sites.com/'));
  }

  public function testScripts(): void {
    $store = $this->container->get('meck_header_scripts.store');
    $this->assertSame('parks', $store->siteKey());
    $this->assertTrue($store->isShared());

    // Nothing to add: the page does not wait for the loader.
    $this->container->get('router.builder')->rebuild();
    $this->assertTrue(_meck_header_scripts_tag('head')['#attributes']['async']);
    $this->assertTrue(_meck_header_scripts_tag('body')['#attributes']['async']);

    $store->save('global', [
      ['label' => 'Everywhere', 'code' => "console.log('global');", 'placement' => 'head', 'enabled' => TRUE],
      ['label' => 'Off', 'code' => 'console.log("off");', 'enabled' => FALSE],
      ['label' => 'Empty', 'code' => '   '],
    ], TRUE, 'admin');
    $store->save('parks', [
      ['label' => 'Chat', 'code' => '<script src="https://chat.example/w.js"></script>', 'placement' => 'body'],
      ['label' => 'Admin too', 'code' => 'var a = 1;', 'placement' => 'head', 'admin' => TRUE],
    ], TRUE, 'admin');

    $this->assertCount(2, $store->load('global')['scripts']);
    $this->assertSame(["console.log('global');", 'var a = 1;'], $store->active('head', FALSE));
    $this->assertSame(['var a = 1;'], $store->active('head', TRUE));
    $this->assertSame(['<script src="https://chat.example/w.js"></script>'], $store->active('body', FALSE));

    // Scripts to add: the loader runs where it stands, in order.
    $this->assertArrayNotHasKey('async', _meck_header_scripts_tag('head')['#attributes']);
    $this->assertArrayNotHasKey('async', _meck_header_scripts_tag('body')['#attributes']);

    // A site can leave Global out.
    $store->save('parks', $store->load('parks')['scripts'], FALSE, 'admin');
    $this->assertSame(['var a = 1;'], $store->active('head', FALSE));

    $this->container->get('router.builder')->rebuild();
    // The loader: tags are safe inside the JS string, plain JS is wrapped.
    $response = $this->container->get('http_kernel')->handle(Request::create('https://parks-mecklenburgmeostage.prod.acquia-sites.com/meck-header-scripts/head.js'));
    $this->assertSame(200, $response->getStatusCode(), substr((string) $response->getContent(), 0, 600));
    $this->assertStringContainsString('application/javascript', (string) $response->headers->get('Content-Type'));
    $this->assertStringContainsString('max-age=300', (string) $response->headers->get('Cache-Control'));
    $js = (string) $response->getContent();
    $this->assertStringContainsString('var a = 1;', $js);
    $this->assertStringContainsString('\\u003Cscript\\u003E', $js);
    $this->assertStringNotContainsString('global', $js);
    $this->assertStringNotContainsString('<script', $js);

    // The registry lists sites for www.
    $store->register('Park and Recreation');
    $this->assertSame(['parks' => 'Park and Recreation'], $store->sites());
  }

}
