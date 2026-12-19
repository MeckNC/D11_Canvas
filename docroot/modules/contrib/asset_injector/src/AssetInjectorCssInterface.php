<?php

namespace Drupal\asset_injector;

/**
 * Provides an interface for CSS asset injector entities.
 */
interface AssetInjectorCssInterface extends AssetInjectorInterface {

  /**
   * Whether the CSS is added to CKEditor 5.
   *
   * @return bool
   *   TRUE if the CSS is added to pages with a CKEditor 5 editor whenever the
   *   asset is enabled, regardless of its conditions.
   */
  public function includeInEditor(): bool;

}
