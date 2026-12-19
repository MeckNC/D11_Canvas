<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Unit;

use Drupal\meck_ai_quality\A11yChecker;
use Drupal\meck_ai_quality\LinkChecker;
use Drupal\meck_ai_quality\LinkFixer;
use Drupal\meck_ai_quality\PageFetcher;
use Drupal\Tests\UnitTestCase;

/**
 * Link replacement, same-site rule and accessibility checks.
 *
 * @group meck_ai_quality
 */
final class QualityUnitTest extends UnitTestCase {

  public function testReplaceIn(): void {
    [$v, $n] = LinkFixer::replaceIn('text_long', 'value', '<p><a href="https://old.example.com/a">A</a> https://old.example.com/a</p>', 'https://old.example.com/a', 'https://new.example.com/b');
    $this->assertSame('<p><a href="https://new.example.com/b">A</a> https://old.example.com/a</p>', $v, 'Only the href changes, not text that mentions the URL.');
    $this->assertSame(1, $n);

    [$v, $n] = LinkFixer::replaceIn('link', 'uri', 'internal:/old-page', '/old-page', '/new-page');
    $this->assertSame(['internal:/new-page', 1], [$v, $n]);

    $json = json_encode(['link' => 'https://a.gov/x/y', 'text' => '<a href="https://a.gov/x/y">x</a>']);
    [$v, $n] = LinkFixer::replaceIn('component_tree', 'inputs', $json, 'https://a.gov/x/y', 'https://a.gov/z');
    $data = json_decode($v, TRUE);
    $this->assertSame('https://a.gov/z', $data['link']);
    $this->assertSame('<a href="https://a.gov/z">x</a>', $data['text']);
    $this->assertSame(2, $n);
  }

  public function testSameSite(): void {
    $this->assertTrue(LinkChecker::sameSite('http://example.com/a', 'https://www.example.com/b'));
    $this->assertTrue(LinkChecker::sameSite('https://parkandrec.mecknc.gov/x', 'https://www.mecknc.gov/y'));
    $this->assertFalse(LinkChecker::sameSite('https://example.com/a', 'https://parked-domain.net/'));
    $this->assertFalse(LinkChecker::checkable('mailto:a@b.c'));
    $this->assertFalse(LinkChecker::checkable('#main'));
    $this->assertTrue(LinkChecker::checkable('/services'));
  }

  public function testA11yChecks(): void {
    $html = '<!DOCTYPE html><html><body><main>'
      . '<h1>Title</h1><h3>Skipped</h3><h1>Second</h1>'
      . '<img src="/a.jpg"><img src="/b.jpg" alt="">'
      . '<a href="/x"></a><a href="/y">Click here</a><a href="/z"><img src="/c.jpg" alt="Parks map"></a>'
      . '<button></button><button aria-label="Close">×</button>'
      . '<table><tr><td>1</td></tr></table><iframe src="https://video"></iframe>'
      . '<input type="text" name="q"><label for="e">Email</label><input id="e" type="email">'
      . '<div class="meck-a11y"><img src="/ignored.jpg"></div>'
      . '</main></body></html>';
    $rules = array_column((new A11yChecker())->check(PageFetcher::dom($html)), 'rule');
    sort($rules);
    $this->assertSame([
      'button-name', 'form-label', 'frame-title', 'heading-order', 'html-lang', 'img-alt-missing', 'link-name', 'link-vague', 'page-h1-multiple', 'table-headers',
    ], $rules);
  }

}
