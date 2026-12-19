<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the conversion form, the settings form and the Drush command.
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class ConvertLinksTest extends BrowserTestBase {

  use DrushTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'node', 'linkit', 'linkit_convert'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The node that is linked.
   */
  protected NodeInterface $target;

  /**
   * The page that contains the links.
   */
  protected NodeInterface $source;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('local_actions_block');
    $this->drupalPlaceBlock('local_tasks_block');
    // The content is created with links that are converted by the tests.
    $this->config('linkit_convert.settings')->set('convert_on_save', FALSE)->save();

    FilterFormat::create([
      'format' => 'linkit_html',
      'name' => 'Linkit HTML',
      'filters' => [
        'linkit' => ['status' => TRUE, 'settings' => ['title' => TRUE]],
      ],
    ])->save();
    FilterFormat::create([
      'format' => 'other_html',
      'name' => 'Other HTML',
    ])->save();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Basic page']);
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    FieldStorageConfig::create([
      'field_name' => 'field_notes',
      'entity_type' => 'node',
      'type' => 'text_long',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_notes',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'Notes',
    ])->save();

    $this->target = $this->drupalCreateNode(['type' => 'page', 'title' => 'Target page']);
    $link = '<p><a href="/node/' . $this->target->id() . '">Link</a></p>';
    $this->source = $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Source page',
      'body' => ['value' => $link, 'format' => 'linkit_html'],
      'field_notes' => ['value' => $link, 'format' => 'other_html'],
    ]);
  }

  /**
   * Returns a stored field value of the source node.
   */
  protected function getSourceValue(string $fieldName = 'body'): string {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache([$this->source->id()]);
    return $storage->load($this->source->id())->get($fieldName)->value;
  }

  /**
   * Tests the conversion form.
   */
  public function testForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer linkit profiles']));
    $this->drupalGet('admin/config/content/linkit/convert-links');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'administer linkit profiles',
      'convert links to linkit links',
    ]));
    $this->drupalGet('admin/config/content/linkit');
    $this->clickLink('Convert existing links');
    $this->assertSession()->addressEquals('admin/config/content/linkit/convert-links');
    $this->assertSession()->linkExists('Settings');

    // The defaults.
    $this->assertSession()->checkboxNotChecked('entity_types[node][enabled]');
    $this->assertSession()->checkboxChecked('formats[linkit_html]');
    $this->assertSession()->checkboxNotChecked('formats[other_html]');
    $this->assertSession()->pageTextContains('Linkit HTML (Linkit filter enabled)');
    $this->assertSession()->checkboxNotChecked('options[update_changed]');
    $this->assertSession()->fieldExists('entity_types[node][bundles][article]');
    $this->assertSession()->fieldExists('entity_types[node][fields][field_notes]');
    // The options of modules that are not installed are hidden.
    $this->assertSession()->fieldNotExists('options[include_drafts]');
    $this->assertSession()->fieldNotExists('options[redirects]');
    // The supported modules are listed.
    $this->assertSession()->elementTextContains('css', '.linkit-convert-integrations', 'Redirect');
    $this->assertSession()->elementTextContains('css', '.linkit-convert-integrations', 'Not installed');

    // An entity type, a text format and a valid selector are required.
    $this->submitForm(['formats[linkit_html]' => FALSE, 'options[ignore_selector]' => 'a[href'], 'Preview');
    $this->assertSession()->pageTextContains('Select at least one entity type.');
    $this->assertSession()->pageTextContains('Select at least one text format.');
    $this->assertSession()->pageTextContains('The CSS selector is invalid');

    // Only the selected bundles are converted.
    $this->submitForm([
      'entity_types[node][enabled]' => TRUE,
      'entity_types[node][bundles][article]' => TRUE,
      'formats[linkit_html]' => TRUE,
      'options[ignore_selector]' => '',
    ], 'Preview');
    $this->assertSession()->pageTextContains('Preview finished. Links to convert: 0. Entities affected: 0.');
    $this->assertSession()->checkboxChecked('entity_types[node][enabled]');
    $this->assertSession()->checkboxChecked('entity_types[node][bundles][article]');

    // The preview lists the links that would be converted and changes
    // nothing.
    $this->submitForm(['entity_types[node][bundles][article]' => FALSE], 'Preview');
    $this->assertSession()->pageTextContains('Preview finished. Links to convert: 1. Entities affected: 1.');
    $this->assertSession()->elementTextContains('css', '.linkit-convert-report table', 'Source page (node ' . $this->source->id() . ')');
    $this->assertSession()->elementTextContains('css', '.linkit-convert-report table', '/node/' . $this->target->id());
    $this->assertSession()->elementTextContains('css', '.linkit-convert-report table', 'Target page (node ' . $this->target->id() . ')');
    $this->assertSession()->elementTextContains('css', '.linkit-convert-report table', 'Will be converted');
    $this->assertSession()->linkByHrefExists($this->target->toUrl()->toString());
    $this->assertStringNotContainsString('data-entity-uuid', $this->getSourceValue());

    // The settings of the preview are kept for the conversion.
    $this->assertSession()->checkboxChecked('entity_types[node][enabled]');
    $this->submitForm([], 'Convert links');
    $this->assertSession()->pageTextContains('Conversion finished. Links converted: 1. Entities saved: 1.');
    $this->assertSession()->elementTextContains('css', '.linkit-convert-report table', 'Converted');
    $this->assertStringContainsString('data-entity-uuid="' . $this->target->uuid() . '"', $this->getSourceValue());
    $this->assertStringNotContainsString('data-entity-uuid', $this->getSourceValue('field_notes'));

    // Nothing is left to convert in text formats with the Linkit filter.
    $this->submitForm([], 'Preview');
    $this->assertSession()->pageTextContains('Preview finished. Links to convert: 0. Entities affected: 0.');
    $this->assertSession()->pageTextContains('No links found.');

    // Other text formats can be converted, too. Only the selected fields are
    // converted.
    $this->submitForm([
      'formats[other_html]' => TRUE,
      'entity_types[node][fields][field_notes]' => TRUE,
    ], 'Convert links');
    $this->assertSession()->pageTextContains('Conversion finished. Links converted: 1. Entities saved: 1.');
    $this->assertSession()->elementTextContains('css', '.linkit-convert-report table', 'field_notes');
    $this->assertStringContainsString('data-entity-uuid="' . $this->target->uuid() . '"', $this->getSourceValue('field_notes'));

    // The options of supported modules are shown when they are installed.
    $this->container->get('module_installer')->install(['content_moderation', 'redirect']);
    $this->rebuildAll();
    $this->drupalGet('admin/config/content/linkit/convert-links');
    $this->assertSession()->fieldExists('options[include_drafts]');
    $this->assertSession()->fieldExists('options[redirects]');
    foreach (['Redirect', 'Content Moderation'] as $module) {
      $status = $this->assertSession()->elementExists('xpath', '//table[contains(@class, "linkit-convert-integrations")]//tr[td[1] = "' . $module . '"]/td[2]');
      $this->assertSame('Installed', $status->getText());
    }
  }

  /**
   * Tests the settings form.
   */
  public function testSettingsForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer linkit profiles']));
    $this->drupalGet('admin/config/content/linkit/convert-links/settings');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['convert links to linkit links']));
    $this->drupalGet('admin/config/content/linkit/convert-links/settings');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkExists('Convert links');
    $this->assertSession()->checkboxNotChecked('convert_on_save');
    // Following redirects requires the Redirect module.
    $this->assertSession()->fieldDisabled('redirects');
    $this->assertSession()->pageTextContains('Requires the Redirect module.');
    // The supported modules are listed.
    foreach (['Path alias', 'File', 'Redirect', 'Content Moderation', 'Pathologic'] as $module) {
      $this->assertSession()->elementTextContains('css', '.linkit-convert-integrations', $module);
    }

    $this->submitForm(['ignore_selector' => '.no-linkit['], 'Save configuration');
    $this->assertSession()->pageTextContains('The CSS selector is invalid');
    $this->submitForm([
      'convert_on_save' => TRUE,
      'ignore_selector' => ' .no-linkit ',
      'local_urls' => "www.example.com\n\n https://old.example.com/drupal/ ",
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $config = $this->config('linkit_convert.settings');
    $this->assertTrue($config->get('convert_on_save'));
    $this->assertSame('.no-linkit', $config->get('ignore_selector'));
    $this->assertSame(['www.example.com', 'https://old.example.com/drupal/'], $config->get('local_urls'));
    $this->assertFalse($config->get('redirects'));
    $this->assertSession()->fieldValueEquals('local_urls', "www.example.com\nhttps://old.example.com/drupal/");

    // Content is now converted when it is saved, with the settings.
    $id = $this->target->id();
    $node = $this->drupalCreateNode([
      'type' => 'page',
      'body' => [
        'value' => '<a href="https://www.example.com/node/' . $id . '">Link</a> <a class="no-linkit" href="/node/' . $id . '">Link</a>',
        'format' => 'linkit_html',
      ],
    ]);
    $this->drupalGet($node->toUrl());
    // The Linkit filter renders the converted absolute link with the URL of
    // the target and its title, but not the ignored link.
    $href = $this->target->toUrl()->toString();
    $this->assertSession()->elementAttributeContains('css', 'a[href="' . $href . '"][title]', 'title', 'Target page');
    $this->assertSession()->elementExists('css', 'a.no-linkit:not([title])');

    // The conversion on save can be disabled.
    $this->drupalGet('admin/config/content/linkit/convert-links/settings');
    $this->submitForm(['convert_on_save' => FALSE], 'Save configuration');
    $this->assertFalse($this->config('linkit_convert.settings')->get('convert_on_save'));

    // The bulk conversion uses the settings as defaults.
    $this->drupalGet('admin/config/content/linkit/convert-links');
    $this->assertSession()->fieldValueEquals('options[ignore_selector]', '.no-linkit');
    $this->assertSession()->fieldValueEquals('options[local_urls]', "www.example.com\nhttps://old.example.com/drupal/");
  }

  /**
   * Tests the Drush command.
   */
  public function testDrushCommand(): void {
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'entity-type' => 'node']);
    $this->assertStringContainsString('/node/' . $this->target->id(), $this->getOutput());
    $this->assertStringContainsString('Links to convert: 1. Entities affected: 1.', $this->getErrorOutput());
    // Without --uri, Drush warns that absolute links are not converted.
    $this->assertStringContainsString('The site URL is unknown', $this->getErrorOutput());

    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'entity-type' => 'node', 'uri' => 'http://example.com']);
    $this->assertStringContainsString('Links to convert: 1. Entities affected: 1.', $this->getErrorOutput());
    $this->assertStringNotContainsString('The site URL is unknown', $this->getErrorOutput());
    $this->drush('linkit:convert-links', [], [
      'dry-run' => NULL,
      'entity-type' => 'node',
      'additional-url' => 'example.com',
    ]);
    $this->assertStringNotContainsString('The site URL is unknown', $this->getErrorOutput());
    $this->assertStringNotContainsString('data-entity-uuid', $this->getSourceValue());

    // Bundles and fields without links.
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'bundle' => 'article']);
    $this->assertStringContainsString('Links to convert: 0. Entities affected: 0.', $this->getErrorOutput());
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'field-name' => 'field_notes']);
    $this->assertStringContainsString('Links to convert: 0. Entities affected: 0.', $this->getErrorOutput());

    $this->drush('linkit:convert-links', [], ['yes' => NULL, 'entity-type' => 'node', 'text-format' => 'linkit_html']);
    $this->assertStringContainsString('Links converted: 1. Entities saved: 1.', $this->getErrorOutput());
    $this->assertStringContainsString('data-entity-uuid="' . $this->target->uuid() . '"', $this->getSourceValue());

    // Text formats without the Linkit filter are only converted when they
    // are selected, or with _ANY_.
    $this->drush('linkit:convert-links', [], [
      'dry-run' => NULL,
      'field-name' => 'field_notes',
      'text-format' => 'other_html',
    ]);
    $this->assertStringContainsString('Links to convert: 1. Entities affected: 1.', $this->getErrorOutput());
    $this->drush('linkit:convert-links', [], [
      'dry-run' => NULL,
      'field-name' => 'field_notes',
      'ignore-selector' => 'a[href^="/node/"]',
      'text-format' => '_ANY_',
    ]);
    $this->assertStringContainsString('Links to convert: 0. Entities affected: 0.', $this->getErrorOutput());
    $this->drush('linkit:convert-links', [], ['yes' => NULL, 'field-name' => 'field_notes', 'text-format' => '_ANY_']);
    $this->assertStringContainsString('Links converted: 1. Entities saved: 1.', $this->getErrorOutput());
    $this->assertStringContainsString('data-entity-uuid="' . $this->target->uuid() . '"', $this->getSourceValue('field_notes'));
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'text-format' => 'missing'], NULL, NULL, 1);
    $this->assertStringContainsString('These text formats do not exist or are disabled: missing', $this->getErrorOutput());
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'ignore-selector' => 'a[href'], NULL, NULL, 1);
    $this->assertStringContainsString('The --ignore-selector option is not a valid CSS selector', $this->getErrorOutput());

    // Unknown entity types are rejected.
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'entity-type' => 'user'], NULL, NULL, 1);
    $this->assertStringContainsString('These entity types have no formatted text fields: user', $this->getErrorOutput());

    // Options of modules that are not installed are rejected.
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'redirects' => NULL], NULL, NULL, 1);
    $this->assertStringContainsString('The --redirects option requires the Redirect module.', $this->getErrorOutput());
    $this->drush('linkit:convert-links', [], ['dry-run' => NULL, 'include-drafts' => NULL], NULL, NULL, 1);
    $this->assertStringContainsString('The --include-drafts option requires the Content Moderation module.', $this->getErrorOutput());
  }

}
