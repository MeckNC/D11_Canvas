<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_explorer\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests the tool execute form's reporting of access, failure and success.
 *
 * @group tool_explorer
 */
class ToolExecuteFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['tool', 'tool_explorer', 'tool_test'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['administer tool']));
  }

  /**
   * Denied access surfaces the reason as a single error message.
   */
  public function testAccessDenied(): void {
    $this->drupalGet('admin/config/development/tool-explorer/access_denied_tool/execute');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([], 'Execute');

    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Status message"]', 0);
    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Error message"]', 1);
    // A single message is rendered without a <ul>/<li> wrapper: more than
    // one <li> here would mean the access-denied error and the stale
    // getResult() exception both got shown, which is the bug being fixed.
    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Error message"] li', 0);
    $this->assertSession()->pageTextContains('Denied by design.');
    $this->assertSession()->pageTextNotContains('cannot be retrieved');
    $this->assertSession()->pageTextNotContains('Error executing tool');
  }

  /**
   * A failure result surfaces one error, not a contradictory status+error pair.
   */
  public function testFailureResult(): void {
    $this->drupalGet('admin/config/development/tool-explorer/failing_tool/execute');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([], 'Execute');

    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Status message"]', 0);
    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Error message"]', 1);
    $this->assertSession()->pageTextContains('Tool execution failed: This tool failed.');
  }

  /**
   * An invalid input value is caught by form validation, not by execution.
   */
  public function testInvalidInputValidation(): void {
    $this->drupalGet('admin/config/development/tool-explorer/regex_constrained_tool/execute');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm(['code' => 'INVALID'], 'Execute');

    // The form was redisplayed (validation failure), not redirected away.
    $this->assertSession()->addressEquals('admin/config/development/tool-explorer/regex_constrained_tool/execute');
    $this->assertSession()->pageTextContains('This value is not valid.');
    // The error is attached to the field, not reported as a generic failure.
    $this->assertSession()->elementExists('css', 'input[name="code"].error');
    $this->assertSession()->pageTextNotContains('Executed with code');
    $this->assertSession()->pageTextNotContains('Tool execution failed');
  }

  /**
   * A successful execution surfaces one status message, and no error.
   */
  public function testSuccessResult(): void {
    $this->drupalGet('admin/config/development/tool-explorer/greeting_tool/execute');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm(['name' => 'World'], 'Execute');

    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Status message"]', 1);
    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Error message"]', 0);
    $this->assertSession()->pageTextContains('Greeting generated.');
  }

  /**
   * Every violation on a field is shown, not just the first one.
   */
  public function testAllViolationsShown(): void {
    $this->drupalGet('admin/config/development/tool-explorer/multi_constraint_tool/execute');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm(['code' => 'BAD'], 'Execute');

    // The form was redisplayed (validation failure), not redirected away.
    $this->assertSession()->addressEquals('admin/config/development/tool-explorer/multi_constraint_tool/execute');
    $this->assertSession()->pageTextContains('This value is not valid.');
    $this->assertSession()->pageTextContains('This value is too short. It should have 4 characters or more.');
    $this->assertSession()->elementExists('css', 'input[name="code"].error');
    $this->assertSession()->pageTextNotContains('Executed with code');
    $this->assertSession()->pageTextNotContains('Tool execution failed');
  }

  /**
   * A locked input never reaches the form and never breaks execution.
   */
  public function testLockedInputSkipped(): void {
    $this->drupalGet('admin/config/development/tool-explorer/locked_input_tool/execute');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', 'input[name="api_mode"]');
    $this->assertSession()->elementExists('css', 'input[name="name"]');

    $this->submitForm(['name' => 'World'], 'Execute');

    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Status message"]', 1);
    $this->assertSession()->elementsCount('css', 'div[data-drupal-messages] div[aria-label="Error message"]', 0);
    $this->assertSession()->pageTextContains('Locked input tool executed.');
  }

}
