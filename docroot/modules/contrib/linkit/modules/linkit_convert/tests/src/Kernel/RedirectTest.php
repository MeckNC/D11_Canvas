<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\Core\Language\LanguageInterface;
use Drupal\linkit_convert\Hook\LinkitConvertHooks;
use Drupal\redirect\Entity\Redirect;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the conversion of links to redirects of the Redirect module.
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class RedirectTest extends LinkConvertKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['link', 'views', 'redirect'];

  /**
   * {@inheritdoc}
   */
  protected function installAdditionalSchemas(): void {
    $this->installEntitySchema('redirect');
    // The default of the Redirect module. The services that use the
    // repository were already created when the text formats were saved, so
    // they are created again.
    $this->config('redirect.settings')->set('passthrough_querystring', TRUE)->save();
    $serviceIds = [
      'redirect.repository',
      'linkit_convert.link_resolver',
      'linkit_convert.link_converter',
      LinkitConvertHooks::class,
    ];
    foreach ($serviceIds as $serviceId) {
      $this->container->set($serviceId, NULL);
    }
  }

  /**
   * Creates a redirect.
   */
  protected function createRedirect(string $source, string $uri, string $langcode = LanguageInterface::LANGCODE_NOT_SPECIFIED): void {
    $redirect = Redirect::create([
      'redirect_redirect' => $uri,
      'language' => $langcode,
      'status_code' => 301,
    ]);
    $redirect->setSource($source);
    $redirect->save();
  }

  /**
   * Tests that links to redirects are converted into links to the target.
   */
  public function testRedirects(): void {
    $id = $this->target->id();
    $aliasedId = $this->aliasedTarget->id();
    $this->createRedirect('old-page', 'internal:/node/' . $id);
    $this->createRedirect('old-alias', 'internal:/about-us');
    $this->createRedirect('old-entity', 'entity:node/' . $aliasedId);
    $this->createRedirect('chained', 'internal:/old-page');
    $this->createRedirect('external', 'https://example.org/node/' . $id);
    $this->createRedirect('no-entity', 'internal:/user/login');
    $this->createRedirect('missing-entity', 'entity:node/999');
    $this->createRedirect('front', 'internal:/');
    $this->createRedirect('loop-a', 'internal:/loop-b');
    $this->createRedirect('loop-b', 'internal:/loop-a');
    $this->createRedirect('german', 'internal:/node/' . $id, 'de');

    $attributes = $this->linkitAttributes('node', $this->target->uuid());
    $aliasedAttributes = $this->linkitAttributes('node', $this->aliasedTarget->uuid());
    $cases = [
      'internal path' => ['/old-page', "/node/$id", $attributes],
      'URL alias' => ['/old-alias', "/node/$aliasedId", $aliasedAttributes],
      'entity' => ['/old-entity', "/node/$aliasedId", $aliasedAttributes],
      'chained redirects' => ['/chained', "/node/$id", $attributes],
      'absolute URL' => ['http://localhost/old-page', "/node/$id", $attributes],
      'trailing slash' => ['/old-page/', "/node/$id", $attributes],
      'query and fragment' => ['/old-page?page=2#top', "/node/$id?page=2#top", $attributes],
      'external target' => ['/external', NULL, NULL],
      'target without entity' => ['/no-entity', NULL, NULL],
      'missing target entity' => ['/missing-entity', NULL, NULL],
      'front page' => ['/front', NULL, NULL],
      'redirect loop' => ['/loop-a', NULL, NULL],
      'other language' => ['/german', NULL, NULL],
      'no redirect' => ['/old-page-2', NULL, NULL],
    ];
    foreach ($cases as $label => [$href, $newHref, $expectedAttributes]) {
      $text = '<a href="' . $href . '">Link</a>';
      $result = $this->converter->convertText($text, 'en', ['redirects' => TRUE]);
      if ($newHref) {
        $this->assertSame('<a href="' . $newHref . '" ' . $expectedAttributes . '>Link</a>', $result['text'], $label);
        $this->assertSame($href, $result['links'][0]['href'], $label);
        $this->assertSame($newHref, $result['links'][0]['new_href'], $label);
      }
      else {
        $this->assertSame($text, $result['text'], $label);
      }

      // Without the option, redirects are not followed.
      $this->assertSame($text, $this->converter->convertText($text, 'en')['text'], $label);
    }

    // Redirects of the language of the text are followed.
    $result = $this->converter->convertText('<a href="/german">Link</a>', 'de', ['redirects' => TRUE]);
    $this->assertSame('<a href="/node/' . $id . '" ' . $attributes . '>Link</a>', $result['text']);

    // A redirect takes precedence over an existing path, because visitors are
    // redirected.
    $this->createRedirect('node/' . $aliasedId, 'internal:/node/' . $id);
    $result = $this->converter->convertText('<a href="/node/' . $aliasedId . '">Link</a>', 'en', ['redirects' => TRUE]);
    $this->assertSame('<a href="/node/' . $id . '" ' . $attributes . '>Link</a>', $result['text']);
  }

  /**
   * Tests several links to the same redirect.
   *
   * Up to Redirect 8.x-1.13, the repository can report a loop when it finds
   * the same redirect again, see https://www.drupal.org/node/3587786.
   */
  public function testRepeatedRedirect(): void {
    $id = $this->target->id();
    $this->createRedirect('old-page', 'internal:/node/' . $id);
    $text = '<a href="/old-page">One</a> <a href="/old-page">Two</a>';
    $result = $this->converter->convertText($text, 'en', ['redirects' => TRUE]);
    $this->assertCount(2, $result['links']);
    // Other links that find the same redirect, and links after a loop.
    $this->createRedirect('loop-a', 'internal:/loop-b');
    $this->createRedirect('loop-b', 'internal:/loop-a');
    $result = $this->converter->convertText('<a href="/old-page?page=1">One</a> <a href="/loop-a">Loop</a> <a href="/old-page/">Two</a> <a href="/old-page?page=2">Three</a>', 'en', ['redirects' => TRUE]);
    $this->assertSame(['/old-page?page=1', '/old-page/', '/old-page?page=2'], array_column($result['links'], 'href'));

    $node = $this->createPage($text);
    $other = $this->createPage('<a href="/old-page">Three</a>');
    $rows = $this->converter->convertEntities('node', [$node->id(), $other->id()], ['body'], ['linkit_html'], ['redirects' => TRUE]);
    $this->assertCount(3, $rows);
    foreach ($rows as $row) {
      $this->assertSame('/old-page', $row['href']);
      $this->assertSame('/node/' . $id, $row['new_href']);
      $this->assertSame('node:' . $id, $row['target']);
    }
    $this->assertSame('<a href="/node/' . $id . '" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>Three</a>', $this->reloadNode($other)->get('body')->value);
  }

  /**
   * Tests the redirect setting of the conversion on save.
   */
  public function testConvertOnSave(): void {
    $id = $this->target->id();
    $this->createRedirect('old-page', 'internal:/node/' . $id);
    $this->setConvertOnSave(TRUE);

    $node = $this->createPage('<a href="/old-page">Link</a>');
    $this->assertSame('<a href="/old-page">Link</a>', $this->reloadNode($node)->get('body')->value);

    $this->config('linkit_convert.settings')->set('redirects', TRUE)->save();
    $node = $this->createPage('<a href="/old-page">Link</a>');
    $this->assertSame('<a href="/node/' . $id . '" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>Link</a>', $this->reloadNode($node)->get('body')->value);

    $this->assertTrue($this->converter->getIntegrations()['redirect']['installed']);
  }

}
