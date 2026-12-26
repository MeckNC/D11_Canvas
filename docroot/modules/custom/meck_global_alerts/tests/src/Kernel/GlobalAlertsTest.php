<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_global_alerts\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_global_alerts\AlertAccessControlHandler;
use Drupal\meck_global_alerts\AlertData;
use Drupal\meck_global_alerts\Controller\AlertController;
use Drupal\meck_global_alerts\Entity\GlobalAlert;
use Drupal\Tests\user\Traits\UserCreationTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Alerts on www, the feed, page top, and the copy on other sites.
 */
#[Group('meck_global_alerts')]
#[RunTestsInSeparateProcesses]
class GlobalAlertsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'text',
    'link',
    'options',
    'meck_fontawesome',
    'meck_global_alerts',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('meck_global_alert');
    $this->installConfig(['filter', 'meck_global_alerts']);
  }

  /**
   * Creates an alert.
   */
  protected function alert(array $values): GlobalAlert {
    $alert = GlobalAlert::create($values + [
      'label' => 'Test',
      'tone' => 'blue',
      'status' => TRUE,
      'text' => [
        'value' => '<p>Offices closed. <a href="/news/closure">Read the story</a> <script>x</script></p>',
        'format' => 'meck_alert',
      ],
    ]);
    $alert->save();
    return $alert;
  }

  /**
   * On www: order, times, feed, duplicate and switch, access.
   */
  public function testWww(): void {
    $this->setSetting('meck_fontawesome_role', 'source');
    $now = \Drupal::time()->getCurrentTime();
    $blue = $this->alert(['label' => 'Blue']);
    $red = $this->alert(['label' => 'Red', 'tone' => 'red', 'heading' => 'Closure']);
    $this->alert(['label' => 'Later', 'tone' => 'yellow', 'start' => $now + 600]);
    $this->alert(['label' => 'Ended', 'tone' => 'green', 'end' => $now - 60]);
    $this->alert(['label' => 'Off', 'status' => FALSE]);
    $data = $this->container->get('meck_global_alerts.data');
    $showing = $data->showing($now);
    $this->assertSame([$red->uuid(), $blue->uuid()], array_column($showing, 'id'));
    $this->assertFalse($showing[0]['dismissible']);
    $this->assertTrue($showing[1]['dismissible']);
    $this->assertStringContainsString('<a href="http://localhost/news/closure">Read the story</a>', $showing[0]['text']);
    $this->assertStringNotContainsString('script', $showing[0]['text']);
    $this->assertSame('solid:triangle-exclamation', $showing[0]['icon']);
    $this->assertSame(600, $data->secondsToNextChange($now));

    $response = AlertController::create($this->container)->feed();
    $body = json_decode((string) $response->getContent(), TRUE);
    $this->assertSame(AlertData::FORMAT, $body['format']);
    $this->assertCount(2, $body['alerts']);
    $this->assertSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    $this->assertLessThanOrEqual(60, $response->getMaxAge());

    $controller = AlertController::create($this->container);
    $controller->duplicate($red);
    $copies = $this->container->get('entity_type.manager')->getStorage('meck_global_alert')->loadByProperties(['label' => 'Copy of Red']);
    $copy = reset($copies);
    $this->assertFalse((bool) $copy->get('status')->value);
    $this->assertNotSame($red->uuid(), $copy->uuid());
    $controller->toggle($red);
    $this->assertSame([$blue->uuid()], array_column($data->showing($now), 'id'));

    $team = $this->createUser(['post global alerts']);
    $other = $this->createUser(['access content']);
    $this->assertTrue(AlertAccessControlHandler::writeAccess($team)->isAllowed());
    $this->assertFalse(AlertAccessControlHandler::writeAccess($other)->isAllowed());

    $page_top = [];
    meck_global_alerts_page_top($page_top);
    $html = (string) $this->container->get('renderer')->renderInIsolation($page_top);
    $this->assertStringContainsString('data-mga-feed="/meck-global-alerts.json"', $html);
    $this->assertStringContainsString('mga__alert--blue', $html);
    $this->assertStringContainsString('data-mga-close', $html);
  }

  /**
   * Another site: keeps a copy of www's feed; its own alerts are site alerts
   * (1.1.0), shown beside www's.
   */
  public function testOtherSite(): void {
    $this->setSetting('meck_fontawesome_role', 'subscriber');
    $this->setSetting('meck_fontawesome_source_url', 'https://www.example.gov');
    $team = $this->createUser(['post global alerts']);
    $this->assertTrue(AlertAccessControlHandler::writeAccess($team)->isAllowed());
    $this->assertFalse(AlertAccessControlHandler::writeAccess($this->createUser([]))->isAllowed());
    $feed = json_encode([
      'format' => AlertData::FORMAT,
      'alerts' => [
        [
          'id' => '0b1c1a3e-5a6b-4c7d-8e9f-0a1b2c3d4e5f',
          'tone' => 'red',
          'icon' => 'solid:triangle-exclamation',
          'heading' => 'Closure',
          'text' => '<p>Closed. <a href="javascript:alert(1)">bad</a> <a href="https://www.example.gov/news/x">story</a></p>',
          'button' => ['title' => 'Read more', 'url' => 'javascript:x'],
          'version' => 5,
        ],
      ],
    ]);
    $mock = new MockHandler([
      new Response(200, ['Content-Type' => 'application/json'], $feed),
      new Response(500, [], ''),
    ]);
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($mock)]));
    $this->container->set('meck_global_alerts.data', NULL);
    $data = $this->container->get('meck_global_alerts.data');
    $this->assertSame('https://www.example.gov/meck-global-alerts.json', $data->feedUrl());
    $this->assertTrue($data->refreshCopy());
    $alerts = $data->current();
    $this->assertCount(1, $alerts);
    $this->assertStringNotContainsString('javascript', $alerts[0]['text']);
    $this->assertStringContainsString('<a href="https://www.example.gov/news/x">story</a>', $alerts[0]['text']);
    $this->assertNull($alerts[0]['button']);
    $this->assertFalse($alerts[0]['dismissible']);
    $this->assertFalse($alerts[0]['site']);
    // Www down: the copy stays.
    $this->assertFalse($data->refreshCopy());
    $this->assertCount(1, $data->current());
    // A site alert: after www's red one, marked as this site's.
    GlobalAlert::create(['label' => 'Building closed', 'tone' => 'blue', 'heading' => 'AFM office closed', 'text' => ['value' => '<p>Closed today.</p>', 'format' => 'meck_alert'], 'status' => TRUE])->save();
    $alerts = $data->current();
    $this->assertCount(2, $alerts);
    $this->assertSame(['red', 'blue'], array_column($alerts, 'tone'));
    $this->assertTrue($alerts[1]['site']);
    $this->assertSame('AFM office closed', $data->siteAlerts()[0]['heading']);
  }

  /**
   * Www's alerts and a site's: by color, www's first within a color, three.
   */
  public function testMerge(): void {
    $a = static fn(string $id, string $tone): array => ['id' => $id, 'tone' => $tone];
    $merged = AlertData::merge([$a('g1', 'blue'), $a('g2', 'green')], [$a('s1', 'red'), $a('s2', 'blue')]);
    $this->assertSame(['s1', 'g1', 's2'], array_column($merged, 'id'));
    $this->assertTrue($merged[0]['site']);
    $this->assertArrayNotHasKey('site', $merged[1]);
    $this->assertTrue($merged[2]['site']);
  }

  /**
   * The translation notice (1.3.0): translated pages only, under the alerts.
   */
  public function testTranslationNotice(): void {
    $this->enableModules(['language']);
    $this->installConfig(['language']);
    \Drupal\language\Entity\ConfigurableLanguage::createFromLangcode('es')->save();
    $this->config('language.negotiation')->set('url.prefixes', ['en' => '', 'es' => 'es'])->save();
    $this->setSetting('meck_fontawesome_role', 'source');
    $this->alert(['label' => 'Red', 'tone' => 'red']);
    $render = function (string $path): string {
      $request = \Symfony\Component\HttpFoundation\Request::create($path);
      $request->setSession(new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
      $this->container->get('request_stack')->push($request);
      $manager = $this->container->get('language_manager');
      $manager->reset();
      $manager->setConfigOverrideLanguage($manager->getLanguage('en'));
      $page_top = [];
      meck_global_alerts_page_top($page_top);
      return (string) $this->container->get('renderer')->renderInIsolation($page_top);
    };
    $this->assertStringNotContainsString('data-mga-notice', $render('/user/login'));

    $spanish = $this->container->get('language_manager')->getLanguage('es');
    $manager = $this->createMock(\Drupal\Core\Language\LanguageManagerInterface::class);
    $manager->method('isMultilingual')->willReturn(TRUE);
    $manager->method('getDefaultLanguage')->willReturn($this->container->get('language_manager')->getLanguage('en'));
    $manager->method('getCurrentLanguage')->willReturn($spanish);
    $this->container->set('language_manager', $manager);
    $cache = new \Drupal\Core\Render\BubbleableMetadata();
    $notice = \Drupal\meck_global_alerts\TranslationNotice::build($cache);
    $this->assertSame('https://www.mecknc.gov/CharMeck311', $notice['contact_url']);
    $this->assertStringNotContainsString('/es', $notice['english_url']);
    $this->assertContains('url.path', $cache->getCacheContexts());

    $build = [
      '#theme' => 'meck_global_alerts',
      '#alerts' => [],
      '#notice' => $notice,
    ];
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('Some content was translated using AI.', $html);
    $this->assertStringContainsString('data-mga-english', $html);
    $this->assertDoesNotMatchRegularExpression('/data-mga [^>]* hidden/', $html);
    $this->config(\Drupal\meck_global_alerts\TranslationNotice::CONFIG)->set('status', FALSE)->save();
    $this->assertNull(\Drupal\meck_global_alerts\TranslationNotice::build(new \Drupal\Core\Render\BubbleableMetadata()));
  }

  /**
   * Notice settings (1.4.0): the form, translations, www's feed and a copy.
   */
  public function testNoticeSettings(): void {
    $this->enableModules(['language']);
    $this->installConfig(['language']);
    \Drupal\language\Entity\ConfigurableLanguage::createFromLangcode('es')->save();
    \Drupal\language\Entity\ConfigurableLanguage::createFromLangcode('vi')->save();
    $this->setSetting('meck_fontawesome_role', 'source');
    $notice = \Drupal\meck_global_alerts\TranslationNotice::class;
    $this->assertTrue($notice::own()['status']);
    $this->setUpCurrentUser([], ['post global alerts']);
    $list = $this->container->get('entity_type.manager')->getListBuilder('meck_global_alert')->render();
    $html = (string) $this->container->get('renderer')->renderInIsolation($list);
    $this->assertStringContainsString('Some content was translated using AI. Questions or issues?', $html);
    $this->assertStringContainsString('/admin/content/global-alerts/translation-notice', $html);
    $this->assertSame('meck_global_alerts.translation_notice', \Drupal::service('router.no_access_checks')->match('/admin/content/global-alerts/translation-notice')['_route']);
    $this->assertSame(['text' => '', 'question' => '', 'contact' => '', 'english' => ''], $notice::words($notice::own(), 'es'));

    $submit = function (array $values): array {
      $state = (new \Drupal\Core\Form\FormState())->setValues($values);
      $this->container->get('form_builder')->submitForm(\Drupal\meck_global_alerts\Form\TranslationNoticeForm::class, $state);
      return $state->getErrors();
    };
    $values = [
      'status' => 1,
      'text' => 'Translated <b>using</b> AI.',
      'question' => 'Questions or issues?',
      'contact' => 'Contact us',
      'english' => 'View in English',
      'contact_url' => '/contact',
      'translations' => ['es' => ['text' => 'Traducido con IA.', 'question' => '¿Preguntas?', 'contact' => 'Contáctenos', 'english' => 'Ver en inglés']],
    ];
    $this->assertNotEmpty($submit(['contact_url' => 'javascript:alert(1)'] + $values));
    $this->assertSame([], $submit($values));
    $own = $notice::own();
    $this->assertSame('Translated using AI.', $own['text']);
    $this->assertSame('Traducido con IA.', $notice::words($own, 'es')['text']);
    // Not translated (no AI here): the English wording shows.
    $this->assertSame('Translated using AI.', $notice::words($own, 'vi')['text']);

    // Saved again unchanged, the Spanish stays; new English drops only the
    // words that no longer match it.
    $submit($values);
    $this->assertSame('Traducido con IA.', $notice::words($notice::own(), 'es')['text']);
    $submit(['text' => 'New words.'] + $values);
    $this->assertSame('New words.', $notice::words($notice::own(), 'es')['text']);
    $this->assertSame('¿Preguntas?', $notice::words($notice::own(), 'es')['question']);

    $body = json_decode((string) AlertController::create($this->container)->feed()->getContent(), TRUE);
    $this->assertSame('New words.', $body['notice']['text']);
    $this->assertSame('http://localhost/contact', $body['notice']['contact_url']);

    // Another site copies it and cannot change it.
    $this->setSetting('meck_fontawesome_role', 'subscriber');
    $this->setSetting('meck_fontawesome_source_url', 'https://www.example.gov');
    $body['notice']['text'] = 'From www<script>x</script>';
    $body['notice']['contact_url'] = 'javascript:x';
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create(new MockHandler([new Response(200, [], json_encode($body))]))]));
    $this->container->set('meck_global_alerts.data', NULL);
    $this->assertNull($notice::copied());
    $this->assertTrue($this->container->get('meck_global_alerts.data')->refreshCopy());
    $this->assertSame('From wwwx', $notice::settings()['text']);
    $this->assertSame('', $notice::settings()['contact_url']);
    $submit($values);
    $this->assertSame('From wwwx', $notice::settings()['text']);
    $this->assertSame('New words.', $notice::own()['text']);
  }

  /**
   * The add form: color, icon picker, message limited to the alert format.
   */
  public function testForm(): void {
    $this->installConfig(['system']);
    $this->setSetting('meck_fontawesome_role', 'source');
    $this->setCurrentUser($this->createUser(['post global alerts']));
    $form = $this->container->get('entity.form_builder')->getForm(GlobalAlert::create([]), 'add');
    $this->assertSame('meck_fa_icon_picker', $form['icon_picker']['#type']);
    $this->assertSame(['meck_alert'], $form['text']['widget'][0]['#allowed_formats']);
    $this->assertArrayHasKey('red', $form['tone']['widget']['#options']);
    $this->assertArrayHasKey('button', $form);
  }


  /**
   * 1.2.1 (QA): a blank Start or End stays blank, so the alert shows from
   * now with no end; a typed time is kept.
   */
  public function testBlankTimes(): void {
    $alert = $this->alert(['start' => 100, 'end' => 200]);
    $form = [];
    $state = new \Drupal\Core\Form\FormState();
    $state->setUserInput([
      'start' => [['value' => ['date' => '', 'time' => '']]],
      'end' => [['value' => ['date' => '', 'time' => '']]],
    ]);
    \Drupal\meck_global_alerts\Form\AlertForm::clearEmptyTimes('meck_global_alert', $alert, $form, $state);
    $this->assertTrue($alert->get('start')->isEmpty());
    $this->assertTrue($alert->get('end')->isEmpty());
    $this->assertTrue($alert->isShowing(\Drupal::time()->getCurrentTime()));

    $alert->set('start', 100)->set('end', 200);
    $state->setUserInput([
      'start' => [['value' => ['date' => '2026-12-20', 'time' => '09:00:00']]],
      'end' => [['value' => ['date' => '', 'time' => '']]],
    ]);
    \Drupal\meck_global_alerts\Form\AlertForm::clearEmptyTimes('meck_global_alert', $alert, $form, $state);
    $this->assertSame(100, (int) $alert->get('start')->value);
    $this->assertTrue($alert->get('end')->isEmpty());
  }

}
