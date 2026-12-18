<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Hook;

use Drupal\acquia_dam\Plugin\Field\FieldType\ImageFieldType;
use Drupal\canvas\PropShape\CandidateStorablePropShape;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\meck_canvas\DamImageItem;
use Drupal\meck_canvas\Library;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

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
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for nodes.
   *
   * A new facility or historic property starts with its type's standard
   * sections, as in Layout Builder, and editors change them from there.
   */
  #[Hook('node_presave')]
  public function startingSections(NodeInterface $node): void {
    if (!$node->isNew() || $node->isSyncing() || !in_array($node->bundle(), LayoutConverter::STARTERS, TRUE)
      || !$node->hasField(TemplateBuilder::FIELD) || !$node->get(TemplateBuilder::FIELD)->isEmpty()) {
      return;
    }
    $template = $this->entityTypeManager->getStorage('content_template')->load("node.{$node->bundle()}.full");
    if ($template?->status()) {
      $result = $this->converter->convert($node);
      if ($result['problems'] === []) {
        $node->set(TemplateBuilder::FIELD, $result['tree']);
      }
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
