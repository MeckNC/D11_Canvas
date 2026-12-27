<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * Puts pieces of printed text together as lines.
 */
final class PdfText {

  private string $out = '';
  private ?array $last = NULL;

  /**
   * Adds a piece that starts at x, y and ends at x2, y2.
   */
  public function add(string $text, float $x, float $y, float $x2, float $y2, float $size): void {
    if ($text === '') {
      return;
    }
    if ($this->last) {
      [$lx, $ly, $ls] = $this->last;
      $size_now = max($size, $ls, 1.0);
      $down = abs($y - $ly);
      if ($down > 0.5 * $size_now) {
        // A new line; a big step is a new paragraph.
        $this->out = rtrim($this->out, ' ') . ($down > 1.7 * $size_now ? "\n\n" : "\n");
      }
      elseif ($x - $lx > 0.15 * $size_now || $x < $lx - $size_now) {
        $this->out .= str_ends_with($this->out, ' ') || str_starts_with($text, ' ') ? '' : ($x - $lx > 3 * $size_now ? '   ' : ' ');
      }
    }
    $this->out .= $text;
    $this->last = [$x2, $y2, $size];
  }

  public function text(): string {
    $text = strtr($this->out, ["\u{00A0}" => ' ', "\u{00AD}" => '', "\u{FB00}" => 'ff', "\u{FB01}" => 'fi', "\u{FB02}" => 'fl', "\u{FB03}" => 'ffi', "\u{FB04}" => 'ffl', "\t" => ' ']);
    $text = (string) preg_replace('/[\x00-\x08\x0B-\x1F]/', '', $text);
    return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
  }

}
