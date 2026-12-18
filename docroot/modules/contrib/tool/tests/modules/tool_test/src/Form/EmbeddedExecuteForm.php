<?php

declare(strict_types=1);

namespace Drupal\tool_test\Form;

use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\tool\Form\ExecuteToolPluginForm;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Embeds a tool's execute plugin form one level down, under 'settings'.
 *
 * The Explorer hands the plugin form the root form; this host hands it a
 * subform, so the plugin form's values live at an absolute path it did not
 * choose.
 */
final class EmbeddedExecuteForm extends FormBase {

  public function __construct(
    protected ToolManager $toolManager,
    protected ClassResolverInterface $classResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('plugin.manager.tool'), $container->get('class_resolver'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'tool_test_embedded_execute_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $tool_id = NULL): array {
    if (!$form_state->has('tool')) {
      $form_state->set('tool', $this->toolManager->createInstance($tool_id));
    }
    $form['settings'] = [
      '#type' => 'container',
    ];
    $subform_state = SubformState::createForSubform($form['settings'], $form, $form_state);
    $form['settings'] = $this->pluginForm($form_state)->buildConfigurationForm($form['settings'], $subform_state);
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Run'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $subform_state = SubformState::createForSubform($form['settings'], $form, $form_state);
    $this->pluginForm($form_state)->submitConfigurationForm($form['settings'], $subform_state);
  }

  /**
   * Returns the execute plugin form for the tool held in form state.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\tool\Form\ExecuteToolPluginForm
   *   The plugin form.
   */
  private function pluginForm(FormStateInterface $form_state): ExecuteToolPluginForm {
    $tool = $form_state->get('tool');
    assert($tool instanceof ToolInterface);
    $plugin_form = $this->classResolver->getInstanceFromDefinition(ExecuteToolPluginForm::class);
    assert($plugin_form instanceof ExecuteToolPluginForm);
    $plugin_form->setPlugin($tool);
    return $plugin_form;
  }

}
