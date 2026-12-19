<?php

declare(strict_types=1);

namespace Drupal\linkit_convert\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\linkit_convert\ConvertLinksRunner;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Drush\Exceptions\UserAbortException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands of the Linkit link converter.
 *
 * On Drupal 11.4 and later, the same command is also available in the Drupal
 * core console: "vendor/bin/dr linkit:convert-links".
 *
 * @see \Drupal\linkit_convert\Command\ConvertLinksCommand
 */
final class LinkitConvertCommands extends DrushCommands {

  /**
   * Constructs a LinkitConvertCommands object.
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
   * Creates the commands object.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return static
   *   The commands object.
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('linkit_convert.runner'));
  }

  /**
   * Converts plain internal links in formatted text fields to Linkit links.
   */
  #[CLI\Command(name: 'linkit:convert-links', aliases: ['linkit-convert-links'])]
  #[CLI\Option(name: 'entity-type', description: 'Comma-separated entity type IDs. If omitted, all entity types with formatted text fields.')]
  #[CLI\Option(name: 'bundle', description: 'Comma-separated bundles. If omitted, all bundles.')]
  #[CLI\Option(name: 'field-name', description: 'Comma-separated field names. If omitted, all formatted text fields.')]
  #[CLI\Option(name: 'text-format', description: 'Comma-separated text format IDs. If omitted, all text formats with the Linkit filter enabled. Use _ANY_ for all text formats.')]
  #[CLI\Option(name: 'ignore-selector', description: 'CSS selector of links that are not converted, e.g. ".no-linkit, [target=_blank]". Overrides the selector of the module settings.')]
  #[CLI\Option(name: 'additional-url', description: 'Comma-separated host names, base URLs or base paths that are treated as this site, too, in addition to the site URL (--uri), the additional URLs of the module settings and the local paths of an enabled Pathologic filter.')]
  #[CLI\Option(name: 'redirects', description: 'Convert links to the source path of a redirect into links to the redirect target. Requires the Redirect module.')]
  #[CLI\Option(name: 'include-drafts', description: 'Also convert drafts (pending revisions) and save them as new drafts. Requires Content Moderation. Otherwise content with a draft is skipped.')]
  #[CLI\Option(name: 'update-changed', description: 'Update the "changed" date of saved entities. By default, it is kept.')]
  #[CLI\Option(name: 'batch-size', description: 'Number of entities loaded at once.')]
  #[CLI\Option(name: 'dry-run', description: 'Only list the links that would be converted.')]
  #[CLI\Usage(name: 'drush linkit:convert-links --dry-run', description: 'List all links that would be converted.')]
  #[CLI\Usage(name: 'drush linkit:convert-links --entity-type=node --bundle=page --field-name=body', description: 'Convert the links in the body field of basic pages.')]
  #[CLI\Usage(name: 'drush linkit:convert-links --text-format=_ANY_ --ignore-selector=".no-linkit, [target=_blank]"', description: 'Convert the links in all text formats, except links matching the selector.')]
  #[CLI\Usage(name: 'drush --uri=https://example.com linkit:convert-links --additional-url=www.example.com,old.example.com --redirects', description: 'Also convert absolute links to other host names of the site and follow redirects.')]
  #[CLI\FieldLabels(labels: [
    'entity_type' => 'Entity type',
    'entity_id' => 'ID',
    'label' => 'Label',
    'revision' => 'Revision',
    'langcode' => 'Language',
    'field' => 'Field',
    'href' => 'Link',
    'new_href' => 'New link',
    'target' => 'Target',
    'target_label' => 'Target label',
    'status' => 'Status',
  ])]
  #[CLI\DefaultTableFields(fields: ['entity_type', 'entity_id', 'langcode', 'field', 'href', 'target', 'status'])]
  public function convertLinks(
    array $options = [
      'entity-type' => self::REQ,
      'bundle' => self::REQ,
      'field-name' => self::REQ,
      'text-format' => self::REQ,
      'ignore-selector' => self::REQ,
      'additional-url' => self::REQ,
      'redirects' => FALSE,
      'include-drafts' => FALSE,
      'update-changed' => FALSE,
      'batch-size' => 50,
      'dry-run' => FALSE,
      'format' => 'table',
    ],
  ): RowsOfFields {
    $plan = $this->runner->prepare([
      'entity_types' => ConvertLinksRunner::splitOption($options['entity-type']),
      'bundles' => ConvertLinksRunner::splitOption($options['bundle']),
      'field_names' => ConvertLinksRunner::splitOption($options['field-name']),
      'text_formats' => ConvertLinksRunner::splitOption($options['text-format']),
      'ignore_selector' => is_string($options['ignore-selector']) ? $options['ignore-selector'] : NULL,
      'additional_urls' => ConvertLinksRunner::splitOption($options['additional-url']),
      'redirects' => !empty($options['redirects']),
      'include_drafts' => !empty($options['include-drafts']),
      'update_changed' => !empty($options['update-changed']),
    ]);
    $dryRun = !empty($options['dry-run']);

    // Without --uri, Drush uses "default" as host name, so absolute links to
    // the real host of the site would not be recognized.
    if ($this->runner->isSiteUrlUnknown($plan)) {
      $this->logger()->warning(dt('The site URL is unknown, so absolute links to this site (e.g. https://example.com/node/1) are not converted. Run the command with --uri=https://example.com or --additional-url=example.com.'));
    }

    if (!$dryRun && !$this->io()->confirm(dt('Convert the links and save the changed entities? Run with --dry-run first to see what would change.'))) {
      throw new UserAbortException();
    }

    $rows = $this->runner->run($plan, $dryRun, (int) $options['batch-size']);
    $summary = $this->runner->getSummary($rows, $dryRun);
    $this->logger()->success($summary['success']);
    if ($summary['warning']) {
      $this->logger()->warning($summary['warning']);
    }
    return new RowsOfFields($rows);
  }

}
