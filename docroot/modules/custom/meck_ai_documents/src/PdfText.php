<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * Puts pieces of printed text together as lines.
 *
 * Rows of a table come out with " | " between the columns, empty ones too, so
 * a value cannot be taken for one in the next column.
 */
final class PdfText {

  /**
   * What stands between two columns.
   */
  public const COLUMN = ' | ';

  /**
   * Before a line printed larger than the text, and one all in bold.
   */
  public const LARGE = '## ';
  public const BOLD = '# ';

  /**
   * Lines: [y, size, blank line above, pieces as [x1, x2, text],
   * all bold].
   *
   * A gap wider than a space starts a piece. A gap of 0.8 letter heights is
   * sure to be one between columns; a smaller one only when other lines have
   * it in the same place.
   */
  private array $lines = [];
  private ?array $last = NULL;

  /**
   * Pictures: [middle height, text that stands for it].
   */
  private array $pictures = [];

  /**
   * Letters printed in each size.
   */
  private array $sizes = [];

  /**
   * Adds a piece that starts at x, y and ends at x2, y2.
   */
  public function add(string $text, float $x, float $y, float $x2, float $y2, float $size, bool $bold = FALSE): void {
    if ($text === '') {
      return;
    }
    $letters = preg_match_all('/[\p{L}\p{N}]/u', $text);
    $this->sizes[(string) round($size, 1)] = ($this->sizes[(string) round($size, 1)] ?? 0) + $letters;
    $n = count($this->lines) - 1;
    if (!$this->last) {
      $this->lines[] = [$y, $size, FALSE, [[$x, $x2, $text]], $bold || !$letters];
    }
    else {
      [$lx, $ly, $ls] = $this->last;
      $now = max($size, $ls, 1.0);
      $down = abs($y - $ly);
      if ($down > 0.5 * $now) {
        // A new line; a big step is a new paragraph.
        $this->lines[] = [$y, $size, $down > 1.7 * $now, [[$x, $x2, $text]], $bold || !$letters];
      }
      else {
        $this->lines[$n][4] = $this->lines[$n][4] && ($bold || !$letters);
        $pieces = &$this->lines[$n][3];
        $p = count($pieces) - 1;
        if (trim($text) === '' || (trim($pieces[$p][2]) !== '' && $x - $lx <= 0.4 * $now && $x >= $lx - $now)) {
          $space = $x - $lx > 0.15 * $now || $x < $lx - $now;
          $pieces[$p][2] .= ($space && !str_ends_with($pieces[$p][2], ' ') && !str_starts_with($text, ' ') ? ' ' : '') . $text;
          if (trim($text) !== '') {
            $pieces[$p][1] = $x2;
          }
        }
        else {
          $pieces[] = [$x, $x2, $text];
        }
        unset($pieces);
      }
    }
    // Spaces alone do not count as print, so a gap made of them is a gap.
    $this->last = trim($text) === '' && $this->last && abs($y - $this->last[1]) < 0.5 ? $this->last : [$x2, $y2, $size];
  }

  /**
   * Adds a picture, between the lowest and highest y.
   */
  public function picture(string $token, float $y1, float $y2): void {
    $this->pictures[] = [($y1 + $y2) / 2, $token];
  }

  public function text(): string {
    $lines = array_values(array_filter(array_map(static function (array $line): array {
      $line[3] = self::glue(array_values(array_filter($line[3], static fn($p) => trim($p[2]) !== '')));
      return $line;
    }, $this->lines), static fn($line) => $line[3] !== []));
    // The size of most of the text.
    arsort($this->sizes);
    $body = (float) (array_key_first($this->sizes) ?? 0);
    $out = '';
    // Each picture goes after the line that is nearest above it.
    $after = [];
    foreach ($this->pictures as [$middle, $token]) {
      $at = -1;
      foreach ($lines as $i => $line) {
        if ($line[0] > $middle && ($at < 0 || $line[0] < $lines[$at][0])) {
          $at = $i;
        }
      }
      $after[$at][] = $token;
    }
    ksort($after);
    $place = static function (int $line) use (&$after): string {
      $text = '';
      foreach ($after as $at => $tokens) {
        if ($at <= $line) {
          $text .= "\n\n" . implode("\n\n", $tokens) . "\n\n";
          unset($after[$at]);
        }
      }
      return $text;
    };
    $out .= $place(-1);
    for ($i = 0; $i < count($lines); $i++) {
      [$end, $columns] = $this->table($lines, $i);
      $out .= $lines[$i][2] || $end ? "\n\n" : "\n";
      if (!$end) {
        $line = self::join($lines[$i][3], $lines[$i][1]);
        $short = mb_strlen($line) <= 100 && preg_match_all('/\p{L}/u', $line) > 2;
        $out .= ($short && $lines[$i][1] >= 1.25 * $body ? self::LARGE : ($short && !preg_match('/[.,;]$/', $line) && $lines[$i][4] && $lines[$i][1] >= 0.95 * $body ? self::BOLD : '')) . $line . $place($i);
        continue;
      }
      // Cells of one row can be drawn out of order, after the second line of
      // the first cell.
      $print = array_slice($lines, $i, $end - $i + 1);
      usort($print, static fn($a, $b) => abs($a[0] - $b[0]) < 0.3 * max($a[1], 1) ? 0 : $b[0] <=> $a[0]);
      $rows = [];
      $y = NULL;
      foreach ($print as $line) {
        if ($y === NULL || abs($line[0] - $y) >= 0.3 * max($line[1], 1)) {
          $rows[] = array_fill(0, count($columns), '');
          $y = $line[0];
        }
        $cells = &$rows[count($rows) - 1];
        foreach ($line[3] as $piece) {
          $c = self::column($piece, $columns);
          $cells[$c] = trim($cells[$c] . ' ' . trim($piece[2]));
        }
        unset($cells);
      }
      $rows = array_map(static fn($cells) => implode(self::COLUMN, $cells), $rows);
      $i = $end;
      $out .= implode("\n", $rows) . (isset($lines[$end + 1]) ? "\n" : '') . $place($i);
    }
    $text = strtr($out, ["\u{00A0}" => ' ', "\u{00AD}" => '', "\u{FB00}" => 'ff', "\u{FB01}" => 'fi', "\u{FB02}" => 'fl', "\u{FB03}" => 'ffi', "\u{FB04}" => 'ffl', "\t" => ' ']);
    $text = (string) preg_replace('/[\x00-\x08\x0B-\x1F]/', '', $text);
    return trim((string) preg_replace("/\n{3,}/", "\n\n", $text), "\n ");
  }

  private static function join(array $pieces, float $size): string {
    $out = '';
    foreach ($pieces as $i => $p) {
      $out .= ($i ? ($p[0] - $pieces[$i - 1][1] > 3 * $size ? '   ' : ' ') : '') . trim($p[2]);
    }
    return $out;
  }

  /**
   * A bullet, an item number or a dollar sign belongs to what follows it.
   */
  private static function glue(array $pieces): array {
    $out = [];
    foreach ($pieces as $i => $piece) {
      $before = $out ? trim(end($out)[2]) : '';
      if ($before === '$' || (count($out) === 1 && $i === 1 && preg_match('/^(?:[•▪◦●■\-–o*]|\(?(?:\d{1,2}|[a-z])[.)])$/u', $before))) {
        $last = array_pop($out);
        $out[] = [$last[0], $piece[1], $before . ' ' . ltrim($piece[2])];
        continue;
      }
      $out[] = $piece;
    }
    return $out;
  }

  /**
   * How many pieces a line has, counting only gaps that are sure.
   */
  private static function sure(array $pieces, float $size): int {
    $n = 1;
    foreach ($pieces as $i => $p) {
      $n += $i && $p[0] - $pieces[$i - 1][1] > 0.8 * $size ? 1 : 0;
    }
    return $n;
  }

  /**
   * The table that starts at a line.
   *
   * Columns are the places where no line of the table prints between them.
   *
   * @return array{0: int, 1: array}
   *   The last line (0 for no table) and the columns as [x1, x2].
   */
  private function table(array $lines, int $start): array {
    if (self::sure($lines[$start][3], $lines[$start][1]) < 2) {
      return [0, []];
    }
    $columns = [];
    $end = $rows = $most = 0;
    for ($i = $start; $i < count($lines); $i++) {
      [$y, $size, , $pieces] = $lines[$i];
      if ($i > $start && abs($y - $lines[$i - 1][0]) > 4 * max($size, 1)) {
        break;
      }
      if (count($pieces) === 1) {
        // The rest of a cell, or a label; a line across columns ends it.
        if (count(array_filter($columns, static fn($c) => $pieces[0][0] < $c[1] && $pieces[0][1] > $c[0])) > 1) {
          break;
        }
        continue;
      }
      $new = self::merge([...$columns, ...array_map(static fn($p) => [$p[0], $p[1]], $pieces)]);
      $sure = max($most, self::sure($pieces, $size));
      if (count($new) < max(2, $sure)) {
        break;
      }
      // Something printed where the rows above have a gap: other rows, such as
      // the totals below a table.
      if ($rows >= 3 && count($new) > count($columns) && $new[0][0] >= $columns[0][0] - 1 && end($new)[1] <= end($columns)[1] + 1) {
        break;
      }
      $most = $sure;
      $columns = $new;
      $end = $i;
      $rows++;
    }
    // The rest of the last row's cells, in a later column.
    for ($i = $end + 1; $end && $i < count($lines) && count($lines[$i][3]) === 1; $i++) {
      $piece = $lines[$i][3][0];
      $c = self::column($piece, $columns);
      if (!$c || abs($piece[0] - $columns[$c][0]) > 2 || abs($lines[$i][0] - $lines[$end][0]) > 1.5 * max($lines[$i][1], 1)) {
        break;
      }
      $end = $i;
    }
    return $rows >= 3 || ($rows === 2 && count($columns) > 2) ? [$end, $columns] : [0, []];
  }

  /**
   * Joins the stretches that overlap.
   */
  private static function merge(array $parts): array {
    usort($parts, static fn($a, $b) => $a[0] <=> $b[0]);
    $out = [];
    foreach ($parts as $part) {
      if ($out && $part[0] < end($out)[1]) {
        $out[count($out) - 1][1] = max(end($out)[1], $part[1]);
      }
      else {
        $out[] = $part;
      }
    }
    return $out;
  }

  /**
   * The column a piece is in, or is nearest to.
   */
  private static function column(array $piece, array $columns): int {
    $best = 0;
    $most = -INF;
    foreach ($columns as $i => $c) {
      $over = min($piece[1], $c[1]) - max($piece[0], $c[0]);
      if ($over > $most) {
        [$best, $most] = [$i, $over];
      }
    }
    return $best;
  }

}
