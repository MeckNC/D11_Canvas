<?php

namespace Drupal\Tests\jsonapi_extras\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the enhancer options in the resource config form.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class ResourceConfigFormEnhancerOptionsTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['jsonapi_extras', 'node'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType(['type' => 'article']);
    $this->drupalLogin($this->drupalCreateUser([
      'administer json api extra configuration',
    ]));
  }

  /**
   * Enhancers with field_types are limited to matching fields.
   */
  public function testEnhancerOptionsAreFilteredByFieldType(): void {
    $this->createResourceConfig('node--article', 'node/article');
    $this->drupalGet('/admin/config/services/jsonapi/resource_types/node--article/edit');
    $this->assertSession()->statusCodeEquals(200);
    // The title is a string field, url_link is limited to link fields.
    $this->assertSession()->optionNotExists('resourceFields[title][enhancer][id]', 'url_link');
    // Enhancers without field_types remain available.
    $this->assertSession()->optionExists('resourceFields[title][enhancer][id]', 'json');
  }

  /**
   * A saved enhancer stays selectable even if it no longer matches the type.
   */
  public function testSavedEnhancerIsKept(): void {
    $this->createResourceConfig('node--article', 'node/article', [
      'title' => [
        'fieldName' => 'title',
        'publicName' => 'title',
        'enhancer' => ['id' => 'url_link'],
        'disabled' => FALSE,
      ],
    ]);
    $this->drupalGet('/admin/config/services/jsonapi/resource_types/node--article/edit');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->optionExists('resourceFields[title][enhancer][id]', 'url_link');
    $this->assertSession()->fieldValueEquals('resourceFields[title][enhancer][id]', 'url_link');
  }

  /**
   * Config entity resource types do not have field definitions.
   */
  public function testConfigEntityResourceFormDoesNotCrash(): void {
    $this->createResourceConfig('node_type--node_type', 'node_type/node_type');
    $this->drupalGet('/admin/config/services/jsonapi/resource_types/node_type--node_type/edit');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Creates a resource config.
   */
  protected function createResourceConfig(string $id, string $path, array $fields = []): void {
    JsonapiResourceConfig::create([
      'id' => $id,
      'disabled' => FALSE,
      'path' => $path,
      'resourceType' => $id,
      'resourceFields' => $fields,
    ])->save();
  }

}
