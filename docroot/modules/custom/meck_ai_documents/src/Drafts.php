<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileRepositoryInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_ai_quality\A11yChecker;
use Drupal\meck_ai_quality\PageFetcher;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\PatternBuilder;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\NodeInterface;
use Drupal\pdf_alternative\PdfAlternativeData;
use Drupal\pdf_alternative\PdfAlternativeRenderer;

/**
 * Makes an unpublished web page from a PDF, for a person to check (A16).
 */
class Drafts {

  use StringTranslationTrait;

  public const BUNDLE = 'meck_page';

  /**
   * Scanned pages that AI reads in one document.
   */
  public const MAX_SCANS = 20;

  /**
   * Pictures taken from one document.
   */
  public const MAX_PICTURES = 40;

  public function __construct(
    private readonly Documents $documents,
    private readonly Converter $converter,
    private readonly Gate $gate,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountInterface $currentUser,
    private readonly PatternBuilder $patterns,
    private readonly LayoutConverter $layouts,
    private readonly A11yChecker $a11y,
    private readonly RendererInterface $renderer,
    private readonly FileRepositoryInterface $files,
    private readonly FileSystemInterface $fileSystem,
    private readonly FileUrlGeneratorInterface $urls,
    private readonly FileUsageInterface $usage,
  ) {}

  /**
   * Why a document cannot be drafted, or ''.
   */
  public function refuse(array $row): string {
    $scans = count($row['facts']['scans'] ?? []);
    return match (TRUE) {
      in_array($row['state'], [Documents::NEW, Documents::UNKNOWN], TRUE) => (string) $this->t('The file has not been read, so a page cannot be made from it.'),
      $row['pages'] > Converter::MAX_PAGES => (string) $this->t('It has @n pages. The most for one web page is @max. Split it into parts first.', ['@n' => $row['pages'], '@max' => Converter::MAX_PAGES]),
      $scans > self::MAX_SCANS => (string) $this->t('It has @n scanned pages. The most AI can read for one web page is @max.', ['@n' => $scans, '@max' => self::MAX_SCANS]),
      default => '',
    };
  }

  /**
   * Reads one scanned page.
   *
   * @return string|null
   *   NULL when its picture cannot be taken out of the file.
   */
  public function scan(array $row, int $page): ?string {
    $jpeg = (new Pdf($this->documents->data($row)))->scan($page);
    return $jpeg === NULL ? NULL : $this->converter->read($jpeg);
  }

  /**
   * The document's text in parts.
   *
   * @param array<int, string|null> $scans
   *   Text of the scanned pages, by page number from 0.
   *
   * @return array{parts: string[], dropped: string[], lost: int[], pictures: array, skipped: int[], drawings: int[]}
   *   lost: scanned pages with no text, from 1. pictures: from 1, with
   *   number in the file, page, alt and size. skipped: pages with a picture that is not
   *   taken. drawings: pages with a logo, chart or map made of lines.
   *
   * @throws \RuntimeException
   *   In plain words.
   */
  public function text(array $row, array $scans): array {
    $pdf = new Pdf($this->documents->data($row));
    $pages = $lost = $known = $pictures = $skipped = $drawings = [];
    for ($i = 0; $i < $pdf->pageCount(); $i++) {
      $drawn = [];
      $pages[$i] = array_key_exists($i, $scans) ? (string) $scans[$i] : str_replace("\u{FFFD}", '', $pdf->text($i, $drawn));
      if (array_key_exists($i, $scans) && trim($pages[$i]) === '') {
        $lost[] = $i + 1;
      }
      foreach ($drawn as $number => $info) {
        // A logo on every page comes once; a page background is no picture.
        $new = !isset($known[$number]) && !$info['background'];
        if ($new && count($pictures) < self::MAX_PICTURES) {
          // A short word is easier for AI to copy.
          $known[$number] = count($pictures) + 1;
          $pictures[$known[$number]] = ['number' => $number, 'page' => $i + 1] + $info;
          $pages[$i] = str_replace("PICTUREQ{$number}Q", "PICTUREQP{$known[$number]}Q", $pages[$i]);
          continue;
        }
        if ($new) {
          $skipped[$i + 1] = $i + 1;
        }
        $pages[$i] = str_replace("PICTUREQ{$number}Q", '', $pages[$i]);
      }
      if (!array_key_exists($i, $scans) && $pdf->curves > 40) {
        $drawings[] = $i + 1;
      }
    }
    $pages = str_replace('PICTUREQP', 'PICTUREQ', $pages);
    [$pages, $dropped] = Converter::clean($pages);
    $parts = Converter::parts($pages);
    if (!$parts) {
      throw new \RuntimeException((string) $this->t('No text could be taken from the file.'));
    }
    if (array_sum(array_map('mb_strlen', $parts)) > Converter::MAX_TEXT) {
      throw new \RuntimeException((string) $this->t('It has too much text for one web page. Split it into parts first.'));
    }
    return ['parts' => $parts, 'dropped' => $dropped, 'lost' => $lost, 'pictures' => $pictures, 'skipped' => array_values($skipped), 'drawings' => $drawings];
  }

  /**
   * Marks up one part.
   */
  public function part(string $text, string $title, bool $first): array {
    return $this->converter->part($text, $title, $first);
  }

  /**
   * Takes one picture from the PDF and gets its alt text.
   *
   * The file stays temporary until the draft is saved. It belongs to the page
   * and is not in the media library: new images there come from the DAM.
   *
   * @return array|null
   *   fid, uuid, src, width, height, page, hash, alt, details and by; NULL
   *   when the picture cannot be opened or is blank.
   */
  public function picture(array $row, int $number, array $info, string $html, array $earlier = []): ?array {
    $picture = (new Pdf($this->documents->data($row)))->picture($info['number'], $info['page'] - 1);
    if (!$picture) {
      return NULL;
    }
    // The very same picture again needs no second file or AI call. Only an
    // exact match counts: a chart with one changed number looks more alike
    // to code than two copies of a logo that were saved twice.
    $hash = md5($picture['bytes']);
    foreach ($earlier as $same) {
      if ($same && $same['hash'] === $hash) {
        return $same;
      }
    }
    // The text before and after it.
    $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5)));
    $at = mb_strpos($text, "PICTUREQ{$number}Q");
    $context = $at === FALSE ? '' : preg_replace(Pdf::PICTURE, '', mb_substr($text, max(0, $at - 350), min(350, $at)) . ' ' . mb_substr($text, $at, 400));
    $alt = $this->converter->alt($info['alt'], $picture['bytes'], $picture['mime'], trim($row['title'] . '. ' . $context), $info['artifact']);
    $directory = 'public://pdf-pictures/' . $row['id'];
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $file = $this->files->writeData($picture['bytes'], "$directory/page-" . $info['page'] . '-picture-' . $number . ($picture['mime'] === 'image/png' ? '.png' : '.jpg'), FileExists::Rename);
    $file->setTemporary();
    $file->save();
    $width = min($picture['width'], max(60, (int) round($info['width'] * 96 / 72)));
    return [
      'fid' => (int) $file->id(),
      'uuid' => $file->uuid(),
      'src' => (string) parse_url($this->urls->generateString($file->getFileUri()), PHP_URL_PATH),
      'width' => $width,
      'height' => max(1, (int) round($picture['height'] * $width / $picture['width'])),
      'page' => $info['page'],
      'hash' => $hash,
    ] + $alt;
  }

  /**
   * Puts the pictures in the text, each one once.
   */
  private static function illustrate(string $html, array $pictures): string {
    $seen = [];
    $html = (string) preg_replace_callback(Pdf::PICTURE, static function (array $m) use ($pictures, &$seen): string {
      $p = $pictures[(int) $m[1]] ?? NULL;
      if (!$p || isset($seen[$p['hash']])) {
        return '';
      }
      $seen[$p['hash']] = TRUE;
      // With no alt attribute at all, every checker reports it.
      return '<img src="' . htmlspecialchars($p['src']) . '"' . ($p['alt'] === NULL ? '' : ' alt="' . htmlspecialchars($p['alt']) . '"') . ' width="' . $p['width'] . '" height="' . $p['height'] . '" data-entity-type="file" data-entity-uuid="' . $p['uuid'] . '">';
    }, $html);
    return (string) preg_replace('~<p>\s*</p>\s*~', '', $html);
  }

  /**
   * Makes one page of the parts: heading levels and link names.
   */
  public function finish(array $done, string $title, bool $ask = TRUE): array {
    return $this->converter->finish(implode("\n", array_column($done, 'html')), $title, $ask);
  }

  /**
   * What the County accessibility checks find in the page's own text.
   *
   * @return string[]
   *   One line for each kind of problem.
   */
  private function check(array $data): array {
    $build = PdfAlternativeRenderer::build($data, 'a16-check');
    $html = (string) $this->renderer->renderInIsolation($build);
    $kinds = [];
    foreach ($this->a11y->check(PageFetcher::dom('<html lang="en"><body><main><h1>' . htmlspecialchars($data['heading']) . '</h1>' . $html . '</main></body></html>')) as $found) {
      $kinds[$found['rule']][] = $found['evidence'];
    }
    $out = [];
    foreach ($kinds as $evidence) {
      $out[] = $evidence[0] . (count($evidence) > 1 ? ' ' . $this->formatPlural(count($evidence) - 1, 'There is 1 more like it.', 'There are @count more like it.') : '');
    }
    return $out;
  }

  /**
   * Saves the draft page.
   *
   * @param array $text
   *   From text().
   * @param array $done
   *   One result of part() for each part.
   * @param int[] $scanned
   *   Scanned pages that AI read, from 1.
   * @param array|null $finished
   *   From finish().
   */
  public function save(array $row, string $title, array $text, array $done, array $scanned = [], ?array $finished = NULL, array $pictures = []): NodeInterface {
    $this->gate->require(Converter::AGENT, 'content.draft');
    if (!$this->entityTypeManager->getAccessControlHandler('node')->createAccess(self::BUNDLE, $this->currentUser)) {
      throw new \RuntimeException((string) $this->t('Your account cannot create pages on this site.'));
    }
    $finished ??= $this->finish($done, $title, FALSE);
    $html = self::illustrate($finished['html'], $pictures);
    $date = $row['facts']['date'] ?? '';
    $data = PdfAlternativeData::normalize([
      'heading' => $title,
      'updated' => preg_match('/^(?:19|20)\d\d-/', $date) && $date <= date('Y-m-d') ? $date : '',
      'body' => ['value' => $html, 'format' => 'filtered_html'],
      'toc' => substr_count($html, '<h2') >= 3,
      'file_text' => 'Download the original',
      'file_url' => $row['url'],
      'file_info' => 'PDF' . ($row['bytes'] ? ', ' . ByteSizeMarkup::create((int) $row['bytes']) : ''),
    ] + PdfAlternativeData::defaults());
    $result = $this->layouts->convertSections([$this->patterns->section('meck_one_column', [], ['column_one' => [['pdf_alternative', ['data' => $data]]]])]);
    if ($result['problems'] || !$result['tree']) {
      throw new \RuntimeException((string) $this->t('The page could not be built: @why', ['@why' => implode(' ', $result['problems']) ?: $this->t('the PDF Alternative component is not available in Canvas.')]));
    }
    $node = $this->entityTypeManager->getStorage('node')->create([
      'type' => self::BUNDLE,
      'title' => mb_substr($title, 0, 255),
      'uid' => $this->currentUser->id(),
      'status' => 0,
      TemplateBuilder::FIELD => $result['tree'],
    ]);
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', 'draft');
    }
    $node->setRevisionLogMessage('Drafted from the PDF "' . $row['title'] . '" (A16).');
    $node->save();
    foreach ($this->entityTypeManager->getStorage('file')->loadMultiple(array_column(array_filter($pictures), 'fid')) as $file) {
      if (str_contains($html, $file->uuid())) {
        $file->setPermanent();
        $file->save();
        $this->usage->add($file, 'meck_ai_documents', 'node', $node->id());
      }
    }
    $this->documents->update((int) $row['id'], ['nid' => $node->id(), 'changed' => 0, 'notes' => json_encode($this->notes($row, $text, $done, $scanned, $data['updated'], $finished['links'], $this->check($data), $pictures), JSON_UNESCAPED_UNICODE)]);
    $this->gate->record(Converter::AGENT, 'content.draft', 'draft saved', ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId(), 'detail' => $row['url']]);
    return $node;
  }

  /**
   * What the person has to look at, most important first.
   */
  private function notes(array $row, array $text, array $done, array $scanned, string $updated, array $links, array $problems, array $pictures): array {
    $notes = [];
    if ($scanned) {
      $notes[] = (string) $this->formatPlural(count($scanned), 'AI read page @pages from a picture of it. Code cannot check that page, so compare every line and number with the PDF.', 'AI read pages @pages from pictures of them. Code cannot check those pages, so compare every line and number with the PDF.', ['@pages' => implode(', ', $scanned)]);
    }
    if ($text['lost']) {
      $notes[] = (string) $this->formatPlural(count($text['lost']), 'Page @pages is a picture that could not be read. Type its text in.', 'Pages @pages are pictures that could not be read. Type their text in.', ['@pages' => implode(', ', $text['lost'])]);
    }
    foreach ($done as $i => $part) {
      if ($part['plain']) {
        $words = implode(' ', array_slice(preg_split('/\s+/', trim(strip_tags(str_replace('<', ' <', $part['html'])))), 0, 8));
        $notes[] = (string) $this->t('The part that starts with "@words" was marked up by code alone, because AI changed its words or moved a value. Check its headings and lists.', ['@words' => $words]);
      }
    }
    $missing = array_merge(...array_column($done, 'missing'));
    $added = array_merge(...array_column($done, 'added'));
    if ($missing) {
      $notes[] = (string) $this->t('Words in the PDF that are not on the page: @words.', ['@words' => implode(', ', array_slice(array_unique($missing), 0, 30))]);
    }
    if ($added) {
      $notes[] = (string) $this->t('Words on the page that are not in the PDF: @words.', ['@words' => implode(', ', array_slice(array_unique($added), 0, 30))]);
    }
    foreach ($problems as $problem) {
      $notes[] = (string) $this->t('Accessibility check: @problem', ['@problem' => $problem]);
    }
    if ($links) {
      $notes[] = (string) $this->t('AI named these links. Check that each name fits: @links.', ['@links' => implode('; ', array_slice($links, 0, 20))]);
    }
    $seen = $gone = [];
    foreach ($text['pictures'] ?? [] as $number => $info) {
      $p = $pictures[$number] ?? NULL;
      if (!$p) {
        $gone[$info['page']] = $info['page'];
        continue;
      }
      if (isset($seen[$p['hash']])) {
        continue;
      }
      $seen[$p['hash']] = TRUE;
      $notes[] = (string) match ($p['by']) {
        'pdf' => $this->t('Picture from page @page: its alt text came with the PDF: "@alt"', ['@page' => $p['page'], '@alt' => $p['alt']]),
        'ai' => $this->t('Picture from page @page: AI wrote its alt text. Check it: "@alt"', ['@page' => $p['page'], '@alt' => $p['alt']]),
        'decorative' => $this->t('Picture from page @page: marked as decoration, so screen readers skip it. If it tells people something, add alt text.', ['@page' => $p['page']]),
        default => $this->t('Picture from page @page: AI could not write alt text for it. Add some before you publish.', ['@page' => $p['page']]),
      };
      if ($p['details'] !== '') {
        $notes[] = (string) $this->t('The picture from page @page has facts that people need. Compare this description with it, then add it as text below the picture: @details', ['@page' => $p['page'], '@details' => $p['details']]);
      }
    }
    $gone = array_unique([...$gone, ...($text['skipped'] ?? [])]);
    sort($gone);
    if ($gone) {
      $notes[] = (string) $this->formatPlural(count($gone), 'Page @pages has a picture that could not be taken from the PDF, or is blank. If people need it, add it with alt text.', 'Pages @pages have pictures that could not be taken from the PDF, or are blank. If people need them, add them with alt text.', ['@pages' => implode(', ', $gone)]);
    }
    // Pictures that the tags name but that are not picture files.
    $more = (int) ($row['facts']['pictures'] ?? 0) - count($text['pictures'] ?? []) - count($text['skipped'] ?? []);
    if ($more > 0 && empty($text['drawings']) && empty($row['facts']['scans'])) {
      $notes[] = (string) $this->formatPlural($more, 'The PDF has a picture made of lines that cannot be taken from it. If it tells people something, add a picture of it with alt text.', 'The PDF has @count pictures made of lines that cannot be taken from it. If they tell people something, add pictures of them with alt text.');
    }
    if (!empty($text['drawings'])) {
      $notes[] = (string) $this->formatPlural(count($text['drawings']), 'Page @pages has a drawing made of lines, such as a logo, chart or map, that cannot be taken from the PDF. If it tells people something, add a picture of it with alt text.', 'Pages @pages have drawings made of lines, such as a logo, chart or map, that cannot be taken from the PDF. If one tells people something, add a picture of it with alt text.', ['@pages' => implode(', ', $text['drawings'])]);
    }
    if (!empty($row['facts']['fields'])) {
      $notes[] = (string) $this->t('The PDF is a form that people fill in. A web page cannot collect their answers. Consider a web form.');
    }
    if (array_filter($done, static fn($part) => str_contains($part['html'], '<table'))) {
      $notes[] = (string) $this->t('Compare each table with the PDF. Code checks the columns it can see, but not every PDF shows them clearly.');
    }
    if ($updated !== '') {
      $notes[] = (string) $this->t('The "Updated" date on the page is the date the PDF was last saved. Correct it if the content is older.');
    }
    if ($text['dropped']) {
      $notes[] = (string) $this->t('Repeated lines at the top or bottom of the pages were left out: @lines.', ['@lines' => implode(' / ', array_slice($text['dropped'], 0, 6))]);
    }
    // Shown as plain text, so nothing is escaped twice.
    return array_map([Html::class, 'decodeEntities'], $notes);
  }

}
