<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'github' platform.
 */
#[Platform(
  id: 'github',
  name: new TranslatableMarkup('GitHub'),
  urlPrefix: 'https://github.com/',
)]
class GitHub extends PlatformBase {}
