<?php

declare(strict_types=1);

namespace Drupal\tool\Drush\Commands;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Unicode;
use Drupal\tool\Drush\RequirementStatus;
use Drupal\tool\Drush\UnmetFilter;
use Drupal\tool\Handle\EntityHandleTransformer;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shared helper methods for Tool Drush commands.
 *
 * @internal
 *   Drush command; the command line and its JSON output, documented in
 *   docs/usage/drush.md, are the contract.
 */
trait ToolOutputTrait {

  /**
   * Determines whether a tool requires a handle on the command line.
   *
   * A tool requires a handle when it requires a content entity. Over Drush
   * that arrives as a handle printed by an earlier call run as the same
   * --uid, so the tool cannot be the first call of a chain (#3582977). A tool
   * that only returns an entity, or whose entity input is optional, works in
   * one call. The commands list and label these tools, and neither hide nor
   * refuse them (#3583088).
   *
   * @param \Drupal\tool\Handle\EntityHandleTransformer $transformer
   *   The entity handle transformer.
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   *
   * @return bool
   *   TRUE when the tool requires a handle.
   */
  private function requiresHandle(EntityHandleTransformer $transformer, ToolDefinition $definition): bool {
    return $transformer->hasRequiredContentEntityInputs($definition);
  }

  /**
   * Probes the requirements of every listed tool.
   *
   * @param \Drupal\tool\Tool\ToolManager $manager
   *   The tool plugin manager.
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   *
   * @return \Drupal\tool\Drush\RequirementStatus[]
   *   The statuses keyed by plugin ID.
   */
  private function requirementStatuses(ToolManager $manager, array $definitions): array {
    $statuses = [];
    foreach (array_keys($definitions) as $plugin_id) {
      $statuses[$plugin_id] = RequirementStatus::forTool($manager, (string) $plugin_id);
    }
    return $statuses;
  }

  /**
   * Drops the tools the --unmet option excludes.
   *
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   * @param \Drupal\tool\Drush\RequirementStatus[] $statuses
   *   The statuses keyed by plugin ID.
   * @param \Drupal\tool\Drush\UnmetFilter $filter
   *   The parsed --unmet option.
   *
   * @return \Drupal\tool\Tool\ToolDefinition[]
   *   The definitions that stay in the listing.
   */
  private function filterByRequirementStatus(array $definitions, array $statuses, UnmetFilter $filter): array {
    return array_filter(
      $definitions,
      fn(string|int $plugin_id) => $filter->keeps($statuses[$plugin_id]),
      ARRAY_FILTER_USE_KEY,
    );
  }

  /**
   * Builds the per-tool fields shared by the JSON output of every command.
   *
   * @param string $plugin_id
   *   The tool plugin ID.
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   * @param \Drupal\tool\Drush\RequirementStatus $requirements
   *   The tool's requirement status.
   * @param \Drupal\tool\Handle\EntityHandleTransformer $transformer
   *   The entity handle transformer.
   *
   * @return array{id: string, label: string, description: string, operation: string, destructive: bool, requires_handle: bool, provider: string, requirements: array{met: bool, message: string|null}}
   *   The summary fields.
   */
  private function buildToolSummary(string $plugin_id, ToolDefinition $definition, RequirementStatus $requirements, EntityHandleTransformer $transformer): array {
    return [
      'id' => $plugin_id,
      'label' => (string) $definition->getLabel(),
      'description' => (string) $definition->getDescription(),
      'operation' => $definition->getOperation()->value,
      'destructive' => $definition->isDestructive(),
      'requires_handle' => $this->requiresHandle($transformer, $definition),
      'provider' => $definition->getProvider() ?? 'unknown',
      'requirements' => $requirements->toArray(),
    ];
  }

  /**
   * Output tools as a JSON list of summaries.
   *
   * An empty listing is `[]`, so a consumer always gets one document.
   *
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   * @param \Drupal\tool\Drush\RequirementStatus[] $statuses
   *   The statuses keyed by plugin ID.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   * @param \Drupal\tool\Handle\EntityHandleTransformer $transformer
   *   The entity handle transformer.
   */
  private function outputToolsAsJson(array $definitions, array $statuses, OutputInterface $output, EntityHandleTransformer $transformer): void {
    $tools = [];
    foreach ($definitions as $plugin_id => $definition) {
      $tools[] = $this->buildToolSummary((string) $plugin_id, $definition, $statuses[$plugin_id], $transformer);
    }
    $output->writeln(Json::encode($tools));
  }

  /**
   * Output tools as a table.
   *
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   * @param \Drupal\tool\Drush\RequirementStatus[] $statuses
   *   The statuses keyed by plugin ID.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   */
  private function outputToolsAsTable(array $definitions, array $statuses, OutputInterface $output): void {
    $table = new Table($output);
    $table->setHeaders(['ID', 'Label', 'Operation', 'Requirements', 'Description']);

    foreach ($definitions as $plugin_id => $definition) {
      $description = (string) $definition->getDescription();
      $description = Unicode::truncate($description, 60, TRUE, TRUE);
      $table->addRow([
        $plugin_id,
        (string) $definition->getLabel(),
        $definition->getOperation()->value,
        $statuses[$plugin_id]->label(),
        $description,
      ]);
    }

    $table->render();
  }

  /**
   * Output tools as markdown format.
   *
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   * @param \Drupal\tool\Drush\RequirementStatus[] $statuses
   *   The statuses keyed by plugin ID.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   * @param string|null $summary
   *   Optional summary line to display at the end.
   */
  private function outputToolsAsMarkdown(array $definitions, array $statuses, OutputInterface $output, ?string $summary = NULL): void {
    $output->writeln('# Tools');
    $output->writeln('');

    // Go through each definition and output it in markdown format.
    foreach ($definitions as $plugin_id => $definition) {
      $output->writeln('## ' . $plugin_id);
      $output->writeln('');
      $output->writeln('**Label:** ' . (string) $definition->getLabel());
      $output->writeln('**Operation:** ' . $definition->getOperation()->value);
      $output->writeln('**Requirements:** ' . $statuses[$plugin_id]->label());
      $output->writeln('');
      $output->writeln('**Description:**');
      $output->writeln((string) $definition->getDescription());
      $output->writeln('');
      $output->writeln('---');
      $output->writeln('');
    }

    if ($summary) {
      $output->writeln('*' . $summary . '*');
    }
    else {
      $output->writeln('*Total tools: ' . count($definitions) . '*');
    }
  }

}
