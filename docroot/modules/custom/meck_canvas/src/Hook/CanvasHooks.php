<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\acquia_dam\Plugin\Field\FieldType\ImageFieldType;
use Drupal\canvas\PropExpressions\StructuredData\FieldTypePropExpression;
use Drupal\canvas\PropShape\CandidateStorablePropShape;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\media_library\MediaLibraryState;
use Drupal\meck_canvas\DamImageItem;
use Drupal\meck_canvas\Library;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\meck_canvas\ItemLabels;
use Drupal\meck_canvas\PatternBuilder;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\meck_canvas\GlossarySync;

/**
 * Adapts Drupal Canvas to the County sites.
 */
final class CanvasHooks {

  /**
   * The text formats offered for formatted text, the default first.
   *
   * Full HTML first, as in the Meck Text block.
   */
  public const FORMATS = ['full_html', 'filtered_html', 'simple', 'meck_safe_embed'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RouteMatchInterface $routeMatch,
    #[Autowire(service: 'meck_canvas.layout_converter')]
    private readonly LayoutConverter $converter,
    #[Autowire(service: 'meck_canvas.pattern_builder')]
    private readonly PatternBuilder $patterns,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_create_access() for nodes.
   *
   * 0.35.2 (Mike, Dec. 20, 2026): Meck Global pages are the same on every
   * County site (privacy, accessibility, subscribe), kept on www and reached
   * from the other sites through the global content sync's redirects. So they
   * are created on www (the parent site) only: elsewhere Meck Global is not
   * in the Create menu, Add content or the page layouts. Existing Meck Global
   * pages can still be edited.
   */
  #[Hook('node_create_access')]
  public function globalOnParentOnly(AccountInterface $account, array $context, ?string $entity_bundle): AccessResultInterface {
    if ($entity_bundle === 'meck_global' && !GlossarySync::isParent()) {
      return AccessResult::forbidden('Meck Global pages are created on www only.')->setCacheMaxAge(3600);
    }
    return AccessResult::neutral();
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for nodes.
   *
   * A new facility or historic property starts with its type's standard
   * sections, as in Layout Builder, and editors change them from there. A
   * new County, Global or Service page starts with a heading and a paragraph
   * to replace.
   */
  #[Hook('node_presave')]
  public function startingSections(NodeInterface $node): void {
    $starters = in_array($node->bundle(), LayoutConverter::STARTERS, TRUE);
    $section = in_array($node->bundle(), LayoutConverter::STARTER_SECTION, TRUE);
    if (!$node->isNew() || $node->isSyncing() || (!$starters && !$section)
      || !$node->hasField(TemplateBuilder::FIELD) || !$node->get(TemplateBuilder::FIELD)->isEmpty()) {
      return;
    }
    $template = $this->entityTypeManager->getStorage('content_template')->load("node.{$node->bundle()}.full");
    if (!$template?->status()) {
      return;
    }
    if ($starters) {
      $result = $this->converter->convert($node);
      if ($result['problems'] === []) {
        $node->set(TemplateBuilder::FIELD, $result['tree']);
      }
      return;
    }
    // County, Global and Service pages start with a heading and a paragraph
    // to replace, so a new page opens with something to edit.
    $tree = $this->patterns->starter();
    if ($tree !== []) {
      $node->set(TemplateBuilder::FIELD, $tree);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() and hook_ENTITY_TYPE_update().
   *
   * A published page is queued for translation into the approved languages.
   *
   * @see \Drupal\meck_canvas\AutoTranslate
   */
  #[Hook('node_insert')]
  #[Hook('node_update')]
  public function autoTranslate(NodeInterface $node): void {
    \Drupal::service('meck_canvas.auto_translate')->queueIfPublished($node);
  }

  /**
   * Implements hook_element_info_alter().
   *
   * @see \Drupal\meck_canvas\HeroBreadcrumb
   */
  #[Hook('element_info_alter')]
  public function heroBreadcrumb(array &$info): void {
    if (isset($info['page'])) {
      $info['page']['#post_render'][] = [\Drupal\meck_canvas\HeroBreadcrumb::class, 'apply'];
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for nodes.
   *
   * A new page that opens with a hero: the hero has the page's H1, so the
   * page's own title band is hidden (Hide page title on the Edit form).
   */
  #[Hook('node_presave')]
  public function heroIsTheTitle(NodeInterface $node): void {
    $field = 'field_page_title_color';
    if (!$node->isNew() || $node->isSyncing() || !$node->hasField($field) || !$node->hasField(TemplateBuilder::FIELD)) {
      return;
    }
    foreach ($node->get(TemplateBuilder::FIELD)->getValue() as $item) {
      $id = (string) ($item['component_id'] ?? '');
      if (!str_starts_with($id, 'sdc.meck_canvas.')) {
        // The section around the first component.
        continue;
      }
      $inputs = $item['inputs'] ?? [];
      $inputs = is_string($inputs) ? (array) json_decode($inputs, TRUE) : (array) $inputs;
      if ($id === 'sdc.meck_canvas.hero' && ($inputs['heading_level'] ?? '1') === '1') {
        $value = $node->get($field)->first()?->getValue() ?? [];
        $node->set($field, ['hide_title' => 1] + $value);
      }
      return;
    }
  }

  /**
   * Puts new components in their library folder after a cache rebuild.
   *
   * Only on a site whose library was sorted before (0.42.0).
   */
  #[Hook('rebuild', order: Order::Last)]
  public function sortNewComponents(): void {
    $library = \Drupal::service('meck_canvas.library');
    $sorted = $this->entityTypeManager->getStorage('folder')->loadByProperties(['name' => 'Text and content']) !== [];
    if ($sorted && $library->unsorted()) {
      $library->sort(TRUE);
    }
  }

  /**
   * Tells Canvas's settings panel which radio button is chosen (0.42.0).
   *
   * Canvas's form reads a group's value from its "value" attribute, which a
   * radio group doesn't have. The first edit of an item then sent "undefined"
   * for each choice nobody had touched, such as a color, and the page could
   * not be published.
   *
   * @see getCurrentValueFromProps() in Canvas's react-hook-form/utils
   */
  #[Hook('preprocess_radios')]
  public function radiosValue(array &$variables): void {
    if (\Drupal::theme()->getActiveTheme()->getName() === 'canvas_stark') {
      $value = $variables['element']['#default_value'] ?? '';
      $variables['attributes']['value'] = is_scalar($value) ? (string) $value : '';
    }
  }

  /**
   * Implements hook_entity_presave().
   *
   * Names each Canvas item after its own text for the Layers panel.
   *
   * @see \Drupal\meck_canvas\ItemLabels
   */
  #[Hook('entity_presave')]
  public function itemLabels(EntityInterface $entity): void {
    if ($entity instanceof FieldableEntityInterface && !$entity->isSyncing()) {
      ItemLabels::apply($entity);
    }
  }

  /**
   * Implements hook_canvas_storable_prop_shape_alter().
   *
   * Canvas's own text format allows only bold, links and lists, so headings,
   * tables, quotes and videos would be removed. Formatted text uses the
   * site's formats instead. Who may use each one is still up to its
   * permission.
   */
  #[Hook('canvas_storable_prop_shape_alter')]
  public function textFormats(CandidateStorablePropShape $storable_prop_shape): void {
    $schema = $storable_prop_shape->shape->schema;
    if (($schema['contentMediaType'] ?? '') !== 'text/html' || ($schema['x-formatting-context'] ?? 'block') !== 'block') {
      return;
    }
    $formats = array_keys($this->entityTypeManager->getStorage('filter_format')->loadMultiple(self::FORMATS));
    $formats = array_values(array_intersect(self::FORMATS, $formats));
    if ($formats !== []) {
      $storable_prop_shape->fieldInstanceSettings['allowed_formats'] = [...$formats, 'canvas_html_block'];
    }
  }

  /**
   * Implements hook_field_info_alter().
   *
   * Photos from the DAM use their description as alt text in Canvas too.
   */
  /**
   * Plain names for Meck blocks in the Canvas library.
   *
   * @see \Drupal\meck_canvas\Library::BLOCK_LABELS
   */
  /**
   * A palette color ref, as a component prop's JSON schema pattern.
   *
   * Sections (meck_layouts) mark their background color with it, so Canvas
   * offers the Meck color picker instead of a text box. Empty means no
   * color, as Layout Builder passes it.
   */
  public const COLOR_PATTERN = '^([a-z0-9_]+/[a-z0-9_]+(:(dark|light)-[1-6])?)?$';

  /**
   * A Font Awesome icon name, as a component prop's JSON schema pattern.
   *
   * Icon props (CTA card, Icon card, Quick link, Accordion panel) carry it,
   * so Canvas offers the allowed icons instead of a text box.
   */
  public const ICON_PATTERN = '^[a-z0-9-]*$';

  /**
   * The Meck pickers in Canvas's settings panel (0.11.0).
   *
   * - A palette-ref prop, or a list whose choices are all palette colors
   *   (apart from "none"): the Meck color picker's choices, as swatches.
   * - An icon name: the icons www allows, by name (solid icons).
   * Photos keep every image media type Canvas offers (Acquia DAM and the
   * site's Image media), so photos already on pages stay valid. New photos
   * come from the DAM only: see damOnlyPicker() (0.23.0).
   */
  /**
   * Shows Summary in Canvas's Page data (0.33.3, QA).
   *
   * For pages built from a content template, Canvas hides every content
   * field in Page data ("edited in Drupal's own form"), so the summary under
   * the title, which visitors and search see, could not be set or fixed in
   * Canvas, and the page check's "No summary" and "Draft with AI" had nothing
   * to work on.
   */
  #[Hook('form_alter', order: Order::Last)]
  public function pageDataSummary(array &$form, FormStateInterface $form_state): void {
    if (!\str_starts_with((string) $this->routeMatch->getRouteName(), 'canvas.api.')) {
      return;
    }
    if (isset($form['field_summary']) && \is_array($form['field_summary']) && ($form['field_summary']['#access'] ?? TRUE) === FALSE) {
      $form['field_summary']['#access'] = TRUE;
      $form['field_summary']['#weight'] = (float) ($form['title']['#weight'] ?? -5) + 0.5;
    }
  }

  #[Hook('canvas_storable_prop_shape_alter', order: Order::Last)]
  public function meckPickers(CandidateStorablePropShape $storable_prop_shape): void {
    $schema = $storable_prop_shape->shape->schema;
    if (($schema['type'] ?? '') === 'string' && ($schema['pattern'] ?? '') === self::COLOR_PATTERN) {
      $storable_prop_shape->fieldTypeProp ??= new FieldTypePropExpression('string', 'value');
      $storable_prop_shape->fieldWidget = 'meck_canvas_color';
      return;
    }
    if (($schema['type'] ?? '') === 'string' && ($schema['pattern'] ?? '') === self::ICON_PATTERN) {
      $storable_prop_shape->fieldTypeProp ??= new FieldTypePropExpression('string', 'value');
      $storable_prop_shape->fieldWidget = 'meck_canvas_icon';
      return;
    }
    if (($schema['type'] ?? '') === 'string' && isset($schema['enum']) && is_array($schema['enum'])) {
      $colors = array_diff(array_map('strval', $schema['enum']), ['none']);
      $pattern = '~' . str_replace('~', '\~', self::COLOR_PATTERN) . '~';
      $colors = array_filter($colors, 'strlen');
      if ($colors !== [] && count(preg_grep($pattern, $colors)) === count($colors)) {
        $storable_prop_shape->fieldWidget = 'meck_canvas_color';
      }
      return;
    }
  }

  /**
   * New Canvas photos come from Acquia DAM only (0.23.0, Mike's rule).
   *
   * A photo prop accepts DAM images and the site's Image media, so photos
   * already on pages stay valid. The "Add media" dialog, though, offers only
   * the DAM media types: no media library browsing and no uploads. Runs after
   * Canvas sets up its own media library opener.
   */
  #[Hook('field_widget_single_element_media_library_widget_form_alter', order: Order::Last)]
  public function damOnlyPicker(array &$form, FormStateInterface $form_state, array $context): void {
    if ($form_state->get('is_canvas_static_prop_source') !== TRUE) {
      return;
    }
    $old = $form['open_button']['#media_library_state'] ?? NULL;
    if (!$old instanceof MediaLibraryState) {
      return;
    }
    $allowed = $old->getAllowedTypeIds();
    $dam = array_values(array_filter($allowed, static fn(string $type): bool => str_starts_with($type, 'acquia_dam')));
    if ($dam === [] || count($dam) === count($allowed)) {
      return;
    }
    $form['open_button']['#media_library_state'] = MediaLibraryState::create(
      $old->getOpenerId(),
      $dam,
      in_array($old->getSelectedTypeId(), $dam, TRUE) ? $old->getSelectedTypeId() : $dam[0],
      $old->getAvailableSlots(),
      $old->getOpenerParameters(),
    );
  }

  /**
   * Canvas photos need alt text or "Decorative" (0.24.0).
   *
   * @see \Drupal\meck_canvas\PhotoAlt
   */
  #[Hook('entity_type_alter')]
  public function photoAltConstraint(array &$entity_types): void {
    foreach (['node', 'canvas_page'] as $id) {
      if (isset($entity_types[$id])) {
        $entity_types[$id]->addConstraint('MeckCanvasPhotoAlt');
        // 0.30.0: locked page parts.
        $entity_types[$id]->addConstraint('MeckCanvasLocked');
      }
    }
  }

  /**
   * Core's synchronized-fields rule skips Canvas pages (0.25.0).
   *
   * @see \Drupal\meck_canvas\Plugin\Validation\Constraint\CanvasSynchronizedFieldsConstraintValidator
   */
  #[Hook('validation_constraint_alter')]
  public function canvasTranslationRule(array &$definitions): void {
    if (isset($definitions['ContentTranslationSynchronizedFields'])) {
      $definitions['ContentTranslationSynchronizedFields']['class'] = \Drupal\meck_canvas\Plugin\Validation\Constraint\CanvasSynchronizedFieldsConstraint::class;
    }
  }

  /**
   * How Canvas reads the Meck pickers' values.
   */
  #[Hook('field_widget_info_alter')]
  public function meckWidgets(array &$info): void {
    if (isset($info['meck_canvas_color'])) {
      $info['meck_canvas_color']['canvas']['transforms'] = ['mainProperty' => ['name' => 'value']];
    }
    if (isset($info['meck_canvas_icon'])) {
      $info['meck_canvas_icon']['canvas']['transforms'] = ['mainProperty' => ['name' => 'value']];
    }
  }

  /**
   * Canvas prints the internal address of its own style sheet.
   *
   * The browser then asks for "/canvas/editor/assets://…" and gets a 404.
   */
  #[Hook('js_settings_alter')]
  public function dialogCss(array &$settings): void {
    foreach ($settings['canvas']['dialogCss'] ?? [] as $i => $file) {
      if (is_string($file) && preg_match('~^[a-z][a-z0-9+.-]*://~i', $file) && !preg_match('~^https?://~i', $file)) {
        $settings['canvas']['dialogCss'][$i] = \Drupal::service('file_url_generator')->generateString($file);
      }
    }
  }

  /**
   * "Save draft" in Canvas's top bar (0.17.0, Dec. 19, 2026).
   */
  #[Hook('library_info_alter')]
  public function saveDraft(array &$libraries, string $extension): void {
    if ($extension === 'canvas' && isset($libraries['canvas-ui'])) {
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/save_draft';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/site_menu';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/this_page_changes';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/inline_actions';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/panel_save';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/editor_help';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/settings_assist';
      // 0.29.0: "+ Add", the trail, Layout, More settings.
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/editor_plus';
      // 0.35.0: closer still to Layout Builder Plus.
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/lb_plus';
      // 0.28.0: the page check.
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/page_check';
      $libraries['canvas-ui']['dependencies'][] = 'meck_canvas/page_ideas';
      // Its AP date and time rules, when the County style checker is here.
      if (\Drupal::moduleHandler()->moduleExists('meck_style_checker')) {
        $libraries['canvas-ui']['dependencies'][] = 'meck_style_checker/ap_rules';
      }
    }
  }

  /**
   * No "Canvas" crumb in the editor's preview (0.17.0, Dec. 19, 2026).
   *
   * Canvas renders its preview on a /canvas/... address, so the path-based
   * breadcrumb added a "Canvas" link that the published page does not have.
   */
  #[Hook('system_breadcrumb_alter')]
  public function previewBreadcrumb(\Drupal\Core\Breadcrumb\Breadcrumb &$breadcrumb, RouteMatchInterface $route_match, array $context): void {
    $path = \Drupal::request()->getPathInfo();
    if (!str_starts_with($path, '/canvas')) {
      return;
    }
    $links = [];
    $dropped = FALSE;
    foreach ($breadcrumb->getLinks() as $link) {
      $url = $link->getUrl();
      $internal = $url->isRouted() ? (string) $url->getRouteName() : '';
      $target = '';
      try {
        $target = $url->toString();
      }
      catch (\Throwable) {
      }
      if (str_starts_with($internal, 'canvas.') || preg_match('~^(/[^/]+)?/canvas(/|$)~', parse_url($target, PHP_URL_PATH) ?: '')) {
        $dropped = TRUE;
        continue;
      }
      $links[] = $link;
    }
    if ($dropped) {
      $new = new \Drupal\Core\Breadcrumb\Breadcrumb();
      $new->setLinks($links);
      $new->addCacheableDependency($breadcrumb);
      $new->addCacheContexts(['url.path']);
      $breadcrumb = $new;
    }
  }

  #[Hook('block_alter')]
  public function blockLabels(array &$definitions): void {
    foreach (Library::BLOCK_LABELS as $id => $label) {
      if (isset($definitions[$id])) {
        $definitions[$id]['admin_label'] = $label;
      }
    }
  }

  #[Hook('field_info_alter')]
  public function damAltText(array &$info): void {
    if (($info['acquia_dam:image']['class'] ?? '') === ImageFieldType::class) {
      $info['acquia_dam:image']['class'] = DamImageItem::class;
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_build_defaults_alter() for nodes.
   *
   * Canvas shows a page without the theme's page template, which prints the
   * title band: breadcrumb, title, summary and title buttons, in the page's
   * title color or hidden. Canvas pages use that template too. The Canvas
   * editor shows the sections only.
   */
  #[Hook('node_build_defaults_alter')]
  public function pageTemplate(array &$build, NodeInterface $node, string $view_mode): void {
    if ($view_mode === 'full' && !isset($build['#theme'])
      && in_array($node->bundle(), TemplateBuilder::types(), TRUE)
      && $this->routeMatch->getRouteObject()?->getOption('_canvas_use_template_draft') !== TRUE) {
      $build['#theme'] = 'node';
    }
  }

}
