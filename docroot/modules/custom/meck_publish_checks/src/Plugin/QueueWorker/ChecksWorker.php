<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_publish_checks\Runner;
use Drupal\meck_publish_checks\Store;
use Drupal\user\Entity\User;

/**
 * Finishes checks that did not finish after the request.
 */
#[QueueWorker(
  id: Runner::QUEUE,
  title: new TranslatableMarkup('Publishing checks'),
  cron: ['time' => 120],
)]
final class ChecksWorker extends QueueWorkerBase {

  public function processItem($data): void {
    $nid = (int) ($data['nid'] ?? 0);
    $store = \Drupal::service('meck_publish_checks.store');
    $run = $store->run($nid);
    // The AI service was busy at the end of the last try.
    if (!empty($data['again']) && $run && $run['status'] === Store::DONE && $run['message'] === 'retry') {
      $store->setRun($nid, ['status' => Store::WAITING, 'message' => '']);
      $run = $store->run($nid);
    }
    if (!$run || !in_array($run['status'], [Store::WAITING, Store::RUNNING], TRUE)) {
      return;
    }
    $switcher = \Drupal::service('account_switcher');
    $switcher->switchTo(User::load($run['uid']) ?? User::getAnonymousUser());
    try {
      \Drupal::service('meck_publish_checks.runner')->process($nid);
    }
    finally {
      $switcher->switchBack();
    }
  }

}
