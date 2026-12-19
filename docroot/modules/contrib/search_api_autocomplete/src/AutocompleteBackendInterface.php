<?php

namespace Drupal\search_api_autocomplete;

@trigger_error('\Drupal\search_api_autocomplete\AutocompleteBackendInterface is deprecated in search_api_autocomplete:8.x-1.6 and is removed from search_api_autocomplete:2.0.0. Use \Drupal\search_api\Contrib\AutocompleteBackendInterface instead. See https://www.drupal.org/node/3256202', E_USER_DEPRECATED);

use Drupal\search_api\Contrib\AutocompleteBackendInterface as NewAutocompleteBackendInterface;

/**
 * Describes the method a backend plugin has to add to support autocompletion.
 *
 * In addition, the backend has to include "search_api_autocomplete" in the
 * return value of its getSupportedFeatures() implementation.
 *
 * Note that this interface is purely for the purpose of documentation. You
 * should not, and cannot, implement it explicitly (unless your module is
 * depending on this one).
 *
 * @deprecated in search_api_autocomplete:8.x-1.6 and is removed from
 *   search_api_autocomplete:2.0.0. Use
 *   \Drupal\search_api\Contrib\AutocompleteBackendInterface instead.
 *
 * @see https://www.drupal.org/node/3256202
 */
interface AutocompleteBackendInterface extends NewAutocompleteBackendInterface {}
