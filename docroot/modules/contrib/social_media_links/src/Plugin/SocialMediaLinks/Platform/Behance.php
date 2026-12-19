<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'behance' platform.
 */
#[Platform(
  id: 'behance',
  name: new TranslatableMarkup('Behance'),
  urlPrefix: 'https://www.behance.net/',
)]
class Behance extends PlatformBase {}
