<?php

declare(strict_types=1);

namespace Drupal\Tests\acquia_optimize\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Acquia Web Governance entry on the status report.
 *
 * @group acquia_optimize
 */
#[Group('acquia_optimize')]
#[RunTestsInSeparateProcesses]
final class StatusReportTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['acquia_optimize'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that the status report shows the library requirement once.
   */
  public function testStatusReport(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet('admin/reports/status');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContainsOnce('The Acquia Web Governance library is installed and the API is reachable.');
  }

}
