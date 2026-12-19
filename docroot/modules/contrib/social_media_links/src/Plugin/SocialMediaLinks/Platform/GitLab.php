<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'gitlab' platform.
 */
#[Platform(
  id: 'gitlab',
  name: new TranslatableMarkup('GitLab'),
  urlPrefix: 'https://gitlab.com/',
)]
class GitLab extends PlatformBase {}
