<?php

declare(strict_types=1);

namespace Drupal\meck_ai_quality\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_ai_quality\PageHealth;

/**
 * Checks one page's accessibility for the Health column (A05, no AI).
 */
#[QueueWorker(
  id: PageHealth::QUEUE,
  title: new TranslatableMarkup('Check page accessibility'),
  cron: ['time' => 30],
)]
final class PageCheckWorker extends QueueWorkerBase {

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    PageHealth::check((int) ($data['nid'] ?? 0));
  }

}
