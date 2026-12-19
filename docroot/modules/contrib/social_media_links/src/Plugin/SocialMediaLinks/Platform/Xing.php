<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'xing' platform.
 */
#[Platform(
  id: 'xing',
  name: new TranslatableMarkup('Xing'),
  urlPrefix: 'https://www.xing.com/',
)]
class Xing extends PlatformBase {}
