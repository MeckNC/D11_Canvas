<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Form\FormState;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\meck_canvas\Form\UnpublishForm;
use Drupal\meck_canvas\UnpublishAction;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\system\Entity\Action;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\workflows\Entity\Workflow;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Taking a page down in every language, with the site's own workflow.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class UnpublishTest extends CanvasKernelTestBase {

  use UserCreationTrait;

  protected $strictConfigSchema = FALSE;

  protected static $modules = ['node', 'field', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide', 'views', 'language', 'content_translation', 'workflows', 'content_moderation'];

  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'media', 'file', 'path_alias', 'content_moderation_state'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node', 'filter', 'media', 'user', 'system', 'language', 'content_moderation']);
    NodeType::create(['type' => 'meck_page', 'name' => 'Meck Page', 'new_revision' => TRUE])->save();
    foreach (['es', 'vi'] as $code) {
      ConfigurableLanguage::createFromLangcode($code)->save();
    }
    \Drupal::service('content_translation.manager')->setEnabled('node', 'meck_page', TRUE);
    \Drupal::service('module_installer')->install(['meck_canvas']);
    $data = Yaml::decode(file_get_contents(DRUPAL_ROOT . '/../config/default/workflows.workflow.editorial.yml'));
    $data['type_settings']['entity_types'] = ['node' => ['meck_page']];
    unset($data['uuid'], $data['dependencies']);
    Workflow::create($data)->save();
    $this->createUser();
    $this->setCurrentUser($this->webmaster());
  }

  public function testUnpublishEveryLanguage(): void {
    $page = $this->livePage();
    $nid = $page->id();
    // Someone chose Draft: the live page stays up, as the workflow means it.
    $draft = Node::load($nid);
    $draft->setTitle('Newer words')->set('moderation_state', 'draft');
    $draft->setNewRevision();
    $draft->save();
    $this->assertSame(['en', 'es', 'vi'], $this->live($nid));

    $form = UnpublishForm::create($this->container);
    $state = new FormState();
    $build = $form->buildForm([], $state, Node::load($nid));
    $this->assertStringContainsString('English, Spanish, Vietnamese', (string) $build['description']['#markup']);
    $form->submitForm($build, $state);
    $this->assertSame([], $this->live($nid));
    $node = Node::load($nid);
    foreach (['en', 'es', 'vi'] as $code) {
      $this->assertSame('archived', $node->getTranslation($code)->get('moderation_state')->value, $code);
    }
    // The newer draft's words are kept, and the translations'.
    $this->assertSame('Newer words', $node->label());
    $this->assertSame('Pagina', $node->getTranslation('es')->label());
    $this->assertFalse($node->access('view', $this->createUser(['access content'])));

    // Publishing brings the page back.
    $node->set('moderation_state', 'published')->save();
    $this->assertSame(['en'], $this->live($nid));
  }

  public function testTranslationsFollowTheEnglishPage(): void {
    $nid = $this->livePage()->id();
    // Archived on the edit form, not with Unpublish.
    $node = Node::load($nid);
    $node->set('moderation_state', 'archived')->save();
    $this->assertSame(['es', 'vi'], $this->live($nid));
    \Drupal::service('meck_canvas.unpublisher')->destruct();
    $this->assertSame([], $this->live($nid));
    // One translation can come down by itself.
    $nid = $this->livePage()->id();
    Node::load($nid)->getTranslation('es')->set('moderation_state', 'archived')->save();
    \Drupal::service('meck_canvas.unpublisher')->destruct();
    $this->assertSame(['en', 'vi'], $this->live($nid));
  }

  public function testBulkActionAndAccess(): void {
    $action = Action::load('node_unpublish_action') ?? Action::create(['id' => 'node_unpublish_action', 'label' => 'Unpublish content', 'type' => 'node', 'plugin' => 'entity:unpublish_action:node']);
    $this->assertInstanceOf(UnpublishAction::class, $action->getPlugin());
    $page = $this->livePage();
    $this->assertTrue($action->getPlugin()->access($page));
    $this->assertSame([], \Drupal::messenger()->all());
    $action->execute([$page->getTranslation('es')]);
    $this->assertSame(['en', 'vi'], $this->live($page->id()));
    $action->execute([$page]);
    $this->assertSame([], $this->live($page->id()));
    // The other rows of the same page, ticked too, are not an error.
    $this->assertTrue($action->getPlugin()->access(Node::load($page->id())->getTranslation('vi')));

    $page = $this->livePage();
    $editor = $this->createUser(['access content', 'edit any meck_page content', 'use editorial transition create_new_draft']);
    $this->assertFalse($action->getPlugin()->access($page, $editor));
    $this->assertFalse(UnpublishForm::access($editor, $page)->isAllowed());
    $this->assertTrue(UnpublishForm::access($this->webmaster(), $page)->isAllowed());
  }

  private function webmaster() {
    return $this->createUser(['access content', 'edit any meck_page content', 'use editorial transition create_new_draft', 'use editorial transition publish', 'use editorial transition archive', 'use editorial transition archived_published', 'view any unpublished content']);
  }

  private function livePage(): NodeInterface {
    $page = Node::create(['type' => 'meck_page', 'title' => 'Page', 'moderation_state' => 'published']);
    $page->save();
    foreach (['es' => 'Pagina', 'vi' => 'Trang'] as $code => $title) {
      $page = Node::load($page->id());
      $page->addTranslation($code, ['title' => $title, 'moderation_state' => 'published'])->save();
    }
    $this->assertSame(['en', 'es', 'vi'], $this->live($page->id()));
    return Node::load($page->id());
  }

  private function live(int|string $nid): array {
    \Drupal::entityTypeManager()->getStorage('node')->resetCache([$nid]);
    return array_keys(\Drupal::service('meck_canvas.unpublisher')->live(Node::load($nid)));
  }

}
