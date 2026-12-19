<?php

declare(strict_types=1);

namespace Drupal\canvas_translate\Hook;

use Drupal\canvas\Entity\Page;
use Drupal\canvas_translate\Service\CanvasSyncStore;
use Drupal\canvas_translate\Service\TranslatableFieldGlue;
use Drupal\canvas_translate\Service\TranslationDraftStore;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Auto-flags translations as outdated when the source content changes.
 *
 * Core's content_translation_outdated flag is normally only set via the manual
 * "Flag other translations as outdated" checkbox on the translation form. Since
 * Canvas content is edited in the Canvas editor (not that form), nothing would
 * ever set it. This hook sets it whenever the source (default) translation's
 * *translatable* content changes — so a translator can see at a glance which
 * translations have drifted from the source.
 *
 * Only translatable strings are compared: re-laying-out a page or editing a
 * non-translatable prop does not mark translations outdated.
 *
 * Applies to every content entity with a component tree field: pages, and e.g.
 * nodes with exposed slots. On a node only the trees are compared, and its
 * translations are flagged in CanvasSyncStore, not with core's flag, which
 * stays the editor's own reminder about the fields core translates.
 */
final class OutdatedFlagHooks {

  public function __construct(
    private readonly TranslatableFieldGlue $glue,
    private readonly CanvasSyncStore $syncStore,
  ) {}

  /**
   * Implements hook_entity_presave().
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity): void {
    if (!$entity instanceof ContentEntityInterface || $entity->isNew() || !$entity->isDefaultTranslation()) {
      return;
    }
    $trees = $this->glue->treeFieldNames($entity);
    if ($trees === []) {
      return;
    }
    $original = $entity->getOriginal();
    if (!$original instanceof ContentEntityInterface) {
      return;
    }
    // No translations means nothing to flag — skip the (non-trivial)
    // extraction.
    if ($entity->getTranslationLanguages(FALSE) === []) {
      return;
    }
    // Only the source (default) translation drives staleness.
    $original = $original->getUntranslated();
    if ($this->sourceHash($entity, $trees) === $this->sourceHash($original, $trees)) {
      return;
    }
    if (CanvasSyncStore::applies($entity->getEntityTypeId())) {
      $subject = TranslationDraftStore::contentSubject($entity->getEntityTypeId(), $entity->id());
      $this->syncStore->markOutdated(\array_map(
        static fn (string $langcode): string => TranslationDraftStore::key($subject, $langcode),
        \array_keys($entity->getTranslationLanguages(FALSE)),
      ));
      return;
    }
    foreach (\array_keys($entity->getTranslationLanguages(FALSE)) as $langcode) {
      $translation = $entity->getTranslation($langcode);
      if ($translation->hasField('content_translation_outdated')) {
        $translation->set('content_translation_outdated', TRUE);
      }
    }
  }

  /**
   * Stable hash of an entity's translatable source strings.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param list<string> $trees
   *   Its component tree field names.
   */
  private function sourceHash(ContentEntityInterface $entity, array $trees): string {
    // Skip non-translatable fields: they are excluded from translation (see
    // ApiTranslateController::translatabilitySetup()), so a change to one
    // must not flag translations outdated — there is nothing to re-translate.
    $data = [];
    $fields = $entity->getEntityTypeId() === Page::ENTITY_TYPE_ID ? ['title', 'description', ...$trees] : $trees;
    foreach ($fields as $field_name) {
      if (!$entity->hasField($field_name) || !$entity->getFieldDefinition($field_name)->isTranslatable()) {
        continue;
      }
      $data[$field_name] = \in_array($field_name, $trees, TRUE)
        ? $this->glue->extractTranslatableData($entity->get($field_name))
        : $entity->get($field_name)->value;
    }
    self::recursiveKsort($data);
    return \hash('xxh64', \json_encode($data, \JSON_THROW_ON_ERROR));
  }

  /**
   * Sorts an array by key, recursively.
   */
  private static function recursiveKsort(array &$array): void {
    \ksort($array);
    foreach ($array as &$value) {
      if (\is_array($value)) {
        self::recursiveKsort($value);
      }
    }
  }

}
