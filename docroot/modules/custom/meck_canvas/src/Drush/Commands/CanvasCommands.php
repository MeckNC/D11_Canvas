<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Drush\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_canvas\LayoutConverter;
use Drupal\meck_canvas\AutoTranslate;
use Drupal\meck_canvas\ComponentUpgrader;
use Drupal\meck_canvas\Library;
use Drupal\meck_canvas\PageComparer;
use Drupal\meck_canvas\PatternBuilder;
use Drupal\meck_canvas\Roles;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\meck_canvas\Translation;
use Drupal\meck_canvas\TypeMover;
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
    private readonly TypeMover $mover,
    private readonly Library $library,
    private readonly PatternBuilder $patterns,
    private readonly ComponentUpgrader $upgrader,
    private readonly Roles $roles,
    private readonly Translation $translation,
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
      $container->get('meck_canvas.type_mover'),
      $container->get('meck_canvas.library'),
      $container->get('meck_canvas.pattern_builder'),
      $container->get('meck_canvas.component_upgrader'),
      $container->get('meck_canvas.roles'),
      $container->get('meck_canvas.translation'),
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
   * Moves pages of the original content types to their Meck types.
   *
   * Pages keep their node ID, address, revisions and workflow state. Run
   * before meck-canvas:convert, so the moved pages are converted too.
   */
  #[CLI\Command(name: 'meck-canvas:move-types')]
  #[CLI\Argument(name: 'types', description: 'Original content types, comma separated: facility, global, news, page, service. Omit for all.')]
  #[CLI\Option(name: 'save', description: 'Move the pages. Without it, only reports.')]
  public function moveTypes(string $types = '', array $options = ['save' => FALSE]): int {
    $moves = TypeMover::MOVES;
    if ($types !== '') {
      $moves = array_intersect_key($moves, array_flip(array_map('trim', explode(',', $types))));
    }
    $failed = FALSE;
    foreach ($moves as $from => $to) {
      $result = $this->mover->move($from, $to, (bool) $options['save']);
      if ($result['problems']) {
        $failed = TRUE;
        $this->output()->writeln("STOPPED  $from -> $to: " . implode('; ', $result['problems']));
        continue;
      }
      $dropped = array_map(static fn(string $field, int $count): string => "$field ($count pages)", array_keys($result['dropped']), $result['dropped']);
      $note = $dropped ? ' - values left out, the Meck type has no such field: ' . implode(', ', $dropped) : '';
      $this->output()->writeln(sprintf('%s %s -> %s: %d pages%s', $options['save'] ? 'MOVED   ' : 'READY   ', $from, $to, count($result['ids']), $note));
    }
    return $failed ? self::EXIT_FAILURE : self::EXIT_SUCCESS;
  }

  /**
   * Turns Layout Builder off for types that Canvas shows, deleting layouts.
   *
   * Only for a type whose template is on and whose pages are all converted.
   * The Layout Builder layouts are deleted and cannot be brought back; after
   * this, meck-canvas:switch off leaves the pages without their sections.
   */
  #[CLI\Command(name: 'meck-canvas:remove-layouts')]
  #[CLI\Argument(name: 'types', description: 'Content types, comma separated. Omit for every type Canvas shows.')]
  #[CLI\Option(name: 'save', description: 'Turn Layout Builder off and delete the layouts. Without it, only reports.')]
  public function removeLayouts(string $types = '', array $options = ['save' => FALSE]): int {
    $failed = FALSE;
    foreach ($this->types($types) as $type) {
      $template = $this->templates->load($type);
      if (!$template || !$template->status()) {
        $this->output()->writeln("SKIPPED  $type: Canvas is not on for it (meck-canvas:switch on $type)");
        continue;
      }
      $waiting = $this->notConverted($type);
      if ($waiting) {
        $failed = TRUE;
        $this->output()->writeln("STOPPED  $type: these pages are not converted yet: " . implode(', ', $waiting));
        continue;
      }
      $displays = $this->mover->retireLayoutBuilder($type, (bool) $options['save']);
      if ($displays === []) {
        $this->output()->writeln("DONE     $type: Layout Builder is already off");
        continue;
      }
      $this->output()->writeln(($options['save'] ? 'REMOVED  ' : 'READY    ') . "$type: " . implode(', ', $displays));
    }
    if (!$options['save']) {
      $this->output()->writeln('Nothing changed. Add --save to turn Layout Builder off and delete the layouts.');
    }
    return $failed ? self::EXIT_FAILURE : self::EXIT_SUCCESS;
  }

  /**
   * Sorts the Canvas library into folders, as "Choose a block" was.
   *
   * Site parts editors never place by hand are turned off, unless a page or
   * template already uses them. Run again after adding components.
   */
  #[CLI\Command(name: 'meck-canvas:library')]
  #[CLI\Option(name: 'save', description: 'Save the folders and turn the site parts off. Without it, only reports.')]
  public function library(array $options = ['save' => FALSE]): int {
    $report = $this->library->sort((bool) $options['save']);
    foreach ($report['folders'] as $name => $count) {
      $this->output()->writeln(sprintf('%-36s %d components', $name, $count));
    }
    $this->output()->writeln(($options['save'] ? 'Turned off: ' : 'To turn off: ') . count($report['hidden']));
    if ($report['kept']) {
      $this->output()->writeln('Left on, in use: ' . implode(', ', $report['kept']));
    }
    if (!$options['save']) {
      $this->output()->writeln('Nothing changed. Add --save to sort the library.');
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Adds the ready-made sections to the library's Patterns tab.
   *
   * Running it again replaces them with the latest version.
   */
  #[CLI\Command(name: 'meck-canvas:patterns')]
  #[CLI\Option(name: 'save', description: 'Save the patterns. Without it, only checks them.')]
  public function patterns(array $options = ['save' => FALSE]): int {
    $failed = FALSE;
    foreach ($this->patterns->build((bool) $options['save']) as $label => $problems) {
      if ($problems) {
        $failed = TRUE;
        $this->output()->writeln("STOPPED  $label: " . implode('; ', $problems));
        continue;
      }
      $this->output()->writeln(($options['save'] ? 'SAVED    ' : 'READY    ') . $label);
    }
    return $failed ? self::EXIT_FAILURE : self::EXIT_SUCCESS;
  }

  /**
   * Moves saved pages and parts to the newest component versions.
   *
   * Run it after each component release, so opening a page's editor does not
   * make a draft. Pages with someone's unpublished changes are left alone.
   */
  #[CLI\Command(name: 'meck-canvas:upgrade')]
  #[CLI\Option(name: 'save', description: 'Save the updates. Without it, only reports.')]
  public function upgrade(array $options = ['save' => FALSE]): int {
    $save = (bool) $options['save'];
    $report = $this->upgrader->upgrade($save);
    foreach ($report['updated'] as $label) {
      $draft = in_array($label, $report['drafts'], TRUE) ? '  (and its empty draft discarded)' : '';
      $this->output()->writeln(($save ? 'UPDATED  ' : 'TO UPDATE ') . $label . $draft);
    }
    foreach ($report['kept'] as $label) {
      $this->output()->writeln('LEFT     ' . $label . ': has unpublished changes; the editor updates it when they are published');
    }
    $this->output()->writeln(sprintf('%d already current, %d %s, %d left alone.', $report['current'], count($report['updated']), $save ? 'updated' : 'to update', count($report['kept'])));
    if (!$save) {
      $this->output()->writeln('Nothing changed. Add --save to save the updates.');
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Names the items of saved pages after their text, for the Layers panel.
   *
   * Pages name their items themselves when saved; this names existing ones.
   */
  #[CLI\Command(name: 'meck-canvas:labels')]
  #[CLI\Option(name: 'save', description: 'Save the names. Without it, only reports.')]
  public function labels(array $options = ['save' => FALSE]): int {
    $save = (bool) $options['save'];
    $report = $this->upgrader->labels($save);
    foreach ($report['named'] as $label) {
      $this->output()->writeln(($save ? 'NAMED    ' : 'TO NAME  ') . $label);
    }
    foreach ($report['kept'] as $label) {
      $this->output()->writeln('LEFT     ' . $label . ': has unpublished changes; named when they are published');
    }
    if (!$save) {
      $this->output()->writeln('Nothing changed. Add --save to save the names.');
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Turns on translation for the content types built in Canvas.
   *
   * Each language shares the page's sections; the text is translated.
   */
  #[CLI\Command(name: 'meck-canvas:translation')]
  #[CLI\Option(name: 'save', description: 'Turn translation on. Without it, only reports.')]
  public function translation(array $options = ['save' => FALSE]): int {
    $save = (bool) $options['save'];
    $report = $this->translation->enable($save);
    foreach ($report as $bundle => $changes) {
      $this->output()->writeln(sprintf('%-24s %s', $bundle, implode('; ', $changes)));
    }
    $this->output()->writeln($report ? ($save ? 'Saved.' : 'Nothing changed. Add --save to turn translation on.') : 'Translation is already on for every Canvas type.');
    return self::EXIT_SUCCESS;
  }

  /**
   * Adds a pattern from the Canvas library to the end of a page.
   *
   * 0.15.6: for adding a section without the Canvas editor (for example
   * from a phone). The page gets a new revision; its workflow state is kept.
   * Without a page ID, the site's front page.
   */
  #[CLI\Command(name: 'meck-canvas:add-pattern')]
  #[CLI\Argument(name: 'pattern', description: 'Pattern ID, for example meck_upcoming_events (drush meck-canvas:patterns --save makes them).')]
  #[CLI\Argument(name: 'nid', description: 'Page ID. Omit for the front page.')]
  #[CLI\Option(name: 'save', description: 'Save the page. Without it, only checks.')]
  public function addPattern(string $pattern, string $nid = '', array $options = ['save' => FALSE]): int {
    $entity = \Drupal::entityTypeManager()->getStorage(\Drupal\canvas\Entity\Pattern::ENTITY_TYPE_ID)->load($pattern);
    if (!$entity) {
      $this->logger()->error("No pattern $pattern. Run drush meck-canvas:patterns --save first.");
      return self::EXIT_FAILURE;
    }
    if ($nid === '') {
      $front = (string) \Drupal::config('system.site')->get('page.front');
      $path = \Drupal::service('path_alias.manager')->getPathByAlias($front);
      $nid = preg_match('#^/node/(\d+)$#', $path, $m) ? $m[1] : '';
    }
    $node = $nid !== '' ? \Drupal::entityTypeManager()->getStorage('node')->load((int) $nid) : NULL;
    if (!$node instanceof \Drupal\node\NodeInterface || !$node->hasField(TemplateBuilder::FIELD)) {
      $this->logger()->error('No Canvas page ' . ($nid ?: '(front page)') . '.');
      return self::EXIT_FAILURE;
    }
    // New UUIDs for the copied items, parents mapped to them.
    $items = $entity->getComponentTree()->getValue();
    $map = [];
    foreach ($items as $item) {
      $map[$item['uuid']] = \Drupal::service('uuid')->generate();
    }
    foreach ($items as &$item) {
      $item['uuid'] = $map[$item['uuid']];
      if (!empty($item['parent_uuid'])) {
        $item['parent_uuid'] = $map[$item['parent_uuid']] ?? $item['parent_uuid'];
      }
    }
    unset($item);
    $tree = array_merge($node->get(TemplateBuilder::FIELD)->getValue(), $items);
    $node->set(TemplateBuilder::FIELD, $tree);
    $violations = $node->get(TemplateBuilder::FIELD)->validate();
    if (count($violations)) {
      $this->logger()->error('Not added: ' . $violations->get(0)->getPropertyPath() . ' ' . $violations->get(0)->getMessage());
      return self::EXIT_FAILURE;
    }
    $label = $node->label() . ' (node ' . $node->id() . ')';
    if (!$options['save']) {
      $this->output()->writeln("READY  $pattern (" . count($items) . " components) at the end of $label. Add --save to save.");
      return self::EXIT_SUCCESS;
    }
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage("Added the $pattern pattern (drush meck-canvas:add-pattern).");
    $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $node->save();
    $this->output()->writeln("SAVED  $pattern added at the end of $label.");
    return self::EXIT_SUCCESS;
  }

  /**
   * Translates News stories published since a date.
   *
   * 0.15.5 (Mike, Dec. 19, 2026): News and Meck News stories whose Published
   * Date (else creation date) is on or after --since. Turns translation on
   * for those types first (title, address, Details, Summary), then queues
   * the stories and runs the queue like translate-now. --dry-run only counts
   * the stories and their words. Text inside Layout Builder blocks on a
   * story's own layout is not translated; those stories are counted.
   */
  #[CLI\Command(name: 'meck-canvas:translate-news')]
  #[CLI\Option(name: 'since', description: 'First Published Date, YYYY-MM-DD (for example 2026-07-01).')]
  #[CLI\Option(name: 'languages', description: 'Only these active languages, comma separated (for example es,vi).')]
  #[CLI\Option(name: 'dry-run', description: 'Only count the stories and words; change nothing.')]
  public function translateNews(array $options = ['since' => '', 'languages' => '', 'dry-run' => FALSE]): int {
    $since = (string) $options['since'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) {
      $this->logger()->error('Give --since as YYYY-MM-DD, for example --since=2026-07-01.');
      return self::EXIT_FAILURE;
    }
    $bundles = array_values(array_intersect(['news', 'meck_news'], array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('node'))));
    if (!$bundles) {
      $this->logger()->error('This site has no News content type.');
      return self::EXIT_FAILURE;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node');
    $nids = [];
    foreach ($bundles as $bundle) {
      $query = $storage->getQuery()->accessCheck(FALSE)
        ->condition('type', $bundle)
        ->condition('status', 1)
        ->condition('default_langcode', 1);
      if (isset($fields['field_published_date'])) {
        $or = $query->orConditionGroup()
          ->condition('field_published_date', $since, '>=')
          ->condition($query->andConditionGroup()
            ->notExists('field_published_date')
            ->condition('created', strtotime($since . ' 00:00:00'), '>='));
        $query->condition($or);
      }
      else {
        $query->condition('created', strtotime($since . ' 00:00:00'), '>=');
      }
      foreach ($query->sort('nid')->execute() as $nid) {
        $nids[(int) $nid] = $bundle;
      }
    }
    $words = 0;
    $layouts = 0;
    foreach (array_chunk(array_keys($nids), 50) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        foreach (['title', 'field_summary', 'field_details'] as $name) {
          if ($node->hasField($name) && !$node->get($name)->isEmpty()) {
            $words += str_word_count(strip_tags((string) $node->get($name)->value));
          }
        }
        if ($node->hasField('layout_builder__layout') && !$node->get('layout_builder__layout')->isEmpty()) {
          $layouts++;
        }
      }
      $storage->resetCache($chunk);
    }
    $only = array_values(array_filter(array_map('trim', explode(',', (string) $options['languages']))));
    $count = count($only) ?: count(\Drupal::service('meck_canvas.languages')->targets());
    $by = array_count_values($nids);
    $this->output()->writeln(sprintf('%d stories since %s (%s), about %s words; %d languages = about %s words to translate.',
      count($nids), $since,
      implode(', ', array_map(fn($b, $n) => "$b $n", array_keys($by), $by)) ?: 'none',
      number_format($words), $count, number_format($words * $count)));
    if ($layouts) {
      $this->output()->writeln("$layouts of them have their own Layout Builder layout: text inside those blocks stays in English.");
    }
    $report = $this->translation->enableTypes(array_values(array_unique($nids)), !$options['dry-run'], TRUE);
    foreach ($report as $bundle => $changes) {
      $this->output()->writeln(sprintf('%-12s %s%s', $bundle, $options['dry-run'] ? 'would turn on: ' : 'turned on: ', implode('; ', $changes)));
    }
    if ($options['dry-run'] || !$nids) {
      $this->output()->writeln($nids ? 'Dry run: nothing changed.' : 'Nothing to translate.');
      return self::EXIT_SUCCESS;
    }
    return $this->translateNow(implode(',', array_keys($nids)), ['all' => FALSE, 'languages' => implode(',', $only)]);
  }

  /**
   * Adds the active County languages the site does not have yet.
   *
   * The languages are managed on Configuration > Regional and language >
   * County languages; this adds and orders them (as saving that page does).
   */
  #[CLI\Command(name: 'meck-canvas:languages')]
  #[CLI\Option(name: 'save', description: 'Add the languages. Without it, only reports.')]
  public function languages(array $options = ['save' => FALSE]): int {
    $languages = \Drupal::service('meck_canvas.languages');
    $manager = \Drupal::languageManager();
    foreach ($languages->active() as $code) {
      $this->output()->writeln($code . ($manager->getLanguage($code) ? ': already on' : ($options['save'] ? ': added' : ': to add')));
    }
    if ($options['save']) {
      $languages->sync();
    }
    else {
      $this->output()->writeln('Nothing changed. Add --save to add the languages.');
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Translates queued pages now (also run after each publish and on cron).
   *
   * --all queues every published page whose type is set up for translation;
   * --languages limits this run to some active languages, for example
   * --all --languages=es,vi.
   */
  #[CLI\Command(name: 'meck-canvas:translate-now')]
  #[CLI\Argument(name: 'nids', description: 'Page IDs to queue first, comma separated. Omit to run the queue.')]
  #[CLI\Option(name: 'all', description: 'Queue every published page that can be translated.')]
  #[CLI\Option(name: 'languages', description: 'Only these active languages this run, comma separated (for example es,vi).')]
  #[CLI\Option(name: 'english-dates', description: 'Queue every page whose translation still has an English date ("Aug. 6, 2026").')]
  public function translateNow(string $nids = '', array $options = ['all' => FALSE, 'languages' => '', 'english-dates' => FALSE]): int {
    /** @var \Drupal\meck_canvas\AutoTranslate $auto */
    $auto = \Drupal::service('meck_canvas.auto_translate');
    $only = array_values(array_filter(array_map('trim', explode(',', (string) $options['languages']))));
    if ($only) {
      $targets = \Drupal::service('meck_canvas.languages')->targets();
      $off = array_diff($only, $targets);
      if ($off) {
        $this->logger()->error('Not active languages on this site: ' . implode(', ', $off) . '. Make them active on County languages first.');
        return self::EXIT_FAILURE;
      }
      $auto->only($only);
    }
    $pages = array_filter(array_map('intval', explode(',', $nids)));
    if ($options['all']) {
      $pages = array_merge($pages, $auto->translatablePages());
    }
    $queue = \Drupal::queue(AutoTranslate::QUEUE);
    foreach (array_unique($pages) as $nid) {
      $queue->createItem(['nid' => $nid] + ($only ? ['languages' => $only] : []));
    }
    if ($options['english-dates']) {
      foreach (\Drupal\meck_canvas\Glossary::pagesWithEnglishDates() as $nid => $codes) {
        $codes = $only ? array_values(array_intersect($codes, $only)) : $codes;
        if ($codes) {
          $queue->createItem(['nid' => $nid, 'languages' => $codes]);
          $pages[] = $nid;
        }
      }
    }
    if ($pages) {
      $this->output()->writeln(count(array_unique($pages)) . ' pages queued' . ($only ? ' for ' . implode(', ', $only) : '') . '.');
    }
    // Long enough for a whole site; run it again to finish what is left.
    $done = $auto->runQueue($options['all'] ? 3600 : 1800);
    foreach ($done as $nid => $languages) {
      $this->output()->writeln("node $nid: " . ($languages ? implode('; ', array_map(fn($l, $r) => "$l $r", array_keys($languages), $languages)) : 'nothing to translate'));
    }
    $left = $queue->numberOfItems();
    $this->output()->writeln($left ? "$left still queued (see the log)." : 'Queue empty.');
    return self::EXIT_SUCCESS;
  }

  /**
   * Connects AI Translate to ChatGPT (OpenAI) with the key from the
   * environment's secrets file.
   *
   * Makes a key named "openai" whose value is empty in configuration; the real
   * value is set in /mnt/files/<group>.<env>/secrets.settings.php:
   *
   *   $config['key.key.openai']['key_provider_settings']['key_value'] = 'sk-...';
   *
   * so it is never saved in the database export or the repository. Then sets
   * OpenAI as the provider for chat and translation.
   */
  #[CLI\Command(name: 'meck-canvas:ai-setup')]
  #[CLI\Option(name: 'model', description: 'OpenAI model for chat and translation (default: the first "mini" model OpenAI offers).')]
  public function aiSetup(array $options = ['model' => '']): int {
    foreach (['key', 'ai', 'ai_provider_openai', 'ai_translate'] as $module) {
      if (!\Drupal::moduleHandler()->moduleExists($module)) {
        $this->logger()->error("The $module module is not on.");
        return self::EXIT_FAILURE;
      }
    }
    $storage = \Drupal::entityTypeManager()->getStorage('key');
    if (!$storage->load('openai')) {
      $storage->create([
        'id' => 'openai',
        'label' => 'OpenAI (ChatGPT)',
        'description' => 'Value set in the environment secrets file, never in the database.',
        'key_type' => 'authentication',
        'key_provider' => 'config',
        'key_provider_settings' => ['key_value' => ''],
        'key_input' => 'text_field',
      ])->save();
      $this->output()->writeln('Key "openai" made (its value comes from the secrets file).');
    }
    \Drupal::service('key.repository')->getKey('openai');
    $storage->resetCache(['openai']);
    $value = (string) \Drupal::service('key.repository')->getKey('openai')?->getKeyValue();
    if ($value === '') {
      $this->logger()->error("The OpenAI key is empty. Add this line to the secrets file, then run this again:\n\$config['key.key.openai']['key_provider_settings']['key_value'] = 'sk-...';");
      return self::EXIT_FAILURE;
    }
    \Drupal::configFactory()->getEditable('ai_provider_openai.settings')->set('api_key', 'openai')->save();
    $provider = \Drupal::service('ai.provider')->createInstance('openai');
    try {
      $models = array_keys($provider->getConfiguredModels('chat'));
    }
    catch (\Throwable $e) {
      $this->logger()->error('OpenAI did not answer with this key: ' . $e->getMessage());
      return self::EXIT_FAILURE;
    }
    $model = (string) $options['model'];
    if ($model === '') {
      $minis = array_values(array_filter($models, static fn(string $m): bool => (bool) preg_match('/^gpt-[\d.]+-?mini$|^gpt-[\d.]+o?-mini$/', $m)));
      rsort($minis, SORT_NATURAL);
      $model = $minis[0] ?? ($models[0] ?? '');
    }
    if ($model === '' || !in_array($model, $models, TRUE)) {
      $this->logger()->error('Model not offered: ' . ($model ?: '(none)') . '. Offered: ' . implode(', ', array_slice($models, 0, 40)));
      return self::EXIT_FAILURE;
    }
    $ai = \Drupal::configFactory()->getEditable('ai.settings');
    $defaults = (array) $ai->get('default_providers');
    $defaults['chat'] = ['provider_id' => 'openai', 'model_id' => $model];
    $defaults['translate_text'] = ['provider_id' => 'chat_translation', 'model_id' => $model];
    $ai->set('default_providers', $defaults)->save();
    $this->output()->writeln("ChatGPT connected: OpenAI $model for chat and translation.");
    return self::EXIT_SUCCESS;
  }

  /**
   * Batch translation, step 1: writes the requests and estimates the cost.
   *
   * 0.36.0 (Mike, Dec. 20, 2026): for translating a whole site at batch
   * prices with Azure OpenAI in the US (see BatchTranslate). --dry-run only
   * counts pages, requests, tokens and the estimated cost.
   */
  #[CLI\Command(name: 'meck-canvas:batch-prepare')]
  #[CLI\Option(name: 'languages', description: 'Comma separated codes, or "all" for every active County language except English.')]
  #[CLI\Option(name: 'nids', description: 'Only these page IDs, comma separated (for a pilot).')]
  #[CLI\Option(name: 'dry-run', description: 'Only count and estimate; write nothing.')]
  public function batchPrepare(array $options = ['languages' => 'all', 'nids' => '', 'dry-run' => FALSE]): int {
    $targets = \Drupal::service('meck_canvas.languages')->targets();
    $asked = (string) $options['languages'];
    $codes = $asked === 'all' || $asked === '' ? $targets : array_values(array_filter(array_map('trim', explode(',', $asked))));
    $off = array_diff($codes, $targets);
    if ($off) {
      $this->logger()->error('Not active County languages on this site: ' . implode(', ', $off) . '.');
      return self::EXIT_FAILURE;
    }
    $codes = array_values(array_diff($codes, ['en']));
    if (!$options['dry-run'] && \Drupal\meck_canvas\BatchTranslate::settings() === NULL) {
      $this->logger()->warning('Azure batch is not set up yet ($settings[\'meck_canvas_azure_batch\']); the files are written, but batch-submit will refuse until it is.');
    }
    $nids = array_values(array_filter(array_map('intval', explode(',', (string) $options['nids']))));
    $report = \Drupal::service('meck_canvas.batch_translate')->prepare($codes, $nids, !$options['dry-run'], fn(string $line) => $this->logger()->info($line));
    $this->output()->writeln(sprintf(
      "%s%d pages, %d requests in %d languages (%s). About %s input and %s output tokens: about \$%s at the estimate rates. %d pages skipped (unpublished or not translatable).",
      $report['job'] ? "Job {$report['job']}: " : 'Dry run: ',
      $report['pages'], $report['requests'], count($codes), implode(', ', $codes),
      number_format($report['inputTokens']), number_format($report['outputTokens']), number_format($report['cost'], 2), $report['skipped'],
    ));
    foreach ($report['files'] as $file) {
      $this->output()->writeln("  {$file['path']}: {$file['lines']} requests");
    }
    if ($report['job']) {
      $this->output()->writeln("Next: drush meck-canvas:batch-submit {$report['job']}");
    }
    return self::EXIT_SUCCESS;
  }

  /**
   * Batch translation, step 2: uploads the files and starts the Azure jobs.
   */
  #[CLI\Command(name: 'meck-canvas:batch-submit')]
  #[CLI\Argument(name: 'job', description: 'The job from batch-prepare, for example 20270115-093000.')]
  public function batchSubmit(string $job): int {
    try {
      $ids = \Drupal::service('meck_canvas.batch_translate')->submit($job);
    }
    catch (\Throwable $e) {
      $this->logger()->error($e->getMessage());
      return self::EXIT_FAILURE;
    }
    $this->output()->writeln('Started: ' . implode(', ', $ids) . ". Azure aims to finish within 24 hours. Check with: drush meck-canvas:batch-status $job");
    return self::EXIT_SUCCESS;
  }

  /**
   * Batch translation, step 3: where the jobs stand. No job: lists them.
   */
  #[CLI\Command(name: 'meck-canvas:batch-status')]
  #[CLI\Argument(name: 'job', description: 'The job; leave out to list this site\'s jobs.')]
  public function batchStatus(string $job = ''): int {
    $batch = \Drupal::service('meck_canvas.batch_translate');
    if ($job === '') {
      foreach ($batch->jobs() as $id => $data) {
        $states = array_count_values(array_map(static fn($b) => (string) ($b['status'] ?? '?'), $data['batches'] ?: [['status' => 'not submitted']]));
        $this->output()->writeln("$id  " . implode(', ', $data['codes'] ?? []) . '  ' . http_build_query($states, '', ', '));
      }
      return self::EXIT_SUCCESS;
    }
    try {
      foreach ($batch->status($job) as $b) {
        $c = $b['counts'] ?? [];
        $this->output()->writeln(sprintf('%s  %s  %s of %s done, %s failed%s', $b['id'], $b['status'], $c['completed'] ?? '?', $c['total'] ?? '?', $c['failed'] ?? 0, !empty($b['applied']) ? ', applied' : ''));
      }
    }
    catch (\Throwable $e) {
      $this->logger()->error($e->getMessage());
      return self::EXIT_FAILURE;
    }
    $this->output()->writeln("When every batch is completed: drush meck-canvas:batch-apply $job");
    return self::EXIT_SUCCESS;
  }

  /**
   * Batch translation, step 4: saves the finished results.
   *
   * Pages that changed since they were prepared, and answers that are
   * missing, malformed or add a link, are queued for the normal translation
   * instead (run drush meck-canvas:translate-now afterward).
   */
  #[CLI\Command(name: 'meck-canvas:batch-apply')]
  #[CLI\Argument(name: 'job', description: 'The job.')]
  public function batchApply(string $job): int {
    $batch = \Drupal::service('meck_canvas.batch_translate');
    try {
      $batch->status($job);
      $result = $batch->apply($job, fn(string $line) => $this->output()->writeln($line));
    }
    catch (\Throwable $e) {
      $this->logger()->error($e->getMessage());
      return self::EXIT_FAILURE;
    }
    foreach (array_slice($result['notes'], 0, 50) as $note) {
      $this->output()->writeln("  $note");
    }
    $this->output()->writeln(sprintf('%d page translations saved, %d queued for the normal translation%s.', $result['saved'], $result['queued'], $result['queued'] ? ' (run drush meck-canvas:translate-now)' : ''));
    return self::EXIT_SUCCESS;
  }

  /**
   * Translates the site's own text: menus, the department name, the theme's
   * and components' fixed text, footer blocks and site settings.
   *
   * Pages are translated by translate-now; this is everything around them.
   * Text shown only at runtime (menus from the County site) is listed once a
   * page has been shown in that language; cron translates new text later.
   */
  #[CLI\Command(name: 'meck-canvas:translate-site')]
  #[CLI\Option(name: 'languages', description: 'Comma separated (for example es,vi). Leave out for the languages pages are translated into.')]
  #[CLI\Option(name: 'refresh', description: 'Translate again text that already has a translation.')]
  public function translateSite(array $options = ['languages' => '', 'refresh' => FALSE]): int {
    /** @var \Drupal\meck_canvas\SiteTranslate $site */
    $site = \Drupal::service('meck_canvas.site_translate');
    $codes = array_values(array_filter(array_map('trim', explode(',', (string) $options['languages']))));
    $codes = $codes ?: $site->languagesInUse();
    $off = array_diff($codes, \Drupal::service('meck_canvas.languages')->targets());
    if (!$codes || $off) {
      $this->logger()->error($off ? 'Not active languages: ' . implode(', ', $off) : 'No languages to translate into.');
      return self::EXIT_FAILURE;
    }
    $this->output()->writeln('Translating site text into ' . implode(', ', $codes) . '...');
    $done = $site->translate($codes, (bool) $options['refresh'], fn(string $line) => $this->output()->writeln($line));
    $this->output()->writeln(sprintf('Done: %d texts and %d settings translated, %d could not be.', $done['strings'], $done['settings'], $done['failed']));
    return self::EXIT_SUCCESS;
  }

  /**
   * Gives the roles their Canvas permissions (see \Drupal\meck_canvas\Roles).
   */
  #[CLI\Command(name: 'meck-canvas:roles')]
  #[CLI\Option(name: 'save', description: 'Save the permissions. Without it, only reports.')]
  public function roles(array $options = ['save' => FALSE]): int {
    $save = (bool) $options['save'];
    foreach ($this->roles->apply($save) as $role => [$add, $remove]) {
      $line = $add || $remove
        ? ($add ? ($save ? 'added ' : 'to add ') . implode(', ', $add) : '') . ($add && $remove ? '; ' : '') . ($remove ? ($save ? 'removed ' : 'to remove ') . implode(', ', $remove) : '')
        : 'already set';
      $this->output()->writeln(sprintf('%-28s %s', $role, $line));
    }
    if (!$save) {
      $this->output()->writeln('Nothing changed. Add --save to save the permissions.');
    }
    return self::EXIT_SUCCESS;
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
