<?php

declare(strict_types=1);

namespace Drupal\linkit_convert\Form;

use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\Core\Url;
use Drupal\linkit_convert\ConvertLinksBatch;
use Drupal\linkit_convert\LinkConverterInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form to preview and convert plain internal links to Linkit links.
 */
class ConvertLinksForm extends FormBase {

  use IntegrationsTrait;

  /**
   * Constructs a ConvertLinksForm object.
   *
   * @param \Drupal\linkit_convert\LinkConverterInterface $linkConverter
   *   The link converter.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundleInfo
   *   The bundle info service.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\TempStore\PrivateTempStoreFactory $tempStoreFactory
   *   The private tempstore factory.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   */
  public function __construct(
    protected LinkConverterInterface $linkConverter,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityTypeBundleInfoInterface $bundleInfo,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected ModuleHandlerInterface $moduleHandler,
    protected PrivateTempStoreFactory $tempStoreFactory,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('linkit_convert.link_converter'),
      $container->get('entity_type.manager'),
      $container->get('entity_type.bundle.info'),
      $container->get('entity_field.manager'),
      $container->get('module_handler'),
      $container->get('tempstore.private'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'linkit_convert_convert_links';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['description'] = [
      '#markup' => '<p>' . $this->t('Converts plain internal links in formatted text fields, for example <code>&lt;a href="/node/123"&gt;</code>, absolute links to this site or links to URL aliases, into Linkit links. Converted links keep their URL and get the <code>data-entity-*</code> attributes, so the Linkit filter renders them with the current URL alias and, if enabled, a title. Links with the <code>@attribute</code> attribute, links that already are Linkit links and links that cannot be resolved to an entity are not changed. Changed entities are saved as a new revision where supported. Run a preview first to see which links will be converted.', ['@attribute' => LinkConverterInterface::IGNORE_ATTRIBUTE]) . '</p>',
    ];

    $textFields = $this->linkConverter->getTextFields();
    if (!$textFields) {
      $form['no_fields'] = [
        '#markup' => '<p>' . $this->t('There are no formatted text fields.') . '</p>',
      ];
      return $form;
    }

    $settings = $this->getSettings();
    $config = $this->config('linkit_convert.settings');
    $options = ($settings['options'] ?? []) + [
      'ignore_selector' => (string) $config->get('ignore_selector'),
      'local_urls' => $config->get('local_urls') ?? [],
      'redirects' => (bool) $config->get('redirects'),
      'update_changed' => FALSE,
      'include_drafts' => FALSE,
    ];

    $form['entity_types'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Content'),
      '#description' => $this->t('Select the entity types to convert. Optionally limit the conversion to some bundles and fields; if none are selected, all of them are converted. Only entity types and bundles with formatted text fields are listed.') . ' ' . $this->t('Non-reusable (inline) content blocks, e.g. the ones of Layout Builder, are not converted here, because Layout Builder shows the block revision stored in the layout. If "Convert links when content is saved" is enabled in the settings, they are converted when they are edited in the layout.'),
      '#tree' => TRUE,
    ];
    foreach ($textFields as $entityTypeId => $fields) {
      $entityType = $this->entityTypeManager->getDefinition($entityTypeId, FALSE);
      if (!$entityType) {
        continue;
      }
      $selected = $settings['entity_types'][$entityTypeId] ?? NULL;
      $form['entity_types'][$entityTypeId]['enabled'] = [
        '#type' => 'checkbox',
        '#title' => $entityType->getLabel(),
        '#default_value' => $selected !== NULL,
      ];
      $states = [
        'visible' => [
          ':input[name="entity_types[' . $entityTypeId . '][enabled]"]' => ['checked' => TRUE],
        ],
      ];

      $bundleOptions = [];
      $bundleInfo = $this->bundleInfo->getBundleInfo($entityTypeId);
      foreach ($this->linkConverter->getFieldBundles($entityTypeId, array_keys($fields)) as $bundle) {
        $bundleOptions[$bundle] = $bundleInfo[$bundle]['label'] ?? $bundle;
      }
      if ($entityType->hasKey('bundle') && count($bundleOptions) > 1) {
        $form['entity_types'][$entityTypeId]['bundles'] = [
          '#type' => 'checkboxes',
          '#title' => $this->t('@type: bundles', ['@type' => $entityType->getLabel()]),
          '#description' => $this->t('Leave empty to convert all bundles.'),
          '#options' => $bundleOptions,
          '#default_value' => array_intersect($selected['bundles'] ?? [], array_keys($bundleOptions)),
          '#states' => $states,
        ];
      }

      $fieldOptions = [];
      $storageDefinitions = $this->entityFieldManager->getFieldStorageDefinitions($entityTypeId);
      foreach (array_keys($fields) as $fieldName) {
        $label = isset($storageDefinitions[$fieldName]) ? (string) $storageDefinitions[$fieldName]->getLabel() : '';
        $fieldOptions[$fieldName] = $label !== '' && $label !== $fieldName
          ? $this->t('@label (@name)', ['@label' => $label, '@name' => $fieldName])
          : $fieldName;
      }
      if (count($fieldOptions) > 1) {
        $form['entity_types'][$entityTypeId]['fields'] = [
          '#type' => 'checkboxes',
          '#title' => $this->t('@type: fields', ['@type' => $entityType->getLabel()]),
          '#description' => $this->t('Leave empty to convert all fields.'),
          '#options' => $fieldOptions,
          '#default_value' => array_intersect($selected['fields'] ?? [], array_keys($fieldOptions)),
          '#states' => $states,
        ];
      }
    }

    $linkitFormats = $this->linkConverter->getLinkitFormats();
    $formatOptions = [];
    foreach ($this->linkConverter->getTextFormats() as $formatId => $label) {
      $formatOptions[$formatId] = isset($linkitFormats[$formatId])
        ? $this->t('@format (Linkit filter enabled)', ['@format' => $label])
        : $label;
    }
    $form['formats'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Text formats'),
      '#description' => $this->t('By default, the text formats with the "Linkit URL converter" filter enabled. The Linkit filter renders converted links with the current URL alias and, if enabled, the title of the linked content. In other text formats, converted links keep working, but are rendered as they are.'),
      '#options' => $formatOptions,
      '#default_value' => array_values(array_intersect($settings['formats'] ?? array_keys($linkitFormats), array_keys($formatOptions))),
    ];

    $form['options'] = [
      '#type' => 'details',
      '#title' => $this->t('Options'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];
    $form['options']['update_changed'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Update the "changed" date'),
      '#description' => $this->t('By default, converted content is saved as a new revision without updating its last changed date.'),
      '#default_value' => $options['update_changed'],
    ];
    if ($this->moduleHandler->moduleExists('content_moderation')) {
      $form['options']['include_drafts'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Include drafts'),
        '#description' => $this->t('Also converts the latest draft (pending revision) and saves it as a new draft. Otherwise content with a draft is skipped, because saving its published revision would replace the draft as the latest revision.'),
        '#default_value' => $options['include_drafts'],
      ];
    }
    if ($this->moduleHandler->moduleExists('redirect')) {
      $form['options']['redirects'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Follow redirects'),
        '#description' => $this->t('Links to the source path of a redirect are converted into links to the redirect target.'),
        '#default_value' => $options['redirects'],
      ];
    }
    $form['options']['ignore_selector'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Ignore links matching this CSS selector'),
      '#description' => $this->t('Optional. Links matching this CSS selector (e.g. <code>.no-linkit, [target="_blank"], .external a</code>) are not converted.'),
      '#default_value' => $options['ignore_selector'],
    ];
    $form['options']['local_urls'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Additional URLs of this site'),
      '#description' => $this->t('Optional, one per line: host names (e.g. <code>www.example.com</code>), base URLs (e.g. <code>https://old.example.com/drupal/</code>) or base paths (e.g. <code>/drupal/</code>). Absolute links to these URLs are converted, too. The URL of the current request (@url) is always included. If the Pathologic filter is enabled in a text format, its local paths are included for that format, too.', ['@url' => $this->getRequest()->getSchemeAndHttpHost() . $this->getRequest()->getBasePath()]),
      '#default_value' => implode("\n", $options['local_urls']),
      '#rows' => 3,
    ];

    $form['integrations'] = $this->buildIntegrations($this->linkConverter->getIntegrations());

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['preview'] = [
      '#type' => 'submit',
      '#value' => $this->t('Preview'),
      '#button_type' => 'primary',
      '#submit' => ['::submitPreview'],
    ];
    $form['actions']['convert'] = [
      '#type' => 'submit',
      '#value' => $this->t('Convert links'),
      '#submit' => ['::submitConvert'],
    ];

    $form['report'] = $this->buildReport();
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    if (!$this->getSelectedEntityTypes($form_state)) {
      $form_state->setErrorByName('entity_types', $this->t('Select at least one entity type.'));
    }
    if (!$this->getSelectedFormats($form_state)) {
      $form_state->setErrorByName('formats', $this->t('Select at least one text format.'));
    }
    $selector = trim((string) $form_state->getValue(['options', 'ignore_selector']));
    if ($selector !== '' && $error = $this->linkConverter->validateSelector($selector)) {
      $form_state->setErrorByName('options][ignore_selector', $this->t('The CSS selector is invalid: @error', ['@error' => $error]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // The buttons have their own submit handlers.
  }

  /**
   * Submit handler: lists the links that would be converted.
   */
  public function submitPreview(array &$form, FormStateInterface $form_state): void {
    $this->setBatch($form_state, TRUE);
  }

  /**
   * Submit handler: converts the links.
   */
  public function submitConvert(array &$form, FormStateInterface $form_state): void {
    $this->setBatch($form_state, FALSE);
  }

  /**
   * Returns the selected entity types with their bundles and fields.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, array{bundles: string[], fields: string[]}>
   *   The selected bundles and fields, keyed by entity type ID. Empty lists
   *   mean all bundles or fields.
   */
  protected function getSelectedEntityTypes(FormStateInterface $form_state): array {
    $selected = [];
    foreach ($form_state->getValue('entity_types') ?? [] as $entityTypeId => $values) {
      if (!empty($values['enabled'])) {
        $selected[$entityTypeId] = [
          'bundles' => array_values(array_filter($values['bundles'] ?? [])),
          'fields' => array_values(array_filter($values['fields'] ?? [])),
        ];
      }
    }
    return $selected;
  }

  /**
   * Returns the selected text formats.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string[]
   *   The text format IDs.
   */
  protected function getSelectedFormats(FormStateInterface $form_state): array {
    return array_values(array_filter($form_state->getValue('formats') ?? []));
  }

  /**
   * Stores the settings and sets the batch.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param bool $dryRun
   *   TRUE to only list the links that would be converted.
   */
  protected function setBatch(FormStateInterface $form_state, bool $dryRun): void {
    $values = $form_state->getValue('options');
    $localUrls = preg_split('/\R/', (string) ($values['local_urls'] ?? ''));
    $settings = [
      'entity_types' => $this->getSelectedEntityTypes($form_state),
      'formats' => $this->getSelectedFormats($form_state),
      'options' => [
        'ignore_selector' => trim((string) ($values['ignore_selector'] ?? '')),
        'local_urls' => array_values(array_filter(array_map('trim', $localUrls), 'strlen')),
        'redirects' => !empty($values['redirects']),
        'update_changed' => !empty($values['update_changed']),
        'include_drafts' => !empty($values['include_drafts']),
      ],
    ];
    // The options of the converter.
    $converterOptions = [
      'ignore_selector' => $settings['options']['ignore_selector'],
      'local_urls' => $settings['options']['local_urls'],
      'redirects' => $settings['options']['redirects'],
      'keep_changed' => !$settings['options']['update_changed'],
      'pending_revisions' => $settings['options']['include_drafts'],
    ];
    $tempStore = $this->tempStoreFactory->get(ConvertLinksBatch::TEMPSTORE_COLLECTION);
    $tempStore->set('settings', $settings);
    $tempStore->delete('report');

    $textFields = $this->linkConverter->getTextFields();
    $batch = (new BatchBuilder())
      ->setTitle($dryRun ? $this->t('Checking links') : $this->t('Converting links'))
      ->setFinishCallback([ConvertLinksBatch::class, 'finished']);
    foreach ($settings['entity_types'] as $entityTypeId => $selection) {
      $fieldNames = array_keys($textFields[$entityTypeId] ?? []);
      if ($selection['fields']) {
        $fieldNames = array_values(array_intersect($fieldNames, $selection['fields']));
      }
      $batch->addOperation([ConvertLinksBatch::class, 'process'], [
        $entityTypeId,
        $selection['bundles'],
        $fieldNames,
        $settings['formats'],
        $converterOptions,
        $dryRun,
      ]);
    }
    batch_set($batch->toArray());
  }

  /**
   * Returns the settings of the last run of the current user.
   *
   * @return array
   *   The settings, or an empty array.
   */
  protected function getSettings(): array {
    return $this->tempStoreFactory->get(ConvertLinksBatch::TEMPSTORE_COLLECTION)->get('settings') ?? [];
  }

  /**
   * Builds the table of the links of the last preview or conversion.
   *
   * @return array
   *   A render array.
   */
  protected function buildReport(): array {
    $report = $this->tempStoreFactory->get(ConvertLinksBatch::TEMPSTORE_COLLECTION)->get('report');
    if (!$report) {
      return [];
    }

    $arguments = [
      '@time' => $this->dateFormatter->format($report['time'], 'short'),
      '@links' => $report['links'],
      '@entities' => $report['entities'],
      '@skipped' => $report['skipped'],
    ];
    $build = [
      '#type' => 'details',
      '#open' => TRUE,
      '#attributes' => ['class' => ['linkit-convert-report']],
      '#title' => $report['dry_run'] ? $this->t('Preview (@time)', $arguments) : $this->t('Last conversion (@time)', $arguments),
    ];
    $build['summary'] = [
      '#markup' => '<p>' . ($report['dry_run']
        ? $this->t('Links to convert: @links. Entities affected: @entities. Links skipped: @skipped.', $arguments)
        : $this->t('Links converted: @links. Entities saved: @entities. Links skipped: @skipped.', $arguments)) . '</p>',
    ];

    $rows = [];
    foreach ($report['rows'] as $row) {
      [$targetType, $targetId] = explode(':', $row['target'], 2);
      $link = $row['href'];
      if (!empty($row['new_href'])) {
        $link = $this->t('@href → @new_href (redirect)', ['@href' => $row['href'], '@new_href' => $row['new_href']]);
      }
      $status = match ($row['status']) {
        LinkConverterInterface::STATUS_CONVERT => $report['dry_run'] ? $this->t('Will be converted') : $this->t('Converted'),
        LinkConverterInterface::STATUS_SKIPPED_TOO_LONG => $this->t('Skipped: exceeds the maximum length of the field'),
        LinkConverterInterface::STATUS_FAILED => $this->t('Failed: the entity could not be saved'),
        default => $this->t('Skipped: newer pending revision'),
      };
      if (($row['revision'] ?? 'default') === 'pending') {
        $status = $this->t('@status (pending revision)', ['@status' => $status]);
      }
      $rows[] = [
        $this->entityLink($row['entity_type'], $row['entity_id'], $row['label']),
        $row['langcode'],
        $row['field'],
        $link,
        $this->entityLink($targetType, $targetId, $row['target_label']),
        $status,
      ];
    }
    $build['table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Content'),
        $this->t('Language'),
        $this->t('Field'),
        $this->t('Link'),
        $this->t('Target'),
        $this->t('Status'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No links found.'),
    ];
    if ($report['links'] + $report['skipped'] > count($report['rows'])) {
      $build['truncated'] = [
        '#markup' => '<p>' . $this->t('Only the first @limit links are listed. Use "drush linkit:convert-links --dry-run" for the full list.', ['@limit' => count($report['rows'])]) . '</p>',
      ];
    }
    return $build;
  }

  /**
   * Returns a link to the canonical page of an entity, or its label.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param int|string $id
   *   The entity ID.
   * @param string $label
   *   The entity label.
   *
   * @return \Drupal\Core\Link|string
   *   The link, or the label and ID if the entity has no canonical page.
   */
  protected function entityLink(string $entityTypeId, int|string $id, string $label): Link|string {
    $text = $this->t('@label (@type @id)', ['@label' => $label, '@type' => $entityTypeId, '@id' => $id]);
    $entityType = $this->entityTypeManager->getDefinition($entityTypeId, FALSE);
    if ($entityType && $entityType->hasLinkTemplate('canonical')) {
      return Link::fromTextAndUrl($text, Url::fromRoute('entity.' . $entityTypeId . '.canonical', [$entityTypeId => $id]));
    }
    return (string) $text;
  }

}
