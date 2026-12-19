<?php

declare(strict_types=1);

namespace Drupal\social_media_links_test\Plugin\SocialMediaLinks\Platform;

use Drupal\social_media_links\PlatformBase;

/**
 * Provides a platform that is declared with an annotation only.
 *
 * @Platform(
 *   id = "social_media_links_test_annotated",
 *   name = @Translation("Annotated platform"),
 *   iconName = "annotated",
 *   urlPrefix = "https://example.com/",
 * )
 */
final class AnnotatedPlatform extends PlatformBase {}
