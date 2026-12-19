<?php

namespace Drupal\searchstax\Hook;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Messenger\MessengerTrait;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api_attachments\Plugin\search_api\processor\FilesExtractor;
use Drupal\search_api_attachments\Utility as AttachmentsUtility;

/**
 * Adds a status message to the index overview about any unindexed attachments.
 */
class UnindexedAttachmentsInfo {

  use MessengerTrait;
  use StringTranslationTrait;

  /**
   * The queue factory.
   */
  protected QueueFactory $queueFactory;

  /**
   * The module handler.
   */
  protected ModuleHandlerInterface $moduleHandler;

  public function __construct(
    QueueFactory $queue_factory,
    ModuleHandlerInterface $module_handler,
    MessengerInterface $messenger,
    TranslationInterface $string_translation
  ) {
    $this->queueFactory = $queue_factory;
    $this->moduleHandler = $module_handler;
    $this->messenger = $messenger;
    $this->stringTranslation = $string_translation;
  }

  /**
   * Implements hook_form_FORM_ID_alter() for form "search_api_index_status".
   */
  #[Hook('form_search_api_index_status_alter')]
  public function alterIndexStatusForm(&$form, FormStateInterface $form_state, string $form_id): void {
    // No point in continuing if the Attachments module is not installed.
    if (!$this->moduleHandler->moduleExists('search_api_attachments')) {
      return;
    }

    // Retrieve the search index from the form object and bail if that fails, or
    // if the index does not have any attachment fields.
    $index = $form['#index'] ?? NULL;
    if (
      !($index instanceof IndexInterface)
      || !static::indexHasAttachmentField($index)
    ) {
      return;
    }

    try {
      $num_items = $this->queueFactory->get('search_api_attachments')
        ->numberOfItems();
      if ($num_items > 0) {
        $message = $this->formatPlural(
          $num_items,
          '1 file attachment on this site is still queued for text extraction. Search results might be incomplete for any words contained in this file attachment until it is processed, for instance, by running cron.',
          '@count file attachments on this site are still queued for text extraction. Search results might be incomplete for any words contained in these file attachments until they are processed, for instance, by running cron.',
        );
        $this->messenger()->addWarning($message);
      }
    }
    catch (\Exception $ignored) {
      // To be extra safe to not disable the whole index View tab due to an
      // uncaught exception, catch everything here.
    }
  }

  /**
   * Determines if the given search index contains attachments fields.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The search index.
   *
   * @return bool
   *   TRUE if the index contains any fields provided by the "File attachments"
   *   processor, FALSE otherwise.
   */
  protected static function indexHasAttachmentField(IndexInterface $index): bool {
    if (!$index->isValidProcessor('file_attachments')) {
      return FALSE;
    }
    if (defined(FilesExtractor::class . '::SAA_PREFIX')) {
      $prefix = FilesExtractor::SAA_PREFIX;
    }
    else {
      $prefix = AttachmentsUtility::SAA_PREFIX;
    }
    $prefix_len = strlen($prefix);
    foreach ($index->getFields() as $field) {
      if (
        $field->getDatasourceId() === NULL
        && substr($field->getPropertyPath(), 0, $prefix_len) === $prefix
      ) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
