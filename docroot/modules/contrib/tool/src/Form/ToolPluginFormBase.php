<?php

namespace Drupal\tool\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\PluginFormBase;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Base class for tool plugin forms.
 *
 * @internal
 *   Plugin form the Tool Explorer embeds; not a public API.
 */
abstract class ToolPluginFormBase extends PluginFormBase {
  use StringTranslationTrait;

  /**
   * The plugin this form is for.
   *
   * @var \Drupal\tool\Tool\ToolInterface
   */
  protected $plugin;

  /**
   * The plugin configuration.
   *
   * @var array
   */
  protected array $configuration = [];

  /**
   * Reads what was submitted for an input's element.
   *
   * An element's #parents are absolute in the complete form, so the value is
   * read from the complete form state, whatever subform state a host handed
   * this form. An element the form builder never processed has no #parents
   * yet; it is read by name, relative to the form state given.
   *
   * @param string $name
   *   The input name, the element's key in the plugin form.
   * @param array $element
   *   The input's element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state the host handed this form.
   *
   * @return mixed
   *   The submitted subtree at the element, or NULL when nothing arrived.
   */
  protected function getSubmittedValue(string $name, array $element, FormStateInterface $form_state): mixed {
    if (!isset($element['#parents'])) {
      return $form_state->getValue($name);
    }
    $state = $form_state instanceof SubformStateInterface ? $form_state->getCompleteFormState() : $form_state;
    return $state->getValue($element['#parents']);
  }

}
