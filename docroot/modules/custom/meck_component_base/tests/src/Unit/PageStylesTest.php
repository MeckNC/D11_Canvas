<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Unit;

use Drupal\meck_component_base\EventSubscriber\PageStylesSubscriber;
use Drupal\meck_component_base\PageStyles;
use Drupal\Tests\UnitTestCase;

/**
 * The styles a page uses, inside the page.
 *
 * @group meck_component_base
 */
class PageStylesTest extends UnitTestCase {

  /**
   * The styles for a page.
   */
  protected function styles(string $css, string $html, string $js = ''): string {
    return PageStyles::choose(PageStyles::parse($css, '/files/css'), PageStyles::tokens($html) + PageStyles::scriptTokens($js), PageStyles::characters($html));
  }

  /**
   * Only rules that need something the page does not have are left out.
   */
  public function testChoose(): void {
    $html = '<div class="card tablet:grid-col-6" id="top"><p>Hi</p></div>';
    foreach (['.card{a:b}', 'p{a:b}', '#top>p{a:b}', '.tablet\:grid-col-6{a:b}', '.card:not(.gone){a:b}', ':is(.gone,.card) p{a:b}', '.gone,.card{a:b}', '.card[data-x="}"]::before{a:"}"}', ':root{x:1}', '*{a:b}', '.card.is-open{a:b}', '.added p{a:b}', '.gone{display:none}'] as $rule) {
      $this->assertSame($rule, $this->styles($rule, $html, 'e.classList.add("added")'), $rule);
    }
    foreach (['.gone{a:b}', '.card .gone{a:b}', 'table{a:b}', '#other{a:b}', '@media print{.gone{a:b}}'] as $rule) {
      $this->assertSame('', $this->styles($rule, $html), $rule);
    }
    $this->assertSame('@media (min-width:1px){.card{a:b}}', $this->styles('/* x */ @charset "UTF-8"; @media (min-width:1px) { .gone{c:d} .card{ a:b } }', $html));
  }

  /**
   * Only the variables that the page uses, straight or through another.
   */
  public function testVariables(): void {
    $css = ':root{--a:1;--b:var(--c, 2px);--c:url("/x;y");--d:4;--e:5;--f:6}p{color:var(--b);margin:0}';
    $this->assertSame(':root{--b:var(--c, 2px);--c:url("/x;y");--e:5;--f:6}p{color:var(--b);margin:0}', $this->styles($css, '<p style="top:var(--e)">x</p>', 's("--f")'));
  }

  /**
   * Fonts and animations come when used; addresses are from the root.
   */
  public function testFontsAndAddresses(): void {
    $css = '@font-face{font-family:T;font-display:swap;unicode-range:U+41-5A}@font-face{font-family:A;src:url(../fonts/a.woff2);unicode-range:U+41-5A}@font-face{font-family:B;unicode-range:U+400-4FF}@font-face{font-family:I;font-display:swap;unicode-range:U+F105}@keyframes in{0%{a:b}}@keyframes out{0%{a:b}}.c{animation:in 1s;background:url("img/x.png")}.c::before{content:"\f105"}.d{background:url(data:image/png;base64,xx)}';
    $out = $this->styles($css, '<b class="c d">A</b>');
    $this->assertStringContainsString('src:url(/files/fonts/a.woff2)', $out);
    $this->assertStringContainsString('font-family:I', $out);
    $this->assertStringNotContainsString('font-family:B', $out);
    $this->assertStringNotContainsString('font-family:T', $out);
    $this->assertStringContainsString('@keyframes in', $out);
    $this->assertStringNotContainsString('@keyframes out', $out);
    $this->assertStringContainsString('url("/files/css/img/x.png")', $out);
    $this->assertStringContainsString('url(data:image/png;base64,xx)', $out);
  }

  /**
   * The style sheets of the site load behind the page, in the same order.
   */
  public function testPage(): void {
    $files = ['/a.css?x=1&y=2' => '.a{a:b}', '/b.css' => '.a{c:d}.z{e:f}', '/s.js' => 'x("z")'];
    $read = static fn(string $address): ?string => $files[$address] ?? NULL;
    $a = '<link rel="stylesheet" media="all" href="/a.css?x=1&amp;y=2" />';
    $b = '<link rel="stylesheet" media="all" href="/b.css" />';
    $other = '<link rel="stylesheet" media="print" href="/p.css" /><link rel="stylesheet" media="all" href="https://x.test/x.css" /><link rel="icon" href="/i.png" />';
    $page = "<html><head>$a$other$b</head><body class=\"a\"><script src=\"/s.js\"></script></body></html>";
    $new = PageStylesSubscriber::styled($page, $read);
    $this->assertStringContainsString('<style id="meck-page-styles">.a{a:b}.a{c:d}.z{e:f}</style><link rel="stylesheet" media="print" data-meck-later href="/a.css?x=1&amp;y=2" /><noscript>' . $a . '</noscript>' . $other, $new);
    $this->assertStringContainsString('href="/b.css" /><noscript>' . $b . '</noscript><script>' . PageStylesSubscriber::SCRIPT . '</script></head>', $new);
    // A small script in the head goes in the page; a deferred one does not.
    $script = '<script src="/s.js"></script>';
    $new = PageStylesSubscriber::styled("<html><head>$a$script<script src=\"/s.js\" defer></script></head><body class=\"a\"></body></html>", $read);
    $this->assertStringContainsString('</noscript><script>x("z")</script><script src="/s.js" defer></script><script>', $new);
    // With a hero photo, the full style sheets wait for the script.
    $new = PageStylesSubscriber::styled('<html><head><link rel="preload" as="image" href="/h.webp">' . $a . '</head><body class="a"></body></html>', $read);
    $this->assertStringContainsString('<link rel="stylesheet" media="print" data-meck-later data-href="/a.css?x=1&amp;y=2" /><noscript>' . $a . '</noscript>', $new);
    // So do the scripts after the last one that is written in the page.
    $before = '<script src="/s.js"></script><script>x()</script>';
    $data = '<script type="application/json" data-drupal-selector="drupal-settings-json">{"a":"<b>"}</script>';
    $new = PageStylesSubscriber::styled('<html><head><link rel="preload" as="image" href="/h.webp">' . $a . '</head><body class="a">' . $before . $data . '<script src="/s.js?a=1&amp;b=2" defer></script><script type="module" src="https://x.test/m.js" async></script></body></html>', $read);
    $this->assertStringContainsString('<body class="a">' . $before . $data . '<script type="text/plain" data-meck-src="/s.js?a=1&amp;b=2" defer></script><script type="text/plain" data-meck-type="module" data-meck-src="https://x.test/m.js" async></script></body>', $new);
    // Not without a hero photo.
    $new = PageStylesSubscriber::styled("<html><head>$a</head><body class=\"a\"><script src=\"/s.js\"></script></body></html>", $read);
    $this->assertStringContainsString('<script src="/s.js"></script></body>', $new);
    // Once done, or with a style sheet missing, the page stays as it is.
    $this->assertSame(1, substr_count($new, '<style id'));
    $bad = str_replace('/b.css', '/missing.css', $page);
    $this->assertSame($bad, PageStylesSubscriber::styled($bad, $read));
  }

}
