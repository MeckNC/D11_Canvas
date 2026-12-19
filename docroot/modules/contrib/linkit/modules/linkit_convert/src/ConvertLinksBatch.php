<?php

declare(strict_types=1);

namespace Drupal\linkit_convert;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Batch callbacks for converting links to Linkit links.
 */
final class ConvertLinksBatch {

  /**
   * The number of entities processed per batch request.
   */
  const BATCH_SIZE = 25;

  /**
   * The maximum number of links stored for the report on the form.
   */
  const REPORT_LIMIT = 1000;

  /**
   * The private tempstore collection of the report.
   */
  const TEMPSTORE_COLLECTION = 'linkit_convert';

  /**
   * Batch operation: converts the links of all entities of one type.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string[] $bundles
   *   The bundles to convert. All bundles with one of the fields if empty.
   * @param string[] $fieldNames
   *   The names of the text fields to convert.
   * @param string[] $formats
   *   The IDs of the text formats whose values are converted.
   * @param array $options
   *   The options, see LinkConverterInterface.
   * @param bool $dryRun
   *   TRUE to only report the links that would be converted.
   * @param array|\ArrayAccess $context
   *   The batch context.
   */
  public static function process(string $entityTypeId, array $bundles, array $fieldNames, array $formats, array $options, bool $dryRun, array|\ArrayAccess &$context): void {
    /** @var \Drupal\linkit_convert\LinkConverterInterface $converter */
    $converter = \Drupal::service('linkit_convert.link_converter');

    if (!isset($context['results']['links'])) {
      $context['results']['dry_run'] = $dryRun;
      $context['results']['links'] = 0;
      $context['results']['skipped'] = 0;
      $context['results']['statuses'] = [];
      $context['results']['entities'] = [];
      $context['results']['rows'] = [];
    }
    if (!$fieldNames) {
      $context['finished'] = 1;
      return;
    }
    if (!isset($context['sandbox']['bundles'])) {
      // Only load entities of bundles that have one of the fields.
      $fieldBundles = $converter->getFieldBundles($entityTypeId, $fieldNames);
      $context['sandbox']['bundles'] = $bundles ? array_values(array_intersect($fieldBundles, $bundles)) : $fieldBundles;
      $context['sandbox']['last_id'] = NULL;
    }

    if (!$context['sandbox']['bundles']) {
      $context['finished'] = 1;
      return;
    }
    $ids = $converter->getEntityIds($entityTypeId, $context['sandbox']['bundles'], $context['sandbox']['last_id'], static::BATCH_SIZE);
    if (!$ids) {
      $context['finished'] = 1;
      return;
    }

    foreach ($converter->convertEntities($entityTypeId, $ids, $fieldNames, $formats, $options, $dryRun) as $row) {
      if ($row['status'] === LinkConverterInterface::STATUS_CONVERT) {
        $context['results']['links']++;
        $context['results']['entities'][$row['entity_type'] . ':' . $row['entity_id']] = TRUE;
      }
      else {
        $context['results']['skipped']++;
        $context['results']['statuses'][$row['status']] = ($context['results']['statuses'][$row['status']] ?? 0) + 1;
      }
      if (count($context['results']['rows']) < static::REPORT_LIMIT) {
        $context['results']['rows'][] = $row;
      }
    }
    $context['sandbox']['last_id'] = end($ids);
    $context['message'] = new TranslatableMarkup('Processed @type entities up to ID @id.', [
      '@type' => $entityTypeId,
      '@id' => $context['sandbox']['last_id'],
    ]);
    $context['finished'] = count($ids) < static::BATCH_SIZE ? 1 : 0;
  }

  /**
   * Batch finished callback.
   *
   * Stores the report for the form in the private tempstore of the user and
   * shows a summary.
   *
   * @param bool $success
   *   Whether the batch finished without errors.
   * @param array $results
   *   The results collected by the operations.
   * @param array $operations
   *   The operations that remained unprocessed.
   */
  public static function finished(bool $success, array $results, array $operations): void {
    $messenger = \Drupal::messenger();
    if (!$success) {
      $messenger->addError(new TranslatableMarkup('The link conversion did not finish. Run it again to convert the remaining links.'));
      return;
    }

    $report = [
      'dry_run' => !empty($results['dry_run']),
      'links' => $results['links'] ?? 0,
      'skipped' => $results['skipped'] ?? 0,
      'entities' => count($results['entities'] ?? []),
      'rows' => $results['rows'] ?? [],
      'time' => \Drupal::time()->getRequestTime(),
    ];
    \Drupal::service('tempstore.private')->get(static::TEMPSTORE_COLLECTION)->set('report', $report);

    $arguments = ['@links' => $report['links'], '@entities' => $report['entities']];
    if ($report['dry_run']) {
      $messenger->addStatus(new TranslatableMarkup('Preview finished. Links to convert: @links. Entities affected: @entities.', $arguments));
    }
    else {
      $messenger->addStatus(new TranslatableMarkup('Conversion finished. Links converted: @links. Entities saved: @entities.', $arguments));
    }
    foreach (ConvertLinksRunner::getSkippedMessages($results['statuses'] ?? []) as $status => $message) {
      if ($status === LinkConverterInterface::STATUS_FAILED) {
        $messenger->addError($message);
      }
      else {
        $messenger->addWarning($message);
      }
    }
  }

}
