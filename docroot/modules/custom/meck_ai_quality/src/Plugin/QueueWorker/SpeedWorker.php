<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;

/**
 * Checks one page's speed (A12).
 */
#[QueueWorker(
  id: 'meck_ai_quality_speed',
  title: new TranslatableMarkup('Check page speed'),
  cron: ['time' => 60],
)]
final class SpeedWorker extends QueueWorkerBase {

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load((int) ($data['nid'] ?? 0));
    if (!$node instanceof NodeInterface || !$node->isPublished()) {
      return;
    }
    try {
      \Drupal::service('meck_ai_quality.speed')->check($node);
    }
    catch (\RuntimeException $e) {
      if (!$e instanceof \GuzzleHttp\Exception\GuzzleException) {
        // The key or the daily limit: the others would fail too.
        throw new SuspendQueueException('Page speed: ' . $e->getMessage());
      }
      // No answer for this page: it comes around again.
    }
  }

}
