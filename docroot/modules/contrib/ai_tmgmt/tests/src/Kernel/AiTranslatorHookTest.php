<?php

declare(strict_types=1);

namespace Drupal\Tests\ai_tmgmt\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\user\Entity\User;
use Drupal\tmgmt\JobInterface;
use Drupal\Core\Queue\QueueInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ai_tmgmt\Hook\AiTranslatorHook;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\tmgmt\Entity\Translator;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests AiTranslatorHook entity-delete queue cleanup.
 *
 * Verifies that deleting a job or job item removes only the associated
 * queue entries from the ai_translator_worker queue, leaving unrelated
 * items untouched.
 *
 * @group ai_tmgmt
 */
#[RunTestsInSeparateProcesses]
#[Group('ai_tmgmt')]
class AiTranslatorHookTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * Kept minimal: ai module and ai_test are not needed here because we only
   * exercise the hook's queue-management logic and TMGMT entity loading.
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'entity_test',
    'language',
    'locale',
    'options',
    'tmgmt',
    'tmgmt_test',
    'ai_tmgmt',
  ];

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    // TMGMT has implicit-nullable parameter deprecations not yet fixed for
    // PHP 8.4. Suppress E_DEPRECATED for the lifetime of this test process
    // so these pre-existing issues in TMGMT do not abort our tests. The
    // suppression is intentionally not restored so that it also applies
    // during test method execution.
    error_reporting(E_ALL & ~E_DEPRECATED);
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installEntitySchema('tmgmt_message');

    ConfigurableLanguage::createFromLangcode('de')->save();

    Translator::create([
      'name' => 'test_translator',
      'plugin' => 'test_translator',
      'remote_languages_mappings' => [],
    ])->save();
  }

  /**
   * Returns the ai_translator_worker queue.
   */
  private function queue(): QueueInterface {
    return $this->container->get('queue')->get('ai_translator_worker', TRUE);
  }

  /**
   * Creates a saved job with source 'en' and target 'de'.
   */
  private function createJob(): JobInterface {
    $job = tmgmt_job_create('en', 'de');
    $job->save();
    return $job;
  }

  /**
   * Deleting a job item removes only its own queue entries.
   */
  public function testJobItemDeleteRemovesItsOwnQueueItems(): void {
    $job = $this->createJob();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->save();

    $queue = $this->queue();
    $queue->createItem(['job_item_id' => $jobItem->id(), 'chunk' => 'Chunk one']);
    $queue->createItem(['job_item_id' => $jobItem->id(), 'chunk' => 'Chunk two']);
    $this->assertEquals(2, $queue->numberOfItems());

    $hook = new AiTranslatorHook($this->container->get('queue'));
    $hook->entityDelete($jobItem);

    $this->assertEquals(0, $queue->numberOfItems());
  }

  /**
   * Deleting one job item must not remove other items' queue entries.
   *
   * @see https://www.drupal.org/project/ai_tmgmt/issues/3566173
   */
  public function testJobItemDeletePreservesOtherJobItemQueueItems(): void {
    $job = $this->createJob();
    $jobItem1 = $job->addItem('test_source', 'test', 1);
    $jobItem1->save();
    $jobItem2 = $job->addItem('test_source', 'test', 2);
    $jobItem2->save();

    $queue = $this->queue();
    $queue->createItem(['job_item_id' => $jobItem1->id(), 'chunk' => 'Item 1 chunk']);
    $queue->createItem(['job_item_id' => $jobItem2->id(), 'chunk' => 'Item 2 chunk A']);
    $queue->createItem(['job_item_id' => $jobItem2->id(), 'chunk' => 'Item 2 chunk B']);
    $this->assertEquals(3, $queue->numberOfItems());

    $hook = new AiTranslatorHook($this->container->get('queue'));
    $hook->entityDelete($jobItem1);

    // Only jobItem1's entry should be removed; jobItem2's two entries remain.
    $this->assertEquals(2, $queue->numberOfItems());
  }

  /**
   * Deleting a job removes all queue entries for all of its job items.
   */
  public function testJobDeleteRemovesAllRelatedQueueItems(): void {
    $job = $this->createJob();
    $jobItem1 = $job->addItem('test_source', 'test', 1);
    $jobItem1->save();
    $jobItem2 = $job->addItem('test_source', 'test', 2);
    $jobItem2->save();

    $queue = $this->queue();
    $queue->createItem(['job_item_id' => $jobItem1->id(), 'chunk' => 'a']);
    $queue->createItem(['job_item_id' => $jobItem2->id(), 'chunk' => 'b']);
    $this->assertEquals(2, $queue->numberOfItems());

    $hook = new AiTranslatorHook($this->container->get('queue'));
    $hook->entityDelete($job);

    $this->assertEquals(0, $queue->numberOfItems());
  }

  /**
   * Deleting a job must not remove queue items that belong to a different job.
   */
  public function testJobDeletePreservesOtherJobsQueueItems(): void {
    $job1 = $this->createJob();
    $jobItem1 = $job1->addItem('test_source', 'test', 1);
    $jobItem1->save();

    $job2 = $this->createJob();
    $jobItem2 = $job2->addItem('test_source', 'test', 2);
    $jobItem2->save();

    $queue = $this->queue();
    $queue->createItem(['job_item_id' => $jobItem1->id(), 'chunk' => 'job1 chunk']);
    $queue->createItem(['job_item_id' => $jobItem2->id(), 'chunk' => 'job2 chunk']);

    $hook = new AiTranslatorHook($this->container->get('queue'));
    $hook->entityDelete($job1);

    $this->assertEquals(1, $queue->numberOfItems());
  }

  /**
   * Non-job entity deletion does not affect the queue.
   */
  public function testNonJobEntityDeleteDoesNotAffectQueue(): void {
    $job = $this->createJob();
    $jobItem = $job->addItem('test_source', 'test', 1);
    $jobItem->save();

    $queue = $this->queue();
    $queue->createItem(['job_item_id' => $jobItem->id(), 'chunk' => 'some text']);

    $user = User::create(['name' => 'tester']);
    $user->save();

    $hook = new AiTranslatorHook($this->container->get('queue'));
    $hook->entityDelete($user);

    $this->assertEquals(1, $queue->numberOfItems());
  }

}
