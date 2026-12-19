<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'whatsapp_channel' platform.
 */
#[Platform(
  id: 'whatsapp_channel',
  name: new TranslatableMarkup('Whatsapp Channel'),
  iconName: 'whatsapp',
  urlPrefix: 'https://www.whatsapp.com/channel/',
)]
class WhatsappChannel extends PlatformBase {
}
