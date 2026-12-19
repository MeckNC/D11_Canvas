<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'Threads' platform.
 */
#[Platform(
  id: 'threads',
  name: new TranslatableMarkup('Threads'),
  urlPrefix: 'https://www.threads.com/@',
)]
class Threads extends PlatformBase {}
