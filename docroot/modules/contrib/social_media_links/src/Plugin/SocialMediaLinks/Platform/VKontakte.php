<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'VKontakte' platform.
 */
#[Platform(
  id: 'vkontakte',
  iconName: 'vk',
  name: new TranslatableMarkup('VKontakte'),
  urlPrefix: 'https://vk.com/',
)]
class VKontakte extends PlatformBase {}
