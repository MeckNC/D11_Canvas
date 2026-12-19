<?php

namespace Drupal\Tests\entity_clone\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Tests entity clone access.
 *
 * @group entity_clone
 */
class EntityCloneAccessTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'user',
    'entity_clone',
    'system',
    'language',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installSchema('system', ['sequences']);
    $this->installSchema('node', ['node_access']);

    $this->installConfig([
      'node',
      'user',
      'system',
      'entity_clone',
      'language',
    ]);

    // Call the user module install process that creates the anonymous user
    // and user 1.
    $this->container->get('module_handler')->loadInclude('user', 'install');
    user_install();

    $node_type = NodeType::create([
      'type' => 'page',
      'id' => 'page',
    ]);
    $node_type->save();
  }

  /**
   * Tests that users need to have the correct permissions to clone an entity.
   */
  public function testCloneAccess() {
    $cloneable_entities_config = $this->container->get('config.factory')->getEditable('entity_clone.cloneable_entities');
    $cloneable_entities_config->set('cloneable_entities', ['node'])->save();
    $node = Node::create([
      'type' => 'page',
      'title' => 'My node to clone',
      'status' => TRUE,
    ]);
    $node->save();

    $user_no_permissions = $this->createUser(['access content']);
    $user_that_can_create = $this->createUser([
      'access content',
      'create page content',
    ]);
    $user_that_can_clone = $this->createUser([
      'access content',
      'clone node entity',
    ]);
    $user_that_can_do_both = $this->createUser([
      'access content',
      'clone node entity',
      'create page content',
    ]);

    $url = $node->toUrl('clone-form');

    $access_control_handler = $this->container->get('entity_type.manager')->getAccessControlHandler('node');

    // The user without permissions can view the content but cannot clone.
    $this->assertTrue($access_control_handler->access($node, 'view', $user_no_permissions));
    $this->assertFalse($access_control_handler->access($node, 'clone', $user_no_permissions));
    $this->assertFalse($url->access($user_no_permissions));

    // The user that can create content, cannot clone.
    $this->assertTrue($access_control_handler->createAccess('page', $user_that_can_create));
    $this->assertFalse($access_control_handler->access($node, 'clone', $user_that_can_create));
    $this->assertFalse($url->access($user_that_can_create));

    // The user that has clone permissions, but cannot create content, cannot
    // clone.
    $this->assertFalse($access_control_handler->createAccess('page', $user_that_can_clone));
    $this->assertFalse($access_control_handler->access($node, 'clone', $user_that_can_clone));
    $this->assertFalse($url->access($user_that_can_clone));

    // The user that can do both, can clone.
    $this->assertTrue($access_control_handler->createAccess('page', $user_that_can_do_both));
    $this->assertTrue($access_control_handler->access($node, 'clone', $user_that_can_do_both));
    $this->assertTrue($url->access($user_that_can_do_both));

    // User that can do both, cannot clone without nodes being cloneable.
    $cloneable_entities_config->set('cloneable_entities', [])->save();
    $access_control_handler->resetCache();
    $this->assertFalse($access_control_handler->access($node, 'clone', $user_that_can_do_both));
    $this->assertFalse($url->access($user_that_can_do_both));
  }

  /**
   * Tests that users need to be able to view an entity to clone it.
   */
  public function testCloneRequiresViewAccess() {
    $this->container->get('config.factory')->getEditable('entity_clone.cloneable_entities')->set('cloneable_entities', ['node'])->save();
    $node = Node::create([
      'type' => 'page',
      'title' => 'Unpublished node',
      'uid' => $this->createUser(['access content'])->id(),
      'status' => FALSE,
    ]);
    $node->save();
    $user = $this->createUser([
      'access content',
      'clone node entity',
      'create page content',
      'view own unpublished content',
    ]);

    $access_control_handler = $this->container->get('entity_type.manager')->getAccessControlHandler('node');

    // The user cannot view, so cannot clone, another user's unpublished node.
    // The "view own unpublished content" permission makes the view access, and
    // so the clone access, vary per user.
    $access = $access_control_handler->access($node, 'clone', $user, TRUE);
    $this->assertFalse($access->isAllowed());
    $this->assertContains('user', $access->getCacheContexts());
    $this->assertContains('node:' . $node->id(), $access->getCacheTags());
    $this->assertFalse($node->toUrl('clone-form')->access($user));

    // Once the user owns the node, they can view and clone it.
    $node->setOwner($user)->save();
    $access_control_handler->resetCache();
    $this->assertTrue($access_control_handler->access($node, 'clone', $user));
    $this->assertTrue($node->toUrl('clone-form')->access($user));

    // The user cannot clone a published node with an unpublished translation
    // they cannot view, as all translations are cloned.
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $node = Node::create([
      'type' => 'page',
      'title' => 'Published node',
      'uid' => $this->createUser(['access content'])->id(),
      'status' => TRUE,
    ]);
    $node->save();
    $this->assertTrue($access_control_handler->access($node, 'clone', $user));
    $node->addTranslation('fr', [
      'title' => 'Unpublished translation',
      'status' => FALSE,
    ])->save();
    $access_control_handler->resetCache();
    $this->assertTrue($node->access('view', $user));
    $this->assertFalse($access_control_handler->access($node, 'clone', $user));
    $this->assertFalse($access_control_handler->access($node->getTranslation('fr'), 'clone', $user));
  }

}
