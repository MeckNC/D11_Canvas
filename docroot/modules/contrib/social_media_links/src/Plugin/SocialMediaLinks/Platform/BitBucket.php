<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'BitBucket' platform.
 */
#[Platform(
  id: 'bitbucket',
  name: new TranslatableMarkup('BitBucket'),
  urlPrefix: 'https://bitbucket.org/',
)]
class BitBucket extends PlatformBase {}
