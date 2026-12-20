<?php

declare(strict_types=1);

namespace Drupal\meck_news_listing\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A DAM sync with no alt text keeps the site's alt text (1.7.0).
 *
 * Acquia DAM copies the asset's alt text metadata onto the photo each time
 * it refreshes it, even when the DAM has none, which would wipe alt text
 * saved on the site ("News photos missing alt text"). Alt text the DAM does
 * have still wins.
 */
final class MappedAltSubscriber implements EventSubscriberInterface {

  public static function getSubscribedEvents(): array {
    // Acquia DAM's MappedFieldEvent::EVENT_NAME, by name: the module is
    // optional.
    return ['acquia_dam.mapped_field_refresh' => 'keepSiteAlt'];
  }

  /**
   * Keeps the saved alt text when the DAM sends an empty one.
   */
  public function keepSiteAlt(object $event): void {
    if (!method_exists($event, 'getFieldName') || $event->getFieldName() !== 'acquia_dam_alt_text') {
      return;
    }
    $incoming = $event->getMetadata();
    if (is_string($incoming) ? trim($incoming) !== '' : !empty($incoming)) {
      return;
    }
    $media = $event->getTranslation();
    $current = $media->hasField('acquia_dam_alt_text') ? trim((string) $media->get('acquia_dam_alt_text')->value) : '';
    if ($current !== '') {
      $event->setMetadata($current);
    }
  }

}
