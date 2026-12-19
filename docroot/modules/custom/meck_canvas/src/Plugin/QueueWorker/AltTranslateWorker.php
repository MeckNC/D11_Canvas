<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_canvas\AltTranslations;

/**
 * Translates photo alt texts for the other page languages on cron (0.25.0).
 *
 * @see \Drupal\meck_canvas\AltTranslations
 */
#[QueueWorker(
  id: AltTranslations::QUEUE,
  title: new TranslatableMarkup('Photo alt text translation'),
  cron: ['time' => 60],
)]
final class AltTranslateWorker extends QueueWorkerBase {

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    \Drupal::service('meck_canvas.alt_translations')->translate((array) $data);
  }

}
