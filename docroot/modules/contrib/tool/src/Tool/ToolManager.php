<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\Core\Plugin\Discovery\AttributeClassDiscovery;
use Drupal\Core\Plugin\Discovery\ContainerDerivativeDiscoveryDecorator;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Utility\Error;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Attribute\ToolOutput;
use Drupal\tool\Tool\Method\MethodToolDefinitionBuilder;
use Drupal\tool\Tool\Method\MethodToolDiscoveryDecorator;
use Drupal\tool\Tool\Method\TypedMethodDescriber;
use Psr\Log\LoggerInterface;

/**
 * Tool plugin manager.
 *
 * @api
 */
final class ToolManager extends DefaultPluginManager {

  /**
   * Constructs the object.
   *
   * @param \Traversable $namespaces
   *   The namespaces to search for plugin classes.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   The cache backend for discovered definitions.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, used to type entity parameters of methods.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager, used to describe config-backed inputs and
   *   outputs of methods.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entityTypeBundleInfo
   *   The bundle info, used to type bundle class parameters of methods.
   * @param array<string, class-string> $methodToolServices
   *   Classes of services with #[ToolMethod] methods, keyed by service ID.
   *   Filled by \Drupal\tool\DependencyInjection\ToolMethodPass.
   * @param \Psr\Log\LoggerInterface|null $logger
   *   Logs tools left out because their definition is invalid. Without it,
   *   an invalid definition fails discovery.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TypedConfigManagerInterface $typedConfigManager,
    private readonly EntityTypeBundleInfoInterface $entityTypeBundleInfo,
    private readonly array $methodToolServices = [],
    private readonly ?LoggerInterface $logger = NULL,
  ) {
    parent::__construct('Plugin/tool/Tool', $namespaces, $module_handler, ToolInterface::class, Tool::class);
    $this->alterInfo('tool_info');
    $this->setCacheBackend($cache_backend, 'tool_plugins');
  }

  /**
   * Describes typed methods as inputs and outputs, created on first use.
   */
  private ?TypedMethodDescriber $methodDescriber = NULL;

  /**
   * IDs of plugins left out of the current discovery, keyed by plugin ID.
   *
   * @var array<string, true>
   */
  private array $invalidPluginIds = [];

  /**
   * {@inheritdoc}
   *
   * Tools come from two places: classes with #[Tool] under Plugin/tool/Tool,
   * and service methods with #[ToolMethod]. Plugin derivatives are expanded
   * first, so a method tool that takes a derivative's ID is reported as a
   * collision like any other plugin ID.
   */
  protected function getDiscovery() {
    if (!$this->discovery) {
      assert($this->pluginDefinitionAttributeName !== NULL);
      $this->discovery = new MethodToolDiscoveryDecorator(
        new ContainerDerivativeDiscoveryDecorator(new AttributeClassDiscovery($this->subdir, $this->namespaces, $this->pluginDefinitionAttributeName)),
        new MethodToolDefinitionBuilder($this->methodDescriber(), $this->logger),
        $this->methodToolServices,
      );
    }
    return $this->discovery;
  }

  /**
   * Fills a plugin's definitions from its __invoke() method, when it has one.
   *
   * A ToolBase plugin either overrides doExecute() or declares a public
   * typed __invoke(). For the latter, definitions the #[Tool] attribute
   * already declares are kept as written and the rest come from the
   * signature. Runs once per discovery, so the plugin executes without
   * reflecting. A plugin that overrides doExecute() is left as written, even
   * with a public __invoke() of its own. A concrete plugin that does neither
   * is rejected here rather than failing on its first execution. So is a
   * typed plugin that declares #[ToolEntityInput] operations and overrides
   * access(), since only ToolBase::access() checks them.
   */
  private function describeTypedPlugin(ToolDefinition $definition, string $plugin_id): void {
    $class = $definition->getClass();
    if ($definition->getSignature() !== NULL || $class === NULL || !is_subclass_of($class, ToolBase::class)) {
      return;
    }
    $reflection = new \ReflectionClass($class);
    if ($reflection->isAbstract()) {
      return;
    }
    if ($reflection->getMethod('doExecute')->getDeclaringClass()->getName() !== ToolBase::class) {
      return;
    }
    if (!$reflection->hasMethod('__invoke') || !$reflection->getMethod('__invoke')->isPublic()) {
      throw new InvalidPluginDefinitionException($plugin_id, sprintf('%s must either override doExecute() or declare a public __invoke() method.', $class));
    }
    $method = $reflection->getMethod('__invoke');
    $described = $this->methodDescriber()->describe(
      $method,
      $plugin_id,
      $definition->getInputDefinitions(TRUE),
      $definition->getOutputDefinitions(),
      $method->getAttributes(ToolOutput::class),
    );
    if ($described['signature']->entityAccess !== [] && $reflection->getMethod('access')->getDeclaringClass()->getName() !== ToolBase::class) {
      throw new InvalidPluginDefinitionException($plugin_id, sprintf('%s overrides access(), which would skip the entity operations its #[ToolEntityInput] parameters declare. Override checkAccess() instead.', $class));
    }
    foreach ($described['inputs'] as $name => $input) {
      $definition->addInputDefinition($name, $input);
    }
    foreach ($described['outputs'] as $name => $output) {
      $definition->addOutputDefinition($name, $output);
    }
    $definition->setSignature($described['signature']);
  }

  /**
   * The describer shared by typed plugins and service method tools.
   */
  private function methodDescriber(): TypedMethodDescriber {
    return $this->methodDescriber ??= new TypedMethodDescriber($this->entityTypeManager, $this->typedConfigManager, $this->entityTypeBundleInfo);
  }

  /**
   * Creates a tool plugin instance with an optional invoker.
   *
   * @param string $plugin_id
   *   The ID of the plugin being instantiated.
   * @param array $configuration
   *   An array of configuration relevant to the plugin instance.
   * @param string|\Drupal\tool\Tool\Invoker|null $invoker
   *   (optional) The invoker identifier, or an Invoker that also declares
   *   what the caller needs from Tool API. Used to contextually alter tool
   *   inputs/outputs via events. If provided, it will be set on the tool
   *   instance after creation.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   A fully configured plugin instance.
   *
   * @throws \Drupal\Component\Plugin\Exception\PluginException
   *   If the instance cannot be created, such as if the ID is invalid.
   */
  public function createInstance($plugin_id, array $configuration = [], string|Invoker|null $invoker = NULL): ToolInterface {
    $instance = parent::createInstance($plugin_id, $configuration);
    assert($instance instanceof ToolInterface);
    if ($invoker !== NULL) {
      $instance->setInvoker($invoker);
    }
    return $instance;
  }

  /**
   * Checks the permission a tool definition declares against an account.
   *
   * This is the static half of tool access. It answers "may this account use
   * this tool at all" from the definition alone, without instantiating the
   * plugin, so catalogs, pickers and advertisement listings can filter the
   * result of getDefinitions() cheaply, with a result they can cache. The
   * instance access() method remains the execution-time gate, and runs this
   * same check first.
   *
   * An allowed result only means the declaration does not rule the account
   * out: the tool's own access check still decides, and a tool that declares
   * no permission is allowed here for every account.
   *
   * The declared permission is parsed like a route _permission requirement
   * in \Drupal\user\Access\PermissionAccessCheck, except that spaces around
   * each name are trimmed: a string that splits on "," requires every part,
   * otherwise its parts split on "+" and any one of them is enough. The two
   * operators do not combine, on routes or here; ::processDefinition()
   * rejects a definition that mixes them.
   *
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition whose declared permission is checked.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account to check.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed when the definition declares no permission, or when the
   *   account satisfies the permission it declares.
   *
   * @see \Drupal\tool\Tool\ToolBase::access()
   */
  public static function checkPermission(ToolDefinition $definition, AccountInterface $account): AccessResultInterface {
    $permission = $definition->getPermission();
    if ($permission === NULL) {
      // Allowed, not neutral: access() combines this result with the tool's
      // own verdict through andIf(), and neutral()->andIf(allowed()) is
      // neutral, so a neutral here would deny every tool that declares no
      // permission.
      $access = AccessResult::allowed();
    }
    else {
      $split = explode(',', $permission);
      $access = count($split) > 1
        ? AccessResult::allowedIfHasPermissions($account, array_map('trim', $split), 'AND')
        : AccessResult::allowedIfHasPermissions($account, array_map('trim', explode('+', $permission)), 'OR');
    }
    return $access;
  }

  /**
   * {@inheritdoc}
   */
  public function processDefinition(&$definition, $plugin_id): void {
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    parent::processDefinition($definition, $plugin_id);

    if ($definition instanceof ToolDefinition) {
      $permission = $definition->getPermission();
      if ($permission !== NULL && str_contains($permission, ',') && str_contains($permission, '+')) {
        // A mixed string can never be right: the comma-first parse treats
        // each "+" part as one literal permission name, which matches
        // nothing, so ordinary accounts are denied while user 1 and
        // administrators pass. Fail when the definition cache rebuilds, not
        // silently on the account a developer does not test with.
        throw new InvalidPluginDefinitionException($plugin_id, sprintf(
          'The "%s" tool declares the permission "%s", which mixes "," and "+". A route-style permission string uses one operator.',
          $plugin_id,
          $permission,
        ));
      }
      // A tool with no declared permission and no access override can only
      // ever answer neutral, denying every account, administrators
      // included, with nothing telling the author why. When checkAccess()
      // was abstract this failed loudly as a PHP fatal; fail as loudly
      // here, once, when the definition cache rebuilds.
      if ($permission === NULL
        && is_subclass_of($definition->getClass(), ToolBase::class)
        && (new \ReflectionMethod($definition->getClass(), 'checkAccess'))->getDeclaringClass()->getName() === ToolBase::class
        && (new \ReflectionMethod($definition->getClass(), 'access'))->getDeclaringClass()->getName() === ToolBase::class) {
        throw new InvalidPluginDefinitionException($plugin_id, sprintf(
          'The "%s" tool declares no permission and does not override checkAccess() or access().',
          $plugin_id,
        ));
      }
      try {
        $this->describeTypedPlugin($definition, $plugin_id);
      }
      catch (InvalidPluginDefinitionException $e) {
        $this->skipTypedPlugin($plugin_id, $e);
        return;
      }
      catch (\Error | \InvalidArgumentException $e) {
        $this->skipTypedPlugin($plugin_id, MethodToolDefinitionBuilder::unreadableAttribute($plugin_id, $definition->getClass() . '::__invoke()', $e));
        return;
      }
      $forms = $definition->getForms();
      if (!isset($forms['configure'])) {
        $definition->addForm('configure', 'Drupal\tool\Form\ConfigureToolPluginForm');
      }
      if (!isset($forms['execute'])) {
        $definition->addForm('execute', 'Drupal\tool\Form\ExecuteToolPluginForm');
      }
    }
  }

  /**
   * Logs a typed plugin that cannot be described and leaves it out.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   When no logger was given.
   */
  private function skipTypedPlugin(string $plugin_id, InvalidPluginDefinitionException $e): void {
    if ($this->logger === NULL) {
      throw $e;
    }
    Error::logException($this->logger, $e, 'Skipped the tool %plugin_id: @message', ['%plugin_id' => $plugin_id]);
    $this->invalidPluginIds[$plugin_id] = TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * Leaves out plugins whose definition could not be described, before alter
   * hooks see them.
   */
  protected function alterDefinitions(&$definitions): void {
    $definitions = array_diff_key($definitions, $this->invalidPluginIds);
    $this->invalidPluginIds = [];
    parent::alterDefinitions($definitions);
  }

}
