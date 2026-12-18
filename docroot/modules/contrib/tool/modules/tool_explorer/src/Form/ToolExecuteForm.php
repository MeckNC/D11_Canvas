<?php

declare(strict_types=1);

namespace Drupal\tool_explorer\Form;

use Drupal\Core\DependencyInjection\ClassResolver;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Url;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for executing tools from the tool explorer.
 *
 * @internal
 *   Tool Explorer UI; not a public API.
 */
class ToolExecuteForm extends FormBase {

  /**
   * Constructs a ToolExecuteForm object.
   *
   * @param \Drupal\tool\Tool\ToolManager $toolManager
   *   The tool plugin manager.
   * @param \Drupal\Core\DependencyInjection\ClassResolver $classResolver
   *   The class resolver service.
   */
  public function __construct(
    protected ToolManager $toolManager,
    protected ClassResolver $classResolver,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.tool'),
      $container->get('class_resolver'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'tool_explorer_execute_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $plugin_id = NULL) {
    if (!$this->toolManager->hasDefinition($plugin_id)) {
      throw new NotFoundHttpException();
    }
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->toolManager->getDefinition($plugin_id);
    // Create the tool plugin instance.
    $tool = $this->toolManager->createInstance($plugin_id);
    // Store the tool instance in form state.
    $form_state->set('tool_plugin', $tool);
    $form_state->set('plugin_id', $plugin_id);

    $form['info'] = [
      '#type' => 'container',
      '#weight' => -50,
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $definition->getLabel(),
      ],
      'description' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $definition->getDescription(),
      ],
    ];

    // Build the execute form using the tool's plugin form.
    $subform_state = SubformState::createForSubform($form, $form, $form_state);
    $form = $this->getPluginForm($form_state)->buildConfigurationForm($form, $subform_state);

    $form['actions'] = [
      '#type' => 'actions',
      '#weight' => 100,
    ];

    // An account without the declared permission got the denial markup
    // instead of widgets (#3583077); offering Execute on that page invites
    // a submission that can only fail (#3583079).
    if (!isset($form['access_denied'])) {
      $form['actions']['submit'] = [
        '#type' => 'submit',
        '#value' => $this->t('Execute'),
        '#button_type' => 'primary',
      ];
    }

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => Url::fromRoute('tool_explorer.view', ['plugin_id' => $plugin_id]),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $subform_state = SubformState::createForSubform($form, $form, $form_state);
    $this->getPluginForm($form_state)->validateConfigurationForm($form, $subform_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $subform_state = SubformState::createForSubform($form, $form, $form_state);
    $this->getPluginForm($form_state)->submitConfigurationForm($form, $subform_state);
  }

  /**
   * Builds the execute plugin form for the tool held in form state.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return \Drupal\Core\Plugin\PluginFormInterface
   *   The plugin form, with the tool set on it.
   */
  protected function getPluginForm(FormStateInterface $form_state) {
    $tool = $form_state->get('tool_plugin');
    $plugin_form = $this->classResolver->getInstanceFromDefinition($tool->getFormClass('execute'));
    $plugin_form->setPlugin($tool);
    return $plugin_form;
  }

}
