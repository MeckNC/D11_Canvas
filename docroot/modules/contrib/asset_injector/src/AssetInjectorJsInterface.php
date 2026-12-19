<?php

namespace Drupal\asset_injector;

/**
 * Provides an interface for JavaScript asset injector entities.
 */
interface AssetInjectorJsInterface extends AssetInjectorInterface {

  /**
   * Gets the code for the <noscript> element.
   *
   * @return string
   *   The <noscript> code, or an empty string if there is none.
   */
  public function getNoscript(): string;

  /**
   * Gets the region the <noscript> element is added to.
   *
   * @param string $theme
   *   The theme name.
   *
   * @return string|null
   *   The region in that theme, or NULL if the element isn't added.
   */
  public function getNoscriptRegion(string $theme): ?string;

}
