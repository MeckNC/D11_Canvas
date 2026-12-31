<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Browsers keep to HTTPS for a year (1.10.1).
 */
#[Group('meck_component_base')]
#[RunTestsInSeparateProcesses]
class HttpsOneYearTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'seckit'];

  /**
   * A shorter time becomes a year; off stays off and longer stays longer.
   */
  public function testUpdate(): void {
    $this->installConfig(['seckit']);
    require_once dirname(__DIR__, 3) . '/meck_component_base.post_update.php';
    foreach ([[TRUE, 1000, 31536000], [TRUE, 63072000, 63072000], [FALSE, 1000, 1000]] as [$on, $before, $after]) {
      $this->config('seckit.settings')->set('seckit_ssl.hsts', $on)->set('seckit_ssl.hsts_max_age', $before)->save();
      meck_component_base_post_update_https_one_year();
      $this->assertSame($after, $this->config('seckit.settings')->get('seckit_ssl.hsts_max_age'));
      $this->assertSame($on, $this->config('seckit.settings')->get('seckit_ssl.hsts'));
    }
    $shipped = (string) file_get_contents(DRUPAL_ROOT . '/../config/default/seckit.settings.yml');
    $this->assertStringContainsString('hsts_max_age: 31536000', $shipped);
  }

}
