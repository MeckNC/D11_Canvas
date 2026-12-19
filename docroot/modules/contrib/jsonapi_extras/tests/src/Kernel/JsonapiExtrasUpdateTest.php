<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi_extras\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;

/**
 * Tests the update functions in jsonapi_extras.install.
 *
 * @group jsonapi_extras
 */
#[Group('jsonapi_extras')]
#[RunTestsInSeparateProcesses]
class JsonapiExtrasUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'serialization',
    'jsonapi',
    'jsonapi_extras',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once __DIR__ . '/../../../jsonapi_extras.install';
  }

  /**
   * Tests that update 9002 grants the new permission to the right roles.
   */
  public function testUpdate9002GrantsDedicatedPermission(): void {
    $site_admin = Role::create([
      'id' => 'site_admin',
      'label' => 'Site administrator',
    ]);
    $site_admin->grantPermission('administer site configuration');
    $site_admin->save();

    $editor = Role::create([
      'id' => 'editor',
      'label' => 'Editor',
    ]);
    $editor->grantPermission('access administration pages');
    $editor->save();

    jsonapi_extras_update_9002();

    $role_storage = $this->container->get('entity_type.manager')->getStorage('user_role');
    $role_storage->resetCache();

    $site_admin = $role_storage->load('site_admin');
    $this->assertTrue($site_admin->hasPermission('administer json api extra configuration'), 'Roles with "administer site configuration" are granted the new permission.');
    $this->assertContains('administer json api extra configuration', $site_admin->getPermissions());

    $editor = $role_storage->load('editor');
    $this->assertFalse($editor->hasPermission('administer json api extra configuration'), 'Roles without "administer site configuration" are not granted the new permission.');
  }

}
