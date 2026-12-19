<?php

namespace Drupal\Tests\solr_to_searchstax_ss_migration\Functional;

use Drupal\Component\Serialization\Yaml;
use Drupal\facets\Entity\Facet;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\searchstax_test_mock_http\MockHttpTestTrait;
use Drupal\solr_to_searchstax_ss_migration\Drush\Commands\SearchStaxMigrationCommands;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\search_api\Functional\ExampleContentTrait;
use Drupal\Tests\searchstax\Functional\TestAssertionsTrait;
use Drupal\views\Entity\View;
use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Drush integration of this module.
 *
 * @group searchstax
 */
#[Group('searchstax')]
#[CoversClass(SearchStaxMigrationCommands::class)]
#[RunTestsInSeparateProcesses]
class DrushCommandsTest extends BrowserTestBase {

  use DrushTestTrait;
  use ExampleContentTrait;
  use MockHttpTestTrait;
  use TestAssertionsTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'searchstax_migration_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Set up example content.
    $this->setUpExampleStructure();
    $this->insertExampleContent();

    $this->setDataDirectory(__DIR__ . '/../../data');
  }

  /**
   * Tests a complete migration using Drush.
   *
   * Unfortunately, the DrushTestTrait does not allow testing interactively, so
   * we can only test the "no interaction" path.
   */
  public function testMigration(): void {
    // Before starting the migration, check that the existing search view looks
    // correct.
    $this->drupalLogin($this->drupalCreateUser([], NULL, TRUE));
    $this->drupalGet('test-search-view');
    $assert_session = $this->assertSession();
    $assert_session->pageTextContains('Please enter search keywords to view results.');
    $element = $assert_session->elementExists('css', 'form.views-exposed-form input[name="search_api_fulltext"]');
    $this->assertEquals('solr_test_view', $element->getAttribute('data-search-api-autocomplete-search'));

    // First, log in to the SearchStax account.
    $this->drush(
      'searchstax:set-auth-token',
      ['fc7febfcf268f7166dcdaf6b3179f9a4c98cab32'],
      [
        'expire' => '3600',
      ],
    );
    // Our output ends up in stderr, but do not rely on that.
    $this->assertStringContainsString('Login successful.', $this->getCombinedOutput());

    // Migrate the server.
    $this->drush(
      'searchstax:migrate-server',
      ['solr_search_server'],
      [
        'account' => 'AccountWithTokenSupport',
        'app-id' => '100',
        'languages' => 'text_en,text_de',
        'copy-from-view' => 'solr_test_view:page_1',
      ],
    );
    $output = $this->getCombinedOutput();
    $this->assertStringContainsString('Will perform the following migration:', $output);
    $this->assertStringContainsString('Source server: Solr search server', $output);
    $this->assertStringContainsString('Target SearchStax account: AccountWithTokenSupport', $output);
    $this->assertStringContainsString('Target SearchStax app: FirstApp', $output);
    $this->assertStringContainsString('Migrated language types: text_en, text_de', $output);
    $this->assertStringContainsString('Copy config from view: solr_test_view, display: page_1', $output);
    $this->assertStringContainsString('Migration finished successfully.', $output);

    $this->assertHttpRequests([
      'searchstax/core-info',
      'searchstax/enable-sort-select-de',
      'searchstax/enable-sort-select-en',
      'searchstax/get-accounts',
      'searchstax/get-all-languages-2',
      'searchstax/get-apps-with-token-support',
      'searchstax/get-models-de',
      'searchstax/get-models-en',
      'searchstax/publish-config-de',
      'searchstax/publish-config-en',
      'searchstax/publish-model-de',
      'searchstax/publish-model-en',
      'searchstax/publish-rankings-de',
      'searchstax/publish-rankings-en',
      'searchstax/save-rankings-de',
      'searchstax/save-rankings-en',
      'searchstax/set-languages',
      'searchstax/set-result-fields-de',
      'searchstax/set-result-fields-en',
      'searchstax/set-searched-fields-de',
      'searchstax/set-searched-fields-en',
      'searchstax/set-sort-fields-de',
      'searchstax/set-sort-fields-en',
      'searchstax/set-stopwords-de',
      'searchstax/set-stopwords-en',
      'searchstax/set-synonyms-de',
      'searchstax/set-synonyms-en',
      'searchstax/solr-ping',
      'solr/get-file-list',
      'solr/get-schema',
      'solr/get-schema_extra_fields',
      'solr/get-schema_extra_types',
      'solr/get-stopwords-de',
      'solr/get-stopwords-en',
      'solr/get-synonyms-de',
      'solr/get-synonyms-en',
    ]);

    // Make sure the connection details are correct.
    $server = Server::load('searchstax_server');
    $this->assertEquals('search_api_solr', $server->getBackendId());
    $config = $server->getBackendConfig();
    $this->assertEquals('searchstax', $config['connector']);
    $this->assertEquals('https', $config['connector_config']['scheme']);
    $this->assertEquals('searchcloud.example.searchstax.com', $config['connector_config']['host']);
    $this->assertEquals(443, $config['connector_config']['port']);
    $this->assertEquals('1234', $config['connector_config']['context']);
    $this->assertEquals('firstapp-100', $config['connector_config']['core']);
    // Make sure the rest of the Solr config got copied correctly.
    $old_config = Server::load('solr_search_server')->getBackendConfig();
    unset(
      $config['connector'],
      $config['connector_config'],
      $old_config['connector'],
      $old_config['connector_config'],
    );
    $this->assertEquals($old_config, $config);

    // Create a copy of the search index.
    $this->drush('searchstax:copy-index', ['solr_index']);
    $this->assertStringContainsString(
      'Successfully created index SearchStax index (ID: searchstax_index).',
      $this->getCombinedOutput(),
    );

    // Check the newly created index.
    Index::load('solr_index')->save();
    $solr_index = Index::load('solr_index');
    $searchstax_index = Index::load('searchstax_index');
    $ignored = array_flip([
      '_core',
      'dependencies',
      'description',
      'id',
      'name',
      'server',
      'third_party_settings',
      'uuid',
    ]);
    $this->assertEquals(
      array_diff_key($solr_index->toArray(), $ignored),
      array_diff_key($searchstax_index->toArray(), $ignored),
    );
    $this->assertEquals(
      $solr_index->getThirdPartySettings('search_api_solr'),
      $searchstax_index->getThirdPartySettings('search_api_solr'),
    );

    // Attempt to switch the test view to use the new index. It should fail due
    // to the remaining items to be indexed on the new index.
    // @todo Use a named parameter once we depend on PHP 8.
    $this->drush('searchstax:switch-view-index', ['solr_test_view'], [], NULL, NULL, 1);
    $output = $this->getCombinedOutput();
    $count = count($this->entities);
    $this->assertStringContainsString("Warning: $count of $count items remain to be indexed on the target index. It is advised to finish indexing before switching a view to use this index.", $output);
    $this->assertStringContainsString('Cancelled.', $output);
    $this->assertStringNotContainsString('The index of the Solr Test view search view was successfully switched.', $output);

    // Mark all items as indexed and try again.
    $tracker = $solr_index->getTrackerInstance();
    $tracker->trackItemsIndexed($tracker->getRemainingItems());
    $tracker = $searchstax_index->getTrackerInstance();
    $tracker->trackItemsIndexed($tracker->getRemainingItems());
    $this->drush('searchstax:switch-view-index', ['solr_test_view']);
    $output = $this->getCombinedOutput();
    $this->assertStringNotContainsString('Warning', $output);
    $this->assertStringContainsString('The index of the Solr Test view search view was successfully switched.', $output);

    // Verify the view looks as expected.
    $yaml_file = __DIR__ . '/../../modules/searchstax_migration_test/config/install/views.view.solr_test_view.yml';
    $file_contents = file_get_contents($yaml_file);
    $file_contents = str_replace('solr_index', 'searchstax_index', $file_contents);
    $expected = Yaml::decode($file_contents);
    $view = View::load('solr_test_view');
    $this->assertEquals($expected, array_intersect_key($expected, $view->toArray()));

    // Run the validation command and make sure it does not report any errors.
    $this->drush('searchstax:validate-migrations');
    $output = $this->getCombinedOutput();
    $this->assertStringContainsString('No problems were found.', $output);
    $this->assertStringNotContainsString('Warning', $output);
    $this->assertStringNotContainsString('Error', $output);

    // Uninstall the migration module and make sure it does not delete any of
    // the entities.
    $this->drupalGet('admin/modules/uninstall');
    $this->submitForm([
      'uninstall[solr_to_searchstax_ss_migration]' => TRUE,
    ], 'Uninstall');
    $this->assertPageTextDoesNotContain('Solr search server');
    $this->assertPageTextDoesNotContain('SearchStax server');
    $this->assertPageTextDoesNotContain('Solr test index');
    $this->assertPageTextDoesNotContain('SearchStax index');
    $this->assertPageTextDoesNotContain('Solr Test view');
    $this->submitForm([], 'Uninstall');

    $solr_server = Server::load('solr_search_server');
    $this->assertNotEmpty($solr_server);
    $this->assertNotEmpty(Server::load('searchstax_server'));
    $solr_index = Index::load('solr_index');
    $this->assertNotEmpty($solr_index);
    $this->assertNotEmpty(Index::load('searchstax_index'));
    $this->assertNotEmpty(View::load('solr_test_view'));

    // Make sure that visiting the status reports page does not lead to a fatal
    // error.
    $this->drupalGet('admin/reports/status');
    $assert_session->statusCodeEquals(200);

    // Delete the original index and server to make sure that this does not
    // affect any other configuration anymore.
    // Set the index to read-only first to avoid the Solr delete request.
    $solr_index->set('read_only', TRUE)->save();
    $solr_index->delete();
    $solr_server->delete();
    $this->assertEmpty(Server::load('solr_search_server'));
    $this->assertEmpty(Index::load('solr_index'));
    $this->assertNotEmpty(Server::load('searchstax_server'));
    $this->assertNotEmpty(Index::load('searchstax_index'));
    $this->assertNotEmpty(View::load('solr_test_view'));
    $this->assertNotEmpty(Facet::load('type'));

    // Lastly, check the search view again to make sure it looks correct and
    // that the autocomplete search has been correctly migrated, too.
    $this->drupalGet('test-search-view');
    $assert_session->pageTextContains('Please enter search keywords to view results.');
    $element = $assert_session->elementExists('css', 'form.views-exposed-form input[name="search_api_fulltext"]');
    $this->assertEquals('solr_test_view', $element->getAttribute('data-search-api-autocomplete-search'));
  }

  /**
   * Returns the completed stdout and stderr output of the last Drush command.
   *
   * @return string
   *   The output on stdout and stderr, separated by a newline.
   */
  protected function getCombinedOutput(): string {
    $output = "{$this->getOutput()}\n\n{$this->getErrorOutput()}";

    // Keep blank lines as separators, but combine all other whitespace to a
    // single space character.
    $output = preg_replace('/^[ !]+| +$/m', '', $output);
    $output = preg_replace('/\n(?!\n)/', ' ', $output);

    return $output;
  }

}
