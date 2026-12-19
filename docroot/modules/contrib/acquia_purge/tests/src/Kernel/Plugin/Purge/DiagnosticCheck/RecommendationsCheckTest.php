<?php

namespace Drupal\Tests\acquia_purge\Kernel\Plugin\Purge\DiagnosticCheck;

use Drupal\acquia_purge\Plugin\Purge\DiagnosticCheck\RecommendationsCheck;
use Drupal\purge\Plugin\Purge\DiagnosticCheck\DiagnosticCheckInterface;
use Drupal\purge\Plugin\Purge\Purger\PurgersServiceInterface;
use Drupal\Tests\acquia_purge\Kernel\AcquiaPurgeKernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the RecommendationsCheck diagnostic check.
 *
 * @group acquia_purge
 */
#[CoversClass(RecommendationsCheck::class)]
#[Group('acquia_purge')]
#[RunTestsInSeparateProcesses]
class RecommendationsCheckTest extends AcquiaPurgeKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'purge',
    'purge_queuer_coretags',
    'purge_processor_cron',
    'purge_processor_lateruntime',
    'acquia_purge',
  ];

  /**
   * Creates a RecommendationsCheck instance.
   *
   * The purgers service is mocked so the "Acquia Cloud" purger counts as
   * enabled without needing a real Acquia Cloud environment. The app root is
   * pointed at an empty directory so the .htaccess scan never finds HTTP auth.
   *
   * @return \Drupal\acquia_purge\Plugin\Purge\DiagnosticCheck\RecommendationsCheck
   *   The diagnostic check instance.
   */
  protected function createCheck(): RecommendationsCheck {
    $purgers = $this->createStub(PurgersServiceInterface::class);
    $purgers->method('getPluginsEnabled')->willReturn(['acquia_purge']);

    return new RecommendationsCheck(
      $this->siteDirectory,
      $this->container->get('cache.default'),
      $this->container->get('config.factory'),
      $this->container->get('module_handler'),
      $this->container->get('purge.processors'),
      $this->container->get('purge.queuers'),
      $purgers,
      $this->container->get('settings'),
      [],
      'acquia_purge_recommendations_check',
      [
        'id' => 'acquia_purge_recommendations_check',
        'title' => 'Acquia Purge Recommendations',
        'description' => '',
        'dependent_queue_plugins' => [],
        'dependent_purger_plugins' => [],
      ]
    );
  }

  /**
   * Tests that both processors enabled yields OK.
   */
  public function testRunReturnsOkWithBothProcessors(): void {
    $check = $this->createCheck();
    $this->assertEquals(DiagnosticCheckInterface::SEVERITY_OK, $check->run());
  }

  /**
   * Tests that a missing late runtime processor is informational only.
   *
   * Busy sites are advised to disable the late runtime processor, so its
   * absence must not be reported as a warning.
   */
  public function testRunReturnsInfoWithoutLateRuntimeProcessor(): void {
    $this->container->get('purge.processors')->setPluginsEnabled(['cron']);
    $check = $this->createCheck();

    $this->assertEquals(DiagnosticCheckInterface::SEVERITY_INFO, $check->run());
    $this->assertStringContainsString('late runtime processor', (string) $check->getRecommendation());
  }

  /**
   * Tests that a missing cron processor is a warning.
   */
  public function testRunReturnsWarningWithoutCronProcessor(): void {
    $this->container->get('purge.processors')->setPluginsEnabled(['lateruntime']);
    $check = $this->createCheck();

    $this->assertEquals(DiagnosticCheckInterface::SEVERITY_WARNING, $check->run());
    $this->assertStringContainsString('cron processor', (string) $check->getRecommendation());
  }

  /**
   * Tests that a missing coretags queuer is a warning.
   */
  public function testRunReturnsWarningWithoutCoreTagsQueuer(): void {
    $this->container->get('purge.queuers')->setPluginsEnabled([]);
    $check = $this->createCheck();

    $this->assertEquals(DiagnosticCheckInterface::SEVERITY_WARNING, $check->run());
    $this->assertStringContainsString('coretags queuer', (string) $check->getRecommendation());
  }

}
