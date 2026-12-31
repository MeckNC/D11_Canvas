<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\meck_ai_core\AllSites;
use Drupal\meck_ai_core\Gate;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * AI buttons and links stay, grayed out, while all AI is stopped.
 *
 * Mike's rule, Dec. 31, 2026.
 */
final class OffHooks {

  public function __construct(
    #[Autowire(service: 'meck_ai_core.gate')]
    private readonly Gate $gate,
    #[Autowire(service: 'meck_ai_core.all_sites')]
    private readonly AllSites $allSites,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * Visitors have no AI buttons, so only people who are signed in get it.
   */
  #[Hook('page_attachments')]
  public function attach(array &$page): void {
    $page['#cache']['contexts'][] = 'user.roles:authenticated';
    if ($this->currentUser->isAuthenticated()) {
      $page['#cache']['tags'][] = 'config:meck_ai_core.settings';
      if ($this->gate->stopped()) {
        $page['#attached']['library'][] = 'meck_ai_core/off';
        $page['#attached']['drupalSettings']['meckAiOff'] = TRUE;
      }
    }
  }

  /**
   * The Canvas editor is a page of its own, without page attachments.
   */
  #[Hook('library_info_alter')]
  public function canvas(array &$libraries, string $extension): void {
    if ($extension === 'canvas' && isset($libraries['canvas-ui'])) {
      $libraries['canvas-ui']['dependencies'][] = 'meck_ai_core/off';
    }
  }

  /**
   * Follows the parent site's switch, also when nobody is signed in.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->allSites->refresh();
  }

  #[Hook('js_settings_alter')]
  public function settings(array &$settings): void {
    if ($this->currentUser->isAuthenticated() && $this->gate->stopped()) {
      $settings['meckAiOff'] = TRUE;
    }
  }

}
