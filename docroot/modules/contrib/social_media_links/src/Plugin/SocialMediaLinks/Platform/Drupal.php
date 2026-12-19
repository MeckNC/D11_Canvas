<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'drupal' platform.
 */
#[Platform(
  id: 'drupal',
  name: new TranslatableMarkup('Drupal'),
  urlPrefix: 'https://www.drupal.org/u/',
)]
class Drupal extends PlatformBase {}
