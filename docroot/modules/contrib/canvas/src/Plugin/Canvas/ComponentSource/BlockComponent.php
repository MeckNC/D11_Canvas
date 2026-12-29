<?php

declare(strict_types=1);

namespace Drupal\canvas\Plugin\Canvas\ComponentSource;

use Drupal\canvas\Attribute\ComponentSource;
use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\canvas\ComponentSource\ComponentSourceBase;
use Drupal\canvas\Entity\Component as ComponentEntity;
use Drupal\canvas\Form\ClientFormSubmissionHelper;
use Drupal\canvas\MissingComponentInputsException;
use Drupal\canvas\Plugin\Field\FieldType\ComponentTreeItem;
use Drupal\canvas\Validation\ConstraintPropertyPathTranslatorTrait;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Block\MessagesBlockPluginInterface;
use Drupal\Core\Block\Plugin\Block\Broken;
use Drupal\Core\Block\TitleBlockPluginInterface;
use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginDependencyTrait;
use Drupal\Core\Plugin\PluginFormFactoryInterface;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\Plugin\PluginWithFormsInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Routing\RouteMatch;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\system\Plugin\Block\SystemBreadcrumbBlock;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Defines a component source based on block plugins.
 *
 * @todo Context mappings.
 */
#[ComponentSource(
  id: self::SOURCE_PLUGIN_ID,
  label: new TranslatableMarkup('Blocks'),
  // While Canvas does not support context mappings yet, Block plugins also can
  // contain logic and perform e.g. database queries that fetch data to present.
  supportsImplicitInputs: TRUE,
  discovery: BlockComponentDiscovery::class,
  updater: FALSE,
  inputs_config_schema_generator: BlockComponentInstanceInputsConfigSchemaGenerator::class,
  // @see \Drupal\Core\Block\BlockManager::__construct()
  // @see \Drupal\canvas\Block\BlockManagerDecorator
  // @todo Update after https://www.drupal.org/project/drupal/issues/3001284 lands
  discoveryCacheTags: [],
)]
final class BlockComponent extends ComponentSourceBase implements ContainerFactoryPluginInterface {

  use PluginDependencyTrait;
  use ConstraintPropertyPathTranslatorTrait;

  public const SOURCE_PLUGIN_ID = 'block';
  public const EXPLICIT_INPUT_NAME = 'settings';

  /**
   * The client model key that carries the saved settings, signed.
   *
   * The client never changes it. It lets ::clientModelToInput() rebuild the
   * block form the client model came from.
   */
  private const SAVED = '_saved';

  /**
   * Constructs a new BlockComponent.
   *
   * @param array $configuration
   *   Configuration.
   * @param string $plugin_id
   *   Plugin ID.
   * @param array $plugin_definition
   *   Plugin definition.
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   Block plugin manager.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    protected BlockManagerInterface $blockManager,
    protected AccountInterface $currentUser,
    protected TypedConfigManagerInterface $typedConfigManager,
    protected FormBuilderInterface $formBuilder,
    protected PluginFormFactoryInterface $pluginFormFactory,
    protected AutoSaveManager $autoSaveManager,
  ) {
    \assert(\array_key_exists('local_source_id', $configuration));
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(BlockManagerInterface::class),
      $container->get(AccountInterface::class),
      $container->get(TypedConfigManagerInterface::class),
      $container->get(FormBuilderInterface::class),
      $container->get(PluginFormFactoryInterface::class),
      $container->get(AutoSaveManager::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function isBroken(): bool {
    return $this->getBlockPlugin() instanceof Broken;
  }

  public function determineDefaultFolder(): string {
    $plugin_definition = $this->getBlockPlugin()->getPluginDefinition();
    \assert(\is_array($plugin_definition));
    \assert(!empty($plugin_definition['category']));

    return (string) $plugin_definition['category'];
  }

  /**
   * {@inheritdoc}
   */
  public function getReferencedPluginClass(): ?string {
    try {
      return $this->blockManager->getDefinition($this->configuration['local_source_id'])['class'];
    }
    catch (PluginNotFoundException) {
      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function getBlockPlugin(): BlockPluginInterface {
    // @todo this should probably use DefaultSingleLazyPluginCollection
    $block = $this->blockManager->createInstance($this->configuration['local_source_id'], $this->configuration);
    \assert($block instanceof BlockPluginInterface);
    return $block;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): array {
    return $this->getPluginDependencies($this->getBlockPlugin());
  }

  /**
   * {@inheritdoc}
   */
  public function getComponentDescription(): TranslatableMarkup {
    $pluginDefinition = $this->getBlockPlugin()->getPluginDefinition() ?? [];
    \assert(\is_array($pluginDefinition));
    return new TranslatableMarkup('Block: %name', [
      '%name' => $pluginDefinition['admin_label'] ?? new TranslatableMarkup('Invalid/broken'),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function renderComponent(array $inputs, array $slot_definitions, string $componentUuid, bool $isPreview = FALSE): array {
    $block = $this->getBlockPlugin();

    // Avoid the fallback rendering of the Block system; instead use Canvas'
    // own.
    // @see \Drupal\Core\Block\Plugin\Block\Broken::build()
    if ($block instanceof Broken) {
      throw new \OutOfBoundsException('This block is broken or missing.');
    }
    // @todo Refine to reflect the edited entity route in https://www.drupal.org/i/3509500
    if ($isPreview && $block instanceof SystemBreadcrumbBlock) {
      $block = new SystemBreadcrumbBlock(
        $block->getConfiguration(),
        $block->getPluginId(),
        $block->getPluginDefinition(),
        new class() implements BreadcrumbBuilderInterface {
          use StringTranslationTrait;

          public function applies(RouteMatchInterface $route_match, ?CacheableMetadata $cacheable_metadata = NULL) {
             return TRUE;
          }

          /**
           * In the preview, the breadcrumbs always points to the frontpage.
           */
          public function build(RouteMatchInterface $route_match) {
            $breadcrumb = new Breadcrumb();
            $breadcrumb->addLink(Link::createFromRoute($this->t('Home'), '<front>'));
            return $breadcrumb;
          }

        },
        // @phpstan-ignore-next-line
        new RouteMatch('<front>', \Drupal::service(RouteProviderInterface::class)->getRouteByName('<front>')),
      );
    }

    foreach ($inputs[self::EXPLICIT_INPUT_NAME] ?? [] as $key => $value) {
      $block->setConfigurationValue($key, $value);
    }

    // Allow global context to be injected by suspending the fiber.
    // @see \Drupal\canvas\Plugin\DisplayVariant\CanvasPageVariant::build()
    if ($block instanceof TitleBlockPluginInterface || $block instanceof MessagesBlockPluginInterface) {
      if (\Fiber::getCurrent() === NULL) {
        throw new \LogicException(\sprintf('The %s block plugin does not support previews.', $block->getPluginId()));
      }
      \Fiber::suspend($block);
    }

    // @todo preview fallback handling (in case of no access or emptiness) in https://drupal.org/i/3497990
    // @see \Drupal\layout_builder\EventSubscriber\BlockComponentRenderArray::onBuildRender()
    $build = [
      '#access' => $block->access($this->currentUser, TRUE),
    ];
    $cacheable_metadata = CacheableMetadata::createFromObject($block);
    $cacheable_metadata->applyTo($build);

    \assert($build['#access'] instanceof AccessResultInterface);
    if (!$build['#access']->isAllowed()) {
      return $build;
    }

    $build['content'] = $block->build();
    if (Element::isEmpty($build['content'])) {
      // Meck patch: a block with nothing to show (such as a list with no
      // events) was invisible in the editor, so it looked deleted. Editors
      // see a note in its place; visitors still see nothing.
      if ($isPreview) {
        $build['content']['meck_empty'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => [
            'class' => ['meck-canvas-empty-block'],
            'style' => 'box-sizing:border-box;padding:1rem 1.25rem;border:2px dashed #71767a;border-radius:6px;background:#f7f7f7;color:#1b1b1b;font:1rem/1.5 sans-serif;',
          ],
          '#value' => \t('@block has nothing to show right now. Visitors see nothing here. Change its settings or add content for it.', ['@block' => $block->getPluginDefinition()['admin_label'] ?? $block->label()]),
        ];
      }
      return $build;
    }

    // @todo This render array might be refactored in https://www.drupal.org/node/2931040
    // @see \Drupal\block\BlockViewBuilder::buildPreRenderableBlock
    $build += [
      '#theme' => 'block',
      '#configuration' => $block->getConfiguration(),
      '#plugin_id' => $block->getPluginId(),
      '#base_plugin_id' => $block->getBaseId(),
      '#derivative_plugin_id' => $block->getDerivativeId(),
      '#id' => $componentUuid,
    ];

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  protected function getExplicitInputDefinitions(): array {
    $block_plugin = $this->getBlockPlugin();
    $plugin_id = $block_plugin->getPluginId();
    $config_schema_type_definition = $this->typedConfigManager->getDefinition('block.settings.' . $plugin_id);
    return self::removeConfigSchemaLabels($config_schema_type_definition);
  }

  private static function removeConfigSchemaLabels(array $config_schema): array {
    $normalized = [];
    foreach ($config_schema as $key => $value) {
      // TRICKY: this is being omitted despite
      // https://www.drupal.org/project/canvas/issues/3572850. In a way, it
      // makes sense: every block plugin has this due to `type: block_settings`,
      // so it is kinda pointless to compute the version hash. However, then
      // `label_display` should also have been omitted.
      // @todo Change this in https://www.drupal.org/project/canvas/issues/3572850.
      if ($key === 'label') {
        continue;
      }
      if (\is_array($value)) {
        $value = self::removeConfigSchemaLabels($value);
      }
      $normalized[$key] = $value;
    }
    return $normalized;
  }

  /**
   * {@inheritdoc}
   */
  public function requiresExplicitInput(): bool {
    return !empty($this->getDefaultExplicitInput());
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultExplicitInput(bool $only_required = FALSE): array {
    // @todo implement $only_required handling after https://www.drupal.org/i/3521221.
    // @todo handle requiredness per component version: https://www.drupal.org/project/canvas/issues/3558531
    // @todo Expose `label` input in https://www.drupal.org/project/canvas/issues/3572850
    // (Until this is implemented, block component instances are "unforgiving":
    // they will fail to pass validation unless all explicit inputs are
    // specified, including `label` and `label_display`. These two are hidden
    // from the Content Creator, but Canvas requires them to be stored. Consider
    // introducing a similar "optimizeInputs()" implementation for blocks as for
    // SDCs, because for most block instances storing these two is pointless,
    // and until these are exposed to the Content Creator, it is pointless for
    // all block component instances.)
    return $this->getBlockPlugin()->defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function getResolvedExplicitInput(string $uuid, ComponentTreeItem $item, ?FieldableEntityInterface $host_entity = NULL): array {
    $hydrated_inputs = parent::getResolvedExplicitInput($uuid, $item, $host_entity);
    \assert(\array_key_exists(self::EXPLICIT_INPUT_NAME, $hydrated_inputs));
    return $hydrated_inputs[self::EXPLICIT_INPUT_NAME];
  }

  /**
   * {@inheritdoc}
   */
  public function getExplicitInput(string $uuid, ComponentTreeItem $item, ?FieldableEntityInterface $host_entity = NULL): array {

    try {
      return $item->getInputs() ?? [];
    }
    catch (MissingComponentInputsException) {
      // There is no input for this component. That should only be the case for
      // block plugins without any settings.
      \assert(!$this->requiresExplicitInput());
      return [];
    }
  }

  /**
   * {@inheritdoc}
   */
  public function hydrateComponent(array $explicit_input, array $slot_definitions, array $active_required_explicit_inputs): array {
    return [self::EXPLICIT_INPUT_NAME => $explicit_input];
  }

  /**
   * {@inheritdoc}
   */
  public function inputToClientModel(array $explicit_input): array {
    // @see DynamicComponent type-script definition.
    // @see ComponentModel type-script definition.
    $form_state = new FormState();
    // Some plugins make use of nested form elements such as details elements
    // wrapping the configuration form. Our client values need to reflect those
    // of the form structure.
    // @see \Drupal\system\Plugin\Block\SystemBrandingBlock::blockForm
    $block_plugin = $this->getBlockPlugin();
    $block_plugin->setConfiguration($explicit_input);
    $form_object = $this->buildAnonymousFormForBlockPlugin(\hash('sha256', \json_encode($explicit_input, \JSON_THROW_ON_ERROR)), $block_plugin);
    $form_state->setFormObject($form_object);
    $form = $this->formBuilder->buildForm($form_object, $form_state);
    $values = self::filterClientInput($form_state->getValues(), $form);
    return [
      'resolved' => ($values['settings'] ?? []) +
        ($explicit_input === [] ? [] : [self::SAVED => self::sign($explicit_input)]) +
        // We always pass along the explicit input for label and label_display
        // as we've removed these from the form in
        // ::buildAnonymousFormForBlockPlugin.
      \array_intersect_key($explicit_input, \array_flip([
        'label',
        'label_display',
      ])),
    ];
  }

  /**
   * Packs settings for the client, signed so they can't be changed there.
   */
  private static function sign(array $settings): string {
    $json = \json_encode($settings, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    return Crypt::hmacBase64($json, \Drupal::service('private_key')->get() . Settings::getHashSalt()) . '.' . $json;
  }

  /**
   * Reads settings packed by ::sign(); NULL when missing or changed.
   */
  private static function verify(mixed $signed): ?array {
    if (!\is_string($signed) || !\str_contains($signed, '.')) {
      return NULL;
    }
    [$signature, $json] = \explode('.', $signed, 2);
    $expected = Crypt::hmacBase64($json, \Drupal::service('private_key')->get() . Settings::getHashSalt());
    return \hash_equals($expected, $signature) ? \json_decode($json, TRUE) : NULL;
  }

  /**
   * Whether two client models hold the same values, as the client sees them.
   */
  private static function sameModel(array $a, array $b): bool {
    $sort = static function (mixed $value) use (&$sort): mixed {
      if (\is_array($value)) {
        \ksort($value);
        return \array_map($sort, $value);
      }
      return $value;
    };
    unset($a[self::SAVED], $b[self::SAVED]);
    return \json_encode($sort(\json_decode((string) \json_encode($a), TRUE))) === \json_encode($sort(\json_decode((string) \json_encode($b), TRUE)));
  }

  /**
   * Makes the rows in form values match the submitted rows.
   *
   * A block form has fields for the rows that are saved. Rows added since have
   * no field yet, and rows removed since still do.
   */
  public static function syncRows(array $values, array $input): array {
    foreach ($input as $key => $item) {
      if (!\array_key_exists($key, $values)) {
        if (\is_int($key)) {
          $values[$key] = self::rowValues($item);
        }
      }
      elseif (\is_array($item) && \is_array($values[$key])) {
        $values[$key] = self::syncRows($values[$key], $item);
      }
    }
    foreach ($values as $key => $item) {
      if (\is_int($key) && \is_array($item) && !\array_key_exists($key, $input)) {
        unset($values[$key]);
      }
    }
    return $values;
  }

  /**
   * The values of a row that has no fields yet, with real booleans.
   */
  private static function rowValues(mixed $value): mixed {
    return match (TRUE) {
      \is_array($value) => \array_map(self::rowValues(...), $value),
      $value === 'true' => TRUE,
      $value === 'false' => FALSE,
      default => $value,
    };
  }

  /**
   * Gives checkboxes and radios the input values Form API expects.
   *
   * The editor sends "undefined" for a choice that nobody has touched yet:
   * that is the choice the form shows.
   */
  private static function checkboxInput(array $element, array $input): array {
    foreach (Element::children($element) as $child) {
      $item = $element[$child];
      if (($item['#type'] ?? NULL) === 'checkbox' && isset($item['#parents'])) {
        $value = NestedArray::getValue($input, $item['#parents'], $exists);
        if ($exists) {
          NestedArray::setValue($input, $item['#parents'], empty($value) || $value === 'false' ? NULL : ($item['#return_value'] ?? 1));
        }
      }
      if (($item['#type'] ?? NULL) === 'radios' && isset($item['#parents'])
        && NestedArray::getValue($input, $item['#parents']) === 'undefined' && !isset($item['#options']['undefined'])) {
        NestedArray::setValue($input, $item['#parents'], $item['#default_value'] ?? NULL);
      }
      $input = self::checkboxInput($item, $input);
    }
    return $input;
  }

  /**
   * Moves elements with fixed "settings" parents to where the form really is.
   */
  private static function moveFixedParents(array &$element, array $parents): void {
    if (isset($element['#parents']) && ($element['#parents'][0] ?? NULL) === 'settings') {
      $element['#parents'] = \array_merge($parents, \array_slice($element['#parents'], 1));
    }
    if (isset($element['#states'])) {
      $name = $parents[0] . '[' . \implode('][', \array_slice($parents, 1)) . '][';
      $element['#states'] = \json_decode(\str_replace('settings[', $name, (string) \json_encode($element['#states'])), TRUE);
    }
    foreach (Element::children($element) as $child) {
      if (\is_array($element[$child])) {
        self::moveFixedParents($element[$child], $parents);
      }
    }
  }

  protected static function filterClientInput(array $input, array $element): array {
    foreach (Element::children($element) as $child) {
      $child_element = $element[$child];
      $input = self::filterClientInput($input, $child_element);

      if (isset($child_element['#access']) && $child_element['#access'] === FALSE) {
        NestedArray::unsetValue($input, $child_element['#parents']);
      }
    }
    return $input;
  }

  /**
   * {@inheritdoc}
   */
  public function buildComponentInstanceForm(
    array $form,
    FormStateInterface $form_state,
    ComponentEntity $component,
    string $component_instance_uuid = '',
    array $inputValues = [],
    ?EntityInterface $entity = NULL,
    array $settings = [],
  ): array {
    $blockPlugin = $this->getBlockPlugin();
    if ($inputValues) {
      $blockPlugin->setConfiguration($inputValues);
    }
    // Mirror the sub-form logic from the Block config entity form.
    // @see \Drupal\block\BlockForm::form
    $form['#tree'] = TRUE;
    $form['settings'] = [
      '#parents' => $form['#parents'],
    ];
    $subform_state = SubformState::createForSubform($form['settings'], $form, $form_state);
    $form['settings'] = $this->getPluginForm($blockPlugin)->buildConfigurationForm($form['settings'], $subform_state);
    // These fields are added by \Drupal\Core\Block\BlockBase - but we don't
    // want them to factor into the calculation of the input values or client
    // model. The value of these keys are added back to the input
    // in ::clientModelToInput so we can safely remove them.
    foreach (['label', 'admin_label', 'label_display'] as $field) {
      unset($form['settings'][$field]);
    }
    if ($form['#parents'] !== ['settings']) {
      self::moveFixedParents($form['settings'], $form['#parents']);
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getClientSideInfo(ComponentEntity $component): array {
    // These 2 block plugin interfaces cannot be previewed (regardless of which
    // implementation) because they depend on the global context.
    // @see `type: canvas.page_region.*`'s `component_trees.tree.presence`
    $block_plugin = $this->getBlockPlugin();
    if ($block_plugin instanceof TitleBlockPluginInterface || $block_plugin instanceof MessagesBlockPluginInterface) {
      return ['build' => []];
    }

    return ['build' => $this->renderComponent([], $component->getSlotDefinitions(), $component->uuid(), TRUE)];
  }

  /**
   * {@inheritdoc}
   */
  public function clientModelToInput(string $component_instance_uuid, ComponentEntity $component, array $client_model, ?FieldableEntityInterface $host_entity, ?ConstraintViolationListInterface $violations = NULL): array {
    // @todo Remove this in https://www.drupal.org/project/canvas/issues/3500994#comment-15951774 — the client should send the right data.
    $defaults = $component->get('settings')['default_settings'];
    // 💡 The client side's simplest model (`ComponentModel`) is used for
    // components of this ("block") ComponentSource: because block plugins
    // provide their own input UX, no evaluation of PropSources is needed.
    // @see docs/components.md#3.2.1
    // @see DynamicComponent type-script definition.
    // @see ComponentModel type-script definition.
    // @todo Make this less confusing in https://www.drupal.org/project/canvas/issues/3521041
    if ($client_model === ['resolved' => []]) {
      // This is the default case for a new component, initialize with defaults.
      // The form fills them in: its fields need not be named like the settings.
      // @see addNewComponentToLayout AppThunk in layoutModelSlice.ts
      $client_model['resolved'] = \array_intersect_key($defaults, \array_flip(['label', 'label_display']));
    }
    $input = $client_model['resolved'] ?? [];
    $saved = self::verify($input[self::SAVED] ?? NULL);
    unset($input[self::SAVED]);
    if ($saved !== NULL && self::sameModel($this->inputToClientModel($saved)['resolved'], $input)) {
      // Nothing was changed in the form: keep the settings exactly as saved.
      $this->autoSaveManager->saveComponentInstanceFormViolations($component_instance_uuid);
      unset($saved['provider'], $saved['id']);
      return $saved;
    }
    $label_input = \array_intersect_key($input, \array_flip([
      // We remove these from the form in ::submitBlockConfigurationForm and
      // ::buildConfigurationForm, so let's make note of their values before
      // submitting the form.
      'label',
      'label_display',
    ]));

    $block_plugin = $this->getBlockPlugin();
    if ($saved !== NULL) {
      $block_plugin->setConfiguration($saved);
    }
    $described = $this->typedConfigManager->getDefinition('block.settings.' . $block_plugin->getPluginId())['mapping'] ?? [];
    $this->submitBlockConfigurationForm($block_plugin, $component_instance_uuid, $input);
    $input = $label_input + \array_intersect_key(
      // Ignore any keys from configuration that don't exist in configuration.
      $block_plugin->getConfiguration(),
      // But also ignore any submitted values for label/label_display as we
      // don't show those fields to the user and will fill them from
      // $label_input.
      \array_diff_key($defaults + $described, \array_flip(['label', 'label_display']))
    );

    // We don't need to store these as they can be recalculated based on the
    // plugin ID.
    $input += $defaults;
    unset($input['provider'], $input['id']);
    return $input;
  }

  /**
   * {@inheritdoc}
   */
  public function validateComponentInput(array $inputValues, string $component_instance_uuid, ?FieldableEntityInterface $entity): ConstraintViolationListInterface {
    if (!$this->requiresExplicitInput()) {
      return new ConstraintViolationList();
    }
    $block_plugin = $this->getBlockPlugin();
    $plugin_id = $block_plugin->getPluginId();
    $definition = $block_plugin->getPluginDefinition();
    $form_violations = $this->autoSaveManager->getComponentInstanceFormViolations($component_instance_uuid);
    \assert(\is_array($definition));
    // We don't store these, but they're needed for validation.
    $inputValues += [
      'id' => $plugin_id,
      'provider' => $definition['provider'] ?? 'system',
    ];
    $typed_data = $this->typedConfigManager->createFromNameAndData('block.settings.' . $plugin_id, $inputValues);
    $violations = $typed_data->validate();
    $violations->addAll($form_violations);
    return $this->translateConstraintPropertyPathsAndRoot(['' => 'inputs.'], $violations);
  }

  protected function submitBlockConfigurationForm(
    BlockPluginInterface $block_plugin,
    string $component_instance_uuid,
    array $input,
  ): FormStateInterface {
    $form_state = new FormState();
    // Some plugins make use of form elements that modify the submitted values
    // during validation. Additionally, the block plugin might make changes to
    // the values from the form in its ::blockSubmit or ::blockValidate method.
    // To call these methods we make an anonymous form class with the block
    // plugin form in a sub-form and submit it with the values from the client
    // model.
    $form_object = $this->buildAnonymousFormForBlockPlugin($component_instance_uuid, $block_plugin);
    // Form API reads an unchecked checkbox from NULL, not from FALSE, 0 or
    // "false". Checkboxes can be inside composite elements, so they are only
    // known once the form is built.
    $built_state = (new FormState())->setFormObject($form_object);
    $input = self::checkboxInput($this->formBuilder->buildForm($form_object, $built_state), ['settings' => $input])['settings'];
    $form_state = ClientFormSubmissionHelper::prepareProgrammedFormStateForFormObject($form_state, $form_object)
      // With the values provided from the front-end.
      ->setValues(['settings' => $input]);
    $this->formBuilder->submitForm($form_object, $form_state);
    return $form_state;
  }

  protected function getPluginForm(BlockPluginInterface $block): PluginFormInterface {
    // Mirror the logic from BlockForm::getPluginForm.
    if ($block instanceof PluginWithFormsInterface) {
      return $this->pluginFormFactory->createInstance($block, 'configure');
    }
    return $block;
  }

  protected function buildAnonymousFormForBlockPlugin(string $form_id, BlockPluginInterface $block_plugin): FormInterface {
    // Build and return an ephemeral form object that can be used with the form
    // builder to validate and submit block plugin forms. This gives any block
    // plugins that have logic in these methods a chance to modify the client
    // model when transforming it to input and vice versa.
    return new class(
      $form_id,
      $block_plugin,
      $this->pluginFormFactory,
      $this->autoSaveManager,
    ) implements FormInterface {

      public function __construct(
        protected readonly string $formId,
        protected readonly BlockPluginInterface $blockPlugin,
        protected readonly PluginFormFactoryInterface $formFactory,
        protected readonly AutoSaveManager $autoSaveManager,
      ) {
      }

      public function getFormId(): string {
        return $this->formId;
      }

      public function buildForm(array $form, FormStateInterface $form_state): array {
        $form['#tree'] = TRUE;
        $form['settings'] = [];
        $subform_state = SubformState::createForSubform($form['settings'], $form, $form_state);
        $form['settings'] = $this->getPluginForm($this->blockPlugin)
          ->buildConfigurationForm($form['settings'], $subform_state);
        foreach ([
          'label',
          'label_display',
          'admin_label',
          'provider',
        ] as $field) {
          // Remove these fields and let the defaults be added from
          // the component's default_settings in ::clientModelToInput.
          unset($form['settings'][$field]);
        }
        // Without this, Form API takes the only button of a form as clicked,
        // and "Add another" buttons limit the submitted values to themselves.
        $form['#after_build'][] = static function (array $form, FormStateInterface $form_state): array {
          $form_state->setButtons([]);
          // A composite element copies its input first, so an unchecked
          // checkbox inside it is still NULL here instead of 0.
          foreach (ClientFormSubmissionHelper::spotCheckboxesParents($form['settings']) as $parents) {
            if (NestedArray::getValue($form_state->getValues(), $parents, $exists) === NULL && $exists) {
              $form_state->setValue($parents, 0);
            }
          }
          return $form;
        };
        return $form;
      }

      public function validateForm(array &$form, FormStateInterface $form_state): void {
        // Give the block plugin a chance to perform any logic in its
        // ::blockValidate method.
        $checkboxes = ClientFormSubmissionHelper::spotCheckboxesParents($form['settings']);
        $input = $form_state->getUserInput();
        foreach ($checkboxes as $parents) {
          // Single checkboxes are stored as booleans. The options of a
          // "checkboxes" element keep their own values, and a composite
          // element may have moved its values during its own validation.
          // @see ::checkboxInput()
          $value = NestedArray::getValue($form_state->getValues(), $parents, $exists);
          if ($exists && \in_array($value, [NULL, 0, 1, '0', '1', TRUE, FALSE], TRUE)) {
            $form_state->setValue($parents, !empty($value));
          }
        }
        $form_state->setUserInput($input);
        $form_state->setValue('settings', BlockComponent::syncRows($form_state->getValue('settings') ?? [], $input['settings'] ?? []));
        $this->getPluginForm($this->blockPlugin)->validateConfigurationForm(
          $form['settings'],
          SubformState::createForSubform($form['settings'], $form, $form_state),
        );
        $errors = $form_state->getErrors();
        if (\count($errors) > 0) {
          $violations_list = new ConstraintViolationList();
          foreach ($errors as $element_path => $error) {
            $parents = \explode('][', $element_path);
            $element = NestedArray::getValue($form, $parents);
            // If validation changed the user's input but still resulted in an
            // error, revert back to the user-provided value so that is stored
            // in the temp store.
            // Check for #required errors.
            $form_state->setValue($parents, NestedArray::getValue($input, $parents));
            if (($error instanceof TranslatableMarkup && $error->getUntranslatedString() === '@name field is required.') ||
              ((string) $error === ($element['#required_error'] ?? NULL))) {
              // Ignore the error.
              continue;
            }
            // Remove the 'settings' key added in the ::buildForm method.
            \array_shift($parents);
            $violations_list->add(new ConstraintViolation(
            // Some errors may contain markup from the user of % placeholders in
            // TranslatableMarkup. We just want the plain text version.
              PlainTextOutput::renderFromHtml((string) $error),
              NULL,
              [],
              NULL,
              \implode('.', $parents),
              $form_state->getValue($parents),
            ));
          }
          // Store block form validation errors so they can be used later during
          // component validation.
          $this->autoSaveManager->saveComponentInstanceFormViolations($this->formId, $violations_list);
          // Clear errors so that ::submitForm is still called - we're not using
          // this to store any data etc, we're just making sure that any block
          // plugins that have logic in the ::blockValidate and ::blockSubmit
          // methods get a chance to perform that logic during conversion from
          // the client model (form values) to input (block settings that comply
          // to the config schema).
          $form_state->clearErrors();
          return;
        }
        // No violations, so clean the auto-save manager in case previous form
        // violations existed and were stored.
        $this->autoSaveManager->saveComponentInstanceFormViolations($this->formId);
      }

      public function submitForm(array &$form, FormStateInterface $form_state): void {
        // Give the block plugin a chance to perform any logic in its
        // ::blockSubmit method.
        $this->getPluginForm($this->blockPlugin)->submitConfigurationForm(
          $form['settings'],
          SubformState::createForSubform($form['settings'], $form, $form_state),
        );
      }

      protected function getPluginForm(BlockPluginInterface $block): PluginFormInterface {
        // Mirror the logic from BlockForm::getPluginForm.
        if ($block instanceof PluginWithFormsInterface) {
          return $this->formFactory->createInstance($block, 'configure');
        }
        return $block;
      }

    };
  }

}
