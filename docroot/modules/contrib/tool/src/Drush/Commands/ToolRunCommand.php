<?php

declare(strict_types=1);

namespace Drupal\tool\Drush\Commands;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\TypedData\ComplexDataDefinitionInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\Utility\Error;
use Drupal\tool\Drush\DrushInvoker;
use Drupal\tool\Drush\RunErrorType;
use Drupal\tool\FailureCategory;
use Drupal\tool\Handle\EntityHandleTransformer;
use Drupal\tool\Tool\ToolInvocation;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\Tool\ToolRunner;
use Drupal\tool\ToolMessages;
use Drupal\tool\TypedInputsInterface;
use Drush\Attributes\Argument;
use Drush\Attributes\Command;
use Drush\Attributes\Option;
use Drush\Attributes\Usage;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Run a tool with the specified inputs.
 *
 * @internal
 *   Drush command; the command line and its JSON output, documented in
 *   docs/usage/drush.md, are the contract.
 */
final class ToolRunCommand extends DrushCommands {

  use AutowireTrait;
  use ToolOutputTrait;

  /**
   * Constructs a ToolRunCommand object.
   *
   * @param \Drupal\tool\Tool\ToolManager $toolManager
   *   The tool plugin manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\tool\Tool\ToolRunner $toolRunner
   *   The tool runner.
   * @param \Drupal\tool\Handle\EntityHandleTransformer $entityHandleTransformer
   *   The entity handle transformer, which owns the entity label rule.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $toolLogger
   *   The tool logger channel.
   */
  public function __construct(
    #[Autowire(service: 'plugin.manager.tool')]
    private readonly ToolManager $toolManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'tool.runner')]
    private readonly ToolRunner $toolRunner,
    #[Autowire(service: 'tool.entity_handle_transformer')]
    private readonly EntityHandleTransformer $entityHandleTransformer,
    #[Autowire(service: 'logger.channel.tool')]
    private readonly LoggerChannelInterface $toolLogger,
  ) {
    parent::__construct();
  }

  /**
   * Run a tool with the specified inputs.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $options
   *   Command options.
   */
  #[Command(name: 'tool:run', aliases: ['trun'])]
  #[Argument(name: 'tool_id', description: 'The tool plugin ID.')]
  #[Option(name: 'input', description: 'Input values as JSON or key=value pairs. Can be used multiple times.')]
  #[Option(name: 'json', description: 'Output result as JSON.')]
  #[Option(name: 'uid', description: 'Run as the given user ID. Defaults to 0 (anonymous); pass --uid=1 explicitly for superuser execution.')]
  #[Usage(name: 'drush tool:run send_email --uid=2 --input=\'{"recipient":"test@example.com","subject":"Test","message":"Hello"}\'', description: 'Run send_email as user 2 with JSON input.')]
  #[Usage(name: 'drush tool:run system_status', description: 'Run system_status tool.')]
  #[Usage(name: 'drush tool:run send_email --uid=2 --input=recipient=test@example.com --input=subject=Test --input=message=Hello', description: 'Run send_email as user 2 with key=value inputs.')]
  #[Usage(name: 'drush tool:run tool_belt:entity_save --uid=2 --input=entity=handle:12345678-1234-4321-8765-123456789abc', description: 'Pass an entity handle printed by an earlier call run as user 2.')]
  public function runTool(
    string $tool_id,
    array $options = [
      'input' => [],
      'json' => FALSE,
      'uid' => NULL,
    ],
  ): int {
    if (!$this->toolManager->hasDefinition($tool_id)) {
      $this->writeError("Tool '$tool_id' not found.", $options['json'], RunErrorType::ToolNotFound);
      return self::EXIT_FAILURE;
    }

    // Validate options before switching accounts or executing the tool.
    try {
      $uid = $this->parseUid($options['uid'] ?? NULL);
      $inputValues = $this->parseInputValues($options['input']);
    }
    catch (\InvalidArgumentException $e) {
      $this->writeError($e->getMessage(), $options['json'], RunErrorType::InvalidOption);
      return self::EXIT_FAILURE;
    }

    if ($uid === 0) {
      $account = new AnonymousUserSession();
    }
    else {
      // Switch to the requested user for execution.
      /** @var \Drupal\user\UserInterface|null $account */
      $account = $this->entityTypeManager
        ->getStorage('user')
        ->load($uid);
      if (!$account) {
        $this->writeError("User '$uid' not found.", $options['json'], RunErrorType::UserNotFound);
        return self::EXIT_FAILURE;
      }
      if ($account->isBlocked()) {
        $this->writeError("User '$uid' is blocked.", $options['json'], RunErrorType::UserBlocked);
        return self::EXIT_FAILURE;
      }
    }

    // Handles live in the private tempstore of the account that created them.
    // An anonymous owner is a random key in the session, which a drush
    // process does not keep, so no handle crosses to or from another call.
    // That holds for a tool that only returns an entity as much as for one
    // that requires one. An optional entity input alone does not count, the
    // rule requires_handle uses: the tool runs without a handle.
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->toolManager->getDefinition($tool_id);
    if ($uid === 0 && ($this->entityHandleTransformer->hasRequiredContentEntityInputs($definition) || $this->entityHandleTransformer->hasContentEntityOutputs($definition))) {
      $this->logger()?->warning("Running '$tool_id' as anonymous: entity handles are kept per account, so a handle this call prints cannot be passed to a later call, and one from an earlier call does not resolve. Pass --uid=<id> to chain calls.");
    }

    // The runner performs the run-as switch (and enforces that the target
    // is an active account) for every invoker; the command no longer
    // switches itself (#3583078).
    return $this->executeTool($tool_id, $inputValues, $options, $account);
  }

  /**
   * Parse and validate a user ID option value.
   *
   * @param mixed $rawUid
   *   The raw option value.
   *
   * @return int
   *   The validated user ID.
   *
   * @throws \InvalidArgumentException
   *   When the value is not a non-negative integer user ID.
   */
  private function parseUid(mixed $rawUid): int {
    // Drush uses NULL for omission and FALSE for an explicit --uid=0.
    if ($rawUid === NULL || $rawUid === FALSE) {
      return 0;
    }
    if (is_int($rawUid) || is_string($rawUid)) {
      $uid = filter_var($rawUid, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
      if ($uid !== FALSE) {
        return $uid;
      }
    }

    $display = is_scalar($rawUid) && !is_bool($rawUid) ? (string) $rawUid : var_export($rawUid, TRUE);
    throw new \InvalidArgumentException("Invalid --uid value '$display': expected a non-negative integer user ID.");
  }

  /**
   * Execute the tool after user switching.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $inputValues
   *   Parsed input values.
   * @param array $options
   *   Command options.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account to run as (anonymous for uid 0).
   */
  private function executeTool(string $tool_id, array $inputValues, array $options, AccountInterface $account): int {
    // The runner owns the sequence (#3583078): the declared permission
    // before the tool is instantiated, inputs, validation, access(),
    // execute(). This command maps the invocation to terminal output.
    try {
      $invocation = $this->toolRunner->run($tool_id, $inputValues, invoker: DrushInvoker::create(), account: $account);
    }
    catch (\Throwable $e) {
      // The runner catches everything before and during execute(). What gets
      // here is a bug after it, such as an output value its definition
      // cannot store: log it and print only the type.
      Error::logException($this->toolLogger, $e);
      $message = PlainTextOutput::renderFromHtml((string) ToolMessages::unexpectedFailure($e));
      $this->writeError($message, $options['json'], RunErrorType::ExecutionFailed);
      return self::EXIT_FAILURE;
    }
    $result = $invocation->getResult();

    // A refusal before execute() reports as an error with a type to branch
    // on; a result the tool produced reports as a result, below.
    if (!$invocation->hasExecuted()) {
      // Result messages are HTML-safe markup; the terminal needs plain
      // text, or escaped placeholders print as entities (#3583042).
      $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
      $category = $result->getFailureCategory();
      $denied = $category === FailureCategory::Access;
      // Without --uid the command runs as anonymous, which the caller may
      // not know. An explicit --uid=0 is a deliberate choice, no hint.
      if ($denied && ($options['uid'] ?? NULL) === NULL) {
        $message .= ' Ran as anonymous (uid 0); pass --uid=<id> to run as a user.';
      }
      // The command passes content entities as handles an earlier call
      // returned (#3582977) and config entities as machine names
      // (#3583059), so an entity input given a value that is not an entity,
      // or left out, gets the command's own advice (#3583083, #3583098).
      // Validation states the reason only: it cannot know what an invoker
      // can supply.
      if (!$denied) {
        foreach ($this->entityInputAdvice($invocation, $result->getViolations()) as $advice) {
          $message .= "\n" . $advice;
        }
      }
      // Runtime here means the runner caught a bug before execute(); other
      // arguments would not fix it.
      $error_type = match ($category) {
        FailureCategory::Access => RunErrorType::AccessDenied,
        FailureCategory::Runtime => RunErrorType::ExecutionFailed,
        default => RunErrorType::InvalidInput,
      };
      $this->writeError($message, $options['json'], $error_type);
      return self::EXIT_FAILURE;
    }

    if (!$options['json']) {
      $this->io()->writeln("<info>Running tool: $tool_id</info>");
      $this->io()->writeln('');
    }

    $success = $result->isSuccess();
    // Result messages are HTML-safe markup; the terminal needs plain text,
    // or escaped placeholders print as entities (#3583042).
    $message = PlainTextOutput::renderFromHtml((string) $result->getMessage());
    // The formatted result is what leaves the process: timestamps, decimals,
    // dates, and maps keyed from zero spelled the way the advertised schema
    // describes them, and content entities as handles. A failure prints the
    // values it carried, which may leave out a required output (#3583039).
    $formatted = $invocation->getFormattedResult();
    $outputs = $formatted->getContextValues();
    // Each handle output comes with a hint naming the entity behind it.
    $hints = array_map('strval', $formatted->getHints());

    if ($options['json']) {
      $result = [
        'success' => $success,
        'message' => $message,
        'outputs' => $this->serializeOutputs($outputs, $account),
      ];
      if ($hints !== []) {
        $result['hints'] = $hints;
      }
      $this->io()->writeln(Json::encode($result));
    }
    else {
      if ($success) {
        $this->io()->writeln('<info>Success:</info> ' . $message);
      }
      else {
        $this->io()->writeln('<error>Failed:</error> ' . $message);
      }

      if (!empty($outputs)) {
        $this->io()->writeln('');
        $this->io()->writeln('<info>Outputs:</info>');
        foreach ($outputs as $name => $value) {
          $this->io()->writeln("  <comment>$name:</comment> " . $this->formatOutputValue($value, $account));
        }
      }

      if ($hints !== []) {
        $this->io()->writeln('');
        $this->io()->writeln('<info>Hints:</info>');
        foreach ($hints as $hint) {
          $this->io()->writeln($hint);
        }
      }
    }

    return $success ? self::EXIT_SUCCESS : self::EXIT_FAILURE;
  }

  /**
   * Builds the advice for each entity input a violation says got no entity.
   *
   * A content entity input takes the handle an earlier call returned; a
   * config entity input takes the entity's machine name (#3583059). An input
   * whose definition cannot be told apart gets no advice rather than a wrong
   * one. One line per kind, however many inputs.
   *
   * @param \Drupal\tool\Tool\ToolInvocation $invocation
   *   The invocation, for the input definitions.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The result's violations.
   *
   * @return string[]
   *   The advice lines, in the order the violations name the inputs.
   */
  private function entityInputAdvice(ToolInvocation $invocation, ConstraintViolationListInterface $violations): array {
    $definitions = $invocation->hasResolvedInputs() ? $invocation->getInputDefinitions() : [];
    $advice = [];
    foreach ($violations as $violation) {
      if ($violation->getCode() !== TypedInputsInterface::NOT_AN_ENTITY_ERROR) {
        continue;
      }
      // Walk the violation path down to the definition it names.
      $segments = explode('.', $violation->getPropertyPath());
      $definition = $definitions[array_shift($segments)] ?? NULL;
      foreach ($segments as $segment) {
        $definition = match (TRUE) {
          $definition instanceof ListDataDefinitionInterface => $definition->getItemDefinition(),
          $definition instanceof ComplexDataDefinitionInterface => $definition->getPropertyDefinition($segment),
          default => NULL,
        };
      }
      if ($definition instanceof ListDataDefinitionInterface) {
        $definition = $definition->getItemDefinition();
      }
      if (!$definition instanceof DataDefinitionInterface) {
        continue;
      }
      if ($this->entityHandleTransformer->isContentEntityDefinition($definition)) {
        $advice[] = 'Pass the handle an earlier call returned.';
      }
      elseif ($this->entityHandleTransformer->isConfigEntityDefinition($definition)) {
        [$entity_type_id] = explode(':', substr($definition->getDataType(), strlen('entity:')), 2);
        $advice[] = "Pass the machine name of the $entity_type_id.";
      }
    }
    return array_values(array_unique($advice));
  }

  /**
   * Parse input values from command options.
   *
   * @param array|string $inputs
   *   The input option values.
   *
   * @return array
   *   Parsed input values.
   *
   * @throws \InvalidArgumentException
   *   When an input token is not a JSON object or a name=value pair.
   */
  private function parseInputValues(array|string $inputs): array {
    if ($inputs === [] || $inputs === '') {
      return [];
    }

    // Ensure array.
    if (!is_array($inputs)) {
      $inputs = [$inputs];
    }

    $values = [];

    foreach ($inputs as $input) {
      if (!is_string($input)) {
        throw new \InvalidArgumentException('Invalid input: expected a JSON object or a name=value pair.');
      }

      // Try to parse as JSON first.
      $isJson = TRUE;
      try {
        $decoded = json_decode($input, TRUE, 512, JSON_THROW_ON_ERROR);
      }
      catch (\JsonException) {
        $decoded = NULL;
        $isJson = FALSE;
      }

      // Valid JSON null is not the same as a decoding failure.
      if ($isJson) {
        if (is_array($decoded) && str_starts_with(ltrim($input), '{')) {
          foreach ($decoded as $name => $value) {
            $this->addInputValue($values, $name, $value);
          }
          continue;
        }
        throw new \InvalidArgumentException("Invalid input '$input': JSON input must be an object containing named input values.");
      }

      // Parse as key=value.
      if (!str_contains($input, '=')) {
        throw new \InvalidArgumentException("Invalid input '$input': expected JSON or a name=value pair.");
      }
      [$key, $value] = explode('=', $input, 2);
      $key = trim($key);
      $value = trim($value);

      // Try to decode value as JSON for complex types.
      try {
        $decodedValue = json_decode($value, TRUE, 512, JSON_THROW_ON_ERROR);
      }
      catch (\JsonException) {
        $decodedValue = $value;
      }
      $this->addInputValue($values, $key, $decodedValue);
    }

    return $values;
  }

  /**
   * Add a parsed value after validating its input name.
   *
   * @param array $values
   *   Previously parsed input values.
   * @param int|string $name
   *   The parsed input name.
   * @param mixed $value
   *   The parsed input value.
   *
   * @throws \InvalidArgumentException
   *   When the input name is empty or PHP would convert it to an integer key.
   */
  private function addInputValue(array &$values, int|string $name, mixed $value): void {
    // Check whether PHP would convert the input name to an integer array key.
    $normalizedName = array_key_first([$name => NULL]);
    if (!is_string($name) || $name === '' || !is_string($normalizedName)) {
      throw new \InvalidArgumentException("Invalid input name '$name': names must be non-empty and must not be integer keys.");
    }
    $values[$name] = $value;
  }

  /**
   * Serialize output values for JSON output.
   *
   * @param array $outputs
   *   The output values.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account the tool ran as.
   *
   * @return array
   *   Serialized outputs.
   */
  private function serializeOutputs(array $outputs, AccountInterface $account): array {
    $result = [];
    foreach ($outputs as $name => $value) {
      $value = $this->referenceEntities($value, $account);
      // A map, which Json::encode() writes as an object.
      if ($value instanceof \ArrayObject) {
        $result[$name] = $value;
      }
      elseif (is_object($value)) {
        if (method_exists($value, 'toArray')) {
          $result[$name] = $value->toArray();
        }
        elseif (method_exists($value, '__toString')) {
          $result[$name] = (string) $value;
        }
        else {
          $result[$name] = get_class($value);
        }
      }
      else {
        $result[$name] = $value;
      }
    }
    return $result;
  }

  /**
   * Write an error message, respecting the --json flag.
   *
   * @param string $message
   *   The error message.
   * @param bool $json
   *   Whether to output as JSON.
   * @param \Drupal\tool\Drush\RunErrorType $type
   *   Why the command failed, carried as error_type in the JSON output.
   */
  private function writeError(string $message, bool $json, RunErrorType $type): void {
    if ($json) {
      $this->io()->writeln(Json::encode([
        'success' => FALSE,
        'error' => $message,
        'error_type' => $type->value,
      ]));
    }
    else {
      $this->io()->writeln("<error>$message</error>");
    }
  }

  /**
   * Format an output value for display.
   *
   * @param mixed $value
   *   The value to format.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account the tool ran as, which decides whether an entity's label
   *   is shown.
   *
   * @return string
   *   Formatted string.
   */
  private function formatOutputValue(mixed $value, AccountInterface $account): string {
    $value = $this->referenceEntities($value, $account);
    if (is_null($value)) {
      return 'null';
    }
    if (is_bool($value)) {
      return $value ? 'true' : 'false';
    }
    // An \ArrayObject is a map, which Json::encode() writes as an object.
    if (is_array($value) || $value instanceof \ArrayObject) {
      return Json::encode($value);
    }
    if (is_object($value)) {
      if (method_exists($value, '__toString')) {
        return (string) $value;
      }
      return get_class($value);
    }
    return (string) $value;
  }

  /**
   * Replaces each entity in an output value with a reference to it.
   *
   * An entity's field values can hold secrets, such as a user's password
   * hash, so an entity leaves the command as its type, ID, UUID and label
   * only. Entities inside a list or map are replaced too. The label follows
   * the rule handle hints follow, for the account the tool ran as: the
   * command prints after the run, so the account is passed in rather than
   * read from the current user. A content entity goes through
   * EntityHandleTransformer::getAccessibleLabel(), which also checks field
   * access on its label field; a config entity has no field access, so its
   * `view label` operation alone decides, the split JSON:API makes.
   *
   * @param mixed $value
   *   The output value.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account the tool ran as.
   *
   * @return mixed
   *   The value, with every entity replaced by its reference.
   */
  private function referenceEntities(mixed $value, AccountInterface $account): mixed {
    if ($value instanceof EntityInterface) {
      $label = match (TRUE) {
        $value instanceof ContentEntityInterface => $this->entityHandleTransformer->getAccessibleLabel($value, $account),
        $value->access('view label', $account) => $value->label(),
        default => NULL,
      };
      return [
        'entity_type' => $value->getEntityTypeId(),
        'id' => $value->id(),
        'uuid' => $value->uuid(),
        'label' => $label === NULL ? NULL : (string) $label,
      ];
    }
    if (is_array($value)) {
      return array_map(fn (mixed $item): mixed => $this->referenceEntities($item, $account), $value);
    }
    // A map keyed from zero arrives wrapped, so it serializes as an object
    // (#3583073); its members still need the entity replacement.
    if ($value instanceof \ArrayObject) {
      return new \ArrayObject(array_map(fn (mixed $item): mixed => $this->referenceEntities($item, $account), $value->getArrayCopy()));
    }
    return $value;
  }

}
