<?php

declare(strict_types=1);

namespace Drupal\ai_tmgmt\Plugin\QueueWorker;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Exception\AiRateLimitException;
use Drupal\ai_tmgmt\Plugin\tmgmt\Translator\AiTranslator;
use Drupal\tmgmt\Entity\JobItem;
use Drupal\tmgmt\JobItemInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The queue worker for AI translations.
 *
 * @internal
 *
 * @QueueWorker(
 *   id = "ai_translator_worker",
 *   title = @Translation("AI TMGMT translate queue worker"),
 *   cron = {"time" = 120}
 * )
 */
#[QueueWorker(
  id: 'ai_translator_worker',
  title: new TranslatableMarkup('AI TMGMT translate queue worker'),
  cron: ['time' => 120],
)]
class AiTranslatorWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * The logger channel interface.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface|null
   */
  protected ?LoggerChannelInterface $logger;

  /**
   * Constructs a \Drupal\Component\Plugin\PluginBase object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger factory.
   * @param \Drupal\Core\Queue\QueueFactory $queueFactory
   *   The queue factory, used to re-queue items on retry-able failures.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service, used to track rate-limit suspension windows.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected QueueFactory $queueFactory,
    protected StateInterface $state,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritDoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): AiTranslatorWorker {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('logger.factory'),
      $container->get('queue'),
      $container->get('state'),
    );
  }

  /**
   * State key used to track the rate-limit suspension window end timestamp.
   */
  const RATE_LIMIT_SUSPEND_UNTIL_KEY = 'ai_tmgmt.queue.suspend_until';

  /**
   * Job item translation handler via Cron.
   *
   * @param array $data
   *   An associative array containing the following, passed from AiTranslator.
   *   [
   *     'job_item_id' => $job_item->id(),
   *     'translation' => $translation,
   *     'key' => $key,
   *     'keys_sequence' => $keys_sequence,
   *     'chunk' => $chunk,
   *     'chunk_index' => $chunk_index,
   *     'chunk_count' => $chunk_count,
   *     'rate_limit_delay' => $rate_limit_delay,
   *     'max_attempts' => $max_attempts,
   *     'attempts' => $attempts,
   *   ].
   */
  public function processItem($data): void {
    // If a previous item triggered a rate-limit suspension, skip all items
    // until the suspension window has elapsed.  This prevents every subsequent
    // cron run from immediately hitting the provider again before the
    // backoff period is over (SuspendQueueException only stops the
    // *current* cron run; the item is re-claimable on the next run).
    $key = self::RATE_LIMIT_SUSPEND_UNTIL_KEY;
    $suspendUntil = (int) $this->state->get($key, 0);
    if ($suspendUntil > time()) {
      // Pass the remaining window as the delay so Drupal's cron runner can
      // sleep-and-retry within the same run when the window is nearly over
      // (i.e. when the remaining time is below the suspendMaximumWait
      // threshold, default 30 s).
      throw new SuspendQueueException(
        sprintf('AI TMGMT queue is suspended due to a rate limit until %s.', date('H:i:s', $suspendUntil)),
        delay: (float) ($suspendUntil - time()),
      );
    }

    try {
      $context = [];
      $this->doTranslate($data, $context);
      // Clear any stale suspension window on successful processing.
      $this->state->delete(self::RATE_LIMIT_SUSPEND_UNTIL_KEY);
    }
    // Catch errors as well as exceptions so every failure counts as an attempt.
    catch (\Throwable $exception) {
      if ($this->isRateLimitException($exception)) {
        $delay = (int) ($data['rate_limit_delay'] ?? 300);
        // Store the suspension end-time so that all subsequent items in this
        // and future cron runs skip processing until the window expires.
        $this->state->set(self::RATE_LIMIT_SUSPEND_UNTIL_KEY, time() + $delay);
        $this->logger()->warning('Rate limit reached for job item @id, suspending queue for @delay seconds: @message', [
          '@id' => $data['job_item_id'],
          '@delay' => $delay,
          '@message' => $exception->getMessage(),
        ]);
        throw new SuspendQueueException($exception->getMessage(), (int) $exception->getCode(), $exception, (float) $delay);
      }

      $attempts = (int) ($data['attempts'] ?? 0) + 1;
      $maxAttempts = (int) ($data['max_attempts'] ?? 3);

      if ($attempts >= $maxAttempts) {
        $this->logger()->error(
          'Translation of job item @id permanently failed after @attempts attempt(s) and will not be retried: @message',
          [
            '@id' => $data['job_item_id'],
            '@attempts' => $attempts,
            '@message' => $exception->getMessage(),
          ],
        );
        $jobItem = JobItem::load($data['job_item_id']);
        if ($jobItem instanceof JobItemInterface) {
          $jobItem->setState(
            JobItemInterface::STATE_ABORTED,
            'Translation permanently failed after @attempts attempt(s): @message',
            ['@attempts' => $attempts, '@message' => $exception->getMessage()],
            'error',
          );
        }
        // Return without re-throwing: the queue item is consumed and removed.
        return;
      }

      $this->logger()->warning(
        'Translation of job item @id failed (attempt @attempts/@max), queued for retry: @message',
        [
          '@id' => $data['job_item_id'],
          '@attempts' => $attempts,
          '@max' => $maxAttempts,
          '@message' => $exception->getMessage(),
        ],
      );
      $data['attempts'] = $attempts;
      $this->queueFactory->get('ai_translator_worker')->createItem($data);
      // Return without re-throwing: original item consumed, new item queued.
    }
  }

  /**
   * Executes the translation batch operation and finalizes results.
   *
   * Extracted into a protected method so that subclasses (and tests) can
   * override the translation step in isolation without having to replicate the
   * full processItem() error-handling logic.
   *
   * @param array $data
   *   The queue item data array.
   * @param array $context
   *   The batch context array (passed by reference).
   */
  protected function doTranslate(array $data, array &$context): void {
    AiTranslator::batchRequestTranslation(
      $data['job_item_id'],
      $data['translation'],
      $data['key'],
      $data['keys_sequence'],
      $data['chunk'],
      NULL,
      // Items queued before chunk positions were tracked hold a whole text.
      (int) ($data['chunk_index'] ?? 0),
      (int) ($data['chunk_count'] ?? 1),
      $context,
    );
    AiTranslator::batchFinished(TRUE, $context['results'], []);
  }

  /**
   * Check whether an exception (or any exception in its chain) is a rate limit.
   *
   * Walks the full exception chain so that wrapped exceptions (e.g. a
   * TMGMTException wrapping a TranslationException wrapping an
   * AiRateLimitException) are still detected. Falls back to a message pattern
   * match for cases where the chain is broken before it reaches this worker
   * (e.g. the ai_translate path wraps without preserving $previous).
   *
   * @param \Throwable $exception
   *   The exception to inspect.
   *
   * @return bool
   *   TRUE if the exception represents a provider rate limit.
   */
  protected function isRateLimitException(\Throwable $exception): bool {
    $e = $exception;
    while ($e !== NULL) {
      if ($e instanceof AiRateLimitException) {
        return TRUE;
      }
      $e = $e->getPrevious();
    }
    // Fallback: the original exception message is preserved as each layer
    // wraps with $e->getMessage(), so a pattern check still catches cases
    // where the exception type information was lost in the chain.
    return (bool) preg_match('/rate.?limit|too.?many.?request/i', $exception->getMessage());
  }

  /**
   * Getter for the logger.
   *
   * @return \Drupal\Core\Logger\LoggerChannelInterface
   *   The registered logger for this channel.
   */
  public function logger(): LoggerChannelInterface {
    if (empty($this->logger)) {
      $this->logger = $this->loggerFactory->get('ai_tmgmt');
    }
    return $this->logger;
  }

}
