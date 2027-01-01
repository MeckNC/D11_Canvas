<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../../../../../../../scripts/lib/MeckImportRules.php';

/**
 * What comes over from the live sites, and where links to the rest go.
 */
#[Group('meck_canvas')]
final class ImportRulesTest extends UnitTestCase {

  /**
   * News and events from July 1, 2026, on, in Eastern time.
   */
  public function testDates(): void {
    $news = static fn(?string $d, string $created = '2020-01-01T00:00:00+00:00'): bool => \MeckImportRules::keepNews(['field_published_date' => $d, 'created' => $created]);
    $this->assertTrue($news('2026-07-01'));
    $this->assertFalse($news('2026-06-30'));
    $this->assertTrue($news('2026-07-01T04:00:00+00:00'));
    $this->assertFalse($news('2026-07-01T03:59:00+00:00'));
    $this->assertFalse($news('2026-07-01T03:59:00'));
    $this->assertTrue($news(NULL, '2026-08-01T00:00:00+00:00'));
    $this->assertFalse($news(NULL));

    $event = static fn(array ...$d): bool => \MeckImportRules::keepEvent(['field_event_datetime' => $d]);
    $this->assertTrue($event(['value' => '2026-06-01T12:00:00+00:00', 'end_value' => '2026-07-15T12:00:00+00:00']));
    $this->assertTrue($event(['value' => 1700000000, 'end_value' => 1700000000], ['value' => 1790000000, 'end_value' => 1790000000]));
    $this->assertFalse($event(['value' => '2026-06-30T12:00:00+00:00', 'end_value' => '2026-06-30T14:00:00+00:00']));
    $this->assertFalse($event());
  }

  /**
   * Subscribe everywhere, policies on www, nothing else.
   */
  public function testGlobalPages(): void {
    $this->assertTrue(\MeckImportRules::keepGlobal('/Subscribe', 'https://health.mecknc.gov'));
    $this->assertTrue(\MeckImportRules::keepGlobal('/Subscribe', 'https://www.mecknc.gov'));
    $this->assertTrue(\MeckImportRules::keepGlobal('/Policies/Web-Accessibility-Statement', 'https://www.mecknc.gov'));
    $this->assertFalse(\MeckImportRules::keepGlobal('/Policies/Web-Accessibility-Statement', 'https://health.mecknc.gov'));
    $this->assertFalse(\MeckImportRules::keepGlobal('/404', 'https://www.mecknc.gov'));
    $this->assertFalse(\MeckImportRules::keepGlobal('/test-global-content', 'https://hub.mecknc.gov'));
  }

  /**
   * Links get the new address; every other link stays as written.
   */
  public function testLinks(): void {
    $rules = new \MeckImportRules();
    $rules->retire('news.mecknc.gov', '/old-story', 'news');
    $rules->retire('parkandrec.mecknc.gov', '/event/old-hike', 'event');
    $health = 'health.mecknc.gov';
    $privacy = 'https://www.mecknc.gov/Policies/Privacy-and-Legal-Notices';
    foreach ([
      '/Policies/Privacy-and-Legal-Notices' => $privacy,
      'internal:/policies/privacy-and-legal-notices/' => $privacy,
      'https://aq.mecknc.gov/Policies/Privacy-and-Legal-Notices#cookies' => $privacy . '#cookies',
      'http://news.mecknc.gov/Old-Story?x=1' => 'https://news.mecknc.gov',
      'https://parks.mecknc.gov/event/old-hike' => 'https://calendar.mecknc.gov',
    ] as $from => $to) {
      $this->assertSame($to, $rules->href($from, $health));
    }
    foreach ([$privacy, '/old-story', 'https://news.mecknc.gov/old-story-2', 'https://example.com/old-story', 'mailto:a@mecknc.gov', '#top', '', '/service/x', 'https://notmecknc.gov/Policies/Privacy-and-Legal-Notices'] as $same) {
      $this->assertSame($same, $rules->href($same, $health));
    }
    $this->assertSame('/Policies/Privacy-and-Legal-Notices', $rules->href('/Policies/Privacy-and-Legal-Notices', 'www.mecknc.gov'));

    $html = '<p>/old-story <a class="b" href="https://news.mecknc.gov/old-story">Story</a> <a href="/a?b=1&amp;c=2">Keep</a></p>';
    $this->assertSame(str_replace('https://news.mecknc.gov/old-story', 'https://news.mecknc.gov', $html), $rules->text($html, $health));
    $this->assertSame('Read /Policies/Privacy-and-Legal-Notices', $rules->text('Read /Policies/Privacy-and-Legal-Notices', $health));
  }

}
