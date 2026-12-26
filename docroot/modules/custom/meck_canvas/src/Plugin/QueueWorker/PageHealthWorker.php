<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Upkeep;
use Drupal\node\NodeInterface;

/**
 * Checks a page's links and photos: just published, or a daily recheck.
 */
#[QueueWorker(
  id: 'meck_canvas_page_health',
  title: new TranslatableMarkup('Check published pages for broken links and photos'),
  cron: ['time' => 60],
)]
final class PageHealthWorker extends QueueWorkerBase {

  public function processItem($data): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) ($data['nid'] ?? 0));
    if ($node instanceof NodeInterface && $node->isPublished()) {
      ContentHealth::checkPage($node, empty($data['recheck']));
      Upkeep::check($node);
    }
  }

}
