<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_commissioner_cards\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_commissioner_cards\CommissionerData;
use Drupal\meck_buttons\ButtonStyles;
use Drupal\meck_commissioner_cards\Party;
use PHPUnit\Framework\Attributes\Group;

/**
 * Install, render, chair card, party band (words + icon) and contrast.
 *
 * @group meck_commissioner_cards
 */
#[Group('meck_commissioner_cards')]
class CommissionerCardsKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'block'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    \Drupal::service('module_installer')->install(['meck_commissioner_cards']);
    $this->container = \Drupal::getContainer();
  }

  /**
   * Four commissioners; the second is the chair.
   */
  protected function sample(): array {
    return [
      'columns' => '4',
      'heading_level' => '3',
      'chair_featured' => TRUE,
      'cards' => [
        [
          'name' => 'Sample Vice Chair',
          'role' => 'Vice Chair',
          'seat' => 'County Commissioner',
          'district' => 'At Large',
          'party' => 'democrat',
          'email' => 'Vice.Chair@MecklenburgCountyNC.gov',
          'phone' => '980-314-2000',
          'link' => '/commissioners/vice-chair',
        ],
        [
          'name' => 'Sample Chair',
          'seat' => 'Chair',
          'district' => 'District 4',
          'party' => 'democrat',
          'chair' => TRUE,
          'link' => 'https://example.org/chair',
        ],
        [
          'name' => 'Sample Five',
          'seat' => 'County Commissioner',
          'district' => 'District 5',
          'party' => 'republican',
        ],
        ['name' => 'Sample Nine', 'district' => 'District 9', 'party' => 'none'],
      ],
    ];
  }

  /**
   * Renders the block and returns an XPath over the HTML.
   */
  protected function renderCards(array $data): \DOMXPath {
    $block = \Drupal::service('plugin.manager.block')->createInstance('meck_commissioner_cards', ['data' => CommissionerData::normalize($data)]);
    $build = $block->build();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    return new \DOMXPath($dom);
  }

  /**
   * Install: the block plugin exists, dependencies are on.
   */
  public function testInstall(): void {
    $this->assertTrue(\Drupal::service('plugin.manager.block')->hasDefinition('meck_commissioner_cards'));
    foreach (['staff_directory', 'meck_buttons', 'meck_component_base', 'meck_fontawesome', 'media'] as $module) {
      $this->assertTrue(\Drupal::moduleHandler()->moduleExists($module), $module);
    }
    $info = \Drupal::service('extension.list.module')->getExtensionInfo('meck_commissioner_cards');
    // At least the version that added this (exact pins broke on every bump).
    $this->assertTrue(version_compare($info['version'], '1.0.4', '>='), 'Version ' . $info['version'] . ' is at least 1.0.4.');
  }

  /**
   * The chair gets its own row; the rest are a list; one link per card.
   */
  public function testRender(): void {
    $x = $this->renderCards($this->sample());
    $root = $x->query('//div[contains(@class,"meck-cc ")]')->item(0);
    $this->assertNotNull($root);
    $this->assertStringContainsString('meck-cc--cols-4', $root->getAttribute('class'));

    $chair = $x->query('//div[@class="meck-cc__chair"]//article');
    $this->assertSame(1, $chair->length);
    $this->assertStringContainsString('meck-cc__card--chair', $chair->item(0)->getAttribute('class'));
    $this->assertStringContainsString('Sample Chair', $chair->item(0)->textContent);
    // The chair comes first in the page, before the grid.
    $all = $x->query('//article');
    $this->assertSame(4, $all->length);
    $this->assertStringContainsString('Sample Chair', $all->item(0)->textContent);

    $items = $x->query('//ul[contains(@class,"meck-cc__grid")]/li');
    $this->assertSame(3, $items->length);

    // Names are H3 (not links); a card with a bio has one button link (1.5.0:
    // plus its Email and Phone links).
    $this->assertSame(4, $x->query('//h3[@class="meck-cc__name"]')->length);
    $this->assertSame(0, $x->query('//h3//a')->length);
    $first = $items->item(0);
    $links = $x->query('.//a[contains(@class, "meck-cc__button")]', $first);
    $this->assertSame(1, $links->length);
    // 1.6.0: phone is a text link; email is a round icon under Contact me.
    $this->assertSame(1, $x->query('.//a[@class="meck-cc__contact-link"]', $first)->length);
    $this->assertSame(1, $x->query('.//a[contains(@class, "meck-cc__icon--email")]', $first)->length);
    // A Meck button (meck_buttons) in the party's tone.
    $this->assertSame('meck-cc__button meck-button meck-button--solid meck-button--blue', $links->item(0)->getAttribute('class'));
    $this->assertSame('/commissioners/vice-chair', $links->item(0)->getAttribute('href'));
    // The name starts with the visible text (label in name), then the name.
    $label = $x->query('./span[1]', $links->item(0))->item(0)->textContent;
    $this->assertSame('View Biography, Sample Vice Chair', trim(preg_replace('/\s+/', ' ', $label)));
    $arrow = $x->query('.//*[@class="meck-cc__arrow"]', $links->item(0))->item(0);
    $this->assertSame('true', $arrow->getAttribute('aria-hidden'));
    // External link: new tab and the screen reader note.
    $chair_link = $x->query('.//a', $chair->item(0))->item(0);
    $this->assertSame('_blank', $chair_link->getAttribute('target'));
    $this->assertStringContainsString('(opens in a new tab)', $chair_link->textContent);
    // The note is for screen readers only.
    $hidden = $x->query('.//*[@class="visually-hidden"]', $chair_link)->item(0);
    $this->assertStringContainsString('(opens in a new tab)', $hidden->textContent);
    // No bio link yet (only possible in old data): no anchor.
    $this->assertSame(0, $x->query('.//a', $items->item(1))->length);
    // Title and district.
    $this->assertSame('Vice Chair', trim($x->query('.//*[@class="meck-cc__role"]', $first)->item(0)->textContent));
    $this->assertSame('County Commissioner', trim($x->query('.//*[@class="meck-cc__seat"]', $first)->item(0)->textContent));
    // No role: no empty role line.
    $this->assertSame(0, $x->query('.//*[@class="meck-cc__role"]', $items->item(1))->length);
    $this->assertSame('At Large', trim($x->query('.//*[@class="meck-cc__district"]/span[2]', $first)->item(0)->textContent));
  }

  /**
   * Name style adds meckco-heading-N; the tag follows the level (1.8.0).
   */
  public function testNameStyle(): void {
    $data = $this->sample();
    $data['heading_level'] = '4';
    $data['heading_display'] = '2';
    $x = $this->renderCards($data);
    $this->assertSame(4, $x->query('//h4[@class="meck-cc__name meckco-heading-2"]')->length);
    $this->assertSame(0, $x->query('//h3')->length);
    // Hidden is not offered for names; unknown values fall back to ''.
    $this->assertSame('', CommissionerData::normalize(['heading_display' => 'hidden'] + $data)['heading_display']);
    $data['heading_display'] = '';
    $x = $this->renderCards($data);
    $this->assertSame(4, $x->query('//h4[@class="meck-cc__name"]')->length);
  }

  /**
   * County sites (*.mecknc.gov) open in the same tab, with no note.
   */
  public function testCountyLink(): void {
    $data = $this->sample();
    $data['cards'][0]['link'] = 'https://bocc.mecknc.gov/leigh-altman';
    $x = $this->renderCards($data);
    $link = $x->query('//a[@href="https://bocc.mecknc.gov/leigh-altman"]')->item(0);
    $this->assertNotNull($link);
    $this->assertSame('', $link->getAttribute('target'));
    $this->assertStringNotContainsString('opens in a new tab', $link->textContent);
  }

  /**
   * By default the Chair is a normal card in its position.
   */
  public function testChairNotFeatured(): void {
    $data = $this->sample();
    unset($data['chair_featured']);
    $this->assertFalse(CommissionerData::normalize($data)['chair_featured']);
    $x = $this->renderCards($data);
    $this->assertSame(0, $x->query('//div[@class="meck-cc__chair"]')->length);
    $items = $x->query('//ul[contains(@class,"meck-cc__grid")]/li');
    $this->assertSame(4, $items->length);
    $this->assertStringContainsString('Sample Chair', $items->item(1)->textContent);
    // 1.9.0: the same size, with a border, on that card only.
    $this->assertSame(1, $x->query('//article[contains(@class, "meck-cc__card--is-chair")]')->length);
    $this->assertStringContainsString('meck-cc__card--is-chair', $x->query('.//article', $items->item(1))->item(0)->getAttribute('class'));
  }

  /**
   * The button text is a block setting.
   */
  public function testButtonText(): void {
    $data = $this->sample();
    $data['button_text'] = 'Meet  the commissioner';
    $x = $this->renderCards($data);
    $this->assertStringContainsString('Meet the commissioner, Sample Vice Chair', preg_replace('/\s+/', ' ', $x->query('//a[contains(@class, "meck-cc__button")]')->item(1)->textContent));
    $this->assertSame('View Biography', CommissionerData::normalize([])['button_text']);
  }

  /**
   * Party: the name in words, an icon hidden from screen readers, a color.
   */
  public function testParty(): void {
    $x = $this->renderCards($this->sample());
    $parties = $x->query('//li[@class="meck-cc__party"]');
    // "No party shown" draws no party item.
    $this->assertSame(3, $parties->length);
    $labels = [];
    foreach ($parties as $party) {
      $labels[] = trim($x->query('.//*[@class="meck-cc__party-label"]', $party)->item(0)->textContent);
      $badge = $x->query('.//*[@class="meck-cc__badge"]', $party)->item(0);
      $this->assertNotNull($badge);
      $this->assertSame('true', $badge->getAttribute('aria-hidden'));
    }
    $this->assertSame(['Democrat', 'Democrat', 'Republican'], $labels);
    $html = $x->document->saveHTML();
    $this->assertStringContainsString('data-icon="democrat"', $html);
    $this->assertStringContainsString('data-icon="republican"', $html);
    $this->assertStringContainsString('data-icon="location-dot"', $html);
    $this->assertStringContainsString('data-icon="arrow-right"', $html);
    $republican = $x->query('//article[contains(@class,"meck-cc__card--republican")]')->item(0);
    // One color per card: the party's Meck button tone fill.
    $this->assertSame('--mcc-party: var(--meck-button-red-bg, #d93838)', $republican->getAttribute('style'));
    $none = $x->query('//article[contains(@class,"meck-cc__card--none")]')->item(0);
    $this->assertSame('--mcc-party: var(--meck-button-navy-bg, #001e62)', $none->getAttribute('style'));
    // Button tones: Republican has no red Meck tone and uses Orange.
    // Button tones (meck_buttons 1.1.0): every party tone is a Meck tone.
    $this->assertSame('red', Party::tone('republican'));
    $this->assertSame('navy', Party::tone('whig'));
    foreach (Party::TONES as $tone) {
      $this->assertArrayHasKey($tone, ButtonStyles::TONES);
    }
  }

  /**
   * Every party color carries white button text at 4.5:1 or better.
   */
  public function testContrast(): void {
    foreach (Party::PARTIES as [$label, , , $color]) {
      $this->assertGreaterThanOrEqual(4.5, Party::contrast($color, Party::TEXT), "$label ($color)");
    }
  }

  /**
   * One chair; columns 2-4; empty cards drop; the bio link is optional.
   */
  public function testNormalize(): void {
    $data = $this->sample();
    $data['cards'][0]['chair'] = TRUE;
    $data['columns'] = '6';
    $data['cards'][] = ['name' => '', 'seat' => '', 'email' => '', 'phone' => ''];
    $n = CommissionerData::normalize($data);
    $this->assertSame('3', $n['columns']);
    $this->assertCount(4, $n['cards']);
    $this->assertSame([TRUE, FALSE, FALSE, FALSE], array_column($n['cards'], 'chair'));
    $this->assertSame('none', CommissionerData::normalizeCard(['party' => 'whig'])['party']);
    $this->assertSame('', CommissionerData::normalizeCard(['photo' => 'not-a-uuid'])['photo']);
    $errors = CommissionerData::cardErrors(CommissionerData::normalizeCard(['name' => 'Sample']), 1);
    $this->assertSame([], $errors);
    $errors = CommissionerData::cardErrors(CommissionerData::normalizeCard(['name' => 'Sample', 'link' => '/bio']), 1);
    $this->assertSame([], $errors);

    $block = \Drupal::service('plugin.manager.block')->createInstance('meck_commissioner_cards', ['data' => CommissionerData::normalize([])]);
    $build = $block->build();
    $this->assertSame('', trim((string) \Drupal::service('renderer')->renderInIsolation($build)));
  }


  /**
   * 1.11.0: the Vertical layout is a choice; Horizontal is the default.
   */
  public function testVerticalLayout(): void {
    $class = fn(array $d): string => $this->renderCards($d + $this->sample())->query('//div[contains(@class,"meck-cc ")]')->item(0)->getAttribute('class');
    $this->assertStringNotContainsString('meck-cc--vertical', $class([]));
    $this->assertStringContainsString('meck-cc--vertical', $class(['layout' => 'vertical']));
    $this->assertStringNotContainsString('meck-cc--vertical', $class(['layout' => 'vertical', 'style' => 'compact']));
    $this->assertSame('horizontal', CommissionerData::normalize(['layout' => 'bogus'])['layout']);
  }

  /**
   * 1.2.0: the Compact style: name is the link, no party, district or button.
   */
  public function testCompactStyle(): void {
    $x = $this->renderCards(['style' => 'compact'] + $this->sample());
    $root = $x->query('//div[contains(@class,"meck-cc ")]')->item(0);
    $this->assertStringContainsString('meck-cc--compact', $root->getAttribute('class'));
    $this->assertSame(4, $x->query('//article[contains(@class,"meck-cc__card--compact")]')->length);
    $this->assertSame(0, $x->query('//*[contains(@class,"meck-cc__party")]')->length);
    $this->assertSame(0, $x->query('//*[contains(@class,"meck-cc__district")]')->length);
    $this->assertSame(0, $x->query('//a[contains(@class,"meck-cc__button")]')->length);
    $this->assertSame(1, $x->query('//h3[@class="meck-cc__name"]/a[@href="https://example.org/chair"]')->length);
    $this->assertSame('full', CommissionerData::normalize(['style' => 'bogus'])['style']);
  }


  /**
   * 1.3.0: the title area: section named by its heading, intro, names one
   * level lower; no title keeps the old markup.
   */
  public function testTitleArea(): void {
    $data = $this->sample();
    $data['heading_level'] = '2';
    $block = \Drupal::service('plugin.manager.block')->createInstance('meck_commissioner_cards', [
      'data' => CommissionerData::normalize($data),
      'title_intro' => ['heading' => 'Meet your County Commissioners', 'heading_level' => '2', 'intro' => 'Nine commissioners <b>serve</b> the county.'],
    ]);
    $build = $block->build();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $x = new \DOMXPath($dom);
    $section = $x->query('//section[contains(@class,"meck-cc-block")]')->item(0);
    $this->assertNotNull($section);
    $h2 = $x->query('//section//h2')->item(0);
    $this->assertSame('Meet your County Commissioners', trim($h2->textContent));
    $this->assertSame($h2->getAttribute('id'), $section->getAttribute('aria-labelledby'));
    $this->assertStringContainsString('Nine commissioners <b>serve</b>', $x->query('//p[@class="meck-cc__intro"]')->item(0)->textContent, 'The intro is plain text.');
    $this->assertSame(0, $x->query('//section//h2[contains(@class,"meck-cc__name")]')->length);
    $this->assertGreaterThan(0, $x->query('//h3[contains(@class,"meck-cc__name")]')->length, 'Names move one level below the title.');
    // No title or intro: the block renders as before.
    $plain = $this->renderCards($this->sample());
    $this->assertSame(0, $plain->query('//section[contains(@class,"meck-cc-block")]')->length);
  }


  /**
   * 1.5.0: Email and Phone are links with the name for screen readers;
   * a card with neither prints no contact list; the old text is split.
   */
  public function testEmailPhone(): void {
    $build = $this->container->get('plugin.manager.block')->createInstance('meck_commissioner_cards', ['data' => CommissionerData::normalize($this->sample())])->build();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    // 1.6.0: email is a round icon named for the commissioner.
    $this->assertStringContainsString('href="mailto:Vice.Chair@MecklenburgCountyNC.gov" aria-label="Email Sample Vice Chair"', $html);
    $this->assertStringNotContainsString('Contact me', $html);
    $this->assertStringContainsString('href="tel:9803142000">980-314-2000<span class="visually-hidden">, phone for Sample Vice Chair</span></a>', $html);
    $this->assertSame(1, substr_count($html, 'meck-cc__contact"'));
    $this->assertStringNotContainsString('meck-cc__text', $html);
    $errors = \Drupal\meck_commissioner_cards\CommissionerData::cardErrors(\Drupal\meck_commissioner_cards\CommissionerData::normalizeCard(['name' => 'A', 'link' => '/a', 'email' => 'not-an-email', 'phone' => '336-2472']), 1);
    $this->assertArrayHasKey('email', $errors);
    $this->assertArrayHasKey('phone', $errors);
    require_once \Drupal::service('extension.list.module')->getPath('meck_commissioner_cards') . '/meck_commissioner_cards.post_update.php';
    $this->assertSame(['a.b@mecknc.gov', '980-314-2000', ''], _meck_commissioner_cards_split_contact('Email: a.b@mecknc.gov Phone: 980-314-2000'));
    $this->assertSame(['', '', 'First elected in 2018.'], _meck_commissioner_cards_split_contact('First elected in 2018.'));
    // A saved block: cards live in data.cards; Short text goes, Email and
    // Phone come in, and other text is listed.
    $configuration = ['data' => ['cards' => [
      ['name' => 'A', 'text' => 'Email: a@mecknc.gov Phone: 980-314-2000'],
      ['name' => 'B', 'text' => 'First elected in 2018.'],
      ['name' => 'C', 'text' => ''],
    ]]];
    $moved = 0;
    $left = [];
    $this->assertTrue(_meck_commissioner_cards_migrate_configuration($configuration, '/contact', $moved, $left));
    $this->assertSame(1, $moved);
    $this->assertSame(['name' => 'A', 'email' => 'a@mecknc.gov', 'phone' => '980-314-2000'], $configuration['data']['cards'][0]);
    $this->assertArrayNotHasKey('text', $configuration['data']['cards'][1]);
    $this->assertSame(['/contact, card 2 (B): "First elected in 2018."'], $left);
    $this->assertFalse(_meck_commissioner_cards_migrate_configuration($configuration, '/contact', $moved, $left));
  }

  /**
   * 1.6.0: up to four social links, each a network and an https address,
   * shown as named round icons after the email icon.
   */
  public function testSocialLinks(): void {
    $card = CommissionerData::normalizeCard([
      'name' => 'Sample',
      'link' => '/bio',
      'social' => [
        ['network' => 'facebook', 'url' => 'https://www.facebook.com/sample'],
        ['network' => '', 'url' => 'https://example.com/'],
        ['network' => 'x', 'url' => ''],
        ['network' => 'myspace', 'url' => 'https://myspace.com/x'],
        ['network' => 'linkedin', 'url' => 'https://www.linkedin.com/in/sample'],
        ['network' => 'instagram', 'url' => 'https://www.instagram.com/sample'],
        ['network' => 'threads', 'url' => 'https://www.threads.net/@sample'],
        ['network' => 'youtube', 'url' => 'https://www.youtube.com/@sample'],
      ],
    ]);
    $this->assertSame(['facebook', 'linkedin', 'instagram', 'threads'], array_column($card['social'], 'network'));
    $this->assertSame([], CommissionerData::cardErrors($card, 1));
    $bad = CommissionerData::normalizeCard(['name' => 'A', 'link' => '/a', 'social' => [['network' => 'x', 'url' => 'javascript:alert(1)']]]);
    $this->assertArrayHasKey('social', CommissionerData::cardErrors($bad, 1));
    $data = $this->sample();
    $data['cards'][0]['social'] = [['network' => 'facebook', 'url' => 'https://www.facebook.com/sample']];
    $build = $this->container->get('plugin.manager.block')->createInstance('meck_commissioner_cards', ['data' => CommissionerData::normalize($data)])->build();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('href="https://www.facebook.com/sample" aria-label="' . $data['cards'][0]['name'] . ' on Facebook (link is external)"', $html);
    $this->assertDoesNotMatchRegularExpression('/meck-cc__icon--facebook"[^>]*target=/', $html);
  }

  /**
   * 1.7.0: the photo alt choice is kept, and custom text resolves.
   */
  public function testPhotoAlt(): void {
    $card = CommissionerData::normalizeCard(['name' => 'A', 'photo_alt' => 'custom', 'photo_alt_text' => "  Headshot of\n A.  "]);
    $this->assertSame('custom', $card['photo_alt']);
    $this->assertSame('Headshot of A.', $card['photo_alt_text']);
    $this->assertSame('media', CommissionerData::normalizeCard(['photo_alt' => 'bogus'])['photo_alt']);
    $this->assertSame('Headshot of A.', \Drupal\meck_component_base\AltText::resolve($card['photo_alt'], $card['photo_alt_text'], 'From the DAM'));
  }

}
