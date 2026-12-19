<?php

declare(strict_types=1);

namespace Drupal\linkit_convert\Command;

use Drupal\linkit_convert\ConvertLinksRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Converts plain internal links to Linkit links in the Drupal core console.
 *
 * Available as "vendor/bin/dr linkit:convert-links" on Drupal 11.4 and later.
 * It has the same options as the Drush command.
 *
 * @see \Drupal\linkit_convert\Drush\Commands\LinkitConvertCommands
 */
#[AsCommand(
  name: 'linkit:convert-links',
  description: 'Converts plain internal links in formatted text fields to Linkit links.',
  aliases: ['linkit-convert-links'],
)]
class ConvertLinksCommand extends Command {

  /**
   * The output formats.
   */
  const FORMATS = ['table', 'json'];

  /**
   * The columns of the table output.
   */
  const TABLE_FIELDS = [
    'entity_type' => 'Entity type',
    'entity_id' => 'ID',
    'langcode' => 'Language',
    'field' => 'Field',
    'href' => 'Link',
    'target' => 'Target',
    'status' => 'Status',
  ];

  /**
   * Constructs a ConvertLinksCommand object.
   *
   * @param \Drupal\linkit_convert\ConvertLinksRunner $runner
   *   The runner of the link conversion.
   */
  public function __construct(
    protected ConvertLinksRunner $runner,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->addOption('entity-type', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated entity type IDs. If omitted, all entity types with formatted text fields.')
      ->addOption('bundle', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated bundles. If omitted, all bundles.')
      ->addOption('field-name', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated field names. If omitted, all formatted text fields.')
      ->addOption('text-format', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated text format IDs. If omitted, all text formats with the Linkit filter enabled. Use _ANY_ for all text formats.')
      ->addOption('ignore-selector', NULL, InputOption::VALUE_REQUIRED, 'CSS selector of links that are not converted, e.g. ".no-linkit, [target=_blank]". Overrides the selector of the module settings.')
      ->addOption('additional-url', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated host names, base URLs or base paths that are treated as this site, too, in addition to the site URL (--url), the additional URLs of the module settings and the local paths of an enabled Pathologic filter.')
      ->addOption('redirects', NULL, InputOption::VALUE_NONE, 'Convert links to the source path of a redirect into links to the redirect target. Requires the Redirect module.')
      ->addOption('include-drafts', NULL, InputOption::VALUE_NONE, 'Also convert drafts (pending revisions) and save them as new drafts. Requires Content Moderation. Otherwise content with a draft is skipped.')
      ->addOption('update-changed', NULL, InputOption::VALUE_NONE, 'Update the "changed" date of saved entities. By default, it is kept.')
      ->addOption('batch-size', NULL, InputOption::VALUE_REQUIRED, 'Number of entities loaded at once.', '50')
      ->addOption('dry-run', NULL, InputOption::VALUE_NONE, 'Only list the links that would be converted.')
      ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Convert without asking for confirmation.')
      ->addOption('format', NULL, InputOption::VALUE_REQUIRED, 'The output format: ' . implode(', ', static::FORMATS) . '.', 'table')
      ->addUsage('--dry-run')
      ->addUsage('--entity-type=node --bundle=page --field-name=body --yes')
      ->addUsage('--text-format=_ANY_ --ignore-selector=".no-linkit, [target=_blank]"')
      ->addUsage('--url=https://example.com --additional-url=www.example.com,old.example.com --redirects');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);
    $errorIo = $io->getErrorStyle();

    $format = (string) $input->getOption('format');
    if (!in_array($format, static::FORMATS, TRUE)) {
      $errorIo->error(sprintf('Unknown output format "%s". Use one of: %s.', $format, implode(', ', static::FORMATS)));
      return Command::INVALID;
    }

    try {
      $plan = $this->runner->prepare([
        'entity_types' => ConvertLinksRunner::splitOption($input->getOption('entity-type')),
        'bundles' => ConvertLinksRunner::splitOption($input->getOption('bundle')),
        'field_names' => ConvertLinksRunner::splitOption($input->getOption('field-name')),
        'text_formats' => ConvertLinksRunner::splitOption($input->getOption('text-format')),
        'ignore_selector' => $input->getOption('ignore-selector'),
        'additional_urls' => ConvertLinksRunner::splitOption($input->getOption('additional-url')),
        'redirects' => (bool) $input->getOption('redirects'),
        'include_drafts' => (bool) $input->getOption('include-drafts'),
        'update_changed' => (bool) $input->getOption('update-changed'),
      ]);
    }
    catch (\InvalidArgumentException $e) {
      $errorIo->error($e->getMessage());
      return Command::FAILURE;
    }
    $dryRun = (bool) $input->getOption('dry-run');

    // Without --url, the console uses "localhost" as host name, so absolute
    // links to the real host of the site would not be recognized.
    if ($this->runner->isSiteUrlUnknown($plan)) {
      $errorIo->warning('The site URL is unknown, so absolute links to this site (e.g. https://example.com/node/1) are not converted. Run the command with --url=https://example.com or --additional-url=example.com.');
    }

    if (!$dryRun && !$input->getOption('yes') && !$errorIo->confirm('Convert the links and save the changed entities? Run with --dry-run first to see what would change.', FALSE)) {
      $errorIo->warning('Cancelled. Use --yes to convert without confirmation.');
      return Command::FAILURE;
    }

    $rows = $this->runner->run($plan, $dryRun, (int) $input->getOption('batch-size'));

    if ($format === 'json') {
      $output->writeln((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    elseif ($rows) {
      $io->table(array_values(static::TABLE_FIELDS), array_map(
        static fn (array $row): array => array_map(static fn (string $key): string => (string) $row[$key], array_keys(static::TABLE_FIELDS)),
        $rows,
      ));
    }

    $summary = $this->runner->getSummary($rows, $dryRun);
    $errorIo->success($summary['success']);
    if ($summary['warning']) {
      $errorIo->warning($summary['warning']);
    }
    return Command::SUCCESS;
  }

}
