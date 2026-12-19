<?php

declare(strict_types=1);

namespace Drupal\linkit_convert;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionLogInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Entity\SynchronizableInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Psr\Log\LoggerInterface;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Symfony\Component\CssSelector\Exception\ExceptionInterface as CssSelectorException;

/**
 * Converts plain internal links in formatted text to Linkit links.
 */
class LinkConverter implements LinkConverterInterface {

  use StringTranslationTrait;

  /**
   * The local URLs of Pathologic, keyed by text format ID.
   *
   * @var array<string, string[]>
   */
  protected array $pathologicLocalUrls = [];

  /**
   * Constructs a LinkConverter object.
   *
   * @param \Drupal\linkit_convert\LinkResolverInterface $linkResolver
   *   The link resolver.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    protected LinkResolverInterface $linkResolver,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected TimeInterface $time,
    protected AccountProxyInterface $currentUser,
    protected ModuleHandlerInterface $moduleHandler,
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function convertText(string $text, ?string $langcode = NULL, array $options = []): array {
    $result = ['text' => $text, 'links' => []];
    if (stripos($text, '<a') === FALSE) {
      return $result;
    }

    $ignoreSelector = trim((string) ($options['ignore_selector'] ?? ''));
    $ignoreXpath = NULL;
    if ($ignoreSelector !== '') {
      $ignoreXpath = $this->selectorToXpath($ignoreSelector);
      // With an invalid selector, the links to ignore are unknown, so no link
      // is converted. The forms and commands validate the selector.
      if ($ignoreXpath === NULL) {
        return $result;
      }
    }
    $resolverOptions = [
      'local_urls' => $options['local_urls'] ?? [],
      'redirects' => !empty($options['redirects']),
    ];

    $dom = Html::load($text);
    $ignored = [];
    if ($ignoreXpath !== NULL) {
      foreach ((new \DOMXPath($dom))->query($ignoreXpath) as $node) {
        $ignored[$node->getNodePath()] = TRUE;
      }
    }
    /** @var \DOMElement $element */
    foreach ($dom->getElementsByTagName('a') as $element) {
      if (!$element->hasAttribute('href')
        || $element->hasAttribute('data-entity-type')
        || $element->hasAttribute('data-entity-uuid')
        || $element->hasAttribute(static::IGNORE_ATTRIBUTE)) {
        continue;
      }
      if (isset($ignored[$element->getNodePath()])) {
        continue;
      }

      $href = $element->getAttribute('href');
      $resolved = $this->linkResolver->resolve($href, $langcode, $resolverOptions);
      if (!$resolved) {
        continue;
      }

      $entity = $resolved['entity'];
      $element->setAttribute('data-entity-type', $entity->getEntityTypeId());
      $element->setAttribute('data-entity-uuid', $entity->uuid());
      $element->setAttribute('data-entity-substitution', $resolved['substitution']);
      if (isset($resolved['href'])) {
        $element->setAttribute('href', $resolved['href']);
      }
      $result['links'][] = [
        'href' => $href,
        'new_href' => $resolved['href'] ?? NULL,
        'entity_type' => $entity->getEntityTypeId(),
        'entity_id' => $entity->id(),
        'label' => (string) $entity->label(),
        'substitution' => $resolved['substitution'],
      ];
    }

    if ($result['links']) {
      $result['text'] = Html::serialize($dom);
    }
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function validateSelector(string $selector): ?string {
    try {
      (new CssSelectorConverter())->toXPath($selector);
      return NULL;
    }
    catch (CssSelectorException $e) {
      return $e->getMessage();
    }
  }

  /**
   * Converts a CSS selector to an XPath expression.
   *
   * @param string $selector
   *   The CSS selector.
   *
   * @return string|null
   *   The XPath expression, or NULL if the selector is invalid.
   */
  protected function selectorToXpath(string $selector): ?string {
    try {
      return (new CssSelectorConverter())->toXPath($selector);
    }
    catch (CssSelectorException) {
      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function convertEntity(ContentEntityInterface $entity, array $fieldNames, array $formats, array $options = [], bool $dryRun = FALSE): array {
    $pendingRevision = $this->loadPendingRevision($entity);
    if ($pendingRevision && !$this->convertsPendingRevisions($options)) {
      // Saving the default revision would replace the newer pending
      // revision, e.g. a draft of Content Moderation, as the latest revision.
      // Such entities are reported, but not changed.
      return $this->convertRevision($entity, $fieldNames, $formats, $options, FALSE, TRUE, static::STATUS_SKIPPED_PENDING_REVISION);
    }

    $converted = $this->convertRevision($entity, $fieldNames, $formats, $options, !$dryRun, TRUE, static::STATUS_CONVERT);
    if ($pendingRevision && !in_array(static::STATUS_FAILED, array_column($converted, 'status'), TRUE)) {
      // Convert the pending revision after the default revision, and save it
      // as a new pending revision, so it stays the latest revision.
      $converted = array_merge($converted, $this->convertRevision($pendingRevision, $fieldNames, $formats, $options, !$dryRun, FALSE, static::STATUS_CONVERT));
    }
    return $converted;
  }

  /**
   * {@inheritdoc}
   */
  public function convertEntities(string $entityTypeId, array $ids, array $fieldNames, array $formats, array $options = [], bool $dryRun = FALSE): array {
    $storage = $this->entityTypeManager->getStorage($entityTypeId);
    $converted = [];
    foreach ($storage->loadMultiple($ids) as $entity) {
      if ($entity instanceof ContentEntityInterface && !$this->isInlineBlock($entity)) {
        $converted = array_merge($converted, $this->convertEntity($entity, $fieldNames, $formats, $options, $dryRun));
      }
    }
    $storage->resetCache($ids);
    return $converted;
  }

  /**
   * {@inheritdoc}
   */
  public function convertOnSave(ContentEntityInterface $entity): int {
    $settings = $this->configFactory->get('linkit_convert.settings');
    if (!$settings->get('convert_on_save')) {
      return 0;
    }
    if ($entity instanceof SynchronizableInterface && $entity->isSyncing()) {
      return 0;
    }
    $fieldNames = array_keys($this->getTextFields()[$entity->getEntityTypeId()] ?? []);
    $formats = array_keys($this->getLinkitFormats());
    if (!$fieldNames || !$formats) {
      return 0;
    }

    $options = [
      'ignore_selector' => (string) $settings->get('ignore_selector'),
      'local_urls' => $settings->get('local_urls') ?? [],
      'redirects' => (bool) $settings->get('redirects'),
    ];
    $links = 0;
    foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
      $translation = $entity->getTranslation($langcode);
      foreach ($fieldNames as $fieldName) {
        if (!$translation->hasField($fieldName)) {
          continue;
        }
        foreach ($translation->get($fieldName) as $item) {
          $converted = $this->convertItem($item, $langcode, $formats, $options, TRUE);
          $links += count(array_filter($converted, static fn (array $link): bool => !$link['too_long']));
        }
      }
    }
    return $links;
  }

  /**
   * Converts the links of one revision of an entity and saves it.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity revision.
   * @param string[] $fieldNames
   *   The names of the text fields to convert.
   * @param string[] $formats
   *   The IDs of the text formats whose values are converted.
   * @param array $options
   *   The options, see the interface documentation.
   * @param bool $save
   *   TRUE to save the revision if a link was converted.
   * @param bool $defaultRevision
   *   TRUE if this is the default revision, FALSE for a pending revision.
   * @param string $status
   *   The status of the returned links.
   *
   * @return array
   *   The links, see LinkConverterInterface::convertEntity().
   */
  protected function convertRevision(ContentEntityInterface $entity, array $fieldNames, array $formats, array $options, bool $save, bool $defaultRevision, string $status): array {
    $converted = [];
    foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
      $translation = $entity->getTranslation($langcode);
      foreach ($fieldNames as $fieldName) {
        if (!$translation->hasField($fieldName)) {
          continue;
        }
        foreach ($translation->get($fieldName) as $item) {
          foreach ($this->convertItem($item, $langcode, $formats, $options, $save) as $link) {
            $converted[] = [
              'entity_type' => $entity->getEntityTypeId(),
              'entity_id' => $entity->id(),
              'label' => (string) $translation->label(),
              'revision' => $defaultRevision ? 'default' : 'pending',
              'langcode' => $langcode,
              'field' => $fieldName,
              'href' => $link['href'],
              'new_href' => $link['new_href'],
              'target' => $link['entity_type'] . ':' . $link['entity_id'],
              'target_label' => $link['label'],
              'status' => $link['too_long'] && $status === static::STATUS_CONVERT ? static::STATUS_SKIPPED_TOO_LONG : $status,
            ];
          }
        }
      }
    }

    if ($save && in_array(static::STATUS_CONVERT, array_column($converted, 'status'), TRUE)) {
      if ($entity instanceof RevisionableInterface && $entity->getEntityType()->isRevisionable()) {
        $entity->setNewRevision();
        $entity->isDefaultRevision($defaultRevision);
        if ($entity instanceof RevisionLogInterface) {
          $entity->setRevisionLogMessage('Converted internal links to Linkit links.');
          $entity->setRevisionCreationTime($this->time->getRequestTime());
          $entity->setRevisionUserId((int) $this->currentUser->id());
        }
      }
      // Saving as synchronization keeps the "changed" timestamps. Content
      // Moderation then also keeps the revision flags set above. It also
      // prevents a second conversion by hook_entity_presave().
      $keepChanged = $options['keep_changed'] ?? TRUE;
      if ($keepChanged && $entity instanceof SynchronizableInterface) {
        $entity->setSyncing(TRUE);
      }
      try {
        $entity->save();
      }
      catch (\Exception $e) {
        // Don't stop the conversion of the other entities.
        $this->logger->error('Saving the converted links of @type @id failed: @message', [
          '@type' => $entity->getEntityTypeId(),
          '@id' => $entity->id(),
          '@message' => $e->getMessage(),
        ]);
        foreach ($converted as $key => $row) {
          if ($row['status'] === static::STATUS_CONVERT) {
            $converted[$key]['status'] = static::STATUS_FAILED;
          }
        }
      }
      finally {
        if ($entity instanceof SynchronizableInterface) {
          $entity->setSyncing(FALSE);
        }
      }
    }

    return $converted;
  }

  /**
   * Converts the links in the value and summary of a text field item.
   *
   * @param object $item
   *   The text field item.
   * @param string $langcode
   *   The language code of the translation.
   * @param string[] $formats
   *   The IDs of the text formats whose values are converted.
   * @param array $options
   *   The options, see the interface documentation.
   * @param bool $update
   *   TRUE to set the converted values on the item.
   *
   * @return array
   *   The converted links, see LinkConverterInterface::convertText(), each
   *   with the additional key "too_long": TRUE if the converted value would
   *   exceed the maximum length of the field, so it was not changed.
   */
  protected function convertItem(object $item, string $langcode, array $formats, array $options, bool $update): array {
    /** @var \Drupal\text\Plugin\Field\FieldType\TextItemBase $item */
    $format = $item->format;
    if (!in_array($format, $formats, TRUE)) {
      return [];
    }
    $options['local_urls'] = array_merge($options['local_urls'] ?? [], $this->getPathologicLocalUrls((string) $format));

    $storageDefinition = $item->getFieldDefinition()->getFieldStorageDefinition();
    // The "Text (formatted)" field type stores its value in a column with a
    // maximum length. The summary of "Text (formatted, long, with summary)"
    // has no maximum length.
    $maxLength = (int) $storageDefinition->getSetting('max_length');
    $links = [];
    foreach (['value', 'summary'] as $property) {
      if (!$storageDefinition->getPropertyDefinition($property)) {
        continue;
      }
      $result = $this->convertText((string) $item->get($property)->getValue(), $langcode, $options);
      if (!$result['links']) {
        continue;
      }
      $tooLong = $property === 'value' && $maxLength > 0 && mb_strlen($result['text']) > $maxLength;
      if ($update && !$tooLong) {
        $item->set($property, $result['text']);
      }
      foreach ($result['links'] as $link) {
        $links[] = $link + ['too_long' => $tooLong];
      }
    }
    return $links;
  }

  /**
   * Returns the local URLs configured in the Pathologic filter of a format.
   *
   * Pathologic treats these URLs as this site, so links to them are internal
   * links, too.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return string[]
   *   The local URLs, or an empty array if the format doesn't use Pathologic.
   */
  protected function getPathologicLocalUrls(string $formatId): array {
    if (isset($this->pathologicLocalUrls[$formatId])) {
      return $this->pathologicLocalUrls[$formatId];
    }
    $localUrls = [];
    if ($this->moduleHandler->moduleExists('pathologic')) {
      /** @var \Drupal\filter\FilterFormatInterface|null $format */
      $format = $this->entityTypeManager->getStorage('filter_format')->load($formatId);
      if ($format && $format->filters()->has('filter_pathologic') && $format->filters('filter_pathologic')->status) {
        $settings = $format->filters('filter_pathologic')->settings;
        $localPaths = ($settings['settings_source'] ?? 'global') === 'local'
          ? ($settings['local_settings']['local_paths'] ?? '')
          : $this->configFactory->get('pathologic.settings')->get('local_paths');
        $localUrls = array_values(array_filter(array_map('trim', explode("\n", (string) $localPaths)), 'strlen'));
      }
    }
    return $this->pathologicLocalUrls[$formatId] = $localUrls;
  }

  /**
   * Loads the pending revision of an entity, if there is one.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The default revision of the entity.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|null
   *   The latest revision, if it is newer than the default revision.
   */
  protected function loadPendingRevision(ContentEntityInterface $entity): ?ContentEntityInterface {
    if (!$entity->getEntityType()->isRevisionable() || $entity->isNew()) {
      return NULL;
    }
    $storage = $this->entityTypeManager->getStorage($entity->getEntityTypeId());
    if (!$storage instanceof RevisionableStorageInterface) {
      return NULL;
    }
    $latestRevisionId = $storage->getLatestRevisionId($entity->id());
    if ($latestRevisionId === NULL || (string) $latestRevisionId === (string) $entity->getRevisionId()) {
      return NULL;
    }
    $revision = $storage->loadRevision($latestRevisionId);
    return $revision instanceof ContentEntityInterface ? $revision : NULL;
  }

  /**
   * Checks whether an entity is a non-reusable (inline) content block.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   *
   * @return bool
   *   TRUE for a content block that is not reusable, e.g. an inline block of
   *   Layout Builder.
   */
  protected function isInlineBlock(ContentEntityInterface $entity): bool {
    return $entity->getEntityTypeId() === 'block_content'
      && $entity->hasField('reusable')
      && !$entity->get('reusable')->value;
  }

  /**
   * Checks whether pending revisions are converted, too.
   *
   * @param array $options
   *   The options, see the interface documentation.
   *
   * @return bool
   *   TRUE if the option is set and Content Moderation is installed.
   */
  protected function convertsPendingRevisions(array $options): bool {
    return !empty($options['pending_revisions']) && $this->moduleHandler->moduleExists('content_moderation');
  }

  /**
   * {@inheritdoc}
   */
  public function getEntityIds(string $entityTypeId, array $bundles = [], int|string|null $lastId = NULL, int $limit = 50): array {
    $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
    $idKey = $entityType->getKey('id');
    $query = $this->entityTypeManager->getStorage($entityTypeId)->getQuery()
      ->accessCheck(FALSE)
      ->sort($idKey)
      ->range(0, $limit);
    if ($lastId !== NULL) {
      $query->condition($idKey, $lastId, '>');
    }
    if ($bundles && $bundleKey = $entityType->getKey('bundle')) {
      $query->condition($bundleKey, $bundles, 'IN');
    }
    if ($entityTypeId === 'block_content' && isset($this->entityFieldManager->getBaseFieldDefinitions($entityTypeId)['reusable'])) {
      // Skip inline blocks, see ::isInlineBlock().
      $query->condition('reusable', TRUE);
    }
    return array_values($query->execute());
  }

  /**
   * {@inheritdoc}
   */
  public function getTextFields(): array {
    $fields = [];
    foreach (static::FIELD_TYPES as $fieldType) {
      foreach ($this->entityFieldManager->getFieldMapByFieldType($fieldType) as $entityTypeId => $fieldMap) {
        foreach ($fieldMap as $fieldName => $info) {
          $fields[$entityTypeId][$fieldName] = array_values($info['bundles']);
        }
      }
    }
    ksort($fields);
    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldBundles(string $entityTypeId, array $fieldNames): array {
    $textFields = $this->getTextFields()[$entityTypeId] ?? [];
    $bundles = [];
    foreach ($fieldNames as $fieldName) {
      $bundles = array_merge($bundles, $textFields[$fieldName] ?? []);
    }
    $bundles = array_values(array_unique($bundles));
    sort($bundles);
    return $bundles;
  }

  /**
   * {@inheritdoc}
   */
  public function getTextFormats(): array {
    $formats = [];
    /** @var \Drupal\filter\FilterFormatInterface $format */
    foreach ($this->entityTypeManager->getStorage('filter_format')->loadMultiple() as $format) {
      if ($format->status()) {
        $formats[$format->id()] = $format->label();
      }
    }
    return $formats;
  }

  /**
   * {@inheritdoc}
   */
  public function getLinkitFormats(): array {
    $formats = [];
    /** @var \Drupal\filter\FilterFormatInterface $format */
    foreach ($this->entityTypeManager->getStorage('filter_format')->loadMultiple() as $format) {
      if ($format->status() && $format->filters()->has('linkit') && $format->filters('linkit')->status) {
        $formats[$format->id()] = $format->label();
      }
    }
    return $formats;
  }

  /**
   * {@inheritdoc}
   */
  public function getIntegrations(): array {
    $integrations = [
      'path_alias' => [
        'label' => (string) $this->t('Path alias'),
        'description' => (string) $this->t('Links to URL aliases are converted.'),
      ],
      'file' => [
        'label' => (string) $this->t('File'),
        'description' => (string) $this->t('Links to public and private managed files are converted.'),
      ],
      'redirect' => [
        'label' => (string) $this->t('Redirect'),
        'description' => (string) $this->t('Optionally, links to the source path of a redirect are converted into links to the redirect target.'),
      ],
      'content_moderation' => [
        'label' => (string) $this->t('Content Moderation'),
        'description' => (string) $this->t('Optionally, pending revisions (drafts) are converted, too. Otherwise content with a pending revision is skipped.'),
      ],
      'pathologic' => [
        'label' => (string) $this->t('Pathologic'),
        'description' => (string) $this->t('URLs that the Pathologic filter of a text format considers local are treated as links to this site.'),
      ],
    ];
    foreach ($integrations as $module => &$integration) {
      $integration['installed'] = $this->moduleHandler->moduleExists($module);
    }
    return $integrations;
  }

}
