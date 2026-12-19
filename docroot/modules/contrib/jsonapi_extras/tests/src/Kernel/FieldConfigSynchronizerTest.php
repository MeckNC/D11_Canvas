<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel;

use Drupal\Core\Config\ConfigImporter;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\Core\Config\MemoryStorage;
use Drupal\Core\Config\StorageComparer;
use Drupal\Core\Config\StorageInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\jsonapi_extras\Entity\JsonapiResourceConfig;
use Drupal\jsonapi_extras\EventSubscriber\FieldConfigIntegrityValidation;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Ensures new fields are added to existing resource config overrides.
 *
 * @group jsonapi_extras
 *
 * @see https://www.drupal.org/project/jsonapi_extras/issues/3540290
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class FieldConfigSynchronizerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'jsonapi',
    'jsonapi_extras',
    'node',
    'serialization',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
  }

  /**
   * A new field is added to the resourceFields of an existing override.
   */
  public function testNewFieldIsAddedToExistingResourceConfig(): void {
    JsonapiResourceConfig::create([
      'id' => 'node--article',
      'disabled' => FALSE,
      'path' => 'articles',
      'resourceType' => 'articles',
      'resourceFields' => [
        'title' => [
          'fieldName' => 'title',
          'publicName' => 'title',
          'enhancer' => ['id' => ''],
          'disabled' => FALSE,
        ],
      ],
    ])->save();

    FieldStorageConfig::create([
      'field_name' => 'field_new',
      'entity_type' => 'node',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_new',
      'entity_type' => 'node',
      'bundle' => 'article',
    ])->save();

    /** @var \Drupal\jsonapi_extras\Entity\JsonapiResourceConfig $resource_config */
    $resource_config = $this->container->get('entity_type.manager')
      ->getStorage('jsonapi_resource_config')
      ->load('node--article');
    $resource_fields = $resource_config->get('resourceFields');

    $this->assertArrayHasKey('field_new', $resource_fields);
    $this->assertEquals([
      'disabled' => FALSE,
      'fieldName' => 'field_new',
      'publicName' => 'field_new',
      'enhancer' => ['id' => ''],
    ], $resource_fields['field_new']);
    // The pre-existing field configuration is untouched.
    $this->assertSame('title', $resource_fields['title']['publicName']);
  }

  /**
   * Bundles without an override are left alone.
   */
  public function testFieldAddedWithoutExistingResourceConfigIsIgnored(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_new',
      'entity_type' => 'node',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_new',
      'entity_type' => 'node',
      'bundle' => 'article',
    ])->save();

    $resource_config = $this->container->get('entity_type.manager')
      ->getStorage('jsonapi_resource_config')
      ->load('node--article');
    $this->assertNull($resource_config);
  }

  /**
   * Creates the article override with a title and a field_new entry.
   */
  protected function createResourceConfig(array $extra_fields = []): void {
    $field = static fn(string $name) => [
      'fieldName' => $name,
      'publicName' => $name,
      'enhancer' => ['id' => ''],
      'disabled' => FALSE,
    ];
    $resource_fields = ['title' => $field('title')];
    foreach ($extra_fields as $name) {
      $resource_fields[$name] = $field($name);
    }
    JsonapiResourceConfig::create([
      'id' => 'node--article',
      'disabled' => FALSE,
      'path' => 'articles',
      'resourceType' => 'articles',
      'resourceFields' => $resource_fields,
    ])->save();
  }

  /**
   * Creates the field_new storage and returns a new, unsaved field config.
   */
  protected function createField(string $name = 'field_new'): FieldConfig {
    if (!FieldStorageConfig::loadByName('node', $name)) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => 'string',
      ])->save();
    }
    return FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => 'article',
    ]);
  }

  /**
   * Loads the stored resourceFields of the article override.
   */
  protected function loadResourceFields(): ?array {
    $resource_config = $this->container->get('entity_type.manager')
      ->getStorage('jsonapi_resource_config')
      ->load('node--article');
    return $resource_config?->get('resourceFields');
  }

  /**
   * Fields created while importing config are left to the incoming config.
   */
  public function testFieldInsertWhileSyncingIsIgnored(): void {
    $this->createResourceConfig();

    $field_config = $this->createField();
    $field_config->setSyncing(TRUE);
    $field_config->save();

    $this->assertEquals(['title'], array_keys($this->loadResourceFields()));
  }

  /**
   * Removing a field removes its entry and keeps the others.
   */
  public function testDeletedFieldIsRemovedFromResourceConfig(): void {
    $this->createResourceConfig();
    $field_config = $this->createField();
    $field_config->save();
    $this->assertArrayHasKey('field_new', $this->loadResourceFields());

    $field_config->delete();

    $this->assertEquals(['title'], array_keys($this->loadResourceFields()));
  }

  /**
   * Removing a field that has no entry or no override is harmless.
   */
  public function testDeletedFieldWithoutEntryOrOverrideIsIgnored(): void {
    // No override at all.
    $field_config = $this->createField();
    $field_config->save();
    $field_config->delete();
    $this->assertNull($this->loadResourceFields());

    // An override that never tracked the field.
    $this->createResourceConfig();
    $field_config = $this->createField('field_other');
    $field_config->setSyncing(TRUE);
    $field_config->save();
    $field_config->setSyncing(FALSE);
    $field_config->delete();
    $this->assertEquals(['title'], array_keys($this->loadResourceFields()));
  }

  /**
   * Fields deleted while importing config are left to the incoming config.
   */
  public function testFieldDeleteWhileSyncingIsIgnored(): void {
    $this->createResourceConfig(['field_new']);
    $field_config = $this->createField();
    $field_config->setSyncing(TRUE);
    $field_config->save();

    $field_config->delete();

    $this->assertArrayHasKey('field_new', $this->loadResourceFields());
  }

  /**
   * Deleting a bundle does not resurrect or fail on its override.
   */
  public function testDeletingBundleWithOverrideDoesNotFail(): void {
    $this->createResourceConfig();
    $this->createField()->save();

    NodeType::load('article')->delete();

    // The override depends on the bundle, so it goes away with it and must not
    // be recreated by the field delete hooks.
    $this->assertNull($this->loadResourceFields());
  }

  /**
   * A field added in the UI passes the config import integrity validation.
   */
  public function testAddedFieldPassesIntegrityValidation(): void {
    $this->enableIntegrityValidation();
    $this->createResourceConfig();
    $this->createField()->save();

    $this->assertSame([], $this->runIntegrityValidation());
  }

  /**
   * Control: the validation does flag a field missing from the override.
   */
  public function testIntegrityValidationFlagsMissingFieldEntry(): void {
    $this->enableIntegrityValidation();
    $this->createResourceConfig();
    $this->createField()->save();
    $resource_config = JsonapiResourceConfig::load('node--article');
    $resource_fields = $resource_config->get('resourceFields');
    unset($resource_fields['field_new']);
    $resource_config->set('resourceFields', $resource_fields)->save();

    $this->assertCount(1, $this->runIntegrityValidation());
  }

  /**
   * Turns on the config import integrity validation.
   */
  protected function enableIntegrityValidation(): void {
    $this->config('jsonapi_extras.settings')
      ->set('validate_configuration_integrity', TRUE)
      ->save();
  }

  /**
   * Runs the config import integrity validation for the new field.
   *
   * @return array
   *   The errors logged by the validation.
   */
  protected function runIntegrityValidation(): array {
    $config_manager = $this->container->get('config.manager');
    $field_config_name = 'field.field.node.article.field_new';
    // The incoming config has the new field but, like an export taken before
    // this fix, no entry for it in the resource override.
    $source = new MemoryStorage();
    $active = $this->container->get('config.storage');
    foreach ($active->listAll() as $name) {
      if ($name !== 'jsonapi_extras.jsonapi_resource_config.node--article') {
        $source->write($name, $active->read($name));
      }
    }
    $storage_comparer = new StorageComparer($source, $active);

    $importer = new ConfigImporter(
      $storage_comparer,
      $this->container->get('event_dispatcher'),
      $config_manager,
      $this->container->get('lock'),
      $this->container->get('config.typed'),
      $this->container->get('module_handler'),
      $this->container->get('module_installer'),
      $this->container->get('theme_handler'),
      $this->container->get('string_translation'),
      $this->container->get('extension.list.module'),
      $this->container->get('extension.list.theme'),
    );
    $validator = new FieldConfigIntegrityValidation(
      $config_manager,
      $this->container->get('entity_type.manager'),
      $this->container->get('jsonapi.resource_type.repository'),
    );
    // The field is arriving through the import.
    $changelist = ['create' => [$field_config_name], 'update' => []];
    $event = new class($importer, $changelist) extends ConfigImporterEvent {

      /**
       * Constructs the event with a fixed changelist.
       */
      public function __construct(ConfigImporter $importer, protected array $changelist) {
        parent::__construct($importer);
      }

      /**
       * {@inheritdoc}
       */
      public function getChangelist($op = NULL, $collection = StorageInterface::DEFAULT_COLLECTION) {
        return $this->changelist;
      }

    };
    $validator->onConfigImporterValidate($event);

    return $importer->getErrors();
  }

}
