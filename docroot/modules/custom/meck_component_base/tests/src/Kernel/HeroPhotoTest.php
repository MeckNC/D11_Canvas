<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_component_base\Controller\HeroPhotoController;
use Drupal\meck_component_base\HeroPhoto;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response as SiteResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The hero photo comes from this site (1.10.0).
 */
#[Group('meck_component_base')]
#[RunTestsInSeparateProcesses]
class HeroPhotoTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'media', 'image', 'file', 'field', 'meck_colors', 'meck_component_base', 'meck_keys'];

  /**
   * Answers from Acquia DAM.
   */
  protected MockHandler $dam;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->dam = new MockHandler();
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($this->dam)]));
  }

  /**
   * Asks for an address. (The router cannot find a test's vfs:// folder.)
   */
  protected function ask(string $address): SiteResponse {
    $request = Request::create('/x?' . parse_url(html_entity_decode($address), PHP_URL_QUERY));
    try {
      return HeroPhotoController::create($this->container)->send($request, basename((string) parse_url($address, PHP_URL_PATH)));
    }
    catch (NotFoundHttpException) {
      return new SiteResponse('', 404);
    }
  }

  /**
   * Addresses, copies, changes and failures.
   */
  public function testCopy(): void {
    $photo = $this->container->get('meck_component_base.hero_photo');
    $folder = $this->container->get('file_url_generator')->generateString(HeroPhoto::DIRECTORY);
    $a = 'https://mecknc.widen.net/content/abc/web/x.jpg?crop=no&amp;w=640';
    $b = str_replace('640', '960', $a);
    $page = '<head><link rel="preload" as="image" href="' . $b . '" imagesrcset="' . "$a 640w, $b 960w" . '" fetchpriority="high"></head><img src="' . $b . '" srcset="' . "$a 640w, $b 960w" . '" fetchpriority="high"><img src="' . $a . '" loading="lazy">';
    $new = $photo->local($page, $folder, ['node:1']);
    // Both tags of the hero, the same addresses in each; no other photo.
    $this->assertSame(1, substr_count($new, 'src="' . $a));
    $this->assertSame(6, substr_count($new, $folder . '/'));
    $this->assertSame(1, preg_match('~<img src="([^"]+)" srcset="(\S+) 640w, (\S+) 960w"~', $new, $m));
    $this->assertSame($m[1], $m[3]);
    $this->assertStringContainsString('href="' . $m[1] . '" imagesrcset="' . $m[2] . ' 640w, ', $new);
    $route = $this->container->get('router.route_provider')->getRouteByName('meck_component_base.hero_photo');
    $this->assertStringEndsWith('/meck-hero/{name}', $route->getPath());
    // Nothing changes without a hero, or for a photo from somewhere else.
    foreach (['<img src="' . $a . '">', str_replace('widen.net', 'widen.net.example', $page)] as $other) {
      $this->assertSame($other, $photo->local($other, $folder));
    }

    // The first request makes the copy.
    $webp = "RIFF\x04\x00\x00\x00WEBPVP8 ";
    $this->dam->append(new Response(200, ['Content-Type' => 'image/webp'], $webp));
    $response = $this->ask($m[2]);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('image/webp', $response->headers->get('Content-Type'));
    $this->assertSame($webp, $response->getContent());
    $this->assertSame('https://mecknc.widen.net/content/abc/web/x.jpg?crop=no&w=640', (string) $this->dam->getLastRequest()->getUri());
    $file = HeroPhoto::DIRECTORY . '/' . basename((string) parse_url($m[2], PHP_URL_PATH));
    $this->assertSame($webp, file_get_contents($file));

    // Without a WebP photo the browser goes to the DAM and nothing is kept.
    foreach ([new Response(500), new Response(200, ['Content-Type' => 'text/html'], 'x'), new Response(200, ['Content-Type' => 'image/webp'], '<svg>')] as $answer) {
      $this->dam->append($answer);
      $response = $this->ask($m[3]);
      $this->assertSame(302, $response->getStatusCode());
      $this->assertSame(html_entity_decode($b), $response->headers->get('Location'));
      $this->assertFileDoesNotExist(HeroPhoto::DIRECTORY . '/' . basename((string) parse_url($m[3], PHP_URL_PATH)));
    }

    // An address that this site did not make is refused.
    $this->assertSame(404, $this->ask(str_replace('w%3D640', 'w%3D641', $m[2]))->getStatusCode());
    $this->assertSame(404, $this->ask(strtok($m[2], '?'))->getStatusCode());

    // A photo that changes in the DAM gets a new address.
    $tags = ['acquia-dam-asset:1', 'node:1'];
    $before = $photo->local($page, $folder, $tags);
    $this->assertSame($before, $photo->local($page, $folder, $tags));
    Cache::invalidateTags(['node:1']);
    $this->container->get('cache_tags.invalidator.checksum')->reset();
    $this->assertSame($before, $photo->local($page, $folder, $tags));
    Cache::invalidateTags(['acquia-dam-asset:1']);
    $this->container->get('cache_tags.invalidator.checksum')->reset();
    $this->assertNotSame($before, $photo->local($page, $folder, $tags));

    // Old copies go.
    $photo->clean(time());
    $this->assertFileExists($file);
    $photo->clean(time() + HeroPhoto::KEEP + 60);
    $this->assertFileDoesNotExist($file);
  }

}
