<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the list of JSON:API resource types.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class ResourceConfigListTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['jsonapi_extras'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that an overwritten resource is listed with its operations.
   */
  public function testOverwrittenResource(): void {
    JsonapiResourceConfig::create([
      'id' => 'user--user',
      'disabled' => FALSE,
      'path' => 'user/user',
      'resourceType' => 'user--user',
      'resourceFields' => [],
    ])->save();
    $this->drupalLogin($this->drupalCreateUser([
      'administer json api extra configuration',
    ]));

    $this->drupalGet('/admin/config/services/jsonapi/resource_types');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkByHrefExists('/admin/config/services/jsonapi/resource_types/user--user/edit');
    $this->assertSession()->linkExistsExact('Revert');
  }

}
