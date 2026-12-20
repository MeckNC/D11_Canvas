<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\meck_canvas\GlossarySync;

/**
 * Child sites copy the parent's glossary about once an hour (0.27.0).
 */
final class GlossaryHooks {

  #[Hook('cron')]
  public function cron(): void {
    if (GlossarySync::isParent()) {
      return;
    }
    $status = GlossarySync::status();
    if (\Drupal::time()->getRequestTime() - $status['checked'] < GlossarySync::EVERY) {
      return;
    }
    GlossarySync::refresh();
  }

}
