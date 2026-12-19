<?php

namespace Drupal\jsonapi_defaults\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for jsonapi_defaults.
 */
class JsonapiDefaultsHooks {

  /**
   * Implements hook_form_FORM_ID_alter().
   */
  #[Hook('form_jsonapi_resource_config_add_form_alter')]
  public function formJsonapiResourceConfigAddFormAlter(&$form, FormStateInterface $form_state, $form_id) {
    _jsonapi_defaults_form_alter($form, $form_state);
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   */
  #[Hook('form_jsonapi_resource_config_edit_form_alter')]
  public function formJsonapiResourceConfigEditFormAlter(&$form, FormStateInterface $form_state, $form_id) {
    _jsonapi_defaults_form_alter($form, $form_state);
  }

}
