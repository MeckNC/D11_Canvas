<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Drush;

use Drupal\Component\Serialization\Json;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\tool\Drush\Commands\ToolInfoCommand;
use Drupal\tool\Drush\Commands\ToolListCommand;
use Drupal\tool\Drush\Commands\ToolRunCommand;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Drush\Commands\DrushCommands;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LogLevel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests entity handles and tools that require them on the Drush commands.
 *
 * The entity-typed fixtures declare node definitions, so the node module is
 * installed: isContentEntityDefinition() only recognizes an entity type the
 * site has. Without it, only the bare 'entity' data type is detected.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class EntityHandleChainTest extends DrushCommandTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'system',
    'serialization',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installSchema('node', ['node_access']);

    NodeType::create([
      'type' => 'article',
      'name' => 'Article',
    ])->save();
  }

  /**
   * Creates a configured ToolListCommand instance.
   */
  protected function createListCommand(BufferedOutput $output): ToolListCommand {
    $command = new ToolListCommand($this->toolManager, $this->container->get('tool.entity_handle_transformer'));
    $this->configureCommand($command, new ArrayInput([]), $output);
    return $command;
  }

  /**
   * Creates a configured ToolInfoCommand instance.
   */
  protected function createInfoCommand(BufferedOutput $output): ToolInfoCommand {
    $command = new ToolInfoCommand(
      $this->toolManager,
      $this->container->get('tool.definition_serializer'),
      $this->container->get('user.permissions'),
      $this->container->get('tool.entity_handle_transformer'),
    );
    $this->configureCommand($command, new ArrayInput([]), $output);
    return $command;
  }

  /**
   * Creates a configured ToolRunCommand instance.
   */
  protected function createRunCommand(BufferedOutput $output): ToolRunCommand {
    $command = new ToolRunCommand(
      $this->toolManager,
      $this->container->get('entity_type.manager'),
      $this->container->get('tool.runner'),
      $this->container->get('tool.entity_handle_transformer'),
      $this->container->get('logger.channel.tool'),
    );
    $this->configureCommand($command, new ArrayInput([]), $output);
    return $command;
  }

  /**
   * Runs tool:run and decodes its JSON document.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $options
   *   Options merged over JSON output, no inputs and anonymous.
   *
   * @return array{0: int, 1: array}
   *   The exit code and the decoded document.
   */
  protected function runJson(string $tool_id, array $options = []): array {
    $output = new BufferedOutput();
    $result = $this->createRunCommand($output)->runTool($tool_id, $options + [
      'input' => [],
      'json' => TRUE,
      'uid' => NULL,
    ]);
    return [$result, Json::decode($output->fetch())];
  }

  /**
   * Creates an active user.
   */
  protected function createActiveUser(string $name): UserInterface {
    $user = User::create(['name' => $name, 'status' => 1]);
    $user->save();
    return $user;
  }

  /**
   * Returns the messages logged at the given level.
   *
   * @return string[]
   *   The messages.
   */
  protected function loggedAt(string $level): array {
    return array_column(array_filter($this->logs->records, fn(array $record) => $record[0] === $level), 1);
  }

  /**
   * Tests that listings keep tools that require a handle and flag them.
   */
  public function testListingFlagsToolsThatRequireHandles(): void {
    $output = new BufferedOutput();
    $this->createListCommand($output)->listTools(['format' => 'json']);
    $byId = array_column(Json::decode($output->fetch()), NULL, 'id');

    // Listed by default, so an agent reading the JSON finds them.
    $this->assertTrue($byId['entity_output_tool']['requires_handle']);
    // Entity definitions in list items and in map properties count too.
    $this->assertTrue($byId['entity_list_input_output_tool']['requires_handle']);
    $this->assertTrue($byId['complex_entity_event_tool']['requires_handle']);
    // A tool that only returns an entity works in one call and requires no
    // handle: its handle can start a chain.
    $this->assertFalse($byId['entity_list_output_tool']['requires_handle']);
    $this->assertFalse($byId['greeting_tool']['requires_handle']);
  }

  /**
   * Tests that tool:info marks a tool that requires a handle.
   */
  public function testInfoDescribesChainStep(): void {
    $output = new BufferedOutput();
    $this->createInfoCommand($output)->toolInfo('entity_output_tool', ['format' => 'table']);
    $content = $output->fetch();
    $this->assertStringContainsString('Requires handle: Yes', $content);
    // An entity input takes a handle, never an ID, and the call needs the
    // chain's --uid.
    $this->assertStringContainsString('drush tool:run entity_output_tool --uid=UID --input=\'{"entity":"HANDLE",', $content);

    $output = new BufferedOutput();
    $this->createInfoCommand($output)->toolInfo('entity_list_input_output_tool', ['format' => 'markdown']);
    $content = $output->fetch();
    $this->assertStringContainsString('**Requires handle:** Yes', $content);
    $this->assertStringContainsString('"entities":["HANDLE"]', $content);

    // The JSON schemas describe entity inputs and outputs as handle strings,
    // as the drush invoker passes them.
    $output = new BufferedOutput();
    $this->createInfoCommand($output)->toolInfo('entity_output_tool', ['format' => 'json']);
    $data = Json::decode($output->fetch());
    $this->assertTrue($data['requires_handle']);
    $this->assertContains('string', (array) $data['input_schema']['properties']['entity']['type']);
    $this->assertStringContainsString('pass a handle from a previous tool call', $data['input_schema']['properties']['entity']['description']);
    $this->assertContains('string', (array) $data['output_schema']['properties']['entity']['type']);
    $this->assertStringContainsString('returns a handle', $data['output_schema']['properties']['entity']['description']);

    foreach (['greeting_tool', 'entity_list_output_tool', 'typed_optional_entity_tool'] as $tool_id) {
      $output = new BufferedOutput();
      $this->createInfoCommand($output)->toolInfo($tool_id, ['format' => 'table']);
      $content = $output->fetch();
      $this->assertStringContainsString('Requires handle: No', $content, $tool_id);
      $this->assertStringNotContainsString('--uid=UID', $content, $tool_id);
    }

    // An optional entity input is left out of the example: a placeholder
    // handle there would make the printed command fail, and the tool runs
    // without it.
    $output = new BufferedOutput();
    $this->createInfoCommand($output)->toolInfo('typed_optional_entity_tool', ['format' => 'table']);
    $content = $output->fetch();
    $this->assertStringContainsString("drush tool:run typed_optional_entity_tool\n", $content);
    $this->assertStringNotContainsString('HANDLE', $content);

    // A config entity input takes its machine name, not an ID or a handle,
    // and needs no earlier call (#3583059). The optional list of roles is
    // left out, as an optional content entity input is.
    $output = new BufferedOutput();
    $this->createInfoCommand($output)->toolInfo('config_entity_tool', ['format' => 'table']);
    $content = $output->fetch();
    $this->assertStringContainsString('Requires handle: No', $content);
    $this->assertStringContainsString('drush tool:run config_entity_tool --input=\'{"role":"MACHINE_NAME"}\'', $content);
  }

  /**
   * Tests that an entity tool run as anonymous warns its handles stay.
   *
   * The warning covers a tool that only returns an entity too: the handle it
   * prints reaches no later call either. A tool whose only entity input is
   * optional gets none.
   */
  public function testAnonymousRunWarns(): void {
    [$result, $data] = $this->runJson('entity_output_tool');

    // The tool runs; the failure is the missing inputs.
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertSame('invalid_input', $data['error_type']);
    $warnings = $this->loggedAt(LogLevel::WARNING);
    $this->assertCount(1, $warnings);
    $this->assertStringContainsString('anonymous', $warnings[0]);
    $this->assertStringContainsString('--uid', $warnings[0]);

    [$result] = $this->runJson('entity_list_output_tool', ['input' => ['count=0']]);
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertCount(1, $this->loggedAt(LogLevel::WARNING));

    // A tool whose only entity input is optional takes no handle and prints
    // none, so there is nothing to warn about.
    $this->runJson('typed_optional_entity_tool');
    $this->assertSame([], $this->loggedAt(LogLevel::WARNING));
  }

  /**
   * Tests that handles printed by one call resolve in the next, per account.
   */
  public function testChainPassesHandlesBetweenCalls(): void {
    $this->createActiveUser('admin');
    $user = $this->createActiveUser('runner');
    $other = $this->createActiveUser('other');
    Node::create(['type' => 'article', 'title' => 'First'])->save();

    // The first call returns its entity output as a handle with a hint.
    [$result, $data] = $this->runJson('entity_list_output_tool', [
      'input' => ['{"count":1}'],
      'uid' => (string) $user->id(),
    ]);
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertCount(1, $data['outputs']['entities']);
    $handle = $data['outputs']['entities'][0];
    $this->assertStringStartsWith('handle:', $handle);
    $this->assertCount(1, $data['hints']);
    $this->assertStringContainsString($handle, $data['hints'][0]);
    // An authenticated run keeps its handles, so there is nothing to warn of.
    $this->assertSame([], $this->loggedAt(LogLevel::WARNING));

    // A handle belongs to the account that created it.
    [$result, $data] = $this->runJson('entity_list_input_output_tool', [
      'input' => [Json::encode(['entities' => [$handle]])],
      'uid' => (string) $other->id(),
    ]);
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertSame('invalid_input', $data['error_type']);
    $this->assertStringContainsString('does not exist or has expired', $data['error']);
    $this->assertStringContainsString('resolves only for the account that created it', $data['error']);

    // A malformed handle is a bad value, not a scope problem, so it gets no
    // account or expiry advice.
    [$result, $data] = $this->runJson('entity_list_input_output_tool', [
      'input' => [Json::encode(['entities' => ['handle:nope']])],
      'uid' => (string) $user->id(),
    ]);
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertSame('invalid_input', $data['error_type']);
    $this->assertStringContainsString('is not a valid handle', $data['error']);
    $this->assertStringNotContainsString('until it expires', $data['error']);

    // The same account passes it on and gets the changed entity back.
    [$result, $data] = $this->runJson('entity_list_input_output_tool', [
      'input' => [Json::encode(['entities' => [$handle]])],
      'uid' => (string) $user->id(),
    ]);
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result, $data['message'] ?? '');
    $processed = $data['outputs']['processed'][0];
    $this->assertStringStartsWith('handle:', $processed);

    $switcher = $this->container->get('account_switcher');
    $switcher->switchTo($user);
    try {
      $entity = $this->container->get('tool.handle_store')->resolve($processed);
    }
    finally {
      $switcher->switchBack();
    }
    $this->assertSame('Processed: First', $entity->label());
  }

  /**
   * Tests that the text output prints the handle hints.
   */
  public function testRunPrintsHintsInText(): void {
    $this->createActiveUser('admin');
    $user = $this->createActiveUser('runner');
    // The hint names the entity only to an account that may view it
    // (#3583108), so the runner needs the permission the label check asks.
    Role::create(['id' => 'reader', 'label' => 'Reader'])->grantPermission('access content')->save();
    $user->addRole('reader')->save();
    Node::create(['type' => 'article', 'title' => 'First'])->save();

    $output = new BufferedOutput();
    $result = $this->createRunCommand($output)->runTool('entity_list_output_tool', [
      'input' => ['count=1'],
      'json' => FALSE,
      'uid' => (string) $user->id(),
    ]);

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertStringContainsString('Hints:', $content);
    $this->assertMatchesRegularExpression('/entities: \["(handle:[0-9a-f-]{36})"\]/', $content);
    preg_match('/entities: \["(handle:[0-9a-f-]{36})"\]/', $content, $matches);
    // The hint names the entity behind the handle.
    $this->assertStringContainsString("- handle: `{$matches[1]}`", $content);
    $this->assertStringContainsString('type: node', $content);
    $this->assertStringContainsString('label: First', $content);
  }

  /**
   * Tests that a tool without entity definitions runs as before.
   */
  public function testRunNonWorkflowToolUnaffected(): void {
    [$result, $data] = $this->runJson('greeting_tool', ['input' => ['{"name":"Ada"}']]);

    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertTrue($data['success']);
    $this->assertArrayNotHasKey('hints', $data);
    $this->assertSame([], $this->loggedAt(LogLevel::WARNING));
  }

}
