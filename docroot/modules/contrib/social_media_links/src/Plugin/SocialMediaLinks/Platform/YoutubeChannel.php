<?php

namespace Drupal\social_media_links\Plugin\SocialMediaLinks\Platform;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\social_media_links\Attribute\Platform;

/**
 * Provides 'youtube_channel' platform.
 */
#[Platform(
  id: 'youtube_channel',
  iconName: 'youtube',
  name: new TranslatableMarkup('Youtube Channel'),
  fieldDescription: new TranslatableMarkup('Enter the channel ID (it starts with <em>UC</em>). For a channel handle such as <em>@handle</em>, use the Youtube field instead.'),
  urlPrefix: 'https://www.youtube.com/channel/',
)]
class YoutubeChannel extends Youtube {}
