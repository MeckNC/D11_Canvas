<?php

namespace Drupal\ai_tmgmt\Plugin\tmgmt\Translator;

use Drupal\ai_translate\TranslationException;
use Drupal\Component\Utility\Html;
use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\Utility\TextChunkerInterface;
use Drupal\ai\Utility\TokenizerInterface;
use Drupal\ai_tmgmt\AiTranslatorUi;
use Drupal\ai_tmgmt\Plugin\QueueWorker\AiTranslatorWorker;
use Drupal\tmgmt\Attribute\TranslatorPlugin;
use Drupal\tmgmt\ContinuousTranslatorInterface;
use Drupal\tmgmt\Data;
use Drupal\tmgmt\Entity\JobItem;
use Drupal\tmgmt\JobInterface;
use Drupal\tmgmt\JobItemInterface;
use Drupal\tmgmt\TMGMTException;
use Drupal\tmgmt\Translator\AvailableResult;
use Drupal\tmgmt\TranslatorInterface;
use Drupal\tmgmt\TranslatorPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * AI translator plugin.
 *
 * @internal
 *
 * @TranslatorPlugin(
 *   id = "ai",
 *   label = @Translation("AI"),
 *   description = @Translation("AI Translator service."),
 *   ui = "Drupal\ai_tmgmt\AiTranslatorUi",
 *   logo = "icons/ai-module-logo.jpg",
 * )
 */
#[TranslatorPlugin(
  id: 'ai',
  label: new TranslatableMarkup('AI'),
  description: new TranslatableMarkup('AI Translator service.'),
  ui: AiTranslatorUi::class,
  logo: 'icons/ai-module-logo.jpg',
)]
class AiTranslator extends TranslatorPluginBase implements ContainerFactoryPluginInterface, ContinuousTranslatorInterface {

  /**
   * If the process is being run via cron or not.
   *
   * @var bool|null
   */
  protected ?bool $isCron = NULL;

  /**
   * Seconds a queue item stays claimed while the batch processes it.
   */
  const BATCH_LEASE_TIME = 3600;

  /**
   * Constructs the AI Translator.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param array $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\tmgmt\Data $dataHelper
   *   Data helper service.
   * @param \Drupal\ai\Utility\TokenizerInterface $tokenizer
   *   The tokenizer.
   * @param \Drupal\ai\Utility\TextChunkerInterface $textChunker
   *   The text chunker.
   * @param \Drupal\Core\Queue\QueueInterface $queue
   *   The queue object.
   * @param \Drupal\ai_tmgmt\Plugin\QueueWorker\AiTranslatorWorker $queueWorker
   *   The queue worker.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    protected LanguageManagerInterface $languageManager,
    protected Data $dataHelper,
    protected TokenizerInterface $tokenizer,
    protected TextChunkerInterface $textChunker,
    protected QueueInterface $queue,
    protected AiTranslatorWorker $queueWorker,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('language_manager'),
      $container->get('tmgmt.data'),
      $container->get('ai.tokenizer'),
      $container->get('ai.text_chunker'),
      $container->get('queue')->get('ai_translator_worker', TRUE),
      $container->get('plugin.manager.queue_worker')->createInstance('ai_translator_worker'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function checkAvailable(TranslatorInterface $translator): AvailableResult {
    $settings = $translator->getSettings();
    $modelSelectionType = $settings['model_selection_type'] ?? NULL;
    $chatModel = $settings['chat_model'] ?? NULL;
    switch ($modelSelectionType) {
      case 'ai_translate':
        return AvailableResult::yes();

      case 'ai_tmgmt':
        if (\is_string($chatModel) && '' !== $chatModel) {
          return AvailableResult::yes();
        }
        break;
    }

    return AvailableResult::no($this->t('@translator is not available. Make sure it is properly <a href=:configured>configured</a>.', [
      '@translator' => $translator->label(),
      ':configured' => $translator->toUrl()->toString(),
    ]));
  }

  /**
   * {@inheritdoc}
   */
  public function requestTranslation(JobInterface $job): void {
    $this->requestJobItemsTranslation($job->getItems());
    if (!$job->isRejected()) {
      $job->submitted('The translation job has been submitted.');
    }
  }

  /**
   * Split HTML into smaller chunks.
   *
   * @param array|string $text
   *   The text.
   * @param int $maxChunkTokens
   *   The maximum number of tokens.
   *
   * @return array
   *   The chunks of html.
   */
  public function htmlSplitter(array|string $text, int $maxChunkTokens): array {
    // An explicit <body> stops libxml moving leading <style>, <script> etc.
    // into <head>. Use the innermost <body> in case $text is a full document.
    $doc = Html::load(\is_array($text) ? \implode('', $text) : $text);
    $bodies = $doc->getElementsByTagName('body');
    $body = $bodies->item($bodies->length - 1);
    if ($body === NULL) {
      return [];
    }

    $currentSegment = "";
    $currentTokens = 0;
    $segments = [];

    foreach ($body->childNodes as $node) {
      $nodeHTML = $doc->saveHTML($node);
      $tokens = $this->tokenizer->countTokens($nodeHTML);

      if ($currentTokens + $tokens > $maxChunkTokens) {
        $segments[] = $currentSegment;
        $currentSegment = "";
        $currentTokens = 0;
      }

      $currentTokens += $tokens;
      $currentSegment .= $nodeHTML;
    }

    if (!empty($currentSegment)) {
      $segments[] = $currentSegment;
    }
    return $segments;
  }

  /**
   * Get all text nodes.
   *
   * @param mixed $node
   *   The DOM Node.
   *
   * @return array
   *   The text nodes.
   */
  protected function getAllTextNodes(mixed $node): array {
    $textNodes = [];
    if ($node->nodeType == \XML_TEXT_NODE) {
      $textNodes[] = $node;
    }
    elseif ($node->nodeType == \XML_ELEMENT_NODE) {
      foreach ($node->childNodes as $child) {
        $textNodes = \array_merge($textNodes, $this->getAllTextNodes($child));
      }
    }
    return $textNodes;
  }

  /**
   * Check if a string contains HTML.
   *
   * @param string $string
   *   The string to check.
   *
   * @return bool
   *   If the given string contains HTML.
   */
  protected function isHtml(string $string): bool {
    return \preg_match('/<(\/?[a-z][^<>]*|!--.*?--)>/is', $string) === 1;
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedRemoteLanguages(TranslatorInterface $translator): array {
    $languages = [];
    $site_languages = $this->languageManager->getLanguages();
    foreach ($site_languages as $langcode => $language) {
      $languages[$langcode] = $language->getName();
    }
    return $languages;
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedTargetLanguages(TranslatorInterface $translator, $source_language): array {
    $languages = $this->getSupportedRemoteLanguages($translator);
    // There are no language pairs, any supported language can be translated
    // into the others. If the source language is part of the languages,
    // then return them all, just remove the source language.
    if (\array_key_exists($source_language, $languages)) {
      unset($languages[$source_language]);
      return $languages;
    }
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function hasCheckoutSettings(JobInterface $job): bool {
    return FALSE;
  }

  /**
   * Local method to do request to AI service.
   *
   * @param \Drupal\tmgmt\TranslatorInterface $translator
   *   The translator entity to get the settings from.
   * @param string $action
   *   Action to be performed [translate, languages, detect].
   * @param array $request_query
   *   (Optional) Additional query params to be passed into the request.
   * @param array $options
   *   (Optional) Additional options that will be passed into the HTTP Request.
   *
   * @return string
   *   Translated string.
   */
  protected static function doRequest(
    TranslatorInterface $translator,
    string $action,
    array $request_query = [],
    array $options = [],
  ): string {
    if (!\in_array($action, ['translate', 'languages'], TRUE)) {
      throw new TMGMTException('Invalid action requested: @action', ['@action' => $action]);
    }

    $chunk = $request_query['text'];
    // An empty chunk must not be translated. A string of control characters is
    // considered empty.
    if (empty($chunk) || !preg_match('/[^\s[:cntrl:]]/', $chunk)) {
      return $chunk;
    }

    $settings = $translator->getSettings();
    $model_selection_type = $settings['model_selection_type'] ?? 'ai_tmgmt';
    switch ($model_selection_type) {
      case 'ai_translate':
        // Use AI Translate module's per-language prompts only when the module
        // exists and is configured.
        if (!\Drupal::moduleHandler()->moduleExists('ai_translate')) {
          throw new TMGMTException('AI Translate module is not available. Please enable the ai_translate module.');
        }

        $ai_translate_config = \Drupal::configFactory()->get('ai_translate.settings');
        if (empty($ai_translate_config->get('prompt'))) {
          throw new TMGMTException('AI Translate module is not configured. Please configure translation prompts at /admin/config/ai/translate.');
        }

        $lang_to = \Drupal::languageManager()->getLanguage($request_query['target']);
        $lang_from = $request_query['source'] ? \Drupal::languageManager()->getLanguage($request_query['source']) : NULL;
        $translationContext = ['lang_to' => $lang_to->getId()];

        // Entity context is optional: config and locale sources have none.
        $entity_type_manager = \Drupal::entityTypeManager();
        $item_type = (string) ($request_query['item_type'] ?? '');
        $entity = $entity_type_manager->hasDefinition($item_type)
          ? $entity_type_manager->getStorage($item_type)->load($request_query['item_id'])
          : NULL;
        if ($entity instanceof ContentEntityInterface) {
          [$field_name] = explode(']', $request_query['key']);
          $translationContext += [
            'entity_type_id' => $entity->getEntityTypeId(),
            'bundle' => $entity->bundle(),
            'entity_id' => $entity->id(),
            'field_name' => $field_name,
            'field_type' => $entity->getFieldDefinition($field_name)?->getType(),
          ];
        }

        try {
          return \Drupal::service('ai_translate.text_translator')
            ->translateContent(
              $chunk,
              $lang_to,
              $lang_from,
              $translationContext
            );
        }
        catch (TranslationException $e) {
          // TMGMTException cannot carry a previous exception, so log it here.
          Error::logException(\Drupal::logger('ai_tmgmt'), $e);
          throw new TMGMTException($e->getMessage());
        }

      case 'ai_tmgmt':
      default:
        // Use basic chat-based translation with a custom prompt. This option
        // works without the AI Translate module but does not have per-language
        // prompts or potentially more complex context-specific prompts.
        $site_languages = \Drupal::languageManager()->getLanguages();
        $prompt = $settings['advanced']['prompt'] ?? 'Translate from %source% into %target% language';

        // Replace the source and target language in the prompt.
        $system_prompt = str_replace(
          ['%source%', '%target%', '%source_code%', '%target_code%'],
          [
            $site_languages[$request_query['source']]->getName(),
            $site_languages[$request_query['target']]->getName(),
            $request_query['source'],
            $request_query['target'],
          ],
          $prompt,
        );

        /** @var \Drupal\ai\AiProviderPluginManager $provider_manager */
        $provider_manager = \Drupal::service('ai.provider');
        /** @var \Drupal\ai\OperationType\Chat\ChatInterface $provider */
        $provider = $provider_manager->loadProviderFromSimpleOption($settings['chat_model']);
        $model_id = $provider_manager->getModelNameFromSimpleOption($settings['chat_model']);
        $messages = new ChatInput([
          new ChatMessage('system', $system_prompt),
          new ChatMessage('user', $chunk),
        ]);
        return $provider->chat($messages, $model_id, ['ai_tmgmt'])->getNormalized()->getText();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function requestJobItemsTranslation(array $job_items) {
    /** @var \Drupal\tmgmt\Entity\Job $job */
    $job = \reset($job_items)->getJob();
    $settings = $job->getTranslator()->getSettings();
    $this->tokenizer->setModel($settings['tokenizer_model']);
    $this->textChunker->setModel($settings['tokenizer_model']);
    $maxChunkTokens = (int) ($settings['advanced']['max_tokens'] ?? 1024);
    $rateLimitDelay = (int) ($settings['advanced']['rate_limit_delay'] ?? 300);
    $maxAttempts = (int) ($settings['advanced']['max_attempts'] ?? 3);
    $queue_item_ids = [];
    foreach ($job_items as $job_item) {
      if ($job->isContinuous()) {
        $job_item->active();
      }
      // Pull the source data array through the job and flatten it.
      $data = $this->dataHelper->filterTranslatable($job_item->getData());

      $fields = [];
      $keys_sequence = [];
      $translation = [];

      // Build AI query param and preserve initial array keys.
      foreach ($data as $key => $value) {
        // Split the long text into chunks.
        if ($this->isHtml($value['#text'])) {
          $chunks = $this->htmlSplitter($value['#text'], $maxChunkTokens);
        }
        else {
          $chunks = $this->textChunker->chunkText($value['#text'], $maxChunkTokens, 0);
        }
        $fields[$key] = $chunks;
        $keys_sequence[] = $key;
      }

      // Drop chunk results left over from an earlier request.
      static::chunkStore($job_item->id())->deleteAll();

      // Queue items to be processed.
      foreach ($fields as $key => $chunks) {
        $chunks = array_values(array_filter($chunks, fn ($chunk) => \trim($chunk) !== ''));
        foreach ($chunks as $chunk_index => $chunk) {
          $item = [
            'job_item_id' => $job_item->id(),
            'translation' => $translation,
            'key' => $key,
            'keys_sequence' => $keys_sequence,
            'chunk' => $chunk,
            'chunk_index' => $chunk_index,
            'chunk_count' => count($chunks),
            'rate_limit_delay' => $rateLimitDelay,
            'max_attempts' => $maxAttempts,
            'attempts' => 0,
          ];
          $queue_item_ids[] = $this->queue->createItem($item);
        }
      }
    }

    // Process the queue if we are not in CLI mode. CLI mode queue should be
    // processed via cron.
    if ($queue_item_ids && !$job->isContinuous()) {

      // Now initiate processing the queue. In this manner, if there are any
      // failures, or the user abandons the batch UI, the cron queue and pick
      // up jobs once they are released.
      $this->processQueue($queue_item_ids);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function abortTranslation(JobInterface $job) {
    $job_item_ids = array_keys($job->getItems());
    $this->deleteQueuedItems($job_item_ids);
    foreach ($job_item_ids as $job_item_id) {
      static::chunkStore($job_item_id)->deleteAll();
    }
    return parent::abortTranslation($job);
  }

  /**
   * Deletes the unclaimed queue items of the given job items.
   *
   * @param array $job_item_ids
   *   The job item IDs.
   */
  protected function deleteQueuedItems(array $job_item_ids): void {
    $job_item_ids = array_map('strval', $job_item_ids);
    $other_items = [];
    try {
      while ($item = $this->queue->claimItem(60)) {
        if (in_array((string) ($item->data['job_item_id'] ?? ''), $job_item_ids, TRUE)) {
          $this->queue->deleteItem($item);
          continue;
        }
        $other_items[] = $item;
      }
    }
    finally {
      foreach ($other_items as $other_item) {
        $this->queue->releaseItem($other_item);
      }
    }
  }

  /**
   * Process the given queue items in a batch.
   *
   * @param array $queue_item_ids
   *   The IDs of the queue items created by the current request.
   */
  protected function processQueue(array $queue_item_ids): void {
    $batch_builder = new BatchBuilder();
    $batch_builder->setTitle($this->t('Translating job items'));
    $batch_builder->setFinishCallback([static::class, 'batchFinished']);
    $request_callable = [static::class, 'batchRequestTranslation'];

    // Claim only the items we just added to the queue and process them in
    // batch. Items of other jobs are released again for cron to pick up.
    // Build arguments explicitly so adding new fields to the data payload never
    // shifts the positional argument mapping for batchRequestTranslation().
    $queue_item_ids = array_map('strval', $queue_item_ids);
    $other_items = [];
    try {
      while ($item = $this->queue->claimItem(static::BATCH_LEASE_TIME)) {
        if (!in_array((string) $item->item_id, $queue_item_ids, TRUE)) {
          $other_items[] = $item;
          continue;
        }
        $batch_builder->addOperation($request_callable, [
          $item->data['job_item_id'],
          $item->data['translation'],
          $item->data['key'],
          $item->data['keys_sequence'],
          $item->data['chunk'],
          $item,
          $item->data['chunk_index'],
          $item->data['chunk_count'],
        ]);
      }
    }
    finally {
      foreach ($other_items as $other_item) {
        $this->queue->releaseItem($other_item);
      }
    }

    // Start the batch.
    batch_set($batch_builder->toArray());
  }

  /**
   * Batch 'operation' callback for requesting translation.
   *
   * We pass more parameters than needed in case other implementations want to
   * use that context. The queue worker provided by this module, for example,
   * needs more context.
   *
   * @param string $job_item_id
   *   The tmgmt job item ID.
   * @param array $translation
   *   The translations array.
   * @param string $key
   *   The data key.
   * @param array $keys_sequence
   *   Array of field name keys.
   * @param string $chunk
   *   The text to be translated.
   * @param object|null $queue_item
   *   The queue item being processed if not called via the Queue Worker.
   * @param int $chunk_index
   *   The position of the chunk within the text of the data key.
   * @param int $chunk_count
   *   The number of chunks the text of the data key was split into.
   * @param array $context
   *   The sandbox context.
   */
  public static function batchRequestTranslation(
    string $job_item_id,
    array $translation,
    string $key,
    array $keys_sequence,
    string $chunk,
    object|null $queue_item,
    int $chunk_index,
    int $chunk_count,
    array &$context,
  ): void {
    $context['results'] ??= [];
    $jobItem = JobItem::load($job_item_id);
    if (!$jobItem) {
      \Drupal::logger('ai_tmgmt')->error('Unable to load job item: @id', ['@id' => $job_item_id]);
      static::deleteQueueItem($queue_item);
      return;
    }

    // Do not send anything to the provider for aborted jobs or job items.
    $job = $jobItem->getJob();
    if ($jobItem->isAborted() || !$job || $job->isAborted()) {
      static::chunkStore($job_item_id)->deleteAll();
      static::deleteQueueItem($queue_item);
      return;
    }

    try {
      $jobItem->getSourceData();
    }
    catch (TMGMTException $exception) {
      \Drupal::logger('ai_tmgmt')->error('Unable to translate job item: @id, the following exception was thrown: @message', [
        '@id' => $job_item_id,
        '@message' => $exception->getMessage(),
      ]);
      if (static::isSourceDeleted($jobItem)) {
        $jobItem->delete();
        static::deleteQueueItem($queue_item);
        return;
      }
      // Other source errors can be recoverable: the queue worker rethrows so
      // the attempt is counted, the batch hands the item back to cron.
      if (!$queue_item) {
        throw $exception;
      }
      $jobItem->addMessage('The source could not be read, the translation will be retried on cron: @message', ['@message' => $exception->getMessage()], 'warning');
      \Drupal::service('queue')->get('ai_translator_worker', TRUE)->releaseItem($queue_item);
      return;
    }

    $translator = $job->getTranslator();

    // Prepare the query parameters. An example key is as follows:
    // `title][0][value`.
    $query_params = [
      'source' => $job->getSourceLangcode(),
      'target' => $job->getTargetLangcode(),
      'text' => $chunk,
      'key' => $key,
      'item_type' => $jobItem->getItemType(),
      'item_id' => $jobItem->getItemId(),
    ];
    $result = static::doRequest($translator, 'translate', $query_params);
    $context['results'][$job_item_id]['translation'] ??= [];

    // Chunks can be processed in any order and across batch and cron runs, so
    // keep each result until all chunks of the data key are translated.
    $chunk_store = static::chunkStore($job_item_id);
    $chunk_name_prefix = md5($key) . ':';
    $chunk_store->set($chunk_name_prefix . $chunk_index, $result);
    $chunk_names = array_map(fn (int $index) => $chunk_name_prefix . $index, range(0, $chunk_count - 1));
    $chunk_results = $chunk_store->getMultiple($chunk_names);
    if (count($chunk_results) === $chunk_count) {
      $text = implode("\n", array_map(fn (string $chunk_name) => $chunk_results[$chunk_name], $chunk_names));
      $context['results'][$job_item_id]['translation'][$key]['#text'] = $text;
      $jobItem->addTranslatedData(\Drupal::service('tmgmt.data')->unflatten([$key => ['#text' => $text]]));
      $chunk_store->deleteMultiple($chunk_names);
    }

    static::deleteQueueItem($queue_item);
  }

  /**
   * Returns the store for the translated chunks of a job item.
   *
   * @param string|int $job_item_id
   *   The job item ID.
   *
   * @return \Drupal\Core\KeyValueStore\KeyValueStoreInterface
   *   The key value store.
   */
  public static function chunkStore(string|int $job_item_id): KeyValueStoreInterface {
    return \Drupal::keyValue('ai_tmgmt.chunks.' . $job_item_id);
  }

  /**
   * Deletes the queue item when run via batch instead of the queue worker.
   *
   * @param object|null $queue_item
   *   The claimed queue item, or NULL when called by the queue worker.
   */
  protected static function deleteQueueItem(?object $queue_item): void {
    // Queue items always have at least the 'item_id' property.
    if ($queue_item && !empty($queue_item->item_id)) {
      \Drupal::service('queue')->get('ai_translator_worker', TRUE)->deleteItem($queue_item);
    }
  }

  /**
   * Checks whether the source entity of a job item no longer exists.
   *
   * @param \Drupal\tmgmt\JobItemInterface $job_item
   *   The job item.
   *
   * @return bool
   *   TRUE if the job item has a content entity source that is gone.
   */
  protected static function isSourceDeleted(JobItemInterface $job_item): bool {
    if ($job_item->getPlugin() !== 'content') {
      return FALSE;
    }
    $entity_type_manager = \Drupal::entityTypeManager();
    $entity_type_id = $job_item->getItemType();
    return !$entity_type_manager->hasDefinition($entity_type_id)
      || !$entity_type_manager->getStorage($entity_type_id)->load($job_item->getItemId());
  }

  /**
   * Batch 'operation' callback.
   *
   * @param bool $success
   *   Batch success.
   * @param array $results
   *   Results.
   * @param array $operations
   *   Operations.
   */
  public static function batchFinished(bool $success, array $results, array $operations): void {
    $tmgmtData = \Drupal::service('tmgmt.data');
    $jobs = [];
    foreach ($results as $job_item_id => $result) {
      $job_item = JobItem::load($job_item_id);
      if (!$job_item instanceof JobItemInterface || $job_item->isAborted()) {
        continue;
      }

      $data = $tmgmtData->unflatten($result['translation']);
      $job_item->addTranslatedData($data);
      $job = $job_item->getJob();
      if ($job instanceof JobInterface && !isset($jobs[$job->id()])) {
        $jobs[$job->id()] = $job;
      }
    }

    // Output messages if via UI, or log messages in the logger if via cron.
    foreach ($jobs as $job) {
      if (PHP_SAPI === 'cli') {
        foreach ($job->getMessagesSince() as $message) {
          $type = $message->getType();
          // Ignore debug messages.
          if ($type === 'debug') {
            continue;
          }
          if ($type === 'status') {
            $type = 'info';
          }
          if ($text = $message->getMessage()) {
            \Drupal::logger('ai_tmgmt')->log($type, $text);
          }
        }
      }
      else {
        \tmgmt_write_request_messages($job);
      }
    }
  }

}
