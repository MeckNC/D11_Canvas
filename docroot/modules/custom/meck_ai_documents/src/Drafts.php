<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\PatternBuilder;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\NodeInterface;
use Drupal\pdf_alternative\PdfAlternativeData;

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

  public function __construct(
    private readonly Documents $documents,
    private readonly Converter $converter,
    private readonly Gate $gate,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountInterface $currentUser,
    private readonly PatternBuilder $patterns,
    private readonly LayoutConverter $layouts,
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
   * @return array{parts: string[], dropped: string[], lost: int[]}
   *   lost: scanned pages with no text, from 1.
   *
   * @throws \RuntimeException
   *   In plain words.
   */
  public function text(array $row, array $scans): array {
    $pdf = new Pdf($this->documents->data($row));
    $pages = $lost = [];
    for ($i = 0; $i < $pdf->pageCount(); $i++) {
      $pages[$i] = array_key_exists($i, $scans) ? (string) $scans[$i] : str_replace("\u{FFFD}", '', $pdf->text($i));
      if (array_key_exists($i, $scans) && trim($pages[$i]) === '') {
        $lost[] = $i + 1;
      }
    }
    [$pages, $dropped] = Converter::clean($pages);
    $parts = Converter::parts($pages);
    if (!$parts) {
      throw new \RuntimeException((string) $this->t('No text could be taken from the file.'));
    }
    if (array_sum(array_map('mb_strlen', $parts)) > Converter::MAX_TEXT) {
      throw new \RuntimeException((string) $this->t('It has too much text for one web page. Split it into parts first.'));
    }
    return ['parts' => $parts, 'dropped' => $dropped, 'lost' => $lost];
  }

  /**
   * Marks up one part.
   */
  public function part(string $text, string $title, bool $first): array {
    return $this->converter->part($text, $title, $first);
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
   */
  public function save(array $row, string $title, array $text, array $done, array $scanned = []): NodeInterface {
    $this->gate->require(Converter::AGENT, 'content.draft');
    if (!$this->entityTypeManager->getAccessControlHandler('node')->createAccess(self::BUNDLE, $this->currentUser)) {
      throw new \RuntimeException((string) $this->t('Your account cannot create pages on this site.'));
    }
    $html = implode("\n", array_column($done, 'html'));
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
    $this->documents->update((int) $row['id'], ['nid' => $node->id(), 'changed' => 0, 'notes' => json_encode($this->notes($row, $text, $done, $scanned, $data['updated']), JSON_UNESCAPED_UNICODE)]);
    $this->gate->record(Converter::AGENT, 'content.draft', 'draft saved', ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId(), 'detail' => $row['url']]);
    return $node;
  }

  /**
   * What the person has to look at, most important first.
   */
  private function notes(array $row, array $text, array $done, array $scanned, string $updated): array {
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
        $notes[] = (string) $this->t('The part that starts with "@words" has only plain paragraphs and tables made by code, because AI changed its words or moved a value. Add the headings and lists.', ['@words' => $words]);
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
    $pictures = (int) ($row['facts']['pictures'] ?? 0) - count($row['facts']['scans'] ?? []);
    if ($pictures > 0) {
      $notes[] = (string) $this->formatPlural($pictures, 'The PDF has a picture that is not on the page. When it shows something people need, such as a map or chart, add it with alt text.', 'The PDF has @count pictures that are not on the page. When they show something people need, such as a map or chart, add them with alt text.');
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
    return $notes;
  }

}
