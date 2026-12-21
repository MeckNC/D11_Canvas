<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\filter\Entity\FilterFormat;
use Drupal\meck_canvas\Form\NewPageForm;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\canvas\Traits\GenerateComponentConfigTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * New page from a template (0.34.0), with the real Canvas.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
class PageTemplatesTest extends CanvasKernelTestBase {

  use GenerateComponentConfigTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'taxonomy', 'layout_discovery', 'layout_builder', 'meck_lb_hide'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'media', 'file', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['node', 'filter', 'media', 'user']);
    foreach (['full_html', 'filtered_html', 'simple'] as $format) {
      FilterFormat::create(['format' => $format, 'name' => $format])->save();
    }
    foreach (['meck_page', 'meck_service'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
    \Drupal::service('module_installer')->install([
      'meck_canvas', 'meck_layouts', 'meck_heading', 'meck_text', 'meck_hero', 'meck_image_text_card',
      'meck_buttons', 'meck_accordion', 'meck_news_listing', 'meck_events_listing', 'meck_services_cards',
      'meck_quick_links', 'meck_page_alert', 'meck_cta',
    ]);
    foreach (['meck_page', 'meck_service'] as $type) {
      \Drupal::service('entity_display.repository')->getViewDisplay('node', $type)->enableLayoutBuilder()->setOverridable()->save();
    }
    $this->generateComponentConfig();
    foreach (['meck_page', 'meck_service'] as $type) {
      \Drupal::service('meck_canvas.template_builder')->build($type)->setStatus(TRUE)->save();
    }
  }

  /**
   * Meck Global pages are created on www (the parent site) only (0.35.2).
   */
  public function testGlobalOnParentOnly(): void {
    NodeType::create(['type' => 'meck_global', 'name' => 'Meck Global'])->save();
    // User 1 bypasses node access; test with an ordinary account.
    $this->createUser();
    $user = $this->createUser(['access content', 'create meck_global content', 'create meck_page content']);
    $handler = \Drupal::entityTypeManager()->getAccessControlHandler('node');

    $this->setSetting('meck_canvas_glossary_role', 'parent');
    $handler->resetCache();
    $this->assertTrue($handler->createAccess('meck_global', $user));

    $this->setSetting('meck_canvas_glossary_role', 'child');
    $handler->resetCache();
    $this->assertFalse($handler->createAccess('meck_global', $user));
    $this->assertTrue($handler->createAccess('meck_page', $user));
    $this->assertArrayNotHasKey('global', \Drupal::service('meck_canvas.page_templates')->available($user));
  }

  /**
   * Every template builds a valid page, and the form creates a draft.
   */
  public function testTemplates(): void {
    $templates = \Drupal::service('meck_canvas.page_templates');
    $editor = $this->createUser(['access content overview', 'create meck_page content', 'create meck_service content', 'edit own meck_page content']);
    $available = $templates->available($editor);
    // No facility type here, so no facility template.
    $this->assertSame(['service', 'department', 'landing', 'information', 'blank'], array_keys($available));
    $this->assertSame([], $templates->available($this->createUser(['access content overview'])));

    foreach ($available as $id => $definition) {
      $tree = $templates->tree($id);
      $this->assertNotSame([], $tree, $id);
      $node = Node::create(['type' => $definition['bundle'], 'title' => $id, 'status' => 0, TemplateBuilder::FIELD => $tree]);
      $violations = $node->get(TemplateBuilder::FIELD)->validate();
      $this->assertCount(0, $violations, $id . ': ' . ($violations->count() ? $violations->get(0)->getPropertyPath() . ' ' . $violations->get(0)->getMessage() : ''));
      $node->save();
      // The template's sections, not the one-section starter.
      $this->assertSame(count($tree), $node->get(TemplateBuilder::FIELD)->count(), $id);
      $this->assertSame(count($definition['parts']), count($templates->partLabels($id)), $id);
    }

    $this->setCurrentUser($editor);
    $form_state = (new FormState())->setValues(['title' => 'Recycling Drop-Off', 'template' => 'service']);
    \Drupal::formBuilder()->submitForm(NewPageForm::class, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $created = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties(['title' => 'Recycling Drop-Off']);
    $created = reset($created);
    $this->assertSame('meck_service', $created->bundle());
    $this->assertFalse($created->isPublished());
    $this->assertSame(count($templates->tree('service')), $created->get(TemplateBuilder::FIELD)->count());
    // Programmed forms do not redirect, so read the URL the form set.
    $redirect = (fn() => $this->redirect)->call($form_state);
    $this->assertSame('/canvas/editor/node/' . $created->id(), $redirect->toString());

    // 0.35.1: one content type's layouts, and its Create menu link.
    $this->assertSame(['service'], array_keys($templates->forBundle($editor, 'meck_service')));
    $this->assertSame(['department', 'landing', 'information', 'blank'], array_keys($templates->forBundle($editor, 'meck_page')));
    $this->assertSame([], $templates->forBundle($editor, 'meck_news'));
    $kernel = \Drupal::service('http_kernel');
    $response = $kernel->handle(Request::create('/node/add/meck_service'));
    $this->assertSame(302, $response->getStatusCode());
    $this->assertStringEndsWith('/admin/content/new-page?type=meck_service', $response->headers->get('Location'));
    $response = $kernel->handle(Request::create('/node/add/meck_service', 'GET', ['classic' => 1]));
    $this->assertNotSame(302, $response->getStatusCode());

    // A layout the user may not use is refused.
    $form_state = (new FormState())->setValues(['title' => 'Nope', 'template' => 'facility']);
    \Drupal::formBuilder()->submitForm(NewPageForm::class, $form_state);
    $this->assertArrayHasKey('template', $form_state->getErrors());
  }

}
