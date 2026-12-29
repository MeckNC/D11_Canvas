<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_publish_checks\Unit;

use Drupal\meck_ai_quality\LinkChecker;
use Drupal\meck_publish_checks\CodeFixes;
use Drupal\meck_publish_checks\Editor;
use Drupal\meck_publish_checks\Fingerprint;
use Drupal\meck_publish_checks\Photos;
use Drupal\meck_publish_checks\Rules;
use Drupal\Tests\UnitTestCase;

/**
 * Fixes by code, and which AI changes are let through.
 *
 * @group meck_publish_checks
 */
final class FixesTest extends UnitTestCase {

  /**
   * @dataProvider htmlProvider
   */
  public function testHtml(string $html, string $expected, array $levels = []): void {
    $this->assertSame($expected, CodeFixes::html($html, static fn(): bool => TRUE, $levels)[0]);
  }

  public static function htmlProvider(): array {
    $long = 'This paragraph is long enough to be body text on the page.';
    return [
      'typed bullets' => ['<p>Bring:</p><p>• An ID</p><p>• A <a href="/x">form</a></p><p>Thanks.</p>', '<p>Bring:</p><ul><li>An ID</li><li>A <a href="/x">form</a></li></ul><p>Thanks.</p>'],
      'typed numbers' => ['<p>1. Call</p><p>2. Pay</p>', '<ol><li>Call</li><li>Pay</li></ol>'],
      'numbers that go on' => ['<p>3. Call</p><p>4. Pay</p>', '<ol start="3"><li>Call</li><li>Pay</li></ol>'],
      'numbers in bold' => ['<p><strong>1. Keeping Cool: </strong>With heat.</p><p><strong>2. Homes:</strong> Help.</p>', '<ol><li><strong>Keeping Cool: </strong>With heat.</li><li><strong>Homes:</strong> Help.</li></ol>'],
      'only the number in bold' => ['<p><strong>1.</strong> Call</p><p><strong>2.</strong> Pay</p>', '<ol><li>Call</li><li>Pay</li></ol>'],
      'letters' => ['<p>a. Call</p><p>b. Pay</p>', '<ol type="a"><li>Call</li><li>Pay</li></ol>'],
      'text around a list' => ['<p class="x">Hello.</p><p>- One</p><p>- Two</p><p>Bye.</p>', '<p class="x">Hello.</p><ul><li>One</li><li>Two</li></ul><p>Bye.</p>'],
      'lines in a paragraph' => ['<p class="x">6. Safe sleep:<br>• <strong>A</strong>lone<br />• Back<br>Call us.</p>', '<p class="x">6. Safe sleep:</p><ul><li><strong>A</strong>lone</li><li>Back</li></ul><p class="x">Call us.</p>'],
      'a tag over two lines' => ['<p><strong>• A<br>• B<br>• C</strong></p>', '<p><strong>• A<br>• B<br>• C</strong></p>'],
      'an address' => ['<p>600 E. Fourth St.<br>Charlotte, NC 28202</p>', '<p>600 E. Fourth St.<br>Charlotte, NC 28202</p>'],
      'numbers that mean something' => ['<p>4. Call</p><p>7. Pay</p>', '<p>4. Call</p><p>7. Pay</p>'],
      'a dash inside a sentence' => ['<p>One - two</p><p>Three - four</p>', '<p>One - two</p><p>Three - four</p>'],
      'centered body text' => ['<p class="text-align-center lead">' . $long . '</p>', '<p class="lead">' . $long . '</p>'],
      'centered, only class' => ['<p class="text-align-center">' . $long . '</p>', '<p>' . $long . '</p>'],
      'centered by style' => ['<p style="text-align: center;">' . $long . '</p>', '<p>' . $long . '</p>'],
      'short centered caption stays' => ['<p class="text-align-center">Fig. 1</p>', '<p class="text-align-center">Fig. 1</p>'],
      'bold heading' => ['<p><strong>What to bring</strong></p><p>An ID.</p>', '<h3>What to bring</h3><p>An ID.</p>', ['What to bring' => 3]],
      'bold sentence stays' => ['<p><strong>Call us first.</strong></p><p>An ID.</p>', '<p><strong>Call us first.</strong></p><p>An ID.</p>'],
      'skipped level' => ['<h2>Fees</h2><h4 id="a">Adults</h4>', '<h2>Fees</h2><h3 id="a">Adults</h3>', ['Fees' => 2, 'Adults' => 3]],
      'empty things' => ['<h2>&nbsp;</h2><p>A</p><p>&nbsp;</p><p></p><ul><li>B</li><li> </li></ul>', '<p>A</p><ul><li>B</li></ul>'],
      'picture without a file' => ['<p>A</p><p><img data-align="left"></p><p>B <img src=""> C</p><p><img src="/x.png" alt="X"></p>', '<p>A</p><p>B  C</p><p><img src="/x.png" alt="X"></p>'],
      'one empty paragraph stays' => ['<p>A</p><p>&nbsp;</p><p>B</p>', '<p>A</p><p>&nbsp;</p><p>B</p>'],
      'file link' => ['<a href="/a.pdf">Fee schedule</a> and <a href="/b.pdf">the PDF</a>, <a href="/c.docx">Form</a> (Word)', '<a href="/a.pdf">Fee schedule (PDF)</a> and <a href="/b.pdf">the PDF</a>, <a href="/c.docx">Form</a> (Word)'],
      'table' => ['<table><tbody><tr><td>Permit</td><td>Fee</td></tr><tr><td>Deck</td><td>$50</td></tr></tbody></table>', '<table><tbody><tr><th scope="col">Permit</th><th scope="col">Fee</th></tr><tr><td>Deck</td><td>$50</td></tr></tbody></table>'],
      'table without labels stays' => ['<table><tr><td>1</td><td>2</td></tr><tr><td>3</td><td>4</td></tr></table>', '<table><tr><td>1</td><td>2</td></tr><tr><td>3</td><td>4</td></tr></table>'],
    ];
  }

  /**
   * @dataProvider apProvider
   */
  public function testAp(string $text, string $expected): void {
    $this->assertSame($expected, CodeFixes::ap($text, static fn(): bool => TRUE)[0]);
    $this->assertSame([], CodeFixes::ap($expected, static fn(): bool => TRUE)[1], 'Right text is left alone.');
  }

  public static function apProvider(): array {
    return [
      ['Open 9:00 AM to 5:30PM.', 'Open 9 a.m. to 5:30 p.m.'],
      ['Doors open at 9am. Bring ID.', 'Doors open at 9 a.m. Bring ID.'],
      ['Closed from 12:00 PM.', 'Closed from noon.'],
      ['Due October 6th, 2026, or Dec 1.', 'Due Oct. 6, 2026, or Dec. 1.'],
      ['Due March 1st and Sept 5', 'Due March 1 and Sept. 5'],
      ['In October 2026 it costs $5.00.', 'In October 2026 it costs $5.'],
      ['<a href="/October 6th/9:00 AM">See</a> $5.25 at 10:15 a.m.', '<a href="/October 6th/9:00 AM">See</a> $5.25 at 10:15 a.m.'],
      ['I am here. Section 4.10 amends 2:00.', 'I am here. Section 4.10 amends 2:00.'],
    ];
  }

  public function testDeclinedFixIsNotMadeAgain(): void {
    [$html, $fixes] = CodeFixes::html('<p>• A</p><p>• B</p>', static fn(): bool => FALSE);
    $this->assertSame('<p>• A</p><p>• B</p>', $html);
    $this->assertSame([], $fixes);
  }

  /**
   * @dataProvider changeProvider
   */
  public function testChanges(?string $expected, string $text, string $original, string $proposed, string $kind = 'plain'): void {
    [$masked, $tags] = Editor::mask($text, $text !== strip_tags($text));
    $made = Editor::apply($masked, $original, $proposed, $kind, $text !== strip_tags($text));
    $this->assertSame($expected, $made ? Editor::unmask($made[0], $tags) : NULL);
  }

  public static function changeProvider(): array {
    return [
      'spelling' => ['<p>You can receive help.</p>', '<p>You can recieve help.</p>', 'recieve', 'receive', 'spelling'],
      'around a link' => ['<p>To apply, <a href="/x" class="y">fill in the form</a>.</p>', '<p>In order to apply, <a href="/x" class="y">fill in the form</a>.</p>', 'In order to apply, <a-1>', 'To apply, <a-1>'],
      'a link is lost' => [NULL, '<p>Please <a href="/x">apply</a>.</p>', 'Please <a-1>apply</a>', 'Please apply'],
      'number changed' => [NULL, '<p>It takes 10 days.</p>', 'It takes 10 days', 'It takes 14 days'],
      'number as a word' => ['<p>It takes five days.</p>', '<p>It takes 5 days.</p>', '5 days', 'five days', 'ap'],
      'not is lost' => [NULL, 'You may not park here.', 'You may not park here', 'You may park here', 'grammar'],
      'must becomes may' => [NULL, 'You must register first.', 'You must register first', 'You register first'],
      'deadline is lost' => [NULL, 'Apply by Friday at noon.', 'Apply by Friday', 'Apply Friday'],
      'name is lost' => [NULL, 'Residents ask Park and Recreation staff for help.', 'ask Park and Recreation staff', 'ask staff'],
      'inside a quote' => [NULL, "He said, \u{201C}we was happy to help.\u{201D}", 'we was happy', 'we were happy', 'grammar'],
      'after a quote' => ["\u{201C}Yes,\u{201D} he said. They were happy.", "\u{201C}Yes,\u{201D} he said. They was happy.", 'They was', 'They were', 'grammar'],
      'advice' => [NULL, 'Text here now.', 'Text here now', 'Replace this with a real sentence'],
      'part of a word' => [NULL, 'The catalog is here.', 'cat', 'dog', 'spelling'],
      'not in the text' => [NULL, 'The catalog is here.', 'The cataloge', 'The catalog', 'spelling'],
      'ampersand' => ['<p>Parks &amp; pools are open.</p>', '<p>Parks &amp; pools is open.</p>', 'pools is open', 'pools are open', 'grammar'],
      'nbsp' => ["<p>It costs less to apply.</p>", "<p>It costs less in&nbsp;order to apply.</p>", 'less in order to apply', 'less to apply'],
    ];
  }

  /**
   * @dataProvider passageProvider
   */
  public function testPassage(string $html, string $expected): void {
    [$start, $length] = Editor::passage($html, (int) strpos($html, '<a'), strlen('<a href="/x">X</a>'));
    $this->assertSame($expected, substr($html, $start, $length));
  }

  public static function passageProvider(): array {
    $a = '<a href="/x">X</a>';
    return [
      ["<p>One. $a for more. Two.</p>", "$a for more."],
      ["<p>Come at 9 a.m. $a for more.</p><p>Two.</p>", "Come at 9 a.m. $a for more."],
      ["<p>It starts Oct. 6.&nbsp;See $a!</p>", "See $a!"],
      ["<ul><li>One</li><li>Get it $a</li></ul>", "Get it $a"],
      ["<p>Ask Dr. Lee or see $a, or call. Bye.</p>", "Ask Dr. Lee or see $a, or call."],
    ];
  }

  public function testRewrite(): void {
    $this->assertSame('For more, visit the <a-1>Parks Department</a>.', Editor::rewrite('<a-1>Parks Department</a> for more.', 'For more, visit the <a-1>Parks Department</a>.'));
    $this->assertNull(Editor::rewrite('<a-1>Parks</a> for more.', 'For more, visit Parks.'), 'The link is lost.');
    $this->assertNull(Editor::rewrite('<a-1>Parks</a> for more.', 'For more, <a-1>click here</a>.'));
    $this->assertNull(Editor::rewrite('Pay $5 at <a-1>Parks</a> for more.', 'For more, pay $6 at <a-1>Parks</a>.'));
    $this->assertNull(Editor::rewrite('<a-1>Parks</a> have more.', '<a-1>Parks</a> have more.'));
  }

  public function testShorterAlt(): void {
    $this->assertSame('Mike Bryant in a suit and pink tie.', Photos::shorter('Photo of Mike Bryant in a suit and pink tie.'));
    $this->assertSame('Red barn', Photos::shorter('An image of a red barn'));
    $this->assertSame('', Photos::shorter('A red barn'));
    $this->assertSame('', Photos::shorter('Photo of IMG_1234.jpg'));
  }

  public function testApps(): void {
    $this->assertTrue(LinkChecker::looksLikeApp('<html><head><title>Vital Records</title></head><body><noscript>You need to enable JavaScript to run this app.</noscript><div id="root"></div></body></html>'));
    $this->assertFalse(LinkChecker::looksLikeApp('<html><body><div id="main"><h1>Page not found</h1><p>The page you are looking for is not here. Try the search or the home page.</p></div></body></html>'));
    $this->assertFalse(LinkChecker::looksLikeApp('<html><body>Not Found</body></html>'));
  }

  public function testFingerprint(): void {
    $this->assertSame(Fingerprint::clean(['value' => '<p>A&nbsp;b</p> <p>c</p>', 'format' => 'x', 'n' => 1, 'z' => NULL]), Fingerprint::clean(['format' => 'x', 'value' => "<p>A\u{00A0}b</p>\n<p>c</p>", 'n' => '1', 'q' => '']));
    $this->assertSame(Fingerprint::clean(['inputs' => '{"b":1,"a":"x"}', 'component_version' => 'a1']), Fingerprint::clean(['inputs' => ['a' => 'x', 'b' => 1], 'component_version' => 'b2']));
    $this->assertNotSame(Fingerprint::clean('five'), Fingerprint::clean('six'));
    $this->assertNotSame(Fingerprint::clean(['a', 'b']), Fingerprint::clean(['b', 'a']), 'The order counts.');
  }

  /**
   * A link to a page does not ask people to call or to apply.
   */
  public function testRewriteKeepsWhatTheLinkDoes(): void {
    $this->assertNull(Editor::rewrite('<a-1>Public Information</a> for more.', 'For more information, contact <a-1>Public Information</a>.'));
    $this->assertSame('For more, visit <a-1>Public Information</a>.', Editor::rewrite('<a-1>Public Information</a> for more.', 'For more, visit <a-1>Public Information</a>.'));
    $this->assertSame('To apply, see <a-1>Permits</a>.', Editor::rewrite('Apply: <a-1>Permits</a>.', 'To apply, see <a-1>Permits</a>.'));
  }

  /**
   * Every text of the County templates and patterns is known as a sample.
   */
  public function testTemplateText(): void {
    $this->assertSame(['Replace this with one or two sentences that say what this page is for and who it helps.'], Rules::samples('<p>Replace this with one or two sentences that say what this page is for and who it helps.</p><p>Bring an ID.</p>'));
    $this->assertSame([], Rules::samples('<h2>Services</h2><p>Your section heading comes first. Replace this form every year.</p>'));
    $source = '';
    foreach (['PatternBuilder', 'PageTemplates'] as $class) {
      $source .= file_get_contents(dirname(__DIR__, 4) . "/meck_canvas/src/$class.php");
    }
    preg_match_all("~->text\\('(<p>.+?</p>)'\\)|INTRO = '(<p>.+?</p>)'|'text' => '([A-Z][^']+)'~u", $source, $m, PREG_SET_ORDER);
    $this->assertGreaterThan(8, count($m));
    foreach ($m as $found) {
      $text = end($found);
      $this->assertTrue($text === 'Learn more' || Rules::samples($text) !== [], $text);
    }
  }

  /**
   * Easier words may stand for office phrases, but the meaning stays.
   */
  public function testEasierWords(): void {
    $same = [
      ['Residents may communicate with the department prior to the submission of an application.', 'You may contact the department before you apply.'],
      ['Organizations anticipating attendance in excess of 50 individuals must obtain authorization not less than 10 business days in advance of the event.', 'If you expect more than 50 people, you must get approval at least 10 business days before the event.'],
      ['Applications must be received no later than 5 p.m. Friday.', 'We must get your application by 5 p.m. Friday.'],
      ['Pets are permitted to enter.', 'Pets may enter.'],
    ];
    foreach ($same as [$old, $new]) {
      $this->assertSame($new, Editor::rewrite($old, $new, FALSE), $new);
    }
    $other = [
      ['Applications must be received no later than 5 p.m. Friday.', 'We must get your application after 5 p.m. Friday.'],
      ['Applications must be received no later than 5 p.m. Friday.', 'Send your application by 5 p.m. Friday.'],
      ['You must apply at least 10 days before the event.', 'You must apply up to 10 days before the event.'],
      ['Dogs are not permitted to enter.', 'Dogs may enter.'],
      ['Bring at least 2 forms.', 'Bring at most 2 forms.'],
    ];
    foreach ($other as [$old, $new]) {
      $this->assertNull(Editor::rewrite($old, $new, FALSE), $new);
    }
  }

}
