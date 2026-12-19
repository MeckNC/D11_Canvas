<?php

declare(strict_types=1);

namespace Drupal\social_media_links\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Help hook implementations for social_media_links.
 */
final class SocialMediaLinksHelpHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.social_media_links') {
      return NULL;
    }

    $output = '';
    $output .= '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('The modules provides a configurable block that display links (icons) to your profiles on various popular networking sites.') . '</p>';
    $output .= '<h3>' . $this->t('Installation') . '</h3>';
    $output .= '<p><label>1.&nbsp;</label>' . $this->t('Install as usual, see <a href=":documentation">installing contributed modules</a> for further information.', [':documentation' => 'https://www.drupal.org/docs/8/extending-drupal-8/installing-contributed-modules-find-import-enable-configure']) . '</p>';
    $output .= '<p><label>2.&nbsp;</label>' . $this->t('The module has no special configuration. All settings are available in the block settings: /admin/structure/block.') . '</p>';
    $output .= '<h3>' . $this->t('Included icon sets') . '</h3>';
    $output .= '<p>' . $this->t('The module contains a icon set, that the module is ready for use immediately after the installation.') . '</p>';
    return $output;
  }

}
