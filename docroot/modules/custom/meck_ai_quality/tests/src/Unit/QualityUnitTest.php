<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_quality\Unit;

use Drupal\meck_ai_quality\A11yChecker;
use Drupal\meck_ai_quality\Explainer;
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

    // Escaped the way PHP can store it. Empty objects and numbers stay.
    $json = json_encode(['text' => '<a href="https://a.gov/x/y">Año</a>', 'o' => new \stdClass(), 'n' => 1.0, 'l' => []], JSON_HEX_TAG | JSON_HEX_QUOT | JSON_PRESERVE_ZERO_FRACTION);
    $this->assertSame(['{"text":"<a href=\\"https://a.gov/z\\">Año</a>","o":{},"n":1.0,"l":[]}', 1], LinkFixer::replaceIn('component_tree', 'inputs', $json, 'https://a.gov/x/y', 'https://a.gov/z'));
    $this->assertSame(['[Note] <a href="https://a.gov/z">x</a>', 1], LinkFixer::replaceIn('text_long', 'value', '[Note] <a href="https://a.gov/x/y">x</a>', 'https://a.gov/x/y', 'https://a.gov/z'));

    // The same inputs, unpacked.
    [$v, $n] = LinkFixer::replaceInArray(['link' => 'https://a.gov/x/y', 'data' => ['body' => ['value' => '<a href="https://a.gov/x/y">x</a>', 'n' => 3]]], 'https://a.gov/x/y', 'https://a.gov/z');
    $this->assertSame([['link' => 'https://a.gov/z', 'data' => ['body' => ['value' => '<a href="https://a.gov/z">x</a>', 'n' => 3]]], 2], [$v, $n]);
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


  public function testContentChecks(): void {
    $html = '<!DOCTYPE html><html lang="en"><body><main><h1>Page</h1>'
      . '<p style="text-align: justify">Justified paragraph text that goes on for a while.</p>'
      . '<p class="text-align-center">This centered paragraph is long enough to count as body text here.</p>'
      . '<p>• First fake bullet</p><p>• Second fake bullet</p>'
      . '<p>Lines:<br>- one<br>- two<br>- three</p>'
      . '<p><strong>Fees and hours</strong></p><p>Body follows.</p>'
      . '<ul><li>Real</li><li> </li><p>wrong child</p></ul>'
      . '<img src="/a.jpg" alt="IMG_4032.jpg"><img src="/b.jpg" alt="image of a park"><img src="/c.jpg" alt="">'
      . '<a href="https://www.mecknc.gov/some/very/long/page/address">https://www.mecknc.gov/some/very/long/page/address</a>'
      . '<a href="/files/budget.pdf">Budget</a><a href="/files/plan.pdf">Plan (PDF, 2 MB)</a>'
      . '<a href="/a" target="_blank">Parks calendar</a>'
      . '<a href="/x">Apply now</a><a href="/y">Apply now</a>'
      . '<p>PLEASE READ THESE IMPORTANT INSTRUCTIONS</p><p><u>Important</u></p>'
      . '<p>&nbsp;</p><p></p>'
      . '</main></body></html>';
    $rules = array_count_values(array_column((new A11yChecker())->check(PageFetcher::dom($html)), 'rule'));
    foreach (['text-justified', 'text-centered', 'heading-fake', 'list-invalid', 'list-empty-item', 'img-alt-poor', 'link-url-text', 'link-file-type', 'link-new-window', 'link-same-name', 'text-all-caps', 'underline-not-link', 'empty-paragraphs'] as $rule) {
      $this->assertArrayHasKey($rule, $rules, $rule);
    }
    $this->assertSame(2, $rules['list-fake'], 'Separate paragraphs and <br> lines.');
    $this->assertSame(2, $rules['img-alt-poor'], 'alt="" is fine.');
    $this->assertSame(1, $rules['link-file-type'], 'A link that says PDF is fine.');
  }

  public function testPoorAlt(): void {
    $this->assertSame('', A11yChecker::poorAlt('Crews repave Tuckaseegee Road'));
    $this->assertStringContainsString('generic', A11yChecker::poorAlt('Photo'));
    $this->assertStringContainsString('file name', A11yChecker::poorAlt('DSC_0042'));
    $this->assertStringContainsString('file name', A11yChecker::poorAlt('park-shelter-2024'));
    $this->assertStringContainsString('file name', A11yChecker::poorAlt('bocc-powell-elaine'));
    $this->assertSame('', A11yChecker::poorAlt('Townsend-Ingram'));
    $this->assertStringContainsString('too long', A11yChecker::poorAlt(str_repeat('word ', 40)));
  }

  /**
   * Staff with quick-edit links see the content in a "contextual-region".
   */
  public function testContextualRegion(): void {
    $check = static fn(string $class): array => array_column((new A11yChecker())->check(PageFetcher::dom('<html lang="en"><body><main><h1>T</h1><div class="' . $class . '"><a href="/x">Click here</a></div></main></body></html>')), 'rule');
    $this->assertSame(['link-vague'], $check('contextual-region node'));
    $this->assertSame([], $check('contextual'));
  }

  /**
   * A page rendered alone starts with its title as a link to itself.
   */
  public function testOwnTitle(): void {
    $own = '<article><h2 class="x"> <a href="/news/a" rel="bookmark"></a> </h2>';
    $rest = '<h2><a href="/news/b" rel="bookmark"></a></h2><h2></h2></article>';
    $this->assertSame('<article>' . $rest, PageFetcher::withoutOwnTitle($own . $rest, '/news/a'), 'Only its own title goes.');
  }

  /**
   * A05: which of AI's words are shown.
   */
  public function testExplainerWords(): void {
    $problem = ['rule' => 'link-vague', 'evidence' => 'Link text "Click here" does not say where it goes.', 'target' => '<a href="/permits/form-12">Click here</a>'];
    foreach ([
      'Apply for a permit' => 'Apply for a permit',
      '"Form 12: apply for a permit"' => 'Form 12: apply for a permit',
      'Apply by June 30' => '',
      'Read more' => '',
      'www.mecknc.gov' => '',
      '' => '',
    ] as $words => $want) {
      $this->assertSame($want, Explainer::words($words, $problem), $words);
    }
    $this->assertSame('', Explainer::words('Children at a park', ['rule' => 'img-alt-missing', 'evidence' => 'Image with no alt attribute.']), 'AI has not seen the picture.');
  }

}
