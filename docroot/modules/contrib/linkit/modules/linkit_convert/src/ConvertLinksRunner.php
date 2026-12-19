<?php

declare(strict_types=1);

namespace Drupal\linkit_convert;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Runs the link conversion for the console commands.
 *
 * Shared by the Drush command and the command of the Drupal core console
 * ("dr"), so both validate the options and convert the links the same way.
 */
class ConvertLinksRunner {

  use StringTranslationTrait;

  /**
   * The host names that mean the site URL was not given.
   */
  const UNKNOWN_HOSTS = ['default', 'localhost'];

  /**
   * The value of the text format option that selects all text formats.
   *
   * Text format IDs are lowercase machine names, so this can't be one.
   */
  const ANY_FORMAT = '_ANY_';

  /**
   * Constructs a ConvertLinksRunner object.
   *
   * @param \Drupal\linkit_convert\LinkConverterInterface $linkConverter
   *   The link converter.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    protected LinkConverterInterface $linkConverter,
    protected RequestStack $requestStack,
    protected ModuleHandlerInterface $moduleHandler,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Validates the command options and prepares the conversion.
   *
   * @param array $options
   *   The options, with these optional keys:
   *   - entity_types: Entity type IDs. All with formatted text fields if
   *     empty.
   *   - bundles: Bundles. All if empty.
   *   - field_names: Field names. All formatted text fields if empty.
   *   - text_formats: Text format IDs. If empty, all text formats with the
   *     Linkit filter enabled. ConvertLinksRunner::ANY_FORMAT for all text
   *     formats.
   *   - ignore_selector: The CSS selector of ignored links. NULL for the one
   *     of the module settings.
   *   - additional_urls: Additional URLs of the site, added to the ones of
   *     the module settings.
   *   - redirects: TRUE to follow redirects.
   *   - include_drafts: TRUE to convert pending revisions (drafts), too.
   *   - update_changed: TRUE to update the "changed" date.
   *
   * @return array{entity_types: array<string, array{fields: string[], bundles: string[]}>, formats: string[], options: array}
   *   The bundles and fields to convert per entity type, the text formats and
   *   the options of the converter.
   *
   * @throws \InvalidArgumentException
   *   If an option is invalid.
   */
  public function prepare(array $options): array {
    $formats = $options['text_formats'] ?? [];
    $allFormats = array_keys($this->linkConverter->getTextFormats());
    if (in_array(static::ANY_FORMAT, $formats, TRUE)) {
      $formats = $allFormats;
    }
    elseif (!$formats) {
      $formats = array_keys($this->linkConverter->getLinkitFormats());
      if (!$formats) {
        throw new \InvalidArgumentException((string) $this->t('No text format has the Linkit filter enabled. Use --text-format to select text formats, or --text-format=@any for all text formats.', ['@any' => static::ANY_FORMAT]));
      }
    }
    elseif ($invalid = array_diff($formats, $allFormats)) {
      throw new \InvalidArgumentException((string) $this->t('These text formats do not exist or are disabled: @formats', ['@formats' => implode(', ', $invalid)]));
    }
    $ignoreSelector = $options['ignore_selector'] ?? NULL;
    if ($ignoreSelector !== NULL) {
      $ignoreSelector = trim($ignoreSelector);
      if ($ignoreSelector !== '' && $error = $this->linkConverter->validateSelector($ignoreSelector)) {
        throw new \InvalidArgumentException((string) $this->t('The --ignore-selector option is not a valid CSS selector: @error', ['@error' => $error]));
      }
    }
    if (!empty($options['redirects']) && !$this->moduleHandler->moduleExists('redirect')) {
      throw new \InvalidArgumentException((string) $this->t('The --redirects option requires the Redirect module.'));
    }
    if (!empty($options['include_drafts']) && !$this->moduleHandler->moduleExists('content_moderation')) {
      throw new \InvalidArgumentException((string) $this->t('The --include-drafts option requires the Content Moderation module.'));
    }

    $textFields = $this->linkConverter->getTextFields();
    $entityTypeIds = ($options['entity_types'] ?? []) ?: array_keys($textFields);
    if ($invalid = array_diff($entityTypeIds, array_keys($textFields))) {
      throw new \InvalidArgumentException((string) $this->t('These entity types have no formatted text fields: @types', ['@types' => implode(', ', $invalid)]));
    }

    $entityTypes = [];
    foreach ($entityTypeIds as $entityTypeId) {
      $fields = array_keys($textFields[$entityTypeId]);
      if (!empty($options['field_names'])) {
        $fields = array_values(array_intersect($fields, $options['field_names']));
      }
      if (!$fields) {
        continue;
      }
      // Only load entities of bundles that have one of the fields.
      $bundles = $this->linkConverter->getFieldBundles($entityTypeId, $fields);
      if (!empty($options['bundles'])) {
        $bundles = array_values(array_intersect($bundles, $options['bundles']));
      }
      if ($bundles) {
        $entityTypes[$entityTypeId] = ['fields' => $fields, 'bundles' => $bundles];
      }
    }

    $settings = $this->configFactory->get('linkit_convert.settings');
    return [
      'entity_types' => $entityTypes,
      'formats' => $formats,
      'options' => [
        'ignore_selector' => $ignoreSelector ?? (string) $settings->get('ignore_selector'),
        'local_urls' => array_merge($settings->get('local_urls') ?? [], $options['additional_urls'] ?? []),
        'redirects' => !empty($options['redirects']),
        'pending_revisions' => !empty($options['include_drafts']),
        'keep_changed' => empty($options['update_changed']),
      ],
    ];
  }

  /**
   * Checks whether absolute links to the site cannot be recognized.
   *
   * Without a site URL, the console commands use a placeholder host name.
   *
   * @param array $plan
   *   The result of ::prepare().
   *
   * @return bool
   *   TRUE if the site URL is unknown and no local URLs are given.
   */
  public function isSiteUrlUnknown(array $plan): bool {
    $request = $this->requestStack->getCurrentRequest();
    return (!$request || in_array($request->getHost(), static::UNKNOWN_HOSTS, TRUE)) && !$plan['options']['local_urls'];
  }

  /**
   * Converts the links.
   *
   * @param array $plan
   *   The result of ::prepare().
   * @param bool $dryRun
   *   TRUE to only report the links that would be converted.
   * @param int $batchSize
   *   The number of entities loaded at once.
   *
   * @return list<array>
   *   The links, see LinkConverterInterface::convertEntity().
   */
  public function run(array $plan, bool $dryRun, int $batchSize = 50): array {
    $rows = [];
    foreach ($plan['entity_types'] as $entityTypeId => $selection) {
      $lastId = NULL;
      while ($ids = $this->linkConverter->getEntityIds($entityTypeId, $selection['bundles'], $lastId, max(1, $batchSize))) {
        $rows = array_merge($rows, $this->linkConverter->convertEntities($entityTypeId, $ids, $selection['fields'], $plan['formats'], $plan['options'], $dryRun));
        $lastId = end($ids);
      }
    }
    return $rows;
  }

  /**
   * Returns the summary messages of a conversion.
   *
   * @param list<array> $rows
   *   The result of ::run().
   * @param bool $dryRun
   *   Whether it was a dry run.
   *
   * @return array{success: string, warning: string|null}
   *   The success message and, if links were skipped or failed, a warning.
   */
  public function getSummary(array $rows, bool $dryRun): array {
    $convertRows = array_filter($rows, static fn (array $row): bool => $row['status'] === LinkConverterInterface::STATUS_CONVERT);
    $entities = count(array_unique(array_map(static fn (array $row): string => $row['entity_type'] . ':' . $row['entity_id'], $convertRows)));
    $arguments = ['@links' => count($convertRows), '@entities' => $entities];
    $warnings = static::getSkippedMessages(array_count_values(array_column($rows, 'status')));
    return [
      'success' => (string) ($dryRun
        ? $this->t('Dry run finished. Links to convert: @links. Entities affected: @entities.', $arguments)
        : $this->t('Conversion finished. Links converted: @links. Entities saved: @entities.', $arguments)),
      'warning' => $warnings ? implode(' ', array_map('strval', $warnings)) : NULL,
    ];
  }

  /**
   * Returns the messages about links that were not converted.
   *
   * @param array<string, int> $counts
   *   The number of links, keyed by status. The status
   *   LinkConverterInterface::STATUS_CONVERT is ignored.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The messages, keyed by status.
   */
  public static function getSkippedMessages(array $counts): array {
    $messages = [];
    foreach ($counts as $status => $count) {
      if (!$count) {
        continue;
      }
      $arguments = ['@count' => $count];
      $message = match ($status) {
        LinkConverterInterface::STATUS_SKIPPED_PENDING_REVISION => new TranslatableMarkup('Links skipped: @count. Their entities have a newer pending revision (e.g. a draft) and were not changed.', $arguments),
        LinkConverterInterface::STATUS_SKIPPED_TOO_LONG => new TranslatableMarkup('Links skipped: @count. Their field values would exceed the maximum length of the field and were not changed.', $arguments),
        LinkConverterInterface::STATUS_FAILED => new TranslatableMarkup('Links not converted: @count. Saving their entities failed, see the log messages for details.', $arguments),
        default => NULL,
      };
      if ($message) {
        $messages[$status] = $message;
      }
    }
    return $messages;
  }

  /**
   * Splits a comma-separated option value.
   *
   * @param mixed $value
   *   The option value.
   *
   * @return string[]
   *   The non-empty values.
   */
  public static function splitOption(mixed $value): array {
    if (is_array($value)) {
      $value = implode(',', $value);
    }
    if (!is_string($value) || $value === '') {
      return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
  }

}
