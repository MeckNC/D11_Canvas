<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links\Plugin\SocialMediaLinks\Platform\WeChat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the WeChat platform.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class WeChatPlatformTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['social_media_links'];

  /**
   * Tests the URL, form prefix and Font Awesome icon of the platform.
   */
  public function testWeChatPlatform(): void {
    $manager = $this->container->get('plugin.manager.social_media_links.platform');
    $this->assertTrue($manager->hasDefinition('wechat'));

    $value = 'https://mp.weixin.qq.com/mp/profiledetail?__biz=abc&scene=124';
    $platforms = $manager->getPlatformsWithValue([
      'wechat' => ['value' => $value, 'description' => '', 'weight' => 0],
    ]);
    $this->assertSame(['wechat'], array_keys($platforms));

    // WeChat has no profile URL scheme, the value is the whole link.
    $this->assertSame('WeChat', (string) $platforms['wechat']['instance']->getName());
    $this->assertSame($value, (string) $platforms['wechat']['url']);

    // There is no prefix to print in front of the form element.
    $this->assertSame('', $platforms['wechat']['instance']->getUrlPrefix());

    // Font Awesome has the WeChat brand icon as "weixin".
    $icon = $this->container->get('plugin.manager.social_media_links.iconset')
      ->createInstance('fontawesome')
      ->getIconElement($platforms['wechat']['instance'], '2x');
    $this->assertStringContainsString('fab fa-weixin', (string) $icon['#markup']);
  }

  /**
   * Tests the validation of the WeChat link.
   *
   * @param string $value
   *   The submitted value.
   * @param bool $valid
   *   Whether the value is accepted.
   * @param string|null $stored
   *   The value that is stored, when it differs from the submitted one.
   *
   * @dataProvider providerValidateValue
   */
  #[DataProvider('providerValidateValue')]
  public function testValidateValue(string $value, bool $valid, ?string $stored = NULL): void {
    $form = [];
    $form_state = new FormState();
    $element = [
      '#parents' => ['platforms', 'wechat', 'value'],
      '#value' => $value,
      '#field_prefix' => '',
    ];
    WeChat::validateValue($element, $form_state, $form);

    $this->assertSame($valid, !$form_state->getErrors());
    if ($stored !== NULL) {
      $this->assertSame($stored, $form_state->getValue(['platforms', 'wechat', 'value']));
    }
  }

  /**
   * Data provider for testValidateValue().
   */
  public static function providerValidateValue(): array {
    return [
      'empty' => ['', TRUE],
      'weixin.qq.com' => ['https://weixin.qq.com/r/abc123', TRUE],
      'weixin.qq.com subdomain' => ['https://mp.weixin.qq.com/s/abc123', TRUE],
      'wechat.com subdomain' => ['https://u.wechat.com/abc123', TRUE],
      'upper case host' => ['https://U.WeChat.com/abc123', TRUE],
      'no protocol' => ['u.wechat.com/abc123', TRUE, 'https://u.wechat.com/abc123'],
      'other domain' => ['https://example.com/wechat.com', FALSE],
      'look-alike domain' => ['https://notwechat.com/abc123', FALSE],
      'domain as subdomain' => ['https://wechat.com.example.com/abc123', FALSE],
      'not a URL' => ['https://we chat', FALSE],
    ];
  }

}
