<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Drush\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\PageComparer;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\NodeInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Moves pages from Layout Builder to Drupal Canvas.
 */
final class CanvasCommands extends DrushCommands {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LayoutConverter $converter,
    private readonly TemplateBuilder $templates,
    private readonly PageComparer $comparer,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager'),
      $container->get('meck_canvas.layout_converter'),
      $container->get('meck_canvas.template_builder'),
      $container->get('meck_canvas.page_comparer'),
    );
  }

  /**
   * Creates the Canvas templates, turned off.
   */
  #[CLI\Command(name: 'meck-canvas:templates')]
  #[CLI\Argument(name: 'types', description: 'Content types, comma separated. Omit for all.')]
  public function templates(string $types = ''): int {
    foreach ($this->types($types) as $type) {
      $template = $this->templates->build($type);
      $this->output()->writeln("$type: template saved, turned off (" . count($template->getComponentTree()) . ' components)');
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Reports what converting the pages would do; saves only with --save.
   *
   * Each page is shown both ways and compared: one that would lose words,
   * headings, links, photos or embeds in Canvas is stopped.
   */
  #[CLI\Command(name: 'meck-canvas:convert')]
  #[CLI\Argument(name: 'types', description: 'Content types, comma separated. Omit for all section pages.')]
  #[CLI\Option(name: 'ids', description: 'Only these node IDs, comma separated.')]
  #[CLI\Option(name: 'save', description: 'Save the Canvas sections. The Layout Builder layout is kept.')]
  public function convert(string $types = '', array $options = ['ids' => '', 'save' => FALSE]): int {
    $storage = $this->entityTypeManager->getStorage('node');
    $done = $stopped = 0;
    foreach (array_diff($this->types($types), TemplateBuilder::FIELDS) as $type) {
      $query = $storage->getQuery()->accessCheck(FALSE)->condition('type', $type)->sort('nid');
      if ($options['ids']) {
        $query->condition('nid', array_map('intval', explode(',', (string) $options['ids'])), 'IN');
      }
      foreach ($storage->loadMultiple($query->execute()) as $node) {
        assert($node instanceof NodeInterface);
        $result = $this->converter->convert($node);
        // Publishing that draft later would drop the Canvas sections.
        if ((int) $storage->getLatestRevisionId($node->id()) !== (int) $node->getRevisionId()) {
          $result['problems'][] = 'a newer unpublished draft exists; publish or discard it first';
        }
        $name = sprintf('%s %d "%s"%s', $type, $node->id(), $node->label(), $node->isPublished() ? '' : ' (unpublished)');
        if ($result['problems']) {
          $stopped++;
          $this->output()->writeln("STOPPED  $name: " . implode('; ', $result['problems']));
          continue;
        }
        $note = $result['notes'] ? ' - ' . implode('; ', $result['notes']) : '';
        if ($result['tree'] === []) {
          $this->output()->writeln("DEFAULT  $name: no layout of its own, shows the template$note");
          continue;
        }
        $template = $this->templates->load($type);
        if (!$template || !$node->hasField(TemplateBuilder::FIELD)) {
          $this->output()->writeln("STOPPED  $name: run meck-canvas:templates first");
          $stopped++;
          continue;
        }
        $node->set(TemplateBuilder::FIELD, $result['tree']);
        $violations = $node->get(TemplateBuilder::FIELD)->validate();
        $stop = count($violations) ? [$violations->get(0)->getPropertyPath() . ' ' . $violations->get(0)->getMessage()] : $this->comparer->missing($node, $template);
        if ($stop) {
          $stopped++;
          $this->output()->writeln("STOPPED  $name: " . implode('; ', $stop));
          continue;
        }
        if ($options['save']) {
          // Not an edit: keep the changed date and the workflow state.
          $node->setSyncing(TRUE);
          $node->setNewRevision(FALSE);
          $node->save();
        }
        $done++;
        $this->output()->writeln(($options['save'] ? 'SAVED    ' : 'READY    ') . $name . ': ' . count($result['tree']) . " components$note");
      }
    }
    $this->output()->writeln("$done " . ($options['save'] ? 'saved' : 'ready') . ", $stopped stopped. Visitors see no change until a template is turned on.");
    return self::EXIT_SUCCESS;
  }

  /**
   * Compares field-based pages (news) in Layout Builder and in Canvas.
   */
  #[CLI\Command(name: 'meck-canvas:compare')]
  #[CLI\Argument(name: 'type', description: 'The content type, for example meck_news.')]
  public function compare(string $type): int {
    $template = $this->templates->load($type);
    if (!$template) {
      $this->logger()->error('Run meck-canvas:templates first.');
      return self::EXIT_FAILURE;
    }
    $storage = $this->entityTypeManager->getStorage('node');
    $same = $different = 0;
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('type', $type)->sort('nid')->execute();
    foreach (array_chunk($ids, 25) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        assert($node instanceof NodeInterface);
        $missing = $this->comparer->missing($node, $template);
        if ($missing) {
          $different++;
          $this->output()->writeln(sprintf('%d "%s": %s', $node->id(), $node->label(), implode('; ', $missing)));
        }
        else {
          $same++;
        }
      }
      $storage->resetCache($chunk);
    }
    $this->output()->writeln("$same the same, $different with something missing.");
    return self::EXIT_SUCCESS;
  }

  /**
   * Turns templates on or off.
   */
  #[CLI\Command(name: 'meck-canvas:switch')]
  #[CLI\Argument(name: 'state', description: 'on (show pages with Canvas) or off (back to Layout Builder).')]
  #[CLI\Argument(name: 'types', description: 'Content types, comma separated. Omit for all.')]
  public function switch(string $state, string $types = ''): int {
    if (!in_array($state, ['on', 'off'], TRUE)) {
      $this->logger()->error('Use on or off.');
      return self::EXIT_FAILURE;
    }
    $failed = FALSE;
    foreach ($this->types($types) as $type) {
      $template = $this->templates->load($type);
      if (!$template) {
        $this->output()->writeln("$type: no template");
        continue;
      }
      $waiting = $state === 'on' ? $this->notConverted($type) : [];
      if ($waiting) {
        $failed = TRUE;
        $this->output()->writeln("$type: NOT turned on. These pages would lose their content: " . implode(', ', $waiting));
        continue;
      }
      $template->setStatus($state === 'on')->save();
      $this->output()->writeln("$type: $state");
    }
    return $failed ? self::EXIT_FAILURE : self::EXIT_SUCCESS;
  }

  /**
   * Pages with a layout of their own and no Canvas sections yet.
   */
  private function notConverted(string $type): array {
    if (in_array($type, TemplateBuilder::FIELDS, TRUE)) {
      return [];
    }
    $storage = $this->entityTypeManager->getStorage('node');
    $waiting = [];
    foreach ($storage->loadByProperties(['type' => $type]) as $node) {
      $layout = $node->hasField('layout_builder__layout') && !$node->get('layout_builder__layout')->isEmpty();
      $starter = in_array($type, LayoutConverter::STARTERS, TRUE);
      if (($layout || $starter) && $node->get(TemplateBuilder::FIELD)->isEmpty() && $this->converter->convert($node)['tree'] !== []) {
        $waiting[] = $node->id();
      }
    }
    return $waiting;
  }

  /**
   * The content types to work on.
   */
  private function types(string $types): array {
    $known = array_filter(TemplateBuilder::types(), fn(string $type): bool => (bool) $this->entityTypeManager->getStorage('node_type')->load($type));
    return array_values($types === '' ? $known : array_intersect($known, array_map('trim', explode(',', $types))));
  }

}
