<?php

namespace Drupal\solr_to_searchstax_ss_migration;

use Drupal\Component\Plugin\Discovery\CachedDiscoveryInterface;
use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelTrait;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Messenger\MessengerTrait;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Utility\Error;
use Drupal\key\KeyRepositoryInterface;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Plugin\views\filter\SearchApiFulltext;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\search_api\SearchApiException;
use Drupal\search_api\ServerInterface;
use Drupal\search_api\Task\IndexTaskManagerInterface;
use Drupal\search_api\Utility\Utility;
use Drupal\search_api_solr\SearchApiSolrException;
use Drupal\search_api_solr\SolrBackendInterface;
use Drupal\search_api_solr\SolrConnectorInterface;
use Drupal\search_api_solr\Utility\Utility as SolrUtility;
use Drupal\searchstax\Service\ApiInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ViewEntityInterface;
use Drupal\views\ViewExecutable;

// cspell:ignore recip reranker

/**
 * Provides helper methods for migrating a server to SearchStax.
 */
class MigrationHelper implements MigrationHelperInterface {

  // @todo Instead rely on CallableResolver once we depend on Drupal 10.2+.
  //   (This class is currently only serialized for the batch callbacks.)
  use DependencySerializationTrait;
  use LoggerChannelTrait;
  use MessengerTrait;
  use StringTranslationTrait;

  /**
   * Cached Solr connector plugins, keyed by server ID.
   *
   * @var \Drupal\search_api_solr\SolrBackendInterface[]
   */
  protected static array $solrBackends = [];

  /**
   * The module's utility service.
   */
  protected UtilityServiceInterface $utility;

  /**
   * The SearchStax API service.
   */
  protected ApiInterface $searchStaxApi;

  /**
   * The index task manager.
   */
  protected IndexTaskManagerInterface $indexTaskManager;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The language manager.
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * The module handler.
   */
  protected ModuleHandlerInterface $moduleHandler;

  /**
   * The key repository service, if available.
   *
   * @var \Drupal\key\KeyRepositoryInterface|null
   */
  protected ?KeyRepositoryInterface $keyRepository;

  /**
   * The autocomplete search plugin manager, if available.
   */
  protected ?PluginManagerInterface $autocompleteSearchPluginManager;

  public function __construct(
    UtilityServiceInterface $utility,
    ApiInterface $searchstax_api,
    IndexTaskManagerInterface $index_task_manager,
    EntityTypeManagerInterface $entity_type_manager,
    LanguageManagerInterface $language_manager,
    ModuleHandlerInterface $module_handler,
    ?KeyRepositoryInterface $key_repository,
    ?PluginManagerInterface $autocomplete_search_plugin_manager,
    LoggerChannelFactoryInterface $logger_factory,
    MessengerInterface $messenger,
    TranslationInterface $string_translation
  ) {
    $this->utility = $utility;
    $this->searchStaxApi = $searchstax_api;
    $this->indexTaskManager = $index_task_manager;
    $this->entityTypeManager = $entity_type_manager;
    $this->languageManager = $language_manager;
    $this->moduleHandler = $module_handler;
    $this->keyRepository = $key_repository;
    $this->autocompleteSearchPluginManager = $autocomplete_search_plugin_manager;
    $this->loggerFactory = $logger_factory;
    $this->messenger = $messenger;
    $this->stringTranslation = $string_translation;

    // Give any batch operations enough time to finish, but never shorten an
    // existing longer or unlimited limit (CLI runs default to 0 = unlimited).
    $current_limit = (int) ini_get('max_execution_time');
    if ($current_limit !== 0 && $current_limit < 600) {
      set_time_limit(600);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getLanguageTypes(
    ServerInterface $server,
    array $available_languages
  ): array {
    /** @var \Drupal\search_api_solr\SolrBackendInterface $backend */
    $backend = $server->getBackend();
    $connector = $backend->getSolrConnector();
    $files = static::getFileList($connector);
    if (!$files) {
      throw new SearchApiSolrException('No config files available.');
    }

    $language_types = [];
    $unsupported_types = [];
    $inspected_files = [
      'schema.xml',
      'schema_extra_fields.xml',
      'schema_extra_types.xml',
    ];
    libxml_use_internal_errors();
    foreach (array_intersect($files, $inspected_files) as $file) {
      try {
        $contents = $connector->getFile($file)->getBody();
        if (strpos($file, '_extra_') !== FALSE) {
          $contents = "<schema>$contents</schema>";
        }
        $dom = simplexml_load_string($contents);
        foreach (libxml_get_errors() as $error) {
          $variables = [
            '%config_file' => $file,
            '@message' => $error->message,
            '%line' => $error->line,
            '%column' => $error->column,
          ];
          $error_message = $this->t('Error parsing Solr config file %config_file: @message (line %line, column %column).',
            $variables);
          $this->messenger()->addError($error_message);
        }
        if ($dom === FALSE) {
          continue;
        }
        foreach ($dom->fieldType ?? [] as $field_type) {
          $type_name = (string) $field_type['name'];
          if (substr($type_name, 0, 5) !== 'text_') {
            continue;
          }
          $langcode = substr($type_name, 5);
          if (!isset($available_languages[$langcode])) {
            // Our best chance to identify language codes (without it becoming
            // way too complicated for this trivial information) is that they
            // should have two letters, optionally followed by "_" and a suffix.
            // Explicitly exclude "text_ws", though, the Solr fulltext type that
            // only splits on whitespace.
            if ($langcode !== 'ws' && preg_match('/^[a-z]{2}(_\w+)?$/', $langcode)) {
              $unsupported_types[] = $type_name;
            }
            continue;
          }
          $language_info = [
            'name' => $available_languages[$langcode],
            'code' => $langcode,
          ];
          foreach ($field_type->analyzer ?? [] as $analyzer) {
            foreach ($analyzer->filter ?? [] as $filter) {
              $class = (string) ($filter['class'] ?? '');
              if ($class === 'solr.StopFilterFactory') {
                $stopwords = (string) ($filter['words'] ?? '');
                if ($stopwords === '') {
                  continue;
                }
                if (($language_info['stopwords'] ?? $stopwords) !== $stopwords) {
                  $message = $this->t('Two different stopword files detected for Solr field type %field_type: %file1, %file2. Using %file1.', [
                    '%field_type' => $type_name,
                    '%file1' => $language_info['stopwords'],
                    '%file2' => $stopwords,
                  ]);
                  $this->messenger()->addWarning($message);
                }
                else {
                  if ((string) ($filter['format'] ?? '') === 'snowball') {
                    $message = $this->t('Solr field type %field_type (language %language) uses format "@format" for its stopwords file, which is not supported. Skipping stopwords for this language.', [
                      '%field_type' => $type_name,
                      '%language' => $language_info['name'],
                      '@format' => 'snowball',
                    ]);
                    $this->messenger()->addWarning($message);
                  }
                  $language_info['stopwords'] = $stopwords;
                }
              }
              elseif (in_array($class, ['solr.SynonymFilterFactory', 'solr.SynonymGraphFilterFactory'])) {
                $synonyms = (string) ($filter['synonyms'] ?? '');
                if ($synonyms === '') {
                  continue;
                }
                if (($language_info['synonyms'] ?? $synonyms) !== $synonyms) {
                  $message = $this->t('Two different synonym files detected for Solr field type %field_type: %file1, %file2. Using %file1.', [
                    '%field_type' => $type_name,
                    '%file1' => $language_info['synonyms'],
                    '%file2' => $synonyms,
                  ]);
                  $this->messenger()->addWarning($message);
                }
                else {
                  $language_info['synonyms'] = $synonyms;
                }
              }
            }
          }
          $language_types[$type_name] = $language_info;
        }
      }
      catch (\Exception $e) {
        $variables = Error::decodeException($e);
        $variables['%config_file'] = $file;
        $message = $this->t('%type while reading Solr config file %config_file: @message in %function (line %line of %file). The retrieved language information might be incomplete', $variables);
        $this->messenger()->addError($message);
      }
    }

    return [$language_types, $unsupported_types];
  }

  /**
   * Retrieves the list of config files used by a Solr server.
   *
   * @param \Drupal\search_api_solr\SolrConnectorInterface $connector
   *   The connector to the Solr server.
   * @param string|null $dir
   *   (optional) The sub-directory to list, if any.
   *
   * @return string[]
   *   A list of file names that exist on the Solr server.
   *
   * @throws \Drupal\search_api_solr\SearchApiSolrException
   *   Thrown in case of any errors.
   */
  protected static function getFileList(
    SolrConnectorInterface $connector,
    ?string $dir = NULL
  ): array {
    $prefix = isset($dir) ? "$dir/" : '';
    $response_body = $connector->getFile($dir)->getBody();
    try {
      $data = json_decode($response_body, TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $e) {
      throw new SearchApiSolrException("JsonException while parsing Solr response: {$e->getMessage()}.\nResponse: $response_body", 0, $e);
    }
    $files = [];
    foreach ($data['files'] ?? [] as $file => $info) {
      $file = "$prefix$file";
      if (!empty($info['directory'])) {
        $files = array_merge($files, static::getFileList($connector, $file));
      }
      else {
        $files[] = $file;
      }
    }
    return $files;
  }

  /**
   * {@inheritdoc}
   */
  public function getViewsDisplayOptions(ServerInterface $server): array {
    try {
      $view_storage = $this->entityTypeManager->getStorage('view');
      $index_ids = $this->entityTypeManager->getStorage('search_api_index')
        ->getQuery()
        ->accessCheck(FALSE)
        ->condition('server', $server->id())
        ->execute();
    }
    catch (PluginException $ignored) {
      // Views might not be installed, in which case there are of course no
      // options.
      return [];
    }
    $display_infos = [];
    $search_translated = preg_quote((string) $this->t('Search'), '/');
    $search_regex = "/search|$search_translated/i";
    foreach ($index_ids as $index_id) {
      /** @var \Drupal\views\ViewEntityInterface[] $views */
      $views = $view_storage->loadByProperties(['base_table' => "search_api_index_$index_id"]);
      foreach ($views as $view_id => $view) {
        $displays = $view->get('display');
        $default_display_has_fulltext_filter = static::viewsDisplayHasFulltextFilter($displays['default']);
        // Include the default display only if it is the only one (which rarely
        // ever happens).
        if (array_keys($displays) !== ['default']) {
          unset($displays['default']);
        }
        foreach ($displays as $display_id => $display) {
          $display_title = $display['display_title'] ?? $display_id;
          $label_arguments = [
            '%view_name' => $view->label(),
            '%display_title' => $display_title,
          ];
          $has_fulltext_filter = $default_display_has_fulltext_filter;
          if (!($display['display_options']['defaults']['filters'] ?? TRUE)) {
            $has_fulltext_filter = static::viewsDisplayHasFulltextFilter($display);
          }
          $display_infos["$view_id:$display_id"] = [
            'label' => $this->t('View %view_name, display %display_title', $label_arguments),
            'is_page' => $display['display_plugin'] === 'page',
            'has_fulltext_filter' => $has_fulltext_filter,
            'search_in_name' => (bool) preg_match($search_regex, "{$view->label()} $display_title"),
          ];
        }
      }
    }

    uasort($display_infos, function (array $display_1, array $display_2): int {
      foreach (['is_page', 'has_fulltext_filter', 'search_in_name'] as $key) {
        if ($display_1[$key] !== $display_2[$key]) {
          return $display_1[$key] ? -1 : 1;
        }
      }
      return strcasecmp((string) $display_1['label'], (string) $display_2['label']);
    });

    return array_map(function (array $display) {
      return $display['label'];
    }, $display_infos);
  }

  /**
   * Determines whether a Views display has a "Search: Fulltext search" filter.
   *
   * @param array $display_config
   *   The Views display configuration.
   *
   * @return bool
   *   TRUE if the display has a "Search: Fulltext search" filter, FALSE
   *   otherwise.
   */
  protected static function viewsDisplayHasFulltextFilter(array $display_config): bool {
    foreach ($display_config['display_options']['filters'] ?? [] as $filter) {
      if (($filter['plugin_id'] ?? NULL) === 'search_api_fulltext') {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function setMigrateServerBatch(
    ServerInterface $original_server,
    string $account_name,
    array $app,
    ?string $app_password,
    array $languages,
    ?string $view_and_display_id
  ): void {
    $operations = [
      [
        [$this, 'createMigratedSearchServer'],
        [
          $app,
          $account_name,
          $original_server,
          $app_password,
        ],
      ],
      [
        [$this, 'setAppLanguages'],
        [$account_name, $app['id'], $languages, $original_server->id()],
      ],
    ];
    if ($view_and_display_id) {
      [$view_id, $display_id] = explode(':', $view_and_display_id, 2);
      $languages = array_column($languages, 'code');
      $operations[] = [
        [$this, 'migrateFromView'],
        [
          $view_id,
          $display_id,
          $account_name,
          $app['id'],
          $languages,
          $original_server->id(),
        ],
      ];
    }
    batch_set([
      'operations' => $operations,
      'finished' => [$this, 'finishBatch'],
    ]);
  }

  /**
   * Creates a Search API server pointing to the given SearchStax app.
   *
   * @param array $app
   *   The SearchStax app data.
   * @param string $account_name
   *   The name of the associated SearchStax account.
   * @param \Drupal\search_api\ServerInterface $original_server
   *   The Search API server from which this one is being migrated.
   * @param string|null $app_password
   *   The app password, in case the app does not support token authentication.
   * @param array|\ArrayAccess $context
   *   (optional) The current batch context, passed by reference.
   *
   * @throws \Exception
   *   Thrown in case of any errors.
   */
  public function createMigratedSearchServer(
    array $app,
    string $account_name,
    ServerInterface $original_server,
    ?string $app_password,
    &$context = []
  ): void {
    $server_storage = $this->entityTypeManager->getStorage('search_api_server');
    $server_id = $this->utility->findNewEntityId('searchstax_server', $server_storage);

    /* @see \Drupal\searchstax\Plugin\SolrConnector\SearchStaxConnector::validateConfigurationForm() */
    if (!preg_match('@https://([^/:]+)/([^/]+)/([^/]+)/(update|select)$@', $app['update_endpoint'], $matches)) {
      // There is nothing the user could do about this, if it ever happens. It
      // just seems either the API responses changed or we have an error in the
      // regular expression above. In either case, only the module maintainers
      // will be able to fix this.
      throw new \Exception("The app’s update endpoint has an invalid format: \"{$app['update_endpoint']}\". Please contact SearchStax support.");
    }
    $connector_config = [
      'scheme' => 'https',
      'host' => $matches[1],
      'port' => 443,
      'context' => $matches[2],
      'core' => $matches[3],
    ];

    if (!empty($app['index_write_token'])) {
      $connector_id = 'searchstax';

      // Check if Key module is enabled.
      if ($this->keyRepository) {
        // Create a unique key for this migrated server's connector credentials.
        $key_id = 'searchstax_connector_migrated_' . $server_id;

        // Check if the key entity already exists.
        $key_storage = $this->entityTypeManager->getStorage('key');
        /** @var \Drupal\key\KeyInterface $existing_key */
        $existing_key = $key_storage->load($key_id);

        // If the key exists, make sure it contains the correct information.
        // Otherwise, we need to create a new one after all.
        if ($existing_key) {
          $key_data = json_decode($existing_key->getKeyValue(), TRUE);
          if (
            ($key_data['update_endpoint'] ?? NULL) !== $app['update_endpoint']
            || ($key_data['update_token'] ?? NULL) !== $app['index_write_token']
          ) {
            $this->messenger()->addWarning($this->t('Existing key %key_id did not contain the correct connection information. Creating a new key instead.', [
              '%key_id' => $key_id,
            ]));
            $existing_key = NULL;
            $key_id = $this->utility->findNewEntityId($key_id, $key_storage);
          }
        }

        if (!$existing_key) {
          // Create new key entity with JSON credentials.
          $credentials = [
            'update_endpoint' => $app['update_endpoint'],
            'update_token' => $app['index_write_token'],
          ];
          $key_storage->create([
            'id' => $key_id,
            'label' => 'SearchStax connector credentials for migrated server',
            'description' => 'Stores SearchStax connector credentials (update endpoint and token) for migrated server.',
            'key_type' => 'authentication',
            'key_type_settings' => [],
            'key_provider' => 'config',
            'key_provider_settings' => [
              'key_value' => json_encode($credentials),
            ],
            'key_input' => 'text_field',
            'key_input_settings' => [],
          ])->save();
        }

        // Set "key_id" instead of plain-text credentials.
        $connector_config['key_id'] = $key_id;
        unset(
          $connector_config['host'],
          $connector_config['context'],
          $connector_config['core'],
        );
      }
      else {
        // Key module not enabled, use direct credentials.
        $connector_config['update_endpoint'] = $app['update_endpoint'];
        $connector_config['update_token'] = $app['index_write_token'];
      }
    }
    else {
      $connector_id = 'solr_cloud_basic_auth';
      $connector_config['username'] = $app['engine_username'];
      $connector_config['password'] = $app_password;
    }

    /** @var \Drupal\search_api\ServerInterface $new_server */
    $new_server = $server_storage->create([
      'id' => $server_id,
      'name' => $this->t('SearchStax server (app @app)', ['@app' => $app['name']]),
      'description' => $this->t("Connects to the %app SearchStax app (account %account).\n\nMigrated from the %original_server server.",
        [
          '%app' => $app['name'],
          '%account' => $account_name,
          '%original_server' => $original_server->label() ?? $original_server->id(),
        ]),
      'backend' => 'search_api_solr',
      'backend_config' => [
        'connector' => $connector_id,
        'connector_config' => $connector_config,
      ] + $original_server->getBackendConfig(),
    ]);
    $new_server->save();
    $backend = $new_server->getBackend();
    if (!($backend instanceof SolrBackendInterface)) {
      $new_server->delete();
      throw new \Exception("New server did not have Solr as its backend – actual backend was \"{$new_server->getBackendId()}\".");
    }
    $context['results']['new_server'] = $new_server;
    $message = $this->t('Successfully created search server <a href=":url">@name</a>.', [
      '@name' => $new_server->label(),
      ':url' => $new_server->toUrl('canonical')->toString(),
    ]);
    $context['results']['messages'][] = [$message];

    $this->utility->addMigratedServer($original_server->id(), $new_server->id());

    if (!$backend->getSolrConnector()->pingCore()) {
      $message = $this->t('Unable to reach the Solr server (yet). Please make sure the server was created with the correct configuration.');
      $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
    }
  }

  /**
   * Sets the languages used by the given SearchStax app.
   *
   * Will also add stopwords and synonyms for those languages, if available.
   *
   * @param string $account_name
   *   The name of the SearchStax account.
   * @param int $app_id
   *   The ID of the SearchStax app.
   * @param array[] $language_types
   *   An associative array, keyed by type name and containing as values
   *   associative arrays of language information with the following keys:
   *   - name: The (English) name of the language.
   *   - code: The language code.
   *   - stopwords: (optional) The stopwords file for this language on the Solr
   *     server.
   *   - synonyms: (optional) The synonyms file for this language on the Solr
   *     server.
   * @param string $original_server_id
   *   The ID of the original Search API server from which to migrate.
   * @param array|\ArrayAccess $context
   *   (optional) The current batch context, passed by reference.
   *
   * @throws \Exception
   *   Thrown in case of any errors.
   */
  public function setAppLanguages(
    string $account_name,
    int $app_id,
    array $language_types,
    string $original_server_id,
    &$context = []
  ): void {
    // At the first call of this method, we queue up some more operations which
    // we then just have to execute.
    $sandbox = &$context['sandbox'];
    if (isset($sandbox['operations'])) {
      $operation = array_shift($sandbox['operations']);
      if (!$operation) {
        $context['finished'] = 1;
        return;
      }
      [$callback, $args, $success_message] = $operation;
      // Shorthand for methods on the API class.
      if (is_string($callback) && !function_exists($callback)) {
        $callback = [$this->searchStaxApi, $callback];
      }
      $callback(...$args);
      $context['results']['messages'][] = [$success_message];
      $context['message'] = $success_message;
      $context['finished'] = 1 - (count($sandbox['operations']) / $sandbox['total']);
      return;
    }

    $languages = [];
    $stopword_files = [];
    $synonym_files = [];
    foreach ($language_types as $language_info) {
      ['name' => $name, 'code' => $code] = $language_info;
      $languages[$code] = [
        'name' => $name,
        'language_code' => $code,
      ];
      if (!empty($language_info['stopwords'])) {
        $stopword_files[$code] = $language_info['stopwords'];
      }
      if (!empty($language_info['synonyms'])) {
        $synonym_files[$code] = $language_info['synonyms'];
      }
    }
    // Set a default language.
    $candidates = [
      $this->languageManager->getDefaultLanguage()->getId(),
      $this->languageManager->getCurrentLanguage()->getId(),
      NULL,
    ];
    foreach (array_unique($candidates) as $langcode) {
      if ($langcode === NULL) {
        $langcode = key($languages);
      }
      if (!empty($languages[$langcode])) {
        $languages[$langcode]['default'] = TRUE;
        break;
      }
    }

    $sandbox['operations'] = [];
    $sandbox['operations'][] = [
      /* @see \Drupal\searchstax\Service\ApiInterface::setLanguages() */
      'setLanguages',
      [
        $account_name,
        $app_id,
        array_values($languages),
      ],
      $this->t('Enabled the following languages in the SearchStax app: @languages', [
        '@languages' => implode(', ', array_column($languages, 'name')),
      ]),
    ];
    foreach ($stopword_files as $langcode => $file) {
      $sandbox['operations'][] = [
        [$this, 'addStopwordsToApp'],
        [
          $account_name,
          $app_id,
          $langcode,
          $file,
          $original_server_id,
        ],
        $this->t('Added %language stopwords to the SearchStax app.', [
          '%language' => $languages[$langcode]['name'],
        ]),
      ];
    }
    foreach ($synonym_files as $langcode => $file) {
      $sandbox['operations'][] = [
        [$this, 'addSynonymsToApp'],
        [
          $account_name,
          $app_id,
          $langcode,
          $file,
          $original_server_id,
        ],
        $this->t('Added %language synonyms to the SearchStax app.', [
          '%language' => $languages[$langcode]['name'],
        ]),
      ];
    }
    $sandbox['total'] = count($sandbox['operations']);
    $context['message'] = $this->t('Queued language operations');
    $context['finished'] = $sandbox['operations'] ? 0 : 1;
  }

  /**
   * Adds stopwords for a specific language to a SearchStax app.
   *
   * @param string $account_name
   *   The name of the SearchStax account.
   * @param int $app_id
   *   The ID of the SearchStax app.
   * @param string $langcode
   *   The language code for which to add stopwords.
   * @param string $stopwords_file
   *   The stopwords file on the Solr server.
   * @param string $original_server_id
   *   The ID of the original Search API server from which to migrate.
   *
   * @throws \Exception
   *   Thrown in case of any errors.
   */
  protected function addStopwordsToApp(
    string $account_name,
    int $app_id,
    string $langcode,
    string $stopwords_file,
    string $original_server_id
  ): void {
    $file_contents = static::getSolrBackend($original_server_id)
      ->getSolrConnector()
      ->getFile($stopwords_file)->getBody();
    $lines = preg_split('/\r?\n|\r/', $file_contents);
    $stopwords = [];
    foreach (array_map('trim', $lines) as $line) {
      if ($line !== '' && $line[0] !== '#') {
        $stopwords[] = $line;
      }
    }
    $stopwords = array_values(array_unique($stopwords));
    $this->searchStaxApi->setStopwords($account_name, $app_id, $langcode, $stopwords);
  }

  /**
   * Adds synonyms for a specific language to a SearchStax app.
   *
   * @param string $account_name
   *   The name of the SearchStax account.
   * @param int $app_id
   *   The ID of the SearchStax app.
   * @param string $langcode
   *   The language code for which to add synonyms.
   * @param string $synonyms_file
   *   The synonyms file on the Solr server.
   * @param string $original_server_id
   *   The ID of the original Search API server from which to migrate.
   *
   * @throws \Exception
   *   Thrown in case of any errors.
   */
  protected function addSynonymsToApp(
    string $account_name,
    int $app_id,
    string $langcode,
    string $synonyms_file,
    string $original_server_id
  ): void {
    $file_contents = static::getSolrBackend($original_server_id)
      ->getSolrConnector()
      ->getFile($synonyms_file)->getBody();
    $lines = preg_split('/\r?\n|\r/', $file_contents);
    $synonyms = [];
    foreach (array_map('trim', $lines) as $line) {
      if ($line !== '' && $line[0] !== '#') {
        $synonyms[] = $line;
      }
    }
    $synonyms = array_values(array_unique($synonyms));
    $this->searchStaxApi->setSynonyms($account_name, $app_id, $langcode, $synonyms);
  }

  /**
   * Migrates search settings from the given search view.
   *
   * @param string $view_id
   *   The ID of the search view.
   * @param string $display_id
   *   The ID of the view display.
   * @param string $account_name
   *   The name of the SearchStax account.
   * @param int $app_id
   *   The ID of the SearchStax app.
   * @param string[] $langcodes
   *   The language codes for which to migrate settings.
   * @param string $original_server_id
   *   The ID of the original Search API server from which to migrate.
   * @param array|\ArrayAccess $context
   *   (optional) The current batch context, passed by reference.
   *
   * @throws \Exception
   *   Thrown in case of any errors.
   */
  public function migrateFromView(
    string $view_id,
    string $display_id,
    string $account_name,
    int $app_id,
    array $langcodes,
    string $original_server_id,
    &$context = []
  ): void {
    // At the first call of this method, we queue up some more operations which
    // we then just have to execute.
    $sandbox = &$context['sandbox'];
    if (isset($sandbox['operations'])) {
      $operation = array_shift($sandbox['operations']);
      if (!$operation) {
        $context['finished'] = 1;
        return;
      }
      [$callback, $args, $success_message] = $operation + [2 => NULL];
      // Shorthand for methods on the API class.
      if (is_string($callback) && !function_exists($callback)) {
        $callback = [$this->searchStaxApi, $callback];
      }
      $callback(...$args);
      if ($success_message) {
        $context['results']['messages'][] = [$success_message];
        $context['message'] = $success_message;
      }
      $context['finished'] = 1 - (count($sandbox['operations']) / $sandbox['total']);
      return;
    }

    $sandbox['operations'] = [];
    /** @var \Drupal\views\ViewEntityInterface $view */
    $view = $this->entityTypeManager->getStorage('view')->load($view_id);
    $view_executable = $view->getExecutable();
    $view_executable->setDisplay($display_id);
    $display = $view_executable->getDisplay();

    $solr_backend = static::getSolrBackend($original_server_id);
    $index = SearchApiQuery::getIndexFromTable($view->get('base_table'), $this->entityTypeManager);
    if (!$index) {
      $message = $this->t('No search index associated with view %view. Could not migrate searched fields, displayed fields and sorts to the SearchStax app.', [
        '%view' => $view->label() ?: $view_id,
      ]);
      $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
      return;
    }
    $solr_field_mappings = [];
    foreach ($langcodes as $langcode) {
      $solr_field_mappings[$langcode] = $solr_backend->getLanguageSpecificSolrFieldNames($langcode, $index);
    }
    $indexed_fields = $index->getFields(TRUE);
    /** @var \Drupal\search_api\Item\FieldInterface[][] $fields_by_datasource_and_path */
    $fields_by_datasource_and_path = [];
    foreach ($indexed_fields as $field) {
      $fields_by_datasource_and_path["{$field->getDatasourceId()}"][$field->getPropertyPath()] = $field;
    }

    // Migrate the searched fields.
    $fulltext_filter_found = FALSE;
    foreach ($display->getHandlers('filter') as $filter) {
      if (!($filter instanceof SearchApiFulltext)) {
        continue;
      }
      $fulltext_filter_found = TRUE;
      $searched_fields = $filter->options['fields'] ?: $index->getFulltextFields();
      if (!$searched_fields) {
        $message = $this->t('Search index associated with view %view has no fulltext fields configured. Could not migrate searched fields to SearchStax app.', [
          '%view' => $view->label() ?: $view_id,
        ]);
        $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
        break;
      }

      // If Solr’s BoostMoreRecent processor is enabled for the search index, we
      // want to add boost functions accordingly.
      /* @see \Drupal\search_api_solr\Plugin\search_api\processor\BoostMoreRecent */
      $processor_id = 'solr_boost_more_recent';
      if ($index->isValidProcessor($processor_id)) {
        $boost_more_recent_config = $index->getProcessor($processor_id)->getConfiguration();
      }

      foreach ($solr_field_mappings as $langcode => $solr_field_mapping) {
        $solr_fields = array_intersect_key($solr_field_mapping, array_flip($searched_fields));
        $field_boosts = [];
        foreach ($solr_fields as $field_id => $solr_field_name) {
          $field = $indexed_fields[$field_id] ?? NULL;
          $field_boosts[$solr_field_name] = $field ? $field->getBoost() : 1;
        }
        $date_field_boosts = [];
        foreach ($boost_more_recent_config['boosts'] ?? [] as $field_id => $boost_config) {
          if (!empty($solr_field_mapping[$field_id])) {
            $date_field_boosts[$solr_field_mapping[$field_id]] = $boost_config;
          }
        }
        $sandbox['operations'][] = [
          [$this, 'setSearchedFields'],
          [$account_name, $app_id, $langcode, $field_boosts, $date_field_boosts],
          $this->t('Set the searched fields for language code "@langcode".', [
            '@langcode' => $langcode,
          ]),
        ];
      }
      break;
    }
    if (!$fulltext_filter_found) {
      $message = $this->t('Search view %view has no fulltext filter configured. Could not migrate searched fields to SearchStax app.', [
        '%view' => $view->label() ?: $view_id,
      ]);
      $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
    }

    if ($display->usesFields()) {
      $fields = [];
      foreach ($display->getHandlers('field') as $field_handler) {
        if (!($field_handler instanceof FieldPluginBase)) {
          continue;
        }
        $search_api_field = NULL;
        if (!empty($field_handler->definition['search_api field'])) {
          $search_api_field = $field_handler->definition['search_api field'];
        }
        elseif (method_exists($field_handler, 'getCombinedPropertyPath')) {
          [$datasource_id, $path] = Utility::splitCombinedId($field_handler->getCombinedPropertyPath());
          if (isset($fields_by_datasource_and_path[$datasource_id][$path])) {
            $search_api_field = $fields_by_datasource_and_path[$datasource_id][$path]->getFieldIdentifier();
          }
        }
        if ($search_api_field !== NULL) {
          $fields[$search_api_field] = $field_handler->label();
        }
      }
      if ($fields) {
        foreach ($solr_field_mappings as $langcode => $solr_field_mapping) {
          $displayed_fields = [];
          foreach ($fields as $field_id => $label) {
            if (empty($solr_field_mapping[$field_id])) {
              continue;
            }
            $displayed_fields[] = [
              'name' => $solr_field_mapping[$field_id],
              'title' => $label,
            ];
          }
          if ($displayed_fields) {
            $sandbox['operations'][] = [
              /* @see \Drupal\searchstax\Service\ApiInterface::setResultFields() */
              'setResultFields',
              [$account_name, $app_id, $langcode, $displayed_fields],
              $this->t('Set the displayed result fields for language code "@langcode".', [
                '@langcode' => $langcode,
              ]),
            ];
          }
        }
      }
      else {
        $message = $this->t('Failed to match any displayed fields of search view %view to indexed fields. Could not migrate displayed fields to SearchStax app.', [
          '%view' => $view->label() ?: $view_id,
        ]);
        $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
      }
    }
    else {
      $message = $this->t('Search view %view does not use fields. Could not migrate displayed fields to SearchStax app.', [
        '%view' => $view->label() ?: $view_id,
      ]);
      $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
    }

    $sort_fields = [];
    $is_exposed = FALSE;
    $exposed_form = $display->getPlugin('exposed_form');
    $sort_order_exposed = !empty($exposed_form->options['expose_sort_order']);
    $sort_orders = [
      'asc' => $exposed_form->options['sort_asc_label'] ?? $this->t('Asc'),
      'desc' => $exposed_form->options['sort_desc_label'] ?? $this->t('Desc'),
    ];
    /** @var \Drupal\views\Plugin\views\sort\SortPluginBase $sort_handler */
    foreach ($display->getHandlers('sort') as $sort_handler) {
      $field_id = $sort_handler->realField;
      if (empty($indexed_fields[$field_id])) {
        continue;
      }
      $is_exposed = $is_exposed || $sort_handler->isExposed();
      $label = $sort_handler->options['expose']['label'] ?? $indexed_fields[$field_id]->getLabel();
      if ($sort_handler->isExposed() && $sort_order_exposed) {
        foreach ($sort_orders as $order => $order_label) {
          $sort_fields[] = [
            'name' => $field_id,
            'order' => $order,
            'label' => "$label ($order_label)",
          ];
        }
      }
      else {
        $sort_fields[] = [
          'name' => $field_id,
          'order' => strtolower($sort_handler->options['order']),
          'label' => $label,
        ];
      }
    }
    if ($sort_fields) {
      foreach ($solr_field_mappings as $langcode => $solr_field_mapping) {
        $vars = ['@langcode' => $langcode];
        $sandbox['operations'][] = [
          /* @see \Drupal\searchstax\Service\ApiInterface::enableSortSelect() */
          'enableSortSelect',
          [$account_name, $app_id, $langcode, $is_exposed],
          $is_exposed
            ? $this->t('Enabled sorting via a dropdown select for language code "@langcode".', $vars)
            : $this->t('Disabled sorting via a dropdown select for language code "@langcode".', $vars),
        ];
        $solr_sort_fields = [];
        $query = $index->query()->setLanguages([$langcode]);
        $sort_field_mapping = [];
        foreach ($solr_field_mapping as $search_api_field => $solr_field) {
          $sort_field_mapping[$search_api_field][$langcode] = $solr_field;
        }
        foreach ($sort_fields as $sort_field) {
          $sort_field['name'] = SolrUtility::getSortableSolrField(
            $sort_field['name'],
            $sort_field_mapping,
            $query,
          );
          $solr_sort_fields[] = $sort_field;
        }
        $sandbox['operations'][] = [
          /* @see \Drupal\searchstax\Service\ApiInterface::setSorts() */
          'setSorts',
          [$account_name, $app_id, $langcode, $solr_sort_fields],
          $this->t('Set the sort field(s) for language code "@langcode".', $vars),
        ];
      }
    }
    else {
      $message = $this->t('No Solr sort fields found for search view %view. Could not migrate sorts to SearchStax app.', [
        '%view' => $view->label() ?: $view_id,
      ]);
      $context['results']['messages'][] = [$message, MessengerInterface::TYPE_WARNING];
    }

    // Publish sort and display settings.
    foreach ($langcodes as $langcode) {
      $sandbox['operations'][] = [
        /* @see \Drupal\searchstax\Service\ApiInterface::publishStopwordsSynonymsAndResultSettings() */
        'publishStopwordsSynonymsAndResultSettings',
        [$account_name, $app_id, $langcode],
      ];
    }

    $sandbox['total'] = count($sandbox['operations']);
    $context['message'] = $this->t('Queued view migration operations');
    $context['finished'] = $sandbox['operations'] ? 0 : 1;
  }

  /**
   * Retrieves the Solr backend plugin for the given search server.
   *
   * @param string $server_id
   *   The search server's ID.
   *
   * @return \Drupal\search_api_solr\SolrBackendInterface
   *   The Solr backend plugin.
   *
   * @throws \Drupal\search_api\SearchApiException
   *   Thrown in case the search server does not exist or is not a Solr server.
   */
  protected static function getSolrBackend(string $server_id): SolrBackendInterface {
    if (isset(static::$solrBackends[$server_id])) {
      return static::$solrBackends[$server_id];
    }
    $server = Server::load($server_id);
    if ($server) {
      $backend = $server->getBackend();
      if ($backend instanceof SolrBackendInterface) {
        static::$solrBackends[$server_id] = $backend;
        return static::$solrBackends[$server_id];
      }
    }
    throw new SearchApiException("Search server \"$server_id\" does not exist or is not a Solr server.");
  }

  /**
   * Sets the searched fields for the specified relevance model.
   *
   * @param string $account_name
   *   The account name.
   * @param int $app_id
   *   The app ID.
   * @param string $langcode
   *   The language code.
   * @param array<string, float> $field_boosts
   *   An associative array mapping Solr field names to their boost values.
   * @param array<string, array> $date_field_boosts
   *   An array mapping Solr field names to date field boost configs.
   *
   * @throws \Drupal\searchstax\Exception\SearchStaxException
   *   Thrown if there is no active login or if another problem occurred.
   */
  protected function setSearchedFields(
    string $account_name,
    int $app_id,
    string $langcode,
    array $field_boosts,
    array $date_field_boosts
  ): void {
    $model_id = $this->searchStaxApi->getOrCreateDefaultRelevanceModel($account_name, $app_id, $langcode);
    $this->searchStaxApi->setSearchedFields($account_name, $app_id, $langcode, $model_id, array_keys($field_boosts));
    $this->searchStaxApi->publishRelevanceModel($account_name, $app_id, $langcode, $model_id);

    // Migrate various types of boosts to the model’s Ranking config.
    $ranking = [
      'fields' => [],
      'modelIds' => [
        $model_id,
      ],
      'rankingEnabled' => TRUE,
      'semanticRerankerEnabled' => FALSE,
    ];

    // This will apply the Solr backend’s default per-document boost to searches
    // when using the /emselect endpoint.
    $ranking['fields'][] = [
      'name' => 'boost_document',
      'value' => '',
      'boost' => 1,
      'type' => 'function',
    ];

    // Add date field boosting, if configured.
    /** @see \Drupal\search_api_solr\Plugin\search_api\processor\BoostMoreRecent::preprocessSearchQuery() */
    foreach ($date_field_boosts as $solr_field_name => $boost) {
      if (!empty($boost['support_future_dates'])) {
        $formula = 'recip(abs(ms(%s,%s)),%s,%.3F,%3F)';
      }
      else {
        $formula = 'recip(ms(%s,%s),%s,%.3F,%3F)';
      }
      $function = sprintf($formula, $boost['resolution'], $solr_field_name, $boost['m'], $boost['a'], $boost['b']);
      $ranking['fields'][] = [
        'name' => $function,
        'value' => '',
        'boost' => (int) ceil($boost['boost']),
        'type' => 'function',
      ];
    }

    // Add all non-default field boosts.
    foreach ($field_boosts as $field => $boost) {
      // SearchStax only supports integer boost values.
      $boost = (int) ceil($boost);
      if ($boost != 1) {
        $ranking['fields'][] = [
          'name' => $field,
          'value' => '',
          'boost' => $boost,
          'type' => 'field',
        ];
      }
    }
    $this->searchStaxApi->saveRankings($account_name, $app_id, $langcode, $model_id, $ranking);
    $this->searchStaxApi->publishRankings($account_name, $app_id, $langcode, $model_id);
  }

  /**
   * Finishing callback for the migration batch.
   *
   * @param bool $success
   *   TRUE if all batch operations succeeded, FALSE otherwise.
   * @param array $results
   *   The "results" key of the batch context.
   */
  public function finishBatch(bool $success, array $results): void {
    foreach ($results['messages'] ?? [] as $add_message_args) {
      $this->messenger()->addMessage(...$add_message_args);
    }
    if ($success) {
      $this->messenger()->addStatus($this->t('Migration finished successfully.'));
    }
    else {
      /** @var \Drupal\search_api\ServerInterface|null $new_server */
      $new_server = $results['new_server'] ?? NULL;
      if ($new_server) {
        $vars = ['%name' => $new_server->label()];
        try {
          $new_server->delete();
          $this->messenger()->addError($this->t('Migration failed. The newly created search server %name was deleted again.', $vars));
        }
        catch (EntityStorageException $e) {
          // @todo Remove once we depend on Drupal 10.1+.
          if (method_exists(Error::class, 'logException')) {
            Error::logException($this->getLogger('solr_to_searchstax_ss_migration'), $e, '%type while deleting search server %name: @message in %function (line %line of %file).', $vars);
          }
          else {
            /* @noinspection PhpUndefinedFunctionInspection */
            watchdog_exception('solr_to_searchstax_ss_migration', $e, '%type while deleting search server %name: @message in %function (line %line of %file).', $vars);
          }
          $this->messenger()->addError($this->t('Migration failed.'));
        }
      }
      else {
        $this->messenger()->addError($this->t('Migration failed.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function createIndexCopy(
    IndexInterface $original_index,
    string $new_server_id
  ): IndexInterface {
    $index_storage = $this->entityTypeManager->getStorage('search_api_index');
    $new_index_values = $original_index->toArray();
    unset(
      $new_index_values['uuid'],
      $new_index_values['dependencies'],
      $new_index_values['third_party_settings']['solr_search'],
      $new_index_values['_core'],
    );
    $new_index_values['id'] = $this->utility->findNewEntityId('searchstax_index', $index_storage);
    $new_index_values['name'] = $this->t('SearchStax index');
    $new_index_values['description'] = $this->t('Copy of index %name.', [
      '%name' => $original_index->label(),
    ]);
    $new_index_values['server'] = $new_server_id;

    /** @var IndexInterface $new_index */
    // @todo Use EntityInterface::createDuplicate() instead?
    $new_index = $index_storage->create($new_index_values);
    $new_index->save();

    $this->utility->addCopiedIndex($original_index->id(), $new_index->id());

    return $new_index;
  }

  /**
   * {@inheritdoc}
   */
  public function getBrokenViewsHandlers(ViewExecutable $view): array {
    $handler_types = [
      'argument',
      'empty',
      'field',
      'filter',
      'footer',
      'header',
      'relationship',
      'sort',
    ];
    $broken = [];
    $view->initDisplay();
    /** @var \Drupal\views\Plugin\views\display\DisplayPluginInterface $display */
    foreach ($view->displayHandlers as $display_id => $display) {
      foreach ($handler_types as $type) {
        if ($display->isDefaulted($type)) {
          continue;
        }
        foreach ($display->getHandlers($type) as $key => $handler) {
          if ($handler->broken()) {
            $broken[] = "$display_id.$type.$key";
          }
        }
      }
    }
    return $broken;
  }

  /**
   * {@inheritdoc}
   */
  public function checkIndexingComplete(IndexInterface $index): ?MarkupInterface {
    if (!$this->indexTaskManager->isTrackingComplete($index)) {
      return $this->t('Warning: Tracking is not complete on the target index. It is advised to finish tracking and indexing before switching a view to use this index.');
    }
    $tracker = $index->getTrackerInstance();
    $remaining = $tracker->getRemainingItemsCount();
    $total = $tracker->getTotalItemsCount();
    if ($remaining > 0 && ($remaining / (float) $total) > 0.1) {
      return $this->t('Warning: @remaining of @total items remain to be indexed on the target index. It is advised to finish indexing before switching a view to use this index.', [
        '@remaining' => $remaining,
        '@total' => $total,
      ]);
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function switchViewToNewIndex(
    ViewEntityInterface $view,
    string $old_index_id,
    string $new_index_id
  ): void {
    $view->set('base_table', "search_api_index_$new_index_id");

    foreach ($view->toArray() as $key => $value) {
      if (is_array($value) && $this->switchViewTables($value, $old_index_id, $new_index_id)) {
        $view->set($key, $value);
      }
    }
  }

  /**
   * Switches Views data tables in "table" keys recursively.
   *
   * @param array $config
   *   The config array, passed by reference.
   * @param string $from
   *   The original index ID.
   * @param string $to
   *   The new index ID.
   *
   * @return bool
   *   TRUE if any replacements occurred, FALSE otherwise.
   */
  protected function switchViewTables(array &$config, string $from, string $to): bool {
    $changed = FALSE;
    if (is_string($config['table'] ?? NULL)) {
      $new_table = preg_replace("/^(search_api_(?:index|datasource)_)$from(_\w+)?\$/", "\$1$to\$2", $config['table']);
      if ($new_table !== $config['table']) {
        $changed = TRUE;
        $config['table'] = $new_table;
      }
    }
    foreach ($config as &$value) {
      if (is_array($value) && $this->switchViewTables($value, $from, $to)) {
        $changed = TRUE;
      }
    }
    return $changed;
  }

  /**
   * {@inheritdoc}
   */
  public function viewsIndexSwitchResaveAffectedFacets(ViewEntityInterface $view): array {
    if (!$this->moduleHandler->moduleExists('facets')) {
      return [];
    }

    $view_executable = $view->getExecutable();
    $view_executable->initDisplay();
    $facet_source_ids = [];
    /** @var \Drupal\views\Plugin\views\display\DisplayPluginInterface $display */
    foreach ($view_executable->displayHandlers as $display_id => $display) {
      $display_type = $display->getPluginId();
      if ($display_type === 'rest_export') {
        $display_type = 'rest';
      }
      $facet_source_ids[] = "search_api:views_{$display_type}__{$view->id()}__$display_id";
    }

    if (!$facet_source_ids) {
      return [];
    }

    try {
      $facets_storage = $this->entityTypeManager->getStorage('facets_facet');
    }
    catch (PluginException $ignored) {
      return [];
    }
    $facet_ids = $facets_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('facet_source_id', $facet_source_ids, 'IN')
      ->execute();
    if (!$facet_ids) {
      return [];
    }
    $failed_facets = [];
    foreach ($facets_storage->loadMultiple($facet_ids) as $facet) {
      try {
        $facet->save();
      }
      catch (EntityStorageException $ignored) {
        $failed_facets[] = $facet;
      }
    }
    return $failed_facets;
  }

  /**
   * Switches the index set for any autocomplete search linked to the view.
   *
   * @param ViewEntityInterface $view
   *   The view that was just switched to a new index.
   * @param string $to_index_id
   *   The ID of the search index to which the view was switched.
   *
   * @throws \Exception
   *   Thrown in case of any errors.
   */
  public function viewsIndexSwitchAdaptAffectedAutocompleteSearches(
    ViewEntityInterface $view,
    string $to_index_id
  ): void {
    if (!$this->moduleHandler->moduleExists('search_api_autocomplete')) {
      return;
    }

    // Since we just switched the view to the new index, the autocomplete
    // search plugin might still point to the wrong index due to caching.
    // Clear the cache so this does not prevent us from saving the search
    // entity with the new index ID.
    if ($this->autocompleteSearchPluginManager instanceof CachedDiscoveryInterface) {
      $this->autocompleteSearchPluginManager->clearCachedDefinitions();
    }

    // This should only ever produce a single search entity (if any), but just
    // as easy to also cover a hypothetical case in which multiple entities
    // match.
    $search_storage = $this->entityTypeManager
      ->getStorage('search_api_autocomplete_search');
    $search_ids = $search_storage->getQuery()
      ->accessCheck(FALSE)
      ->exists("search_settings.views:{$view->id()}")
      ->execute();
    foreach ($search_storage->loadMultiple($search_ids) as $search) {
      $search->set('index_id', $to_index_id)->save();
    }
  }

}
