<?php

namespace Drupal\tool\Form;

use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterTrait;
use Drupal\tool\TypedData\EffectiveDataDefinition;

/**
 * Form for executing tool plugins.
 *
 * @internal
 *   Plugin form the Tool Explorer embeds; not a public API.
 */
class ExecuteToolPluginForm extends ToolPluginFormBase implements ContainerInjectionInterface {
  use TypedDataAdapterTrait;

  /**
   * Constructs a ToolExplorerController object.
   *
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   */
  public function __construct(
    protected MessengerInterface $messenger,
    protected AccountProxyInterface $currentUser,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('messenger'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    // Check the declared permission before building anything for the
    // account, so an unauthorized account gets no widget tree derived from
    // refined definitions (#3583077). access() at submit still gates
    // execution.
    if (!$this->checkDeclaredPermission()->isAllowed()) {
      $form['access_denied'] = [
        '#markup' => $this->t('You do not have access to execute this tool.'),
      ];
      return $form;
    }
    $form['#tree'] = TRUE;
    $values = $this->plugin->getInputValues();
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $effective = EffectiveDataDefinition::createFrom($definition);
      $form[$name] = $this->getAdapterInstance($effective, $name)->buildElement($effective, $values[$name] ?? NULL);
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    // A denied form has no widgets and an unauthorized account's input must
    // not be processed (#3583077). The submission reports the denial once.
    if (!$this->checkDeclaredPermission()->isAllowed()) {
      return;
    }
    $this->extractInputValues($form, $form_state);
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      if (!isset($form[$name])) {
        continue;
      }
      try {
        $value = $this->plugin->getExecutableValue($name, TRUE);
      }
      catch (ContextException) {
        // An empty required input with no default already fails the
        // element's own #required validation; nothing more to add here.
        continue;
      }
      // A required nullable input is not marked #required on its element,
      // since null is one of its values, yet an empty field sets nothing, so
      // the form cannot send that null. Report the miss on the element
      // rather than as a failure after submit (#3583106).
      if ($value === NULL && $definition->isRequired() && $definition->isNullable() && !$this->plugin->hasInputValue($name)) {
        $form_state->setError($form[$name], $this->t('This input is required.'));
        continue;
      }
      $violations = $this->plugin->validateInputValue($definition, $value);
      if ($violations->count() === 0) {
        continue;
      }
      // The adapter names the element a violation is flagged on: the input
      // itself, or the autocomplete inside the entity adapter's fieldset.
      $element = $this->getAdapterInstance(EffectiveDataDefinition::createFrom($definition), $name)
        ->errorElement($form[$name], $violations->get(0));
      // FormState::setError() keeps the first message set on an element, so
      // join the violations into the single error the element can carry. The
      // messages are already escaped by their own translation.
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = (string) $violation->getMessage();
      }
      $form_state->setError($element, Markup::create(implode(' ', $messages)));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // The build-time check ran for the account that saw the form; this one
    // guards the submission itself, before any submitted value is extracted
    // or transformed (#3583077).
    if (!$this->checkDeclaredPermission()->isAllowed()) {
      $this->reportAccessDenied($this->t('You do not have access to execute this tool.'));
      return;
    }

    $this->extractInputValues($form, $form_state);

    $access = $this->plugin->access(NULL, TRUE);
    if (!$access->isAllowed()) {
      $reason = $access instanceof AccessResultReasonInterface ? $access->getReason() : NULL;
      $this->reportAccessDenied($reason
        ? $this->t('You do not have access to execute this tool: @reason', ['@reason' => $reason])
        : $this->t('You do not have access to execute this tool.'));
      return;
    }

    $this->plugin->execute();
    // @todo Enhance output display.
    // We cannot currently print outputs because of security concerns.
    // E.g. User has access to view entity but not all fields on the entity.
    $result = $this->plugin->getResult();
    if ($result->isSuccess()) {
      $this->messenger->addStatus($result->getMessage());
    }
    else {
      $this->messenger->addError($this->t('Tool execution failed: @message', ['@message' => $result->getMessage()]));
    }
  }

  /**
   * Extracts submitted values from the form into the plugin's inputs.
   *
   * Shared by validation and submission so both operate on the same
   * resolved input values. A field that extracts to NULL sets no input, so
   * a configured value or the default applies; an explicit NULL input would
   * resolve straight to the default (#3583054). An input set before the form
   * keeps its value.
   *
   * @param array $form
   *   The plugin subform.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the (parent) form.
   */
  protected function extractInputValues(array &$form, FormStateInterface $form_state): void {
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $effective = EffectiveDataDefinition::createFrom($definition);
      $value = $this->getAdapterInstance($effective, $name)
        ->extractValue($effective, $form[$name], $this->getSubmittedValue($name, $form[$name], $form_state));
      if ($value !== NULL) {
        $this->plugin->setInputValue($name, $value);
      }
    }
  }

  /**
   * Reports an access denial through the plugin result and the messenger.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   The denial message.
   */
  protected function reportAccessDenied(TranslatableMarkup $message): void {
    // The plugin never executed, so give it a failure result: callers
    // that read the result directly get a failure instead of the
    // BadMethodCallException getResult() throws before execute() runs.
    if (!$this->plugin->hasResult()) {
      $this->plugin->setFailureResult($message, FailureCategory::Access);
    }
    $this->messenger->addError($message);
  }

  /**
   * Checks the tool's declared permission for the current user.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The permission verdict; allowed when the tool declares no permission.
   */
  private function checkDeclaredPermission(): AccessResultInterface {
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->plugin->getPluginDefinition();
    return ToolManager::checkPermission($definition, $this->currentUser);
  }

}
