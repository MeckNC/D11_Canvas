<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_typography\Functional;

use Drupal\meck_typography\Entity\MeckFont;
use Drupal\meck_typography\Entity\MeckTypeStyle;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Google Fonts tag on public pages, not on admin pages, and the toggle.
 *
 * @group meck_typography
 */
#[Group('meck_typography')]
class MeckTypographyGoogleFontsUiTest extends BrowserTestBase {

  /**
   * The URL the seed config builds.
   */
  const SEED_URL = 'https://fonts.googleapis.com/css2?family=Roboto:wght@900&display=swap';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['meck_component_base', 'meck_typography'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Asserts the font tags are (or are not) in the current page head.
   */
  protected function assertFontTags(bool $present): void {
    $session = $this->assertSession();
    $stylesheet = 'link[rel="stylesheet"][href="' . self::SEED_URL . '"]';
    $gstatic = 'link[rel="preconnect"][href="https://fonts.gstatic.com"][crossorigin]';
    $googleapis = 'link[rel="preconnect"][href="https://fonts.googleapis.com"]';
    foreach ([$stylesheet, $gstatic, $googleapis] as $selector) {
      $present ? $session->elementExists('css', $selector) : $session->elementNotExists('css', $selector);
    }
    if ($present) {
      $this->assertCount(1, $this->getSession()->getPage()->findAll('css', 'link[href^="https://fonts.googleapis.com/css2"]'));
    }
  }

  /**
   * Public page has the tags, admin page does not, the toggle removes them.
   */
  public function testPublicAdminAndToggle(): void {
    // 1.2.0: the County fonts come from the site itself.
    $this->drupalGet('user/login');
    $this->assertFontTags(FALSE);
    $this->assertSession()->responseContains('meck-fonts.css');
    // Only a weight that the site does not have comes from Google.
    MeckFont::load('roboto')->set('font_weights', [400, 600, 700, 900])->save();
    MeckTypeStyle::load('code')->set('font', 'roboto')->set('font_weight', 900)->save();
    $this->drupalGet('user/login');
    $this->assertFontTags(TRUE);

    $admin = $this->drupalCreateUser(['administer meck typography', 'access administration pages']);
    $this->drupalLogin($admin);
    // Admin route: no public font request, no preconnect. (1.0.5: the
    // overview, since this user's only admin link moved to Appearance and
    // an empty admin/config is a 403 on Drupal 11.)
    $this->drupalGet('admin/config/mecknc/typography');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertFontTags(FALSE);
    $this->assertSession()->responseNotContains('fonts.gstatic.com');

    $this->drupalGet('admin/config/mecknc/typography/settings');
    $this->assertSession()->checkboxChecked('load_fonts');
    $this->assertFontTags(FALSE);
    $this->submitForm(['load_fonts' => FALSE], 'Save configuration');
    $this->assertSession()->checkboxNotChecked('load_fonts');
    $this->assertFalse($this->config('meck_typography.settings')->get('load_fonts'));
    // Page cache and render cache follow the settings cache tag.
    $this->drupalLogout();
    $this->drupalGet('user/login');
    $this->assertFontTags(FALSE);
    $this->assertSession()->responseNotContains('fonts.googleapis.com');

    $this->drupalLogin($admin);
    $this->drupalGet('admin/config/mecknc/typography/settings');
    $this->submitForm(['load_fonts' => TRUE], 'Save configuration');
    $this->drupalLogout();
    $this->drupalGet('user/login');
    $this->assertFontTags(TRUE);

    // A style edit changes the request on the next anonymous view.
    $this->drupalLogin($admin);
    $this->drupalGet('admin/config/mecknc/typography/style/code');
    $this->submitForm(['hidden' => TRUE], 'Save');
    $this->drupalLogout();
    $this->drupalGet('user/login');
    $this->assertFontTags(FALSE);
  }

  /**
   * The font form refuses unsafe Google family names.
   */
  public function testFontFormValidation(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer meck typography', 'access administration pages']));
    $this->drupalGet('admin/config/mecknc/typography/font/roboto');
    $this->submitForm(['google_family' => 'Roboto&family=Evil'], 'Save');
    $this->assertSession()->pageTextContains('A Google Fonts family name may use only letters, digits and single spaces');
    $this->assertSame('Roboto', \Drupal::entityTypeManager()->getStorage('meck_font')->loadUnchanged('roboto')->get('google_family'));
  }

}
