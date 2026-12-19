<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'youtube' platform.
 */
#[Platform(
  id: 'youtube',
  name: new TranslatableMarkup('Youtube'),
  fieldDescription: new TranslatableMarkup('Enter the channel handle including the @, for example <em>@handle</em>. Custom (<em>c/name</em>) and legacy (<em>user/name</em>) paths also work.'),
  urlPrefix: 'https://www.youtube.com/',
)]
class Youtube extends PlatformBase {}
