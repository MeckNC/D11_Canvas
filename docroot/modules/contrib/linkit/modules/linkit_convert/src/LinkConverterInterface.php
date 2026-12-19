<?php

declare(strict_types=1);

namespace Drupal\linkit_convert;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Converts plain internal links in formatted text to Linkit links.
 *
 * A converted link keeps its href and gets the data-entity-type,
 * data-entity-uuid and data-entity-substitution attributes, like links
 * inserted with the Linkit editor plugin. The Linkit filter then renders it
 * with the current URL alias and, if enabled, the title of the entity.
 *
 * The options used by the methods are an array with these optional keys:
 * - ignore_selector: A CSS selector. Links matching it are not converted,
 *   e.g. ".no-linkit, [target=_blank]". If the selector is invalid, no link
 *   is converted.
 * - local_urls: Additional URLs of this site, see
 *   LinkResolverInterface::resolve().
 * - redirects: TRUE to convert links to the source path of a redirect of the
 *   Redirect module into links to the redirect's target.
 * - keep_changed: FALSE to update the "changed" timestamp of saved entities.
 *   Defaults to TRUE.
 * - pending_revisions: TRUE to also convert pending revisions (e.g. drafts),
 *   if Content Moderation is installed. Otherwise entities with a pending
 *   revision are skipped.
 */
interface LinkConverterInterface {

  /**
   * The attribute that excludes a link from the conversion.
   */
  const IGNORE_ATTRIBUTE = 'data-linkit-ignore';

  /**
   * The field types whose values are converted.
   */
  const FIELD_TYPES = ['text', 'text_long', 'text_with_summary'];

  /**
   * Status of a link that is (or in a dry run would be) converted.
   */
  const STATUS_CONVERT = 'convert';

  /**
   * Status of a link in an entity that is skipped due to a pending revision.
   */
  const STATUS_SKIPPED_PENDING_REVISION = 'skipped_pending_revision';

  /**
   * Status of a link that is skipped because the converted value is too long.
   *
   * The Linkit attributes make the value longer. If it would exceed the
   * maximum length of its field (e.g. a "Text (formatted)" field), the value
   * is left unchanged.
   */
  const STATUS_SKIPPED_TOO_LONG = 'skipped_too_long';

  /**
   * Status of a link whose entity could not be saved.
   */
  const STATUS_FAILED = 'failed';

  /**
   * Converts the plain internal links in an HTML snippet.
   *
   * Links that already have Linkit attributes, links with the
   * data-linkit-ignore attribute, links matching the ignore selector and links
   * that cannot be resolved to an entity are left as they are.
   *
   * @param string $text
   *   The HTML snippet.
   * @param string|null $langcode
   *   (optional) The language code of the text, used to look up URL aliases
   *   and redirects.
   * @param array $options
   *   (optional) The options, see the interface documentation.
   *
   * @return array{text: string, links: list<array{href: string, new_href: string|null, entity_type: string, entity_id: int|string, label: string, substitution: string}>}
   *   An array with the converted text and a list of the converted links. If
   *   no link was converted, the text is returned unchanged.
   */
  public function convertText(string $text, ?string $langcode = NULL, array $options = []): array;

  /**
   * Validates a CSS selector for the ignore_selector option.
   *
   * @param string $selector
   *   The CSS selector.
   *
   * @return string|null
   *   The error message, or NULL if the selector is valid.
   */
  public function validateSelector(string $selector): ?string;

  /**
   * Converts the plain internal links in the text fields of an entity.
   *
   * All translations are converted. Only field items with one of the given
   * text formats are changed. If anything changed and $dryRun is FALSE, the
   * entity is saved, as a new revision if the entity type supports
   * revisions.
   *
   * If the entity has a pending revision newer than the default revision
   * (e.g. a draft of Content Moderation), saving the default revision would
   * replace the pending one as the latest revision. So the entity is skipped
   * and its links are returned with the status
   * LinkConverterInterface::STATUS_SKIPPED_PENDING_REVISION, unless the
   * pending_revisions option is set and Content Moderation is installed: then
   * the pending revision is converted and saved as a new pending revision,
   * too.
   *
   * Links in a field value that would exceed the maximum length of its field
   * after the conversion are returned with the status
   * LinkConverterInterface::STATUS_SKIPPED_TOO_LONG, and the value is left
   * unchanged. If saving the entity fails, the error is logged and its links
   * are returned with the status LinkConverterInterface::STATUS_FAILED.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The default revision of the entity.
   * @param string[] $fieldNames
   *   The names of the text fields to convert.
   * @param string[] $formats
   *   The IDs of the text formats whose values are converted.
   * @param array $options
   *   (optional) The options, see the interface documentation.
   * @param bool $dryRun
   *   (optional) TRUE to only report the links that would be converted.
   *
   * @return list<array{entity_type: string, entity_id: int|string, label: string, revision: string, langcode: string, field: string, href: string, new_href: string|null, target: string, target_label: string, status: string}>
   *   The converted links. "revision" is "default" or "pending".
   */
  public function convertEntity(ContentEntityInterface $entity, array $fieldNames, array $formats, array $options = [], bool $dryRun = FALSE): array;

  /**
   * Converts the plain internal links of several entities of one type.
   *
   * Non-reusable (inline) content blocks are skipped, see ::getEntityIds().
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param array $ids
   *   The IDs of the entities.
   * @param string[] $fieldNames
   *   The names of the text fields to convert.
   * @param string[] $formats
   *   The IDs of the text formats whose values are converted.
   * @param array $options
   *   (optional) The options, see the interface documentation.
   * @param bool $dryRun
   *   (optional) TRUE to only report the links that would be converted.
   *
   * @return list<array{entity_type: string, entity_id: int|string, label: string, revision: string, langcode: string, field: string, href: string, new_href: string|null, target: string, target_label: string, status: string}>
   *   The converted links, see ::convertEntity().
   */
  public function convertEntities(string $entityTypeId, array $ids, array $fieldNames, array $formats, array $options = [], bool $dryRun = FALSE): array;

  /**
   * Converts the links of an entity that is about to be saved.
   *
   * Used by hook_entity_presave() if "Convert links when content is saved" is
   * enabled. All formatted text fields with a text format that has the
   * Linkit filter enabled are converted, with the options of the module
   * settings. The entity is changed, but not saved. Entities that are saved
   * as part of a synchronization (e.g. a migration) are not changed. Field
   * values that would exceed the maximum length of their field are left
   * unchanged.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   *
   * @return int
   *   The number of converted links.
   */
  public function convertOnSave(ContentEntityInterface $entity): int;

  /**
   * Returns the next IDs of entities that may contain text fields.
   *
   * Non-reusable (inline) content blocks, e.g. the ones of Layout Builder,
   * are not returned: Layout Builder renders the block revision stored in the
   * layout, so a new revision of the block would not be shown and would be
   * replaced when the layout is saved again. When such a block is edited in
   * the layout, it is converted on save, if enabled.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string[] $bundles
   *   (optional) Only return entities of these bundles. All if empty.
   * @param int|string|null $lastId
   *   (optional) Only return IDs greater than this one.
   * @param int $limit
   *   (optional) The maximum number of IDs.
   *
   * @return array
   *   The entity IDs, sorted ascending.
   */
  public function getEntityIds(string $entityTypeId, array $bundles = [], int|string|null $lastId = NULL, int $limit = 50): array;

  /**
   * Returns the formatted text fields per entity type.
   *
   * @return array<string, array<string, string[]>>
   *   The bundles that use each field, keyed by entity type ID and field
   *   name.
   */
  public function getTextFields(): array;

  /**
   * Returns the bundles that have at least one of the given text fields.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string[] $fieldNames
   *   The names of the text fields.
   *
   * @return string[]
   *   The bundles, sorted.
   */
  public function getFieldBundles(string $entityTypeId, array $fieldNames): array;

  /**
   * Returns the enabled text formats.
   *
   * @return array<string, string>
   *   The labels of the text formats, keyed by format ID.
   */
  public function getTextFormats(): array;

  /**
   * Returns the text formats that have the Linkit filter enabled.
   *
   * @return array<string, string>
   *   The labels of the text formats, keyed by format ID.
   */
  public function getLinkitFormats(): array;

  /**
   * Returns the optional modules the converter supports.
   *
   * @return array<string, array{label: string, installed: bool, description: string}>
   *   The modules, keyed by module name.
   */
  public function getIntegrations(): array;

}
