<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'yandex_zen' platform.
 */
#[Platform(
  id: 'yandex_zen',
  name: new TranslatableMarkup('Yandex Zen'),
  urlPrefix: 'https://dzen.ru/',
)]
class YandexZen extends PlatformBase {
}
