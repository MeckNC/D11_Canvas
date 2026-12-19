<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'pinterest' platform.
 */
#[Platform(
  id: 'pinterest',
  name: new TranslatableMarkup('Pinterest'),
  urlPrefix: 'https://www.pinterest.com/',
)]
class Pinterest extends PlatformBase {}
