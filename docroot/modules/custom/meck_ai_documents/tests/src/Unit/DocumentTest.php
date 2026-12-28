<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_documents\Unit;

use Drupal\meck_ai_documents\Converter;
use Drupal\meck_ai_documents\Dam;
use Drupal\meck_ai_documents\DocumentRules;
use Drupal\meck_ai_documents\Pdf;
use Drupal\meck_ai_documents\Scans;
use Drupal\meck_ai_documents\Sections;
use Drupal\meck_ai_documents\Samples;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Reading PDFs, the rules, and the check on what AI marks up.
 */
#[Group('meck_ai_documents')]
final class DocumentTest extends UnitTestCase {

  public static function fixture(string $name): string {
    return (string) file_get_contents(dirname(__DIR__, 2) . "/fixtures/$name.pdf");
  }

  public function testReader(): void {
    $pdf = new Pdf(self::fixture('tagged'));
    $this->assertSame(2, $pdf->pageCount());
    $this->assertStringContainsString("The application fee is $75. Call 980-314-1000 by Oct. 6,\n2026.", $pdf->text(0));
    $this->assertStringContainsString('1 to 5 acres $1,250.50', $pdf->text(0));
    $this->assertStringContainsString('Español: solicitud de crédito, año 2026.', $pdf->text(1));
    // The browser's own header and footer are marked as decoration.
    $this->assertStringNotContainsString('g.html', $pdf->text(0));
    $facts = $pdf->facts();
    $this->assertSame(['Stormwater fee credit guide', 'en', TRUE, 1], [$facts['title'], $facts['lang'], $facts['tagged'], $facts['figures_no_alt']]);
    $this->assertSame(['state' => 'trouble', 'problems' => ['One picture has no description (alt text).'], 'grade' => 'D'], DocumentRules::check($facts));

    $check = DocumentRules::check((new Pdf(self::fixture('untagged')))->facts());
    $this->assertSame(['blocked', 'F'], [$check['state'], $check['grade']]);
    foreach (['A' => [], 'B' => ['lang' => ''], 'C' => ['lang' => '', 'title' => ''], 'D' => ['tables_no_header' => 2]] as $grade => $change) {
      $this->assertSame($grade, DocumentRules::check($change + ['figures_no_alt' => 0] + $facts)['grade']);
    }
    $this->assertSame(['It has no tags, so a screen reader cannot tell headings, lists and tables from other text or follow the right order.', 'It does not say what language it is in.', 'It has no real title.'], $check['problems']);

    $pdf = new Pdf(self::fixture('scan'));
    $this->assertStringStartsWith('It is a scan.', DocumentRules::check($pdf->facts())['problems'][0]);
    $this->assertStringStartsWith("\xFF\xD8", $pdf->scan(0));
  }

  /**
   * The links that the County DAM gives (seen on mecknc.widen.net).
   */
  public function testDamLinks(): void {
    $share = 'https://mecknc.widen.net/s/tlr9vxd7sw/building-development';
    foreach ([$share => TRUE, 'https://mecknc.widen.net/view/pdf/abc/X.pdf' => TRUE, 'https://mecknc.widen.net/content/abc/pdf/X' => TRUE, 'https://mecknc.widen.net/content/abc/jpeg/X.jpg' => FALSE, 'https://mecknc.widen.net/content/abc/original/X.docx' => FALSE, 'https://widen.net.example.com/s/abc/x' => FALSE, 'https://www.mecknc.gov/s/abc' => FALSE] as $url => $maybe) {
      $this->assertSame($maybe, Dam::maybe($url), $url);
    }
    $right = 'https://mecknc.widen.net/content/fwcjee7hz6/original/Building-Development.pdf';
    $this->assertSame($right, Dam::inViewer($share, '<meta content="/content/fwcjee7hz6/png/Building-Development.png"><a id="download" href="/content/fwcjee7hz6/original/Building-Development.pdf?u=tythmt&amp;download=true">'));
    $this->assertSame('', Dam::inViewer($share, '<a href="/content/fwcjee7hz6/original/Photo.jpg?u=1">'));
    $this->assertSame($right, Dam::original($share, 'fwcjee7hz6', 'Building Development.PDF'));
    $this->assertSame(['id' => 'fwcjee7hz6', 'format' => 'original', 'name' => 'Building-Development.pdf'], Dam::content($right));
    $this->assertSame('Building Development.pdf', Dam::filename('inline; filename="Building Development.pdf"'));
    $this->assertSame('Año.pdf', Dam::filename("inline; filename=\"A.pdf\"; filename*=UTF-8''A%C3%B1o.pdf"));
  }

  /**
   * Built-in fonts come without letter widths; words must not split or join.
   */
  public function testStandardFonts(): void {
    $pdf = new Pdf(self::fixture('standard-fonts'));
    $this->assertSame(['Members of illwill committees may Willow', '# Members of illwill committees may Willow', 'Members of illwill committees may Willow'], array_values(array_filter(explode("\n", $pdf->text(0)))));
    $this->assertContains('It has no real title.', DocumentRules::check($pdf->facts())['problems']);
  }

  public function testBadFiles(): void {
    foreach (['locked' => 'locked', 'hello' => 'not a PDF', "%PDF-1.4\n1 0 obj <</Type /Catalog /Pages 1 0 R>> endobj" => 'damaged', '%PDF-1.7 trailer << /Root [[[[' => 'damaged'] as $file => $message) {
      try {
        new Pdf($file === 'locked' ? self::fixture('locked') : $file);
        $this->fail($message);
      }
      catch (\RuntimeException $e) {
        $this->assertStringContainsString($message, $e->getMessage());
      }
    }
    // Cut off in the middle: no error, whatever can be read.
    $data = self::fixture('tagged');
    for ($i = 1; $i < 10; $i++) {
      try {
        (new Pdf(substr($data, 0, (int) (strlen($data) * $i / 10))))->facts();
      }
      catch (\RuntimeException) {
      }
    }
    $this->addToAssertionCount(1);
  }

  public function testClean(): void {
    $pages = [];
    foreach (range(1, 4) as $i) {
      $pages[] = "Mecklenburg County | Rules\nPart $i has text.\nLine $i\n\nPage $i of 4";
    }
    [$clean, $dropped] = Converter::clean($pages);
    $this->assertSame("Part 1 has text.\nLine 1", $clean[0]);
    $this->assertEqualsCanonicalizing(['Mecklenburg County | Rules', 'Page 1 of 4'], $dropped);
    // A short document keeps its lines.
    $this->assertSame([['Fee schedule', 'Fee schedule'], []], Converter::clean(['Fee schedule', 'Fee schedule']));
    $this->assertCount(6, Converter::parts([str_repeat("Some words here.\n\n", 800)]));
  }

  public function testCompare(): void {
    $text = "Who can apply\n1. Owners of com-\nmercial property\n2. Associations\nThe fee is $1,250.50 by Oct. 6.";
    $good = '<h2>Who can apply</h2><ol><li>Owners of commercial property</li><li>Associations</li></ol><p>The fee is $1,250.50 by Oct. 6.</p>';
    $this->assertTrue(Converter::compare($text, $good)['ok']);
    $diff = Converter::compare($text, str_replace('1,250', '1,350', $good));
    $this->assertFalse($diff['ok']);
    $this->assertSame(['1250.50', '1350.50'], $diff['numbers']);
    $this->assertFalse(Converter::compare($text, str_replace('Associations', '', $good))['ok']);
    $this->assertFalse(Converter::compare($text, $good . '<p>Good luck!</p>')['ok']);
    $this->assertTrue(Converter::compare($text, Converter::plain($text))['ok']);
    $this->assertSame('Owners apply.', Converter::without("CREDIT GUIDE\nOwners apply.", 'Credit guide'));
  }

  public function testSamplesStayOffStage(): void {
    foreach (['test', 'prod', '01live', '01test', 'stage'] as $name) {
      $this->assertFalse(Samples::allowed($name), $name);
    }
    $this->assertTrue(Samples::allowed('ide'));
    $this->assertTrue(Samples::allowed(FALSE));
  }

  /**
   * A value must stay in its column, even next to an empty cell.
   */
  public function testColumns(): void {
    $text = (new Pdf(self::fixture('columns')))->text(0);
    $this->assertSame("Coverage | Basic | Plus | Extra\nWater backup |  |  | $50,000\nBoats and | $1,500 | $2,500 | $2,500\ntrailers |  |  | \nLock change |  | $500 | $500", $text);
    $row = static fn(string ...$c) => '<tr><td>' . implode('</td><td>', $c) . '</td></tr>';
    $good = '<table>' . $row('Coverage', 'Basic', 'Plus', 'Extra') . $row('Water backup', '', '', '$50,000') . $row('Boats and trailers', '$1,500', '$2,500', '$2,500') . $row('Lock change', '', '$500', '$500') . '</table>';
    $bad = str_replace($row('Water backup', '', '', '$50,000'), $row('Water backup', '$50,000', '', ''), $good);
    $this->assertSame([], Converter::moved($text, $good));
    $this->assertTrue(Converter::compare($text, $bad)['ok']);
    $this->assertSame(['Water backup |  |  | $50,000'], Converter::moved($text, $bad));
    $this->assertSame([], Converter::moved($text, Converter::plain($text)));
    $this->assertSame('<table><tr><td></td><th scope="col">A</th></tr></table>', Converter::sanitize('<table><tr><th scope="col"> </th><th scope="col">A</th></tr></table>', 'A'));
    $this->assertFalse(Converter::compare('*Quarterly (Plan D)', '<p>Quarterly (Plan D)</p>')['ok']);
  }

  /**
   * The step over the whole page: levels, link names, and what AI may not do.
   */
  public function testFinish(): void {
    $model = $this->createMock(\Drupal\meck_ai_core\Model::class);
    $model->method('json')->willReturn([
      'headings' => [['n' => 1, 'level' => 'h4'], ['n' => 2, 'level' => 'h4'], ['n' => 3, 'level' => 'p'], ['n' => 9, 'level' => 'h2']],
      'links' => [['n' => 1, 'name' => 'Erie support center'], ['n' => 2, 'name' => 'Best Lawyers in Town'], ['n' => 3, 'name' => 'www.b.gov']],
    ]);
    $html = '<h3>Fees</h3><p>A</p><h4>Shelters</h4><p>See <a href="https://erie.com/support-center">erie.com/support-center</a>, the center.</p><h2>County</h2><p>Cabarrus</p><p><a href="http://www.a.gov/">http://www.a.gov/</a> <a href="https://www.b.gov">www.b.gov</a> <a href="mailto:x@a.gov">x@a.gov</a></p>';
    $out = (new Converter($model))->finish($html, 'Guide');
    $this->assertSame('<h2>Fees</h2><p>A</p><h3>Shelters</h3><p>See <a href="https://erie.com/support-center">Erie support center</a>, the center.</p><p><strong>County</strong><br>Cabarrus</p><p><a href="http://www.a.gov/">www.a.gov</a> <a href="https://www.b.gov">www.b.gov</a> <a href="mailto:x@a.gov">x@a.gov</a></p>', $out['html']);
    $this->assertSame(['Erie support center: https://erie.com/support-center'], $out['links']);
  }

  /**
   * Tables without header cells, and print size as a sign of a heading.
   */
  public function testStructure(): void {
    $model = $this->createMock(\Drupal\meck_ai_core\Model::class);
    $model->method('json')->willReturn([]);
    $converter = new Converter($model);
    $this->assertSame('<table><tr><th scope="row">Plan A</th><td>One payment</td></tr></table>', $converter->finish('<table><tr><td>Plan A</td><td>One payment</td></tr></table>', 'x', FALSE)['html']);
    $this->assertSame('<ul><li>A</li><li>B</li><li>C</li><li>D</li><li>E</li></ul>', $converter->finish('<table><tr><td>A</td><td>C</td><td>D</td></tr><tr><td>B</td><td></td><td>E</td></tr></table>', 'x', FALSE)['html']);
    $this->assertStringContainsString('<table>', $converter->finish('<table><tr><td>A</td><td>1</td><td>2</td></tr></table>', 'x', FALSE)['html']);
    $this->assertSame("<h2>Fees</h2>\n<p><strong>Changes</strong></p>\n<p>Pay now.</p>", Converter::plain("## Fees\n# Changes\nPay now."));
    $pdf = new Pdf((string) file_get_contents(dirname(__DIR__, 2) . '/samples/sample-shelter-guide.pdf'));
    $this->assertStringContainsString("## How to reserve\n", $pdf->text(1));
    $this->assertStringContainsString("# Refunds\n", $pdf->text(1));
  }

  /**
   * Pictures come out at their place, whatever way they are packed.
   */
  public function testPictures(): void {
    $pdf = new Pdf(self::fixture('pictures'));
    for ($i = 0; $i < $pdf->pageCount(); $i++) {
      $drawn = [];
      $text = $pdf->text($i, $drawn);
      $this->assertCount(1, $drawn, "Page $i");
      $number = array_key_first($drawn);
      $this->assertStringContainsString("Text above the picture\n\nPICTUREQ{$number}Q\n\nText below the picture", $text);
      $picture = $pdf->picture($number);
      $this->assertIsArray($picture, "Page $i");
      $image = imagecreatefromstring($picture['bytes']);
      // White paper stays white: nothing is turned to its negative.
      $c = imagecolorat($image, (int) (imagesx($image) * 0.27), (int) (imagesy($image) * 0.2));
      $this->assertGreaterThan(240, imageistruecolor($image) ? $c & 255 : imagecolorsforindex($image, $c)['blue'], "Page $i");
    }
    $this->assertStringNotContainsString('PICTURE', $pdf->text(0));
  }

  /**
   * A strip across the bottom is letterhead; the same one mid-page is not.
   */
  public function testStrips(): void {
    foreach ([[612, 57, 10, TRUE], [612, 57, 730, TRUE], [612, 57, 400, FALSE], [612, 300, 10, FALSE], [130, 57, 730, FALSE]] as [$w, $h, $y, $strip]) {
      $data = str_repeat("\x00\x76\x8A", 120 * 60);
      $code = "q $w 0 0 $h 0 $y cm BI /W 120 /H 60 /BPC 8 /CS /RGB ID $data\nEI Q";
      $file = "%PDF-1.4\n1 0 obj <</Type /Catalog /Pages 2 0 R>> endobj\n2 0 obj <</Type /Pages /Kids [3 0 R] /MediaBox [0 0 612 792]>> endobj\n3 0 obj <</Type /Page /Contents 4 0 R /Resources <<>>>> endobj\n4 0 obj <</Length " . strlen($code) . ">> stream\n$code\nendstream endobj\ntrailer <</Root 1 0 R>>";
      $drawn = [];
      (new Pdf($file))->text(0, $drawn);
      $this->assertSame($strip, reset($drawn)['strip'], "$w x $h at $y");
    }
  }

  public function testPictureInCode(): void {
    $row = str_repeat("\xFF\xFF\xFF", 20) . str_repeat("\x00\x76\x8A", 80) . str_repeat("\xFF\xFF\xFF", 20);
    $data = str_repeat($row, 60);
    $code = "BT /F1 12 Tf 72 700 Td (Before EI it) Tj ET q 200 0 0 100 72 500 cm BI /W 120 /H 60 /BPC 8 /CS /RGB ID $data\nEI Q BT /F1 12 Tf 72 450 Td (After) Tj ET";
    $file = "%PDF-1.4\n1 0 obj <</Type /Catalog /Pages 2 0 R>> endobj\n2 0 obj <</Type /Pages /Kids [3 0 R] /MediaBox [0 0 612 792]>> endobj\n3 0 obj <</Type /Page /Contents 4 0 R /Resources <</Font <</F1 <</Type /Font /Subtype /Type1 /BaseFont /Helvetica>>>>>>>> endobj\n4 0 obj <</Length " . strlen($code) . ">> stream\n$code\nendstream endobj\ntrailer <</Root 1 0 R>>";
    $drawn = [];
    $text = (new Pdf($file))->text(0, $drawn);
    $number = array_key_first($drawn);
    $this->assertSame("Before EI it\n\nPICTUREQ{$number}Q\n\nAfter", $text);
    $this->assertSame([80, 60], [($p = (new Pdf($file))->picture($number, 0))['width'], $p['height']]);
  }

  /**
   * Articles and sections, whatever way they are numbered.
   */
  public function testSections(): void {
    $of = static function (string $html, string $title = 'X'): array {
      $r = Sections::split($html, $title);
      self::assertTrue($r['same'], $html);
      return array_map(static fn($i) => $i['level'][0] . $i['level'][3] . '|' . $i['number'] . '|' . $i['heading'], $r['items']);
    };
    $this->assertSame(['ai|Article I|GENERAL', 'st|Section 1.1|Title'], $of('<h2>ARTICLE I. GENERAL</h2><h3>Section 1.1 Title</h3><p>x</p>'));
    $this->assertSame(['ai||Introduction', 'ai|Section 1|Short title', 'ai|Section 2|Definitions', 'ai|Section 3|'], $of('<p>WHEREAS, so;</p><p>Section 1. Short title. This ordinance is the Noise Ordinance.</p><p>Section 5 of the act applies.</p><p><strong>Section 2. Definitions.</strong> In this:</p><p>Section 3. This ordinance takes effect July 1, 2026.</p>'));
    $this->assertSame(['ai|7.000|Buffers', 'st|7.200|Standards', 'ss|7.210|Width'], $of('<h2>7.000 Buffers</h2><h2>7.200 Standards</h2><h2>7.210 Width</h2>'));
    $this->assertSame(['ai|1.|Purpose', 'st|1.1|Staff', 'ss|1.1.1|Part time', 'ai|2.0|Rules'], $of('<h2>1. Purpose</h2><h2>1.1 Staff</h2><h2>1.1.1 Part time</h2><h2>2.0 Rules</h2>'));
    $this->assertSame(['ai|Chapter 9|Zoning', 'st|Part 1|Purpose', 'ss|9.101|Name', 'ai|Appendix A|Maps'], $of('<h2>Chapter 9 Zoning</h2><h3>Part 1 Purpose</h3><h4>9.101 Name</h4><h2>Appendix A Maps</h2>'));
    $this->assertSame(['ai||Purpose', 'ai||Steps', 'st|A.|Ask'], $of('<h2>Work Policy</h2><h2>Purpose</h2><p>x</p><h2>Steps</h2><h3>A. Ask</h3><p>A. Not a heading</p>', 'Work policy'));
    $this->assertSame(['ordinance', 'policy', 'page', 'page'], [Sections::guess('Untitled', 'AN ORDINANCE to amend'), Sections::guess('Remote work policy', ''), Sections::guess('Auto quote', 'Insurance policy number 12'), Sections::guess('Fee guide', 'Our fees')]);
    $this->assertSame(['Policy No. 4.2', ''], [Sections::reference('Policy Number: 4.2.', 'policy'), Sections::reference('This ordinance number is not here', 'ordinance')]);
  }

  /**
   * Scans: right way up, cut between lines, two readings compared.
   */
  public function testScans(): void {
    // A page on its side: the dark block belongs at the top.
    $image = imagecreatetruecolor(800, 600);
    imagefill($image, 0, 0, 0xffffff);
    imagefilledrectangle($image, 700, 100, 760, 500, 0);
    ob_start();
    imagejpeg($image);
    $up = imagecreatefromstring(Scans::upright((string) ob_get_clean(), 270));
    $this->assertSame([600, 800], [imagesx($up), imagesy($up)]);
    $this->assertLessThan(60, imagecolorat($up, 300, 70) & 255);
    $this->assertGreaterThan(200, imagecolorat($up, 300, 730) & 255);
    // Lines, with the widest gap at 380 to 440.
    $image = imagecreatetruecolor(600, 800);
    imagefill($image, 0, 0, 0xffffff);
    for ($y = 40; $y < 760; $y += $y === 360 ? 80 : 20) {
      imagefilledrectangle($image, 80, $y, 500, $y + 10, 0);
    }
    ob_start();
    imagejpeg($image);
    $halves = Scans::halves((string) ob_get_clean());
    $this->assertCount(2, $halves);
    $this->assertEqualsWithDelta(405, getimagesizefromstring($halves[0])[1], 8);

    $one = "used for living, sleeping and\n\n(a) eating. The \"Committee\" acts";
    $two = "used for loving, sleeping, and (a) eating. The “committee” of nine acts";
    $spots = Scans::differ($one, $two);
    $this->assertSame([['living,', 'loving,'], ['', 'of nine']], array_map(static fn($s) => [$s['one'], $s['two']], $spots));
    $this->assertSame("used for loving, sleeping and\n\n(a) eating. The \"Committee\" of nine acts", Scans::fix($one, $spots, [0, 1]));
    $this->assertSame($one, Scans::fix($one, $spots, []));
    // A mark inside a number counts; one around it does not.
    $this->assertSame([['“ANSI A1171”)', 'A117.1']], array_map(static fn($s) => ['“ANSI ' . $s['one'], $s['two']], Scans::differ('cited as “ANSI A1171”) in (24 CFR), 1,000 and 7.', 'cited as "ANSI A117.1 in 24 CFR 1000 and 7')));
    $this->assertSame("on the basis of a class.\n\n(b) Next", Scans::join(Scans::join('on the basis', 'of a class.'), '(b) Next'));
    $this->assertFalse(Scans::runs('reserved; or', 'b. It is not'));
    $this->assertFalse(Scans::runs('# Hearings', 'The committee'));
    $this->assertSame("Text 12 of it.", Scans::tidy("Text 12 of it.\n\n12"));
  }

  /**
   * What code itself can see is wrong in a printed law.
   */
  public function testHoles(): void {
    $html = '<h2>Sec. V. Contracts</h2><p>These apply:</p><ul><li>(a) One</li><li>(b) Every contract shall contain a clause that reads substantially as follows:</li></ul>'
      . '<h2>Sec. VI. Rules</h2><p>Adopted after holding a public hearing, notice of which shall be after holding a public hearing, notice of which shall be published once.</p><p>The end:</p>';
    $holes = Converter::holes($html);
    $this->assertSame(['shall contain a clause that reads substantially as follows:', 'The end:', 'after holding a public hearing, notice of which shall be'], array_map(static fn($h) => preg_replace('/^contract /', '', $h['quote']), $holes));
    $this->assertCount(3, Converter::quoted($holes, strip_tags(str_replace('<', ' <', $html))));
    $this->assertSame([], Converter::holes('<p>It must be so, and it must be so.</p><p>List:</p><ul><li>x</li></ul>'));
  }

  /**
   * Printed labels stay, and items nest as in the law.
   */
  public function testLabels(): void {
    $p = '';
    foreach (['(a) A', '(1) A1', '(2) A2', '(b) B', 'i. B1', 'a. B1a', 'b. B1b', 'ii. B2', 'a.No space', 'b. B2b', 'i. again', 'ii. again', '(c ) C', '(i) C1', '(ii) C2'] as $t) {
      $p .= "<p>$t</p>";
    }
    $r = Sections::split("<h2>Sec. I. Title</h2>$p<p>After.</p><h2>Sec. III. Rest</h2><p>(a) Alone</p>", 'X');
    $this->assertTrue($r['same']);
    $tree = str_replace([' class="meck-ord__list" role="list"', "\n"], '', $r['items'][0]['body']);
    $this->assertSame('<ul><li>(a) A<ul><li>(1) A1</li><li>(2) A2</li></ul></li><li>(b) B<ul><li>i. B1<ul><li>a. B1a</li><li>b. B1b</li></ul></li><li>ii. B2<ul><li>a.No space</li><li>b. B2b<ul><li>i. again</li><li>ii. again</li></ul></li></ul></li></ul></li><li>(c ) C<ul><li>(i) C1</li><li>(ii) C2</li></ul></li></ul><p>After.</p>', $tree);
    $this->assertSame('<p>(a) Alone</p>', $r['items'][1]['body']);
    $this->assertCount(1, Sections::gaps($r['items']));
    $this->assertSame('Ordinance Book 50, Document 53', Sections::reference("Mecklenburg County, NC\nOrdinance Book 50\nDocument #53", 'ordinance'));
    // A label that AI leaves out is a missing word.
    $this->assertTrue(Converter::compare("(a) One\n\n(b) Two", '<ol><li>One</li><li>Two</li></ol>')['ok']);
    $this->assertFalse(Converter::compare("(a) One\n\n(b) Two", '<ol><li>One</li><li>Two</li></ol>', TRUE)['ok']);
  }

  /**
   * The rule for alt text.
   */
  public function testAltText(): void {
    $model = $this->createMock(\Drupal\meck_ai_core\Model::class);
    $asked = [];
$replies = [
      'image of a chart', "Bar chart of shelter rentals, rising each year\nDETAILS: 120 in 2024. 380 in 2026.", 'OK',
      'DECORATIVE',
      'photo.jpg', 'photo.jpg', 'photo.jpg',
      'Auto quote letter header with contact information', 'It shows a color bar, not a letter header.', 'Color bar with the slogan "Above All in sERvICE"', 'OK.',
      'ERIE INSURANCE MEMBER COMPANY ERIE INSURANCE EXCHANGE', 'Erie Insurance logo', 'OK',
      'A red car', 'The car is blue.', 'A green car', 'The car is blue.', 'A gray car', 'The car is blue.',
    ];
    $model->method('vision')->willReturnCallback(static function (...$a) use (&$asked, &$replies): string {
      $asked[] = $a[2];
      return array_shift($replies);
    });
    $c = new Converter($model);
    $this->assertSame(['alt' => 'Erie Insurance logo', 'details' => '', 'by' => 'pdf'], $c->alt('Erie Insurance logo', 'x', 'image/png', ''));
    $this->assertSame([], $asked);
    $this->assertSame(['alt' => 'Bar chart of shelter rentals, rising each year', 'details' => '120 in 2024. 380 in 2026.', 'by' => 'ai'], $c->alt('IMG_1234.jpg', 'x', 'image/png', 'Rentals'));
    $this->assertStringContainsString('starts with "image of"', $asked[1]);
    $this->assertSame(['alt' => '', 'details' => '', 'by' => 'decorative'], $c->alt('', 'x', 'image/png', ''));
    // The second look sees the alt text, not the text around the picture.
    $this->assertStringNotContainsString('Rentals', $asked[2]);
    $this->assertSame(['alt' => NULL, 'details' => '', 'by' => 'none'], $c->alt('', 'x', 'image/png', ''));
    $this->assertSame('Color bar with the slogan "Above All in Service"', $c->alt('', 'x', 'image/png', 'Letter')['alt']);
    $this->assertStringContainsString('not a letter header', $asked[9]);
    $this->assertSame('Erie Insurance logo', $c->alt('', 'x', 'image/png', '')['alt']);
    $this->assertSame(['alt' => 'A gray car', 'details' => '', 'by' => 'doubt'], $c->alt('', 'x', 'image/png', ''));
  }

  /**
   * A heading that comes again in each document goes inside it.
   */
  public function testRepeatedHeadings(): void {
    $c = new Converter($this->createMock(\Drupal\meck_ai_core\Model::class));
    $html = $c->finish('<h2>Home quote</h2><p>a</p><h2>Payments</h2><p>b</p><h3>Fees</h3><p>c</p><h2>Auto quote</h2><p>d</p><h2>Payments</h2><p>e</p>', 'X', FALSE)['html'];
    preg_match_all('~<(h\d)>([^<]+)~', $html, $m);
    $this->assertSame([['h2', 'h3', 'h4', 'h2', 'h3'], ['Home quote', 'Payments', 'Fees', 'Auto quote', 'Payments']], [$m[1], $m[2]]);
  }

  public function testFurniture(): void {
    [$pages, $dropped] = Converter::clean(["Rules\nPage 1 of 2\nPA0030NC-HE7+21 02/26\nHARRISBURG NC 28075-5637", "PA0030NC-HE7+21 02/26\nLate fees apply   Page 2 of 2\nSee page 1 of 2 for more."]);
    $this->assertSame(["Rules\n\nHARRISBURG NC 28075-5637", "Late fees apply\nSee page 1 of 2 for more."], $pages);
    $this->assertSame(['Page 1 of 2', 'PA0030NC-HE7+21 02/26'], array_slice($dropped, 0, 2));
  }

  public function testAddresses(): void {
    $text = "Visit www.mecknc.gov/tax. Email tax@mecknc.gov, or see https://a.gov/x?a=1&b=2 (or erieinsurance.com/support-center) by Oct. 6 at 9 a.m.";
    $kept = [];
    $hidden = Converter::hide($text, $kept);
    $this->assertSame('Visit ADDRESSQ1Q. Email ADDRESSQ2Q, or see ADDRESSQ3Q (or ADDRESSQ4Q) by Oct. 6 at 9 a.m.', $hidden);
    $this->assertTrue(Converter::compare($hidden, "<p>$hidden</p>")['ok']);
    $this->assertFalse(Converter::compare($hidden, '<p>' . str_replace('ADDRESSQ2Q', 'ADDRESSQ1Q', $hidden) . '</p>')['ok']);
    $this->assertSame('Visit <a href="https://www.mecknc.gov/tax">www.mecknc.gov/tax</a>. Email <a href="mailto:tax@mecknc.gov">tax@mecknc.gov</a>, or see <a href="https://a.gov/x?a=1&amp;b=2">https://a.gov/x?a=1&amp;b=2</a> (or <a href="https://erieinsurance.com/support-center">erieinsurance.com/support-center</a>) by Oct. 6 at 9 a.m.', Converter::show($hidden, $kept));
  }

  public function testSanitize(): void {
    $html = Converter::sanitize('<h1 class="x">A</h1><p onclick="x()">See <a href="https://www.mecknc.gov/tax">tax page</a> or <a href="https://bad.example">this</a><script>x()</script></p><div><p>B</p></div>loose<table style="x"><tr><th scope="col">C</th></tr></table>', 'A See www.mecknc.gov/tax or this B loose C');
    $this->assertSame('<h2>A</h2><p>See <a href="https://www.mecknc.gov/tax">tax page</a> or this</p><p>B</p><p>loose</p><table><tr><th scope="col">C</th></tr></table>', str_replace("\n", '', $html));
  }

}
