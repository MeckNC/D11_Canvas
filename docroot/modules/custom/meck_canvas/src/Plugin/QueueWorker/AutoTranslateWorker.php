<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_canvas\AutoTranslate;

/**
 * Translates published pages into the approved languages on cron.
 *
 * @see \Drupal\meck_canvas\AutoTranslate
 */
#[QueueWorker(
  id: AutoTranslate::QUEUE,
  title: new TranslatableMarkup('Automatic page translation'),
  cron: ['time' => 120],
)]
final class AutoTranslateWorker extends QueueWorkerBase {

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    \Drupal::service('meck_canvas.auto_translate')->translate((int) ($data['nid'] ?? 0));
  }

}
