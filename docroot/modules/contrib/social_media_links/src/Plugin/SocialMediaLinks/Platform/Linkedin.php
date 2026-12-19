<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'linkedin' platform.
 */
#[Platform(
  id: 'linkedin',
  name: new TranslatableMarkup('LinkedIn'),
  urlPrefix: 'https://www.linkedin.com/',
)]
class Linkedin extends PlatformBase {}
