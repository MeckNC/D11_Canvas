<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\Core\Language\LanguageInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\linkit_convert\LinkConverterInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\path_alias\Entity\PathAlias;

/**
 * Base class for the kernel tests of the link converter.
 *
 * Provides the text formats "linkit_html" (Linkit filter enabled) and
 * "other_html", a "page" content type with a multi-value body field and two
 * nodes to link to, one with the URL alias "/about-us".
 */
abstract class LinkConvertKernelTestBase extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'file',
    'node',
    'path_alias',
    'linkit',
    'linkit_convert',
  ];

  /**
   * The link converter.
   */
  protected LinkConverterInterface $converter;

  /**
   * The node that is linked.
   */
  protected NodeInterface $target;

  /**
   * The node with the aliased path "/about-us".
   */
  protected NodeInterface $aliasedTarget;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Since Drupal 11.5, the "text_with_summary" field type is provided by
    // its own module.
    if ($this->container->get('extension.list.module')->exists('text_with_summary')) {
      $this->enableModules(['text_with_summary']);
    }
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['filter', 'node', 'linkit_convert']);
    $this->installAdditionalSchemas();
    // Most tests create content with links that must not be converted on
    // save. The conversion on save is tested separately.
    $this->setConvertOnSave(FALSE);

    FilterFormat::create([
      'format' => 'linkit_html',
      'name' => 'Linkit HTML',
      'filters' => [
        'linkit' => ['status' => TRUE, 'settings' => ['title' => TRUE]],
      ],
    ])->save();
    FilterFormat::create([
      'format' => 'other_html',
      'name' => 'Other HTML',
    ])->save();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Body',
    ])->save();

    $this->target = Node::create(['type' => 'page', 'title' => 'Target page']);
    $this->target->save();
    $this->aliasedTarget = Node::create(['type' => 'page', 'title' => 'About us']);
    $this->aliasedTarget->save();
    PathAlias::create([
      'path' => '/node/' . $this->aliasedTarget->id(),
      'alias' => '/about-us',
      'langcode' => LanguageInterface::LANGCODE_NOT_SPECIFIED,
    ])->save();

    $this->converter = $this->container->get('linkit_convert.link_converter');
  }

  /**
   * Installs the schemas of additional modules before content is created.
   */
  protected function installAdditionalSchemas(): void {
  }

  /**
   * Enables or disables the conversion when content is saved.
   */
  protected function setConvertOnSave(bool $enabled): void {
    $this->config('linkit_convert.settings')->set('convert_on_save', $enabled)->save();
  }

  /**
   * Returns the Linkit attributes expected for a converted link.
   */
  protected function linkitAttributes(string $entityTypeId, string $uuid, string $substitution = 'canonical'): string {
    return 'data-entity-type="' . $entityTypeId . '" data-entity-uuid="' . $uuid . '" data-entity-substitution="' . $substitution . '"';
  }

  /**
   * Creates a page with a body in the "linkit_html" text format.
   */
  protected function createPage(string $body, array $values = []): NodeInterface {
    $node = Node::create($values + [
      'type' => 'page',
      'title' => 'Source',
      'body' => ['value' => $body, 'format' => 'linkit_html'],
    ]);
    $node->save();
    return $node;
  }

  /**
   * Loads the default revision of a node, bypassing the static cache.
   */
  protected function reloadNode(NodeInterface $node): NodeInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache([$node->id()]);
    return $storage->load($node->id());
  }

}
