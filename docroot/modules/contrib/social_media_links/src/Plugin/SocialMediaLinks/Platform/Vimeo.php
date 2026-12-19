<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'vimeo' platform.
 */
#[Platform(
  id: 'vimeo',
  name: new TranslatableMarkup('Vimeo'),
  urlPrefix: 'https://www.vimeo.com/',
)]
class Vimeo extends PlatformBase {}
