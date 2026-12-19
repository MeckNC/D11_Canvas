<?php

namespace Drupal\Tests\acquia_optimize\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\BrowserTestBase;

/**
 * Tests the Acquia Web Governance admin form access.
 *
 * @group acquia_optimize
 */
#[Group('acquia_optimize')]
#[RunTestsInSeparateProcesses]
class AdminFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['acquia_optimize', 'awg_auth_test'];

  /**
   * A user with admin permissions.
   *
   * @var \Drupal\user\Entity\User
   */
  protected $adminUser;

  /**
   * A user without admin permissions.
   *
   * @var \Drupal\user\Entity\User
   */
  protected $normalUser;

  /**
   * Theme to enable.
   *
   * @var string
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->adminUser = $this->drupalCreateUser(['administer acquia optimize']);
    $this->normalUser = $this->drupalCreateUser();
  }

  /**
   * Tests that the admin form is accessible by users with role.
   */
  public function testAdminCanAccessSettingsForm(): void {
    $this->drupalLogin($this->adminUser);
    $this->drupalGet('/admin/config/content/acquia-optimize');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests that the admin can change the form configuration.
   */
  public function testAdminCanChangeSettingsForm(): void {
    $this->drupalLogin($this->adminUser);
    $this->drupalGet('/admin/config/content/acquia-optimize');
    $this->assertSession()->statusCodeEquals(200);

    // Use a valid API key format and
    // Wrong url format to trigger validation error.
    $edit = [
      'api_key' => 'abcdef0123456789abcdef0123456789abcdef01',
      'api_url' => 'example.com',
      'accessibility' => 'WCAG2-A',
    ];
    $this->submitForm($edit, 'Save configuration');
    $this->assertSession()->pageTextContains('Please enter a valid URL');

    // Correct URL format.
    $edit = [
      'api_key' => 'abcdef0123456789abcdef0123456789abcdef01',
      'api_url' => 'https://example.monsido.com/api',
      'accessibility' => 'WCAG2-A',
    ];
    $this->submitForm($edit, 'Save configuration');

    // The form will fail API connection validation in test environment,
    // so we expect the config not to be saved due to validation errors.
    $this->assertSession()->pageTextNotContains('Please enter a valid URL');

    // Since API connection will fail, expect an error message.
    $this->assertSession()->pageTextContains('API connection failed');
  }

  /**
   * Tests that the admin form is inaccessible by users without role.
   */
  public function testNormalUserCannotAccessSettingsForm(): void {
    $this->drupalLogin($this->normalUser);
    $this->drupalGet('/admin/config/content/acquia-optimize');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests API key whether is it masked or not.
   */
  public function testSettingsWithMaskedApiKey(): void {
    $this->drupalLogin($this->adminUser);

    // Save mocked api key with mocked URL.
    $original_key = '0123456789abcdefghiklmnopqrstuvwxyz';
    $this->config('acquia_optimize.settings')
      ->set('api_key', $original_key)
      ->set('api_url', 'https://example.monsido.com/api')
      ->save();

    $this->drupalGet('/admin/config/content/acquia-optimize');
    $masked_value = str_repeat('*', strlen($original_key) - 4) . substr($original_key, -4);

    // Test API key value is equal to masked value.
    $this->assertSession()->fieldValueEquals('api_key', $masked_value);

    $edit = [
      'api_key' => $masked_value,
      'api_url' => 'https://example.monsido.com/api',
      'accessibility' => 'WCAG2-A',
    ];

    $this->submitForm($edit, 'Save configuration');
    // Should get URL validation error (this happens before API validation).
    $this->assertSession()->pageTextContains('API connection failed');

    $edit = [
      'api_key' => $original_key,
      'api_url' => 'https://example.monsido.com/api',
      'accessibility' => 'WCAG2-A',
    ];

    $this->submitForm($edit, 'Save configuration');
    $this->assertEquals($original_key, $this->config('acquia_optimize.settings')->get('api_key'));
  }

}
