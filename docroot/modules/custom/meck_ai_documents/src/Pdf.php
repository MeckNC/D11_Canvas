<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

/**
 * Reads a PDF: its text, and what a screen reader needs from it.
 *
 * Plain PHP, so it runs on every County server with nothing to install. It
 * covers what office programs, browsers and scanners make. A file it cannot
 * read is reported as such, never as good.
 */
final class Pdf {

  /**
   * Object number => [dictionary or value, start of stream, or NULL].
   */
  private array $objects = [];
  private array $trailer = [];
  private array $fonts = [];
  private array $pages = [];

  /**
   * Common glyph names that are not one letter.
   */
  private const GLYPHS = ['space' => ' ', 'exclam' => '!', 'quotedbl' => '"', 'numbersign' => '#', 'dollar' => '$', 'percent' => '%', 'ampersand' => '&', 'quotesingle' => "'", 'quoteright' => '’', 'quoteleft' => '‘', 'parenleft' => '(', 'parenright' => ')', 'asterisk' => '*', 'plus' => '+', 'comma' => ',', 'hyphen' => '-', 'minus' => '−', 'period' => '.', 'slash' => '/', 'zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'colon' => ':', 'semicolon' => ';', 'less' => '<', 'equal' => '=', 'greater' => '>', 'question' => '?', 'at' => '@', 'bracketleft' => '[', 'backslash' => '\\', 'bracketright' => ']', 'underscore' => '_', 'braceleft' => '{', 'bar' => '|', 'braceright' => '}', 'bullet' => '•', 'endash' => '–', 'emdash' => '—', 'quotedblleft' => '“', 'quotedblright' => '”', 'ellipsis' => '…', 'fi' => 'fi', 'fl' => 'fl', 'ff' => 'ff', 'ffi' => 'ffi', 'ffl' => 'ffl', 'degree' => '°', 'section' => '§', 'copyright' => '©', 'registered' => '®', 'trademark' => '™', 'eacute' => 'é', 'aacute' => 'á', 'iacute' => 'í', 'oacute' => 'ó', 'uacute' => 'ú', 'ntilde' => 'ñ', 'Ntilde' => 'Ñ', 'onehalf' => '½', 'onequarter' => '¼', 'threequarters' => '¾', 'cent' => '¢', 'nbspace' => ' ', 'dotlessi' => 'ı'];

  /**
   * @param string $data
   *   The file.
   *
   * @throws \RuntimeException
   *   In plain words.
   */
  public function __construct(private readonly string $data) {
    if (!str_contains(substr($data, 0, 1024), '%PDF-')) {
      throw new \RuntimeException('This is not a PDF.');
    }
    $this->index();
    if (isset($this->trailer['Encrypt'])) {
      throw new \RuntimeException('The file is locked (encrypted), so its text could not be checked.');
    }
    $this->pages = $this->pageList();
    if (!$this->pages) {
      throw new \RuntimeException('The file is damaged, or it uses a format that cannot be read here.');
    }
  }

  // ---------------------------------------------------------------------
  // Structure.
  // ---------------------------------------------------------------------

  /**
   * Finds the objects without trusting the file's own table.
   */
  private function index(): void {
    $at = 0;
    $length = strlen($this->data);
    while ($at < $length && preg_match('/(?<!\d)(\d{1,10})\s+\d{1,5}\s+obj\b|\btrailer\b/', $this->data, $m, PREG_OFFSET_CAPTURE, $at)) {
      $start = $m[0][1] + strlen($m[0][0]);
      $p = $start;
      $value = self::value($this->data, $p);
      if (($m[1][0] ?? '') === '') {
        $this->trailer = (is_array($value) ? $value : []) + $this->trailer;
        $at = max($p, $start);
        continue;
      }
      $stream = NULL;
      if (is_array($value) && preg_match('/\G\s*stream(\r\n|\n|\r)/', $this->data, $s, 0, $p)) {
        $from = $p + strlen($s[0]);
        $size = $value['Length'] ?? NULL;
        $to = is_int($size) && preg_match('/\G\s*endstream/', $this->data, $e, 0, min($length, $from + $size)) ? $from + $size : strpos($this->data, 'endstream', $from);
        $to = $to === FALSE ? $length : $to;
        $stream = [$from, $to - $from];
        $p = $to;
      }
      $this->objects[(int) $m[1][0]] = [$value, $stream];
      if (is_array($value) && ($value['Type'] ?? '') === '/XRef') {
        $this->trailer = array_diff_key($value, ['Length' => 0, 'Filter' => 0, 'W' => 0]) + $this->trailer;
      }
      $at = max($p, $start);
    }
    // Objects packed in streams; a loose object with the same number wins
    // only when it came later, which is rare enough to ignore.
    foreach ($this->objects as $n => [$value]) {
      if (is_array($value) && ($value['Type'] ?? '') === '/ObjStm' && !isset($this->trailer['Encrypt'])) {
        $body = $this->stream($n);
        $first = (int) $this->get($value['First'] ?? 0);
        $numbers = preg_split('/\s+/', trim(substr($body, 0, $first)));
        for ($i = 0; $i + 1 < count($numbers); $i += 2) {
          $p = $first + (int) $numbers[$i + 1];
          $this->objects[(int) $numbers[$i]] ??= [self::value($body, $p), NULL];
        }
      }
    }
  }

  /**
   * Reads one value: dictionaries and arrays are arrays, names are "/Name",
   * strings are PdfString, references are PdfRef.
   */
  private static function value(string $s, int &$p, int $depth = 0): mixed {
    $n = strlen($s);
    self::skip($s, $p, $n);
    if ($p >= $n || $depth > 60) {
      return NULL;
    }
    $c = $s[$p];
    if ($c === '<' && ($s[$p + 1] ?? '') === '<') {
      $p += 2;
      $out = [];
      while (TRUE) {
        self::skip($s, $p, $n);
        if ($p >= $n) {
          return $out;
        }
        if ($s[$p] === '>') {
          $p += 2;
          return $out;
        }
        if ($s[$p] !== '/') {
          $p++;
          continue;
        }
        $key = substr((string) self::value($s, $p, $depth + 1), 1);
        $out[$key] = self::value($s, $p, $depth + 1);
      }
    }
    if ($c === '[') {
      $p++;
      $out = [];
      while (TRUE) {
        self::skip($s, $p, $n);
        if ($p >= $n || $s[$p] === ']') {
          $p++;
          return $out;
        }
        $before = $p;
        $out[] = self::value($s, $p, $depth + 1);
        $p = max($p, $before + 1);
      }
    }
    if ($c === '/') {
      $size = strcspn($s, " \t\r\n\f\0/<>[](){}%", $p + 1);
      $name = substr($s, $p, $size + 1);
      $p += $size + 1;
      return preg_replace_callback('/#([0-9a-f]{2})/i', static fn($m) => chr(hexdec($m[1])), $name);
    }
    if ($c === '(') {
      $out = '';
      $open = 1;
      for ($p++; $p < $n; $p++) {
        $c = $s[$p];
        if ($c === '\\') {
          $c = $s[++$p] ?? '';
          if ($c >= '0' && $c <= '7') {
            preg_match('/\G[0-7]{1,3}/', $s, $m, 0, $p);
            $out .= chr(octdec($m[0]) & 255);
            $p += strlen($m[0]) - 1;
          }
          elseif ($c === "\r") {
            $p += ($s[$p + 1] ?? '') === "\n" ? 1 : 0;
          }
          elseif ($c !== "\n") {
            $out .= ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"][$c] ?? $c;
          }
          continue;
        }
        $open += $c === '(' ? 1 : ($c === ')' ? -1 : 0);
        if (!$open) {
          $p++;
          break;
        }
        $out .= $c;
      }
      return new PdfString($out);
    }
    if ($c === '<') {
      $end = strpos($s, '>', $p);
      $end = $end === FALSE ? $n : $end;
      $hex = preg_replace('/[^0-9a-f]/i', '', substr($s, $p, $end - $p));
      $p = $end + 1;
      return new PdfString((string) hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex));
    }
    if (preg_match('/\G(\d+)\s+\d+\s+R\b/', $s, $m, 0, $p)) {
      $p += strlen($m[0]);
      return new PdfRef((int) $m[1]);
    }
    if (preg_match('/\G[+-]?(?:\d+\.?\d*|\.\d+)/', $s, $m, 0, $p)) {
      $p += strlen($m[0]);
      return str_contains($m[0], '.') ? (float) $m[0] : (int) $m[0];
    }
    if (preg_match('/\G[A-Za-z\'"*][\w*]*/', $s, $m, 0, $p)) {
      if (in_array($m[0], ['endobj', 'stream', 'endstream'], TRUE)) {
        return NULL;
      }
      $p += strlen($m[0]);
      return ['true' => TRUE, 'false' => FALSE, 'null' => NULL][$m[0]] ?? $m[0];
    }
    return NULL;
  }

  private static function skip(string $s, int &$p, int $n): void {
    while ($p < $n) {
      $p += strspn($s, " \t\r\n\f\0", $p);
      if ($p < $n && $s[$p] === '%') {
        $p += strcspn($s, "\r\n", $p);
        continue;
      }
      return;
    }
  }

  /**
   * Follows a reference.
   */
  private function get(mixed $value): mixed {
    for ($i = 0; $value instanceof PdfRef && $i < 20; $i++) {
      $value = $this->objects[$value->number][0] ?? NULL;
    }
    return $value;
  }

  private function dict(mixed $value): array {
    $value = $this->get($value);
    return is_array($value) ? $value : [];
  }

  /**
   * A stream's content, unpacked; '' for one packed in a way not read here.
   */
  private function stream(int $number): string {
    [$value, $at] = $this->objects[$number] ?? [NULL, NULL];
    if (!$at) {
      return '';
    }
    $data = substr($this->data, $at[0], $at[1]);
    $filters = $this->get($value['Filter'] ?? []);
    foreach (is_array($filters) ? $filters : [$filters] as $filter) {
      $data = match ($this->get($filter)) {
        '/FlateDecode', '/Fl' => self::inflate($data),
        '/ASCII85Decode', '/A85' => self::ascii85($data),
        '/ASCIIHexDecode', '/AHx' => (string) @hex2bin(preg_replace('/[^0-9a-f]/i', '', strtok($data, '>'))),
        // A JPEG picture is left as it is.
        '/DCTDecode' => $data,
        default => '',
      };
    }
    return $data;
  }

  private static function inflate(string $data): string {
    $max = 64 * 1024 * 1024;
    $out = @gzuncompress($data, $max);
    if ($out === FALSE) {
      // A damaged end: keep what can be read.
      $context = inflate_init(ZLIB_ENCODING_DEFLATE);
      $out = $context ? (string) @inflate_add($context, $data, ZLIB_SYNC_FLUSH) : '';
    }
    return $out;
  }

  private static function ascii85(string $data): string {
    $data = preg_replace('/\s+|^<~/', '', explode('~>', $data)[0]);
    $out = '';
    $group = '';
    foreach (str_split($data) as $c) {
      if ($c === 'z' && $group === '') {
        $out .= "\0\0\0\0";
        continue;
      }
      $group .= $c;
      if (strlen($group) === 5) {
        $out .= self::group85($group);
        $group = '';
      }
    }
    return strlen($group) > 1 ? $out . substr(self::group85(str_pad($group, 5, 'u')), 0, strlen($group) - 1) : $out;
  }

  private static function group85(string $group): string {
    $n = 0;
    foreach (str_split($group) as $c) {
      $n = $n * 85 + ord($c) - 33;
    }
    return pack('N', $n & 0xFFFFFFFF);
  }

  private function catalog(): array {
    $root = $this->dict($this->trailer['Root'] ?? NULL);
    if (!$root) {
      foreach ($this->objects as [$value]) {
        if (is_array($value) && ($value['Type'] ?? '') === '/Catalog') {
          $root = $value;
        }
      }
    }
    return $root;
  }

  /**
   * The pages, each with the resources it inherits.
   */
  private function pageList(): array {
    $out = [];
    $seen = [];
    $walk = function (mixed $ref, array $resources) use (&$walk, &$out, &$seen): void {
      if ($ref instanceof PdfRef) {
        if (isset($seen[$ref->number])) {
          return;
        }
        $seen[$ref->number] = TRUE;
      }
      $node = $this->dict($ref);
      $resources = $this->dict($node['Resources'] ?? NULL) ?: $resources;
      if (isset($node['Kids'])) {
        foreach ((array) $this->get($node['Kids']) as $kid) {
          $walk($kid, $resources);
        }
      }
      elseif ($node) {
        $out[] = ['Resources' => $resources] + $node;
      }
    };
    $walk($this->catalog()['Pages'] ?? NULL, []);
    return $out;
  }

  // ---------------------------------------------------------------------
  // Text.
  // ---------------------------------------------------------------------

  public function pageCount(): int {
    return count($this->pages);
  }

  /**
   * One page's text, a line for each line of print.
   */
  public function text(int $page): string {
    $p = $this->pages[$page] ?? [];
    $state = new PdfText();
    $contents = $p['Contents'] ?? NULL;
    $list = $this->get($contents);
    $refs = is_array($list) && array_is_list($list) ? $list : [$contents];
    $code = '';
    foreach ($refs as $ref) {
      $code .= $ref instanceof PdfRef ? $this->stream($ref->number) . "\n" : '';
    }
    $this->run($code, $p['Resources'] ?? [], $state, [1, 0, 0, 1, 0, 0], 0);
    return $state->text();
  }

  /**
   * Runs a page's drawing instructions, keeping only the text.
   */
  private function run(string $code, array $resources, PdfText $state, array $ctm, int $depth): void {
    $fonts = $this->dict($resources['Font'] ?? NULL);
    $forms = $this->dict($resources['XObject'] ?? NULL);
    $stack = [];
    $args = [];
    $marks = [];
    $tm = $line = [1, 0, 0, 1, 0, 0];
    $font = NULL;
    $size = 1.0;
    $leading = 0.0;
    $spacing = $word = 0.0;
    $scale = 1.0;
    $p = 0;
    $n = strlen($code);
    $show = function (string $bytes) use (&$tm, &$font, &$size, &$ctm, &$marks, &$spacing, &$word, &$scale, $state): void {
      if (!$font) {
        return;
      }
      $at = self::times($tm, $ctm);
      $width = 0.0;
      $text = '';
      foreach ($this->decode($font, $bytes) as [$char, $w, $is_space]) {
        $text .= $char;
        $width += ($w / 1000 * $size + $spacing + ($is_space ? $word : 0)) * $scale;
      }
      $tm = self::times([1, 0, 0, 1, $width, 0], $tm);
      $end = self::times($tm, $ctm);
      if (!in_array('/Artifact', $marks, TRUE)) {
        $state->add($text, $at[4], $at[5], $end[4], $end[5], abs($size) * hypot($at[2], $at[3]), $font['bold']);
      }
    };
    while (TRUE) {
      self::skip($code, $p, $n);
      if ($p >= $n) {
        break;
      }
      $before = $p;
      $c = $code[$p];
      if (ctype_alpha($c) || $c === "'" || $c === '"') {
        preg_match('/\G(?:[A-Za-z][A-Za-z0-9]*\*?|[\'"])/', $code, $m, 0, $p);
        $p += strlen($m[0]);
        $op = $m[0];
        if ($op === 'true' || $op === 'false' || $op === 'null') {
          $args[] = $op === 'true';
          continue;
        }
        $number = static fn(int $i): float => is_int($args[$i] ?? NULL) || is_float($args[$i] ?? NULL) ? (float) $args[$i] : 0.0;
        $matrix = static fn(): array => array_map($number, range(0, 5));
        switch ($op) {
          case 'q':
            $stack[] = [$ctm, $font, $size, $leading, $spacing, $word, $scale];
            break;

          case 'Q':
            if ($stack) {
              [$ctm, $font, $size, $leading, $spacing, $word, $scale] = array_pop($stack);
            }
            break;

          case 'cm':
            $ctm = self::times($matrix(), $ctm);
            break;

          case 'BT':
            $tm = $line = [1, 0, 0, 1, 0, 0];
            break;

          case 'Tf':
            $font = $this->font($fonts[substr((string) (is_string($args[0] ?? NULL) ? $args[0] : ''), 1)] ?? NULL);
            $size = $number(1);
            break;

          case 'TL':
            $leading = $number(0);
            break;

          case 'Tc':
            $spacing = $number(0);
            break;

          case 'Tw':
            $word = $number(0);
            break;

          case 'Tz':
            $scale = $number(0) / 100;
            break;

          case 'Td':
          case 'TD':
            $leading = $op === 'TD' ? -$number(1) : $leading;
            $tm = $line = self::times([1, 0, 0, 1, $number(0), $number(1)], $line);
            break;

          case 'Tm':
            $tm = $line = $matrix();
            break;

          case 'T*':
            $tm = $line = self::times([1, 0, 0, 1, 0, -$leading], $line);
            break;

          case "'":
          case '"':
            if ($op === '"') {
              [$word, $spacing] = [$number(0), $number(1)];
            }
            $tm = $line = self::times([1, 0, 0, 1, 0, -$leading], $line);
            // Then as Tj.
          case 'Tj':
            $last = end($args);
            if ($last instanceof PdfString) {
              $show($last->bytes);
            }
            break;

          case 'TJ':
            foreach (is_array($args[0] ?? NULL) ? $args[0] : [] as $part) {
              if ($part instanceof PdfString) {
                $show($part->bytes);
              }
              elseif (is_int($part) || is_float($part)) {
                $tm = self::times([1, 0, 0, 1, -$part / 1000 * $size * $scale, 0], $tm);
              }
            }
            break;

          case 'BMC':
          case 'BDC':
            $marks[] = $args[0] ?? '';
            break;

          case 'EMC':
            array_pop($marks);
            break;

          case 'Do':
            $ref = $forms[substr((string) (is_string($args[0] ?? NULL) ? $args[0] : ''), 1)] ?? NULL;
            $form = $this->dict($ref);
            if ($ref instanceof PdfRef && ($form['Subtype'] ?? '') === '/Form' && $depth < 8 && !in_array('/Artifact', $marks, TRUE)) {
              $m = $this->get($form['Matrix'] ?? NULL);
              $this->run($this->stream($ref->number), $this->dict($form['Resources'] ?? NULL) ?: $resources, $state, is_array($m) && count($m) === 6 ? self::times(array_map('floatval', $m), $ctm) : $ctm, $depth + 1);
            }
            break;

          case 'BI':
            // A picture in the code itself.
            $p = preg_match('/\sEI(?=\s|$)/', $code, $m, PREG_OFFSET_CAPTURE, $p) ? $m[0][1] + 3 : $n;
            break;
        }
        $args = [];
        continue;
      }
      $args[] = self::value($code, $p);
      if ($p <= $before) {
        $p = $before + 1;
      }
      if (count($args) > 40) {
        array_shift($args);
      }
    }
  }

  private static function times(array $a, array $b): array {
    return [
      $a[0] * $b[0] + $a[1] * $b[2], $a[0] * $b[1] + $a[1] * $b[3],
      $a[2] * $b[0] + $a[3] * $b[2], $a[2] * $b[1] + $a[3] * $b[3],
      $a[4] * $b[0] + $a[5] * $b[2] + $b[4], $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
    ];
  }

  /**
   * What is needed to turn a font's codes into letters.
   */
  private function font(mixed $ref): ?array {
    $key = $ref instanceof PdfRef ? $ref->number : NULL;
    if ($key !== NULL && isset($this->fonts[$key])) {
      return $this->fonts[$key];
    }
    $f = $this->dict($ref);
    if (!$f) {
      return NULL;
    }
    $wide = ($f['Subtype'] ?? '') === '/Type0';
    $name = $this->get($f['BaseFont'] ?? '');
    $out = ['bold' => is_string($name) && preg_match('/bold|black|heavy|cmbx|semibold|demi/i', $name) === 1, 'wide' => $wide, 'map' => [], 'widths' => [], 'default' => $wide ? 1000 : 500, 'mac' => FALSE];
    if (($f['ToUnicode'] ?? NULL) instanceof PdfRef) {
      $out['map'] = self::cmap($this->stream($f['ToUnicode']->number));
    }
    if ($wide) {
      $kid = $this->dict(((array) $this->get($f['DescendantFonts'] ?? []))[0] ?? NULL);
      $out['default'] = (float) ($this->get($kid['DW'] ?? 1000) ?: 1000);
      $w = array_map(fn($v) => $this->get($v), (array) $this->get($kid['W'] ?? []));
      for ($i = 0; $i < count($w); $i++) {
        if (is_array($w[$i + 1] ?? NULL)) {
          foreach ($w[$i + 1] as $j => $width) {
            $out['widths'][(int) $w[$i] + $j] = (float) $this->get($width);
          }
          $i++;
        }
        elseif (isset($w[$i + 2]) && $w[$i + 1] - $w[$i] < 65536) {
          for ($code = (int) $w[$i]; $code <= $w[$i + 1]; $code++) {
            $out['widths'][$code] = (float) $w[$i + 2];
          }
          $i += 2;
        }
      }
    }
    else {
      $first = (int) $this->get($f['FirstChar'] ?? 0);
      foreach ((array) $this->get($f['Widths'] ?? []) as $i => $width) {
        $out['widths'][$first + $i] = (float) $this->get($width);
      }
      if (!$out['widths']) {
        $base = $this->get($f['BaseFont'] ?? '');
        $out['widths'] = StandardFonts::widths(is_string($base) ? $base : '');
      }
      $encoding = $this->get($f['Encoding'] ?? NULL);
      $base = is_array($encoding) ? $this->get($encoding['BaseEncoding'] ?? NULL) : $encoding;
      $out['mac'] = $base === '/MacRomanEncoding';
      $code = 0;
      foreach (is_array($encoding) ? (array) $this->get($encoding['Differences'] ?? []) : [] as $item) {
        if (is_int($item)) {
          $code = $item;
          continue;
        }
        $name = substr((string) $item, 1);
        $char = self::GLYPHS[$name] ?? (strlen($name) === 1 ? $name : (preg_match('/^uni([0-9A-F]{4})/', $name, $m) ? mb_chr(hexdec($m[1])) : NULL));
        if (is_string($char)) {
          $out['map'][$code] ??= $char;
        }
        $code++;
      }
      // Pictures of letters with no letters behind them.
      $out['blind'] = ($f['Subtype'] ?? '') === '/Type3' && !$out['map'];
    }
    if ($key !== NULL) {
      $this->fonts[$key] = $out;
    }
    return $out;
  }

  /**
   * Code => text, from a ToUnicode table.
   */
  private static function cmap(string $s): array {
    $map = [];
    $text = static fn(string $hex): string => (string) @mb_convert_encoding((string) hex2bin(strlen($hex) % 4 ? str_pad($hex, (int) ceil(strlen($hex) / 4) * 4, '0', STR_PAD_LEFT) : $hex), 'UTF-8', 'UTF-16BE');
    preg_match_all('/beginbfchar(.*?)endbfchar/s', $s, $blocks);
    foreach ($blocks[1] as $block) {
      preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f\s]*)>/i', $block, $m, PREG_SET_ORDER);
      foreach ($m as [, $from, $to]) {
        $map[hexdec($from)] = $text(preg_replace('/\s+/', '', $to));
      }
    }
    preg_match_all('/beginbfrange(.*?)endbfrange/s', $s, $blocks);
    foreach ($blocks[1] as $block) {
      preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f]+)>\s*(?:<([0-9a-f]+)>|\[(.*?)\])/is', $block, $m, PREG_SET_ORDER);
      foreach ($m as $r) {
        [$from, $to] = [hexdec($r[1]), min(hexdec($r[2]), hexdec($r[1]) + 65535)];
        if (($r[3] ?? '') !== '') {
          $base = substr($r[3], 0, -4);
          $last = hexdec(substr($r[3], -4));
          for ($code = $from; $code <= $to; $code++) {
            $map[$code] = $text($base . sprintf('%04x', $last + $code - $from));
          }
        }
        else {
          preg_match_all('/<([0-9a-f]+)>/i', $r[4] ?? '', $list);
          foreach ($list[1] as $i => $hex) {
            $map[$from + $i] = $text($hex);
          }
        }
      }
    }
    return $map;
  }

  /**
   * [letters, width, is a space] for each code.
   */
  private function decode(array $font, string $bytes): array {
    $out = [];
    foreach ($font['wide'] ? array_map(static fn($b) => hexdec(bin2hex($b)), $bytes === '' ? [] : str_split($bytes, 2)) : array_map('ord', $bytes === '' ? [] : str_split($bytes)) as $code) {
      $char = $font['map'][$code] ?? NULL;
      if ($char === NULL) {
        $char = $font['wide'] || !empty($font['blind']) ? "\u{FFFD}" : (string) @iconv($font['mac'] ? 'MACINTOSH' : 'CP1252', 'UTF-8//IGNORE', chr($code));
      }
      $out[] = [$char, $font['widths'][$code] ?? $font['default'], !$font['wide'] && $code === 32];
    }
    return $out;
  }

  // ---------------------------------------------------------------------
  // What a screen reader needs.
  // ---------------------------------------------------------------------

  /**
   * Facts about the file, for DocumentRules.
   */
  public function facts(): array {
    $catalog = $this->catalog();
    $info = $this->dict($this->trailer['Info'] ?? NULL);
    $title = $this->words($info['Title'] ?? NULL);
    if ($title === '' && ($catalog['Metadata'] ?? NULL) instanceof PdfRef && preg_match('~<dc:title>.*?<rdf:li[^>]*>(.*?)</rdf:li>~s', $this->stream($catalog['Metadata']->number), $m)) {
      $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_XML1));
    }
    $out = [
      'pages' => count($this->pages),
      'title' => $title,
      'shows_title' => $this->get($this->dict($catalog['ViewerPreferences'] ?? NULL)['DisplayDocTitle'] ?? FALSE) === TRUE,
      'lang' => $this->words($catalog['Lang'] ?? NULL),
      'tagged' => $this->get($this->dict($catalog['MarkInfo'] ?? NULL)['Marked'] ?? FALSE) === TRUE && $this->dict($catalog['StructTreeRoot'] ?? NULL) !== [],
      'bookmarks' => isset($this->dict($catalog['Outlines'] ?? NULL)['First']),
      'headings' => 0, 'figures' => 0, 'figures_no_alt' => 0, 'tables' => 0, 'tables_no_header' => 0,
      'fields' => 0, 'fields_no_label' => 0, 'pictures' => 0, 'letters' => 0, 'unknown' => 0, 'pages_no_text' => [],
      'created' => preg_match('/(\d{4})(\d\d)(\d\d)/', $this->words($info['ModDate'] ?? $info['CreationDate'] ?? NULL), $m) ? "$m[1]-$m[2]-$m[3]" : '',
    ];
    if ($out['tagged']) {
      $this->structure($this->dict($catalog['StructTreeRoot']), $out);
    }
    foreach ((array) $this->get($this->dict($catalog['AcroForm'] ?? NULL)['Fields'] ?? []) as $field) {
      $field = $this->dict($field);
      $out['fields']++;
      $out['fields_no_label'] += $this->words($field['TU'] ?? NULL) === '' ? 1 : 0;
    }
    foreach (array_keys($this->pages) as $i) {
      $text = $this->text($i);
      $letters = preg_match_all('/[\p{L}\p{N}]/u', $text);
      $unknown = substr_count($text, "\u{FFFD}");
      $out['letters'] += $letters;
      $out['unknown'] += $unknown;
      $pictures = count($this->pictures($i));
      $out['pictures'] += $pictures;
      if ($letters + $unknown < 15 && $pictures) {
        $out['pages_no_text'][] = $i + 1;
      }
    }
    return $out;
  }

  /**
   * Pictures on a page that are big enough to matter.
   *
   * @return array<int, array{ref: \Drupal\meck_ai_documents\PdfRef, width: int, height: int, jpeg: bool}>
   */
  public function pictures(int $page): array {
    $out = [];
    foreach ($this->dict($this->pages[$page]['Resources']['XObject'] ?? NULL) as $ref) {
      $x = $this->dict($ref);
      [$w, $h] = [(int) $this->get($x['Width'] ?? 0), (int) $this->get($x['Height'] ?? 0)];
      if (($x['Subtype'] ?? '') === '/Image' && $w >= 100 && $h >= 100 && $ref instanceof PdfRef) {
        $filters = (array) $this->get($x['Filter'] ?? '');
        $out[] = ['ref' => $ref, 'width' => $w, 'height' => $h, 'jpeg' => $this->get(end($filters)) === '/DCTDecode'];
      }
    }
    return $out;
  }

  /**
   * The scan of a page, when the page is one JPEG picture.
   */
  public function scan(int $page): ?string {
    $pictures = $this->pictures($page);
    if (count($pictures) !== 1 || !$pictures[0]['jpeg'] || $pictures[0]['width'] < 600) {
      return NULL;
    }
    $jpeg = $this->stream($pictures[0]['ref']->number);
    return str_starts_with($jpeg, "\xFF\xD8") ? $jpeg : NULL;
  }

  /**
   * Counts headings, pictures and tables in the tags.
   */
  private function structure(array $root, array &$out): void {
    $roles = $this->dict($root['RoleMap'] ?? NULL);
    $seen = [];
    $has = function (mixed $node, string $type) use (&$has, $roles, &$seen): bool {
      foreach ($this->kids($node) as $kid) {
        if ($this->role($kid, $roles) === $type || $has($kid, $type)) {
          return TRUE;
        }
      }
      return FALSE;
    };
    $todo = $this->kids($root);
    $steps = 0;
    while ($todo && $steps++ < 100000) {
      $node = array_pop($todo);
      $role = $this->role($node, $roles);
      if (preg_match('/^H[1-6]?$|^Title$/', $role)) {
        $out['headings']++;
      }
      elseif ($role === 'Figure') {
        $out['figures']++;
        $out['figures_no_alt'] += $this->words($node['Alt'] ?? $node['ActualText'] ?? NULL) === '' ? 1 : 0;
      }
      elseif ($role === 'Table') {
        $out['tables']++;
        $out['tables_no_header'] += $has($node, 'TH') ? 0 : 1;
      }
      array_push($todo, ...$this->kids($node));
    }
  }

  private function role(array $node, array $roles): string {
    $role = (string) (is_string($s = $this->get($node['S'] ?? '')) ? $s : '');
    for ($i = 0; $i < 5 && isset($roles[substr($role, 1)]); $i++) {
      $next = $this->get($roles[substr($role, 1)]);
      if (!is_string($next) || $next === $role) {
        break;
      }
      $role = $next;
    }
    return substr($role, 1);
  }

  private function kids(array $node): array {
    $kids = $this->get($node['K'] ?? []);
    $kids = is_array($kids) && array_is_list($kids) ? $kids : [$kids];
    return array_values(array_filter(array_map(fn($k) => $this->dict($k), $kids), static fn($k) => isset($k['S'])));
  }

  /**
   * A text string.
   */
  private function words(mixed $value): string {
    $value = $this->get($value);
    if (!$value instanceof PdfString) {
      return '';
    }
    $b = $value->bytes;
    $text = match (TRUE) {
      str_starts_with($b, "\xFE\xFF") => (string) @mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16BE'),
      str_starts_with($b, "\xEF\xBB\xBF") => substr($b, 3),
      default => (string) @iconv('CP1252', 'UTF-8//IGNORE', $b),
    };
    return trim((string) preg_replace('/[\x00-\x1F]+/', ' ', $text));
  }

}
