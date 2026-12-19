<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;
use Drupal\social_media_links\PlatformBase;

/**
 * Provides 'glassdoor' platform.
 */
#[Platform(
  id: 'glassdoor',
  name: new TranslatableMarkup('Glassdoor'),
  urlPrefix: 'https://www.glassdoor.co.in/',
)]
class Glassdoor extends PlatformBase {}
