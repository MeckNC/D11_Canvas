<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'meetup' platform.
 */
#[Platform(
  id: 'meetup',
  name: new TranslatableMarkup('Meetup'),
  urlPrefix: 'https://www.meetup.com/',
)]
class Meetup extends PlatformBase {

}
