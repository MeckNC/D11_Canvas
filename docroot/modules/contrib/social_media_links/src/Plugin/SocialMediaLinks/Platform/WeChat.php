<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'wechat' platform.
 */
#[Platform(
  id: 'wechat',
  name: new TranslatableMarkup('WeChat'),
  fieldDescription: new TranslatableMarkup('Enter the full URL to your WeChat profile or QR code page, on weixin.qq.com or wechat.com.'),
)]
class WeChat extends PlatformBase {

  /**
   * Allowed WeChat domains.
   */
  protected static array $allowedDomains = [
    'weixin.qq.com',
    'wechat.com',
  ];

  /**
   * {@inheritdoc}
   */
  public function getUrl() {
    // The value is a full URL. Use it unescaped, so that a query string with
    // several parameters is kept intact.
    return Url::fromUri($this->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public static function validateValue(array &$element, FormStateInterface $form_state, array $form) {
    if (!empty($element['#value'])) {
      $new_value = $element['#value'];

      if (!preg_match('/^http(s)?:\/\//', $new_value)) {
        $new_value = 'https://' . $new_value;
        $form_state->setValueForElement($element, $new_value);
      }

      if (!UrlHelper::isValid($new_value, TRUE)) {
        $form_state->setError($element, t('The WeChat link must be a valid URL.'));
        return;
      }

      // Host names are case-insensitive.
      $host = strtolower((string) parse_url($new_value, PHP_URL_HOST));
      $is_allowed = FALSE;
      foreach (static::$allowedDomains as $domain) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
          $is_allowed = TRUE;
          break;
        }
      }

      if (!$is_allowed) {
        $form_state->setError($element, t('The URL must be a WeChat domain (weixin.qq.com or wechat.com).'));
      }
    }
  }

}
