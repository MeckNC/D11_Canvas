<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_typography\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_typography\Entity\MeckFont;
use Drupal\meck_typography\Entity\MeckTypeStyle;
use Drupal\meck_typography\GoogleFonts;
use PHPUnit\Framework\Attributes\Group;

/**
 * Google Fonts on the public site: seed URL, toggle, cache tags, library.
 *
 * @group meck_typography
 */
#[Group('meck_typography')]
class MeckTypographyGoogleFontsTest extends KernelTestBase {

  /**
   * The URL the seed config builds.
   */
  // 1.0.11: Roboto is the body font (no style uses Lato); Merriweather is
  // only the blockquote (italic 400).
  const SEED_URL = 'https://fonts.googleapis.com/css2?family=Merriweather:ital,wght@1,400&family=Roboto:ital,wght@0,400;0,600;0,700;1,400&family=Roboto+Mono:wght@400&display=swap';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'meck_component_base', 'meck_typography'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'meck_typography']);
  }

  /**
   * The typography service, reset.
   */
  protected function typography() {
    $t = $this->container->get('meck_typography.typography');
    $t->reset();
    return $t;
  }

  /**
   * The google_fonts library definition, or FALSE.
   */
  protected function library(): array|false {
    return $this->container->get('library.discovery')->getLibraryByName('meck_typography', 'google_fonts');
  }

  /**
   * The current checksum of a cache tag (grows when it is invalidated).
   */
  protected function checksum(string $tag): int {
    return (int) $this->container->get('cache_tags.invalidator.checksum')->getCurrentChecksum([$tag]);
  }

  /**
   * Gives h1 a weight that the site does not serve: Google is asked for it.
   */
  protected function useBlack(): void {
    MeckFont::load('roboto')->set('font_weights', [400, 600, 700, 900])->save();
    MeckTypeStyle::load('h1')->set('font_weight', 900)->save();
  }

  /**
   * The County fonts come from the site; nothing goes to Google (1.2.0).
   */
  public function testHosted(): void {
    $this->assertNull($this->typography()->googleFontsUrl());
    $this->assertFalse($this->library());
    $attachments = [];
    meck_typography_page_attachments($attachments);
    $this->assertContains('meck_typography/fonts', $attachments['#attached']['library']);
    $this->assertStringNotContainsString('fonts.g', serialize($attachments));
    // Every face listed is in the style sheet, and every file is there.
    $module = \Drupal::root() . '/' . $this->container->get('extension.list.module')->getPath('meck_typography');
    $css = (string) file_get_contents($module . '/css/meck-fonts.css');
    foreach (GoogleFonts::HOSTED as $family => $pairs) {
      foreach ($pairs as $pair) {
        [$italic, $weight] = explode(',', $pair);
        $this->assertStringContainsString("font-family: '$family'; font-style: " . ($italic ? 'italic' : 'normal') . "; font-weight: $weight;", $css);
      }
    }
    preg_match_all('~url\(([^)]+)\)~', $css, $m);
    foreach (array_unique($m[1]) as $file) {
      $this->assertSame('wOF2', file_get_contents($module . '/css/' . $file, FALSE, NULL, 0, 4), $file);
    }
    // A weight that is not here still comes from Google, alone.
    $this->useBlack();
    $this->assertSame('https://fonts.googleapis.com/css2?family=Roboto:wght@900&display=swap', $this->typography()->googleFontsUrl());
  }

  /**
   * Seed install: setting on, the exact URL.
   */
  public function testSeed(): void {
    $this->assertTrue($this->config('meck_typography.settings')->get('load_fonts'));
    $this->assertSame(self::SEED_URL, $this->typography()->googleFontsUrl(NULL, []));
    $this->useBlack();
    $library = $this->library();
    $this->assertSame('https://fonts.googleapis.com/css2?family=Roboto:wght@900&display=swap', $library['css'][0]['data']);
    $this->assertSame('external', $library['css'][0]['type']);
  }

  /**
   * The toggle off, or no Google font in use: no URL, no library.
   */
  public function testToggleAndNoFonts(): void {
    $this->config('meck_typography.settings')->set('load_fonts', FALSE)->save();
    $this->assertNull($this->typography()->googleFontsUrl(NULL, []));
    $this->assertArrayNotHasKey('google_fonts', meck_typography_library_info_build());
    $this->config('meck_typography.settings')->set('load_fonts', TRUE)->save();
    $this->assertSame(self::SEED_URL, $this->typography()->googleFontsUrl(NULL, []));
    // A missing value (a site on 1.0.2 before updb) counts as on.
    $this->config('meck_typography.settings')->clear('load_fonts')->save();
    $this->assertSame(self::SEED_URL, $this->typography()->googleFontsUrl(NULL, []));

    foreach (MeckFont::loadMultiple() as $font) {
      $font->set('source', 'custom')->save();
    }
    $this->assertNull($this->typography()->googleFontsUrl(NULL, []));
    $this->assertArrayNotHasKey('google_fonts', meck_typography_library_info_build());
    $attachments = [];
    meck_typography_page_attachments($attachments);
    $this->assertNotContains('meck_typography/google_fonts', $attachments['#attached']['library'] ?? []);
    $this->assertStringNotContainsString('fonts.gstatic.com', serialize($attachments));
  }

  /**
   * Edits to styles and fonts change the URL and the library (cache tags).
   */
  public function testCacheTagsRefresh(): void {
    $this->assertFalse($this->library());
    $before = $this->checksum('library_info');
    MeckTypeStyle::load('h1')->set('font_weight', 600)->save();
    // Each save invalidates the library definitions (and the page tags).
    $this->assertGreaterThan($before, $this->checksum('library_info'));
    $before = [$this->checksum('library_info'), $this->checksum('meck_typography_tokens')];
    $this->config('meck_typography.settings')->set('load_fonts', TRUE)->save();
    $this->assertGreaterThan($before[0], $this->checksum('library_info'));
    $this->assertGreaterThan($before[1], $this->checksum('meck_typography_tokens'));
    MeckTypeStyle::load('code')->set('hidden', TRUE)->save();
    MeckTypeStyle::load('pre')->set('hidden', TRUE)->save();
    MeckFont::load('lato')->set('font_styles', ['normal'])->save();
    $expected = 'https://fonts.googleapis.com/css2?family=Merriweather:ital,wght@1,400&family=Roboto:ital,wght@0,400;0,600;0,700;1,400&display=swap';
    $this->assertSame($expected, $this->typography()->googleFontsUrl(NULL, []));
    $this->useBlack();
    $build = meck_typography_library_info_build();
    $this->assertSame(['https://fonts.googleapis.com/css2?family=Roboto:wght@900&display=swap'], array_keys($build['google_fonts']['css']['base']));

    // Page attachments carry the tags that these edits invalidate.
    $attachments = [];
    meck_typography_page_attachments($attachments);
    $tags = [
      'config:meck_font_list',
      'config:meck_type_style_list',
      'config:meck_typography.settings',
      'meck_typography_tokens',
    ];
    foreach ($tags as $tag) {
      $this->assertContains($tag, $attachments['#cache']['tags']);
    }
    $this->assertContains('route', $attachments['#cache']['contexts']);
    $this->assertContains('meck_typography/google_fonts', $attachments['#attached']['library']);
    $links = array_column(array_column($attachments['#attached']['html_head'], 0), '#attributes');
    $this->assertContains(['rel' => 'preconnect', 'href' => 'https://fonts.googleapis.com'], $links);
    $this->assertContains(['rel' => 'preconnect', 'href' => 'https://fonts.gstatic.com', 'crossorigin' => ''], $links);
  }

  /**
   * Update 10001 turns the setting on for sites on 1.0.2, keeps a choice.
   */
  public function testUpdateHook(): void {
    $this->container->get('module_handler')->loadInclude('meck_typography', 'install');
    $this->config('meck_typography.settings')->clear('load_fonts')->save();
    $this->assertNull($this->config('meck_typography.settings')->get('load_fonts'));
    meck_typography_update_10001();
    $this->assertTrue($this->config('meck_typography.settings')->get('load_fonts'));
    $this->config('meck_typography.settings')->set('load_fonts', FALSE)->save();
    meck_typography_update_10001();
    $this->assertFalse($this->config('meck_typography.settings')->get('load_fonts'));
  }

  /**
   * The 4 seed fonts are Google Fonts; another source loads nothing (1.0.4).
   */
  public function testSeedSourcesAreGoogle(): void {
    foreach (['lato', 'merriweather', 'roboto', 'roboto_mono'] as $id) {
      $this->assertSame('google', MeckFont::load($id)->getSource(), $id);
    }
    // A Google family name alone no longer loads a font.
    MeckFont::load('roboto_mono')->set('source', 'theme')->save();
    $this->assertStringNotContainsString('Roboto+Mono', (string) $this->typography()->googleFontsUrl(NULL, []));
    $this->assertStringContainsString('family=Roboto:', (string) $this->typography()->googleFontsUrl(NULL, []));
  }

  /**
   * Update 10002 sets source = google on the seeds and nothing else.
   */
  public function testUpdate10002(): void {
    $this->container->get('module_handler')->loadInclude('meck_typography', 'install');
    $old = ['lato' => 'theme', 'merriweather' => 'theme', 'roboto' => 'figma', 'roboto_mono' => 'theme'];
    foreach ($old as $id => $source) {
      $this->config('meck_typography.font.' . $id)->set('source', $source)->save();
    }
    // A site edit that the update must keep.
    $this->config('meck_typography.font.lato')->set('note', 'Edited on the site')->save();
    $this->config('meck_typography.font.roboto_mono')->delete();
    $before = [];
    foreach (array_keys($old) as $id) {
      $before[$id] = $this->config('meck_typography.font.' . $id)->getRawData();
    }
    $styles = $this->config('meck_typography.style.h1')->getRawData();
    $settings = $this->config('meck_typography.settings')->getRawData();
    $first = (string) meck_typography_update_10002();
    $this->assertStringContainsString('lato, merriweather, roboto', $first);
    foreach (array_keys($old) as $id) {
      $after = $this->config('meck_typography.font.' . $id)->getRawData();
      if ($before[$id] === []) {
        // Deleted on the site: not recreated.
        $this->assertSame([], $after, $id);
        continue;
      }
      $this->assertSame('google', $after['source'], $id);
      $this->assertSame(array_diff_key($before[$id], ['source' => 1]), array_diff_key($after, ['source' => 1]), $id);
    }
    $this->assertSame('Edited on the site', $this->config('meck_typography.font.lato')->get('note'));
    $this->assertSame($styles, $this->config('meck_typography.style.h1')->getRawData());
    $this->assertSame($settings, $this->config('meck_typography.settings')->getRawData());
    // Twice: nothing more to do.
    $snapshot = $this->config('meck_typography.font.lato')->getRawData();
    $this->assertStringContainsString('nothing changed', (string) meck_typography_update_10002());
    $this->assertSame($snapshot, $this->config('meck_typography.font.lato')->getRawData());
  }

  /**
   * A theme that self-hosts Lato: Lato is left out of the request.
   */
  public function testThemeLatoNotLoadedTwice(): void {
    $this->container->get('theme_installer')->install(['meck_typography_test_theme']);
    $this->config('system.theme')->set('default', 'meck_typography_test_theme')->save();
    $theme = $this->container->get('theme.initialization')->initTheme('meck_typography_test_theme');
    $this->container->get('theme.manager')->setActiveTheme($theme);
    $typography = $this->typography();
    $this->assertSame(['Lato', 'Merriweather Web'], $typography->themeFontFamilies());
    $expected = 'https://fonts.googleapis.com/css2?family=Merriweather:ital,wght@1,400&family=Roboto:ital,wght@0,400;0,600;0,700;1,400&family=Roboto+Mono:wght@400&display=swap';
    $this->assertSame($expected, $typography->googleFontsUrl(NULL, []));
    $attachments = [];
    meck_typography_page_attachments($attachments);
    $this->assertContains('theme', $attachments['#cache']['contexts']);
    // A theme without its own fonts (stark): Lato is requested.
    $this->container->get('theme.manager')->setActiveTheme($this->container->get('theme.initialization')->initTheme('stark'));
    $this->assertSame(self::SEED_URL, $this->typography()->googleFontsUrl(NULL, []));
  }

}
