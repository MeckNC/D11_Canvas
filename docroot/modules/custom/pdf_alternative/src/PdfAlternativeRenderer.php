<?php

declare(strict_types=1);

namespace Drupal\pdf_alternative;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Builds the PDF alternative component render array from block settings.
 */
final class PdfAlternativeRenderer {

  use HeadingSettingsTrait;

  /**
   * Builds the render array.
   *
   * @param array $section
   *   Normalized settings.
   * @param string $seed
   *   Seed for the HTML ID.
   */
  public static function build(array $section, string $seed): array {
    $cacheability = new CacheableMetadata();
    $body = static::html($section['body'], $cacheability);
    if ($body === '' || $section['heading'] === '') {
      $build = [];
      $cacheability->applyTo($build);
      return $build;
    }
    $id = Html::getUniqueId('pda-' . substr(hash('sha256', $seed), 0, 8));
    $heading = static::headingProps($section);
    $level = (int) substr($heading['level'], 1);
    [$body, $toc] = static::processBody($body, $level, $id);
    [$body, $attached] = BodyTables::render($body, $seed, $cacheability);
    $file_url = PdfAlternativeData::safeUrl($section['file_url']);
    $request_url = PdfAlternativeData::safeUrl($section['request_url']);
    $build = [
      '#type' => 'component',
      '#component' => 'pdf_alternative:pdf-alternative',
      '#attached' => array_merge_recursive(static::headingAttached(), $attached),
      '#props' => [
        'id' => $id,
        'heading' => $section['heading'],
        'heading_level' => 'h' . $level,
        'heading_classes' => $heading['classes'],
        'sub_level' => 'h' . min(6, $level + 1),
        'tag' => $section['tag'],
        'summary' => $section['summary'],
        'badge' => $section['badge'],
        'published' => $section['published'],
        'published_display' => $section['published'] !== '' ? PdfAlternativeData::displayDate($section['published'], 'F j, Y') : '',
        'updated' => $section['updated'],
        'updated_display' => $section['updated'] !== '' ? PdfAlternativeData::displayDate($section['updated'], 'F j, Y') : '',
        'department' => $section['department'],
        'body' => $body,
        'toc' => $section['toc'] && count($toc) >= 2 ? $toc : [],
        'toc_numbered' => $toc && count(array_filter($toc, fn($t) => preg_match('/^\d+[.)]?\s/', $t['text']))) === count($toc),
        'toc_heading' => $section['toc_heading'] ?: (string) t('On this page'),
        'formats_heading' => $section['formats_heading'] ?: (string) t('Other formats'),
        'formats_intro' => $section['formats_intro'],
        'file_text' => $file_url ? $section['file_text'] : '',
        'file_url' => $file_url ?? '',
        'file_info' => $section['file_info'],
        'request_text' => $request_url ? $section['request_text'] : '',
        'request_url' => $request_url ?? '',
        'request_note' => $section['request_note'],
        'note' => $section['note'],
        // The template's modifier names (faded-purple, white, none) for the
        // saved theme name, so the markup is unchanged.
        'background' => static::backgroundModifier((string) $section['background']),
      ],
    ];
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * Shifts body headings under the title and collects the top-level ones.
   *
   * @return array
   *   [HTML, [['id' => ..., 'text' => ...], ...]].
   */
  public static function processBody(string $html, int $level, string $prefix): array {
    $dom = Html::load($html);
    $xpath = new \DOMXPath($dom);
    $nodes = iterator_to_array($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6'));
    if (!$nodes) {
      return [$html, []];
    }
    // The highest heading in the text becomes one level below the title.
    $top = min(array_map(fn(\DOMElement $h) => (int) substr($h->tagName, 1), $nodes));
    $shift = ($level + 1) - $top;
    $toc = [];
    $used = [];
    foreach ($nodes as $h) {
      $old = (int) substr($h->tagName, 1);
      $new = max(1, min(6, $old + $shift));
      $text = trim(preg_replace('/\s+/u', ' ', $h->textContent));
      if ($new !== $old) {
        $replacement = $dom->createElement('h' . $new);
        foreach (iterator_to_array($h->attributes) as $attr) {
          $replacement->setAttribute($attr->name, $attr->value);
        }
        while ($h->firstChild) {
          $replacement->appendChild($h->firstChild);
        }
        $h->parentNode->replaceChild($replacement, $h);
        $h = $replacement;
      }
      if ($old === $top && $text !== '') {
        $hid = $h->getAttribute('id');
        if ($hid === '') {
          $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(\Drupal::service('transliteration')->transliterate(mb_substr($text, 0, 60), 'en'))), '-');
          $base = $prefix . '-' . ($slug ?: 'section');
          $hid = $base;
          $n = 2;
          while (isset($used[$hid])) {
            $hid = $base . '-' . $n++;
          }
          $h->setAttribute('id', $hid);
        }
        $used[$hid] = TRUE;
        $h->setAttribute('tabindex', '-1');
        $toc[] = ['id' => $hid, 'text' => $text];
      }
    }
    return [Html::serialize($dom), $toc];
  }

  /**
   * Renders formatted text to markup, keeping its cache metadata.
   */
  public static function html(array $text, CacheableMetadata $cacheability): string {
    if (trim(strip_tags($text['value'] ?? '', '<img>')) === '') {
      return '';
    }
    // Filtered with the format saved with the text; a missing or disabled
    // format falls back to plain text instead of rendering nothing.
    return FormattedText::render((string) $text['value'], $text['format'] ?? NULL, $cacheability, 'text in the "Accessible PDF alternative" block');
  }


  /**
   * Saved background (a theme name since the Meck color picker) to the
   * template modifier: color-faded-purple => faded-purple, color-white =>
   * white, none => none. Older short names still work.
   */
  public static function backgroundModifier(string $value): string {
    $value = (string) preg_replace('/^(bg-meckco-)?color-/', '', trim($value));
    return match ($value) {
      'faded-purple', 'white' => $value,
      '', 'none' => 'none',
      default => 'faded-purple',
    };
  }

}
