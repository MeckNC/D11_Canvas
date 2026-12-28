<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_editor\Unit;

use Drupal\meck_ai_core\Model;
use Drupal\meck_ai_editor\Assistant;
use Drupal\Tests\UnitTestCase;

/**
 * A01/A07 output checks (protected values, lengths, exact originals).
 *
 * @group meck_ai_editor
 */
final class AssistantUnitTest extends UnitTestCase {

  public function testProtectedValues(): void {
    $v = Assistant::protectedValues('Call 704-336-2000 or email help@mecknc.gov by 5:00 p.m. on June 3, 2026. Fee: $25.50. See https://www.mecknc.gov/x.');
    foreach (['704-336-2000', 'help@mecknc.gov', '5:00', '2026', '$25.50', 'https://www.mecknc.gov/x'] as $want) {
      $this->assertContains($want, $v);
    }
  }

  public function testPlainLanguageFilters(): void {
    $model = $this->createMock(Model::class);
    $model->method('json')->willReturn([
      'suggestions' => [
        ['original' => 'Residents are encouraged to utilize the portal.', 'proposed' => 'Use the portal.', 'reason' => 'plain words'],
        ['original' => 'Call 704-336-2000 for help.', 'proposed' => 'Call 704-336-2001 for help.', 'reason' => 'changed number'],
        ['original' => 'Test text and more.', 'proposed' => 'Replace the placeholder text with real content.', 'reason' => 'advice, not a rewrite'],
        ['original' => 'You should add your name.', 'proposed' => 'Add your name.', 'reason' => 'shorter'],
        ['original' => 'Not in the text at all.', 'proposed' => 'x', 'reason' => 'invented'],
      ],
      'notes' => ['Check the deadline.'],
    ]);
    $r = (new Assistant($model))->plainLanguage('<p>Residents are encouraged to utilize the portal.</p><p>Call 704-336-2000 for help.</p><p>Test text and more.</p><p>You should add your name.</p>');
    $this->assertSame(['Use the portal.', 'Add your name.'], array_column($r['suggestions'], 'proposed'));
    $this->assertSame('Use the portal.', $r['suggestions'][0]['proposed']);
    $this->assertSame(3, $r['dropped']);
    $this->assertSame(['Check the deadline.'], $r['notes']);
  }

  public function testMetadataLengthsAndUnsupportedNumbers(): void {
    $model = $this->createMock(Model::class);
    $model->method('json')->willReturn([
      'titles' => ['Apply for a park shelter', str_repeat('x', 80)],
      'summary' => 'Reserve a shelter for up to 50 people.',
      'description' => 'Reserve a park shelter online.',
    ]);
    $r = (new Assistant($model))->metadata('Shelters', '', '<p>Reserve a shelter for up to 40 people.</p>');
    $this->assertSame([], $r['titles'][0]['flags']);
    $this->assertStringContainsString('over 70', $r['titles'][1]['flags'][0]);
    $this->assertStringContainsString('"50" is not in the page', $r['summary']['flags'][0]);
    $this->assertSame([], $r['description']['flags']);
  }


  public function testSummaryDropsInventedValuesAndBolds(): void {
    $model = $this->createMock(Model::class);
    $model->method('json')->willReturn([
      'bullets' => [
        '- Apply by June 3, 2026.',
        'The fee is $25.50 per permit.',
        'You can get a refund within 90 days.',
        'Call 311 if you have questions.',
      ],
      'notes' => ['The text does not say who reviews appeals.'],
    ]);
    $r = (new Assistant($model))->summary('<p>Applications are due June 3, 2026. The permit fee is $25.50. For questions, call 311.</p>');
    $this->assertSame(['Apply by June 3, 2026.', 'The fee is $25.50 per permit.', 'Call 311 if you have questions.'], $r['bullets']);
    $this->assertSame(1, $r['dropped']);
    $this->assertStringContainsString('<li>Apply by <strong>June 3, 2026</strong>.</li>', $r['html']);
    $this->assertStringContainsString('<strong>$25.50</strong>', $r['html']);
    $this->assertSame(['The text does not say who reviews appeals.'], $r['notes']);
  }

  public function testBoldEscapes(): void {
    $this->assertSame('Open <strong>9 a.m.</strong> to 5 &lt;b&gt;', Assistant::boldKeyValues('Open 9 a.m. to 5 <b>'));
  }


  public function testRewriteChecks(): void {
    $source = '<p>Residents are encouraged to apply by June 3, 2026. Call 704-336-2000 or see <a href="https://www.mecknc.gov/permits">permits</a>.</p>';
    $ok = Assistant::checkRewrite($source, '<p onclick="x()">Apply by June 3, 2026. Call 704-336-2000 or see <a href="https://www.mecknc.gov/permits">permits</a>.</p><script>bad()</script>');
    $this->assertSame('', $ok['error']);
    $this->assertStringNotContainsString('onclick', $ok['html']);
    $this->assertStringNotContainsString('<script', $ok['html']);
    $changed = Assistant::checkRewrite($source, '<p>Apply by June 4, 2026. Call 704-336-2000 or see <a href="https://www.mecknc.gov/permits">permits</a>.</p>');
    $this->assertNotSame('', $changed['error']);
    $this->assertSame('', $changed['html']);
    $link = Assistant::checkRewrite('<p>Apply soon.</p>', '<p>Apply soon at <a href="https://example.com">this site</a>.</p>');
    $this->assertNotSame('', $link['error']);
    // Links to pages on this site, and notes for missing facts, are kept.
    $source2 = '<p>See <a href="/Services/Public-Records-Requests" data-entity-uuid="abc">requests</a>. [Add details about records.]</p>';
    $kept = Assistant::checkRewrite($source2, '<p>Read <a href="/Services/Public-Records-Requests">requests</a>. [Add details about records.]</p>');
    $this->assertSame('<p>Read <a href="/Services/Public-Records-Requests" data-entity-uuid="abc">requests</a>. [Add details about records.]</p>', $kept['html']);
    $this->assertStringContainsString('left out a link', Assistant::checkRewrite($source2, '<p>Read requests. [Add details about records.]</p>')['error']);
    $this->assertStringContainsString('[Add details about records.]', Assistant::checkRewrite($source2, '<p>Read <a href="/Services/Public-Records-Requests">requests</a>.</p>')['error']);
    // A suggestion that changes nothing is not offered; a new shape is.
    $this->assertStringContainsString('already reads well', Assistant::checkRewrite($source2, "<p>See&nbsp;<a href=\"/Services/Public-Records-Requests\">requests</a>.  [Add details about records.] </p>\n")['error']);
    $this->assertSame('', Assistant::checkRewrite('<p>Bring your ID.</p>', '<ul><li>Bring your ID.</li></ul>')['error']);
    // One sentence selected inside a paragraph stays inside it.
    $this->assertStringContainsString('already reads well', Assistant::checkRewrite('Ask for records.', '<p>Ask for records.</p>')['error']);
    $this->assertSame('Request <strong>records</strong>.', Assistant::checkRewrite('Ask for records.', '<p>Request <strong>records</strong>.</p>')['html']);
    $this->assertSame('<p>One.</p><p>Two.</p>', Assistant::checkRewrite('One and two.', '<p>One.</p><p>Two.</p>')['html']);
    $empty = Assistant::checkRewrite($source, '   ');
    $this->assertNotSame('', $empty['error']);
  }

}
