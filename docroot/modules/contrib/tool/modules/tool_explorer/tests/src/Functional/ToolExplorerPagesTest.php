<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_explorer\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests the tool explorer list and view pages over HTTP.
 *
 * @group tool_explorer
 */
class ToolExplorerPagesTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['tool', 'tool_explorer', 'tool_test'];

  /**
   * Anonymous users get a 403 on every explorer page.
   */
  public function testAnonymousDenied(): void {
    foreach (['', '/greeting_tool', '/greeting_tool/execute'] as $suffix) {
      $this->drupalGet('admin/config/development/tool-explorer' . $suffix);
      $this->assertSession()->statusCodeEquals(403);
    }
  }

  /**
   * The list shows the fixtures and links to each tool's view page.
   */
  public function testList(): void {
    $this->drupalLogin($this->drupalCreateUser(['view tool information']));
    $this->drupalGet('admin/config/development/tool-explorer');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('greeting_tool');
    $this->assertSession()->linkByHrefExists('admin/config/development/tool-explorer/greeting_tool');
    $this->assertSession()->linkByHrefNotExists('admin/config/development/tool-explorer/greeting_tool/execute');
  }

  /**
   * The view page renders its message and schema through render elements.
   */
  public function testView(): void {
    $this->drupalLogin($this->drupalCreateUser(['view tool information']));
    $this->drupalGet('admin/config/development/tool-explorer/greeting_tool');
    $this->assertSession()->statusCodeEquals(200);
    // tool_test ships a schema file without an entry for this tool.
    $this->assertSession()->elementTextContains('css', 'div[aria-label="Warning message"]', 'does not contain a schema for this tool');
    $this->assertSession()->elementTextContains('css', 'pre', 'tool.plugin.greeting_tool:');
  }

  /**
   * Angle brackets in the schema YAML are shown as text, not stripped.
   */
  public function testViewEscapesYaml(): void {
    $this->drupalLogin($this->drupalCreateUser(['view tool information']));
    $this->drupalGet('admin/config/development/tool-explorer/angle_bracket_label_tool');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextContains('css', 'pre', 'Fallback (<none>)');
  }

  /**
   * An unknown plugin ID is a 404 on the view and execute pages.
   */
  public function testUnknownTool(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer tool']));
    foreach (['', '/execute'] as $suffix) {
      $this->drupalGet('admin/config/development/tool-explorer/no_such_tool' . $suffix);
      $this->assertSession()->statusCodeEquals(404);
    }
  }

  /**
   * The Extend page links to the explorer as the module's configure page.
   */
  public function testConfigureLink(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer modules', 'administer tool']));
    $this->drupalGet('admin/modules');
    $this->assertSession()->linkByHrefExists('admin/config/development/tool-explorer');
  }

}
