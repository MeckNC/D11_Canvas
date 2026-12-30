<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Kernel;

use Drupal\Core\Render\HtmlResponse;
use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_component_base\Controller\SecurityTxtController;
use Drupal\meck_component_base\EventSubscriber\StandardsSubscriber;
use Drupal\meck_component_base\SiteStandards;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * What ScanGov checks on every page (1.8.0).
 */
#[Group('meck_component_base')]
#[RunTestsInSeparateProcesses]
class SiteStandardsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'media', 'image', 'file', 'field', 'meck_colors', 'meck_component_base', 'meck_keys'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('system.site')->set('name', 'Public Health')->save();
  }

  /**
   * The head tags by property, and the JSON-LD.
   */
  protected function head(array $attachments): array {
    $out = [];
    foreach ($attachments['#attached']['html_head'] ?? [] as [$tag]) {
      if ($tag['#tag'] === 'meta') {
        $out[$tag['#attributes']['property']][] = $tag['#attributes']['content'];
      }
      else {
        $out['ld'] = json_decode((string) $tag['#value'], TRUE);
      }
    }
    return $out;
  }

  /**
   * Missing tags are added; tags a page has stay.
   */
  public function testTags(): void {
    $attachments = [];
    SiteStandards::attach($attachments);
    $head = $this->head($attachments);
    $this->assertSame(['Public Health'], $head['og:site_name']);
    $this->assertStringEndsWith('/images/share.png', $head['og:image'][0]);
    $this->assertStringStartsWith('http', $head['og:image'][0]);
    $this->assertSame(['Mecklenburg County, North Carolina logo'], $head['og:image:alt']);
    $this->assertContains('config:system.site', $attachments['#cache']['tags']);
    $this->assertFileExists(DRUPAL_ROOT . '/' . $this->container->get('extension.list.module')->getPath('meck_component_base') . '/images/share.png');

    $own = ['#attached' => ['html_head' => [
      [['#tag' => 'meta', '#attributes' => ['property' => 'og:image', 'content' => 'https://a.example/x.jpg']], 'og_image'],
      [['#tag' => 'meta', '#attributes' => ['property' => 'og:site_name', 'content' => 'Mine']], 'og_site_name'],
    ]]];
    SiteStandards::attach($own);
    $head = $this->head($own);
    $this->assertSame(['https://a.example/x.jpg'], $head['og:image']);
    $this->assertSame(['Mine'], $head['og:site_name']);
    // The logo's description is never put on another picture.
    $this->assertArrayNotHasKey('og:image:alt', $head);
  }

  /**
   * A department is part of the County; the County's own site is not.
   */
  public function testOrganization(): void {
    $health = SiteStandards::organization('Public Health');
    $this->assertSame('GovernmentOrganization', $health['@type']);
    $this->assertSame('https://www.mecknc.gov/', $health['parentOrganization']['url']);
    $this->assertArrayNotHasKey('parentOrganization', SiteStandards::organization('Mecklenburg County'));
    $this->assertArrayNotHasKey('parentOrganization', SiteStandards::organization('Mecklenburg County Government'));
  }

  /**
   * No file without a contact; a valid one with it.
   */
  public function testSecurityTxt(): void {
    $kernel = $this->container->get('http_kernel');
    $get = static fn(): Response => $kernel->handle(Request::create('https://health.mecknc.gov/.well-known/security.txt'));
    $this->assertSame(404, $get()->getStatusCode());
    $this->container->get('meck_keys.store')->set(SecurityTxtController::CONTACT, 'security@example.gov');
    $response = (new SecurityTxtController())->content();
    $this->assertSame(200, $response->getStatusCode());
    $body = (string) $response->getContent();
    $this->assertStringContainsString("Contact: mailto:security@example.gov\n", $body);
    $this->assertMatchesRegularExpression('/^Expires: (\S+)$/m', $body);
    preg_match('/^Expires: (\S+)$/m', $body, $m);
    $this->assertGreaterThan(time() + 86400 * 170, strtotime($m[1]));
    $this->assertLessThan(time() + 86400 * 365, strtotime($m[1]));
    $this->assertStringContainsString('/.well-known/security.txt', $body);
    foreach (['nope', 'http://a.example', "a@b.gov\nX: 1", 'javascript:alert(1)'] as $bad) {
      $this->assertNotNull(SecurityTxtController::validate($bad), $bad);
    }
    $this->assertNull(SecurityTxtController::validate('https://www.mecknc.gov/report'));
    $this->assertArrayHasKey(SecurityTxtController::CONTACT, meck_component_base_meck_keys_info());
  }

  /**
   * The policy: on HTML only, HTTPS only when secure, never replacing one.
   */
  public function testPolicyAndFonts(): void {
    $subscriber = $this->container->get('meck_component_base.standards');
    $run = function (Response $response, string $url) use ($subscriber): Response {
      $subscriber->onResponse(new ResponseEvent($this->container->get('http_kernel'), Request::create($url), HttpKernelInterface::MAIN_REQUEST, $response));
      return $response;
    };
    $font = '<link rel="stylesheet" media="all" href="https://fonts.googleapis.com/css2?family=Lato&amp;display=swap" />';
    $local = '<link rel="stylesheet" media="all" href="/a.css" />';
    $secure = $run(new HtmlResponse('<html><head>' . $font . $local . '</head></html>'), 'https://a.example/');
    $policy = $secure->headers->get('Content-Security-Policy');
    $this->assertStringContainsString("frame-ancestors 'self'", $policy);
    $this->assertStringContainsString('upgrade-insecure-requests', $policy);
    $this->assertStringNotContainsString('script-src', $policy);
    $html = (string) $secure->getContent();
    $this->assertStringContainsString('media="print" onload="this.onload=null;this.media=\'all\'" href="https://fonts.googleapis.com', $html);
    $this->assertStringContainsString('<noscript>' . $font . '</noscript>', $html);
    $this->assertStringContainsString($local, $html);
    $this->assertStringNotContainsString('upgrade-insecure', (string) $run(new HtmlResponse('x'), 'http://localhost/')->headers->get('Content-Security-Policy'));
    $this->assertSame('mine', $run(new HtmlResponse('x', 200, ['Content-Security-Policy' => 'mine']), 'https://a.example/')->headers->get('Content-Security-Policy'));
    $this->assertFalse($run(new Response('{}'), 'https://a.example/')->headers->has('Content-Security-Policy'));
    // The hero photo is announced at the top, once, in its own sizes.
    $page = '<head><meta charset="utf-8" /><title>x</title></head><img src="/a.jpg"><img src="/h.jpg?a=1&amp;b=2" srcset="/h1.jpg 1w, /h2.jpg 2w" sizes="50vw" fetchpriority="high"><img src="/z.jpg" fetchpriority="high">';
    $hero = StandardsSubscriber::hero($page);
    $this->assertStringContainsString('<meta charset="utf-8" />' . "\n" . '<link rel="preload" as="image" href="/h.jpg?a=1&amp;b=2" imagesrcset="/h1.jpg 1w, /h2.jpg 2w" imagesizes="50vw" fetchpriority="high">', $hero);
    $this->assertSame($hero, StandardsSubscriber::hero($hero));
    // Below the viewport, or a phone loads the desktop's photo as well.
    $phone = StandardsSubscriber::hero(str_replace('<title>', '<meta name="viewport" content="width=device-width, initial-scale=1" /><title>', $page));
    $this->assertStringContainsString('initial-scale=1" />' . "\n" . '<link rel="preload" as="image"', $phone);
    $this->assertSame('<img src="/a.jpg">', StandardsSubscriber::hero('<img src="/a.jpg">'));
    $this->assertSame(1, substr_count(StandardsSubscriber::fonts($font . $local), 'media="print"'));
  }

}
