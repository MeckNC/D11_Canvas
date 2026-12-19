<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'telegram' platform.
 */
#[Platform(
  id: 'telegram',
  name: new TranslatableMarkup('Telegram'),
  urlPrefix: 'https://telegram.me/',
)]
class Telegram extends PlatformBase {
}
