<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Access\AccessResultAllowed;
use Drupal\Core\Access\AccessResultForbidden;
use Drupal\Core\Access\AccessResultNeutral;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\tmgmt\Entity\Job;
use Drupal\tmgmt\Entity\JobItem;
use Drupal\tmgmt\JobItemInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the access handlers.
 *
 * @group tmgmt
 *
 * @todo Extend with a new test that checks the `tmgmt_job` entity type access
 *   control handler.
 */
#[Group('tmgmt')]
#[RunTestsInSeparateProcesses]
class AccessControlHandlerTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'options',
    'system',
    'tmgmt',
    'tmgmt_test',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('tmgmt_job');
    $this->installEntitySchema('tmgmt_job_item');
    $this->installEntitySchema('user');

    ConfigurableLanguage::createFromLangcode('ro')->save();

    // Fail loudly when the module gains or loses one or more permissions.
    $this->assertSame([
      'administer tmgmt',
      'create translation jobs',
      'delete translation jobs',
      'submit translation jobs',
      'accept translation jobs',
    ], $this->tmgmtPermissions());
  }

  public function testJobItemAccessControlHandler(): void {
    // Burn UID1 on a user that is never used, as that account bypasses every
    // permission check and would make the assertions below meaningless.
    $this->createUser();
    $user['anonymous'] = new AnonymousUserSession();
    $user['authenticated'] = $this->createUser();
    foreach ($this->tmgmtPermissions() as $key) {
      $user[$key] = $this->createUser([$key]);
    }

    $handler = \Drupal::entityTypeManager()->getAccessControlHandler('tmgmt_job_item');

    // Not using #[DataProvider(...)] for performance reasons.
    foreach ($this->getTestCases() as [$state, $operation, $userKey, $expected]) {
      $job = Job::create(['source_language' => 'en', 'target_language' => 'ro']);
      $job->save();
      $jobItem = JobItem::create([
        'plugin' => 'test_source',
        'item_type' => 'foo',
        'item_id' => 'bar',
        'tjid' => $job->id(),
        'state' => $state,
      ]);

      $actual = $handler->access($jobItem, $operation, $user[$userKey], TRUE);
      $this->assertInstanceOf($expected, $actual);

      // Access result for a job item missing a job should always be neutral.
      $orphanJobItem = JobItem::create([
        'plugin' => 'test_source',
        'item_type' => 'foo',
        'item_id' => 'bar',
        'state' => $state,
      ]);
      $actual = $handler->access($orphanJobItem, $operation, $user[$userKey], TRUE);
      $this->assertInstanceOf(AccessResultNeutral::class, $actual);
    }
  }

  /**
   * Provides all combinations of states, operations and users.
   *
   * Each data set is a job item state, an access operation, the identifier of
   * the user performing it and the expected access result class. The fixture
   * only lists the allowed and forbidden combinations; any combination missing
   * there expects a neutral access result.
   *
   * @return iterable<string, array{int, string, string, \Drupal\Core\Access\AccessResultInterface}>
   *
   * @see tests/fixtures/job_item_access.yml
   */
  protected function getTestCases(): iterable {
    $states = [
      'inactive' => JobItemInterface::STATE_INACTIVE,
      'active' => JobItemInterface::STATE_ACTIVE,
      'review' => JobItemInterface::STATE_REVIEW,
      'accepted' => JobItemInterface::STATE_ACCEPTED,
      'aborted' => JobItemInterface::STATE_ABORTED,
    ];
    $operations = ['view', 'update', 'delete', 'submit', 'accept', 'abort', 'resubmit'];
    $userKeys = ['anonymous', 'authenticated', ...$this->tmgmtPermissions()];

    $expectations = Yaml::decode(file_get_contents(__DIR__ . '/../../fixtures/job_item_access.yml'));

    // As missing fixture entries default to neutral, a typo in the fixture
    // would be silently ignored. Fail loudly instead.
    foreach ($expectations as $stateName => $stateExpectations) {
      $this->assertArrayHasKey($stateName, $states);
      foreach ($stateExpectations as $operation => $operationExpectations) {
        $this->assertContains($operation, $operations);
        $this->assertEmpty(array_diff(array_keys($operationExpectations), $userKeys));
      }
    }

    foreach ($states as $stateName => $state) {
      foreach ($operations as $operation) {
        foreach ($userKeys as $userKey) {
          $expected = match ($expectations[$stateName][$operation][$userKey] ?? NULL) {
            TRUE => AccessResultAllowed::class,
            FALSE => AccessResultForbidden::class,
            NULL => AccessResultNeutral::class,
          };
          yield "$stateName / $operation / $userKey" => [$state, $operation, $userKey, $expected];
        }
      }
    }
  }

  /**
   * Returns the permissions provided by the TMGMT module.
   *
   * @return string[]
   *   A list of permission names.
   */
  protected static function tmgmtPermissions(): array {
    return array_keys(Yaml::decode(file_get_contents(__DIR__ . '/../../../tmgmt.permissions.yml')));
  }

}
