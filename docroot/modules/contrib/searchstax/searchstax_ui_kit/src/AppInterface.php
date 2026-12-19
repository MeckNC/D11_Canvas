<?php

namespace Drupal\searchstax_ui_kit;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface for app entities.
 */
interface AppInterface extends ConfigEntityInterface {

  /**
   * Retrieves the configuration to use for the SearchStax UI Kit.
   *
   * @return array
   *   The configuration.
   */
  public function getUiKitConfig(): array;

  /**
   * Retrieves the config to use for the UI Kit for using proxy endpoints.
   *
   * @return array
   *   The configuration.
   */
  public function getUiKitConfigWithProxyEndpoints(): array;

}
