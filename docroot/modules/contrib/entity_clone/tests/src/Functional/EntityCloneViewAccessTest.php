<?php

namespace Drupal\Tests\entity_clone\Functional;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\node\Functional\NodeTestBase;
use Drupal\Tests\paragraphs\FunctionalJavascript\ParagraphsTestBaseTrait;

/**
 * Test cloning entities the user cannot view.
 *
 * @group entity_clone
 */
class EntityCloneViewAccessTest extends NodeTestBase {

  use EntityReferenceFieldCreationTrait;
  use ParagraphsTestBaseTrait;

  /**
   * Modules to enable.
   *
   * @var array
   */
  protected static $modules = ['entity_clone', 'file', 'paragraphs'];

  /**
   * Theme to enable by default.
   *
   * @var string
   */
  protected $defaultTheme = 'claro';

  /**
   * Permissions to grant the user.
   *
   * @var array
   */
  protected $permissions = [
    'access content',
    'create article content',
    'create paragraphed content',
    'clone node entity',
    'clone file entity',
  ];

  /**
   * The author of the content to clone.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $author;

  /**
   * Sets the test up.
   */
  protected function setUp(): void {
    parent::setUp();

    $this->addParagraphedContentType('paragraphed', 'field_paragraphs');
    $this->addParagraphsType('text_paragraph');
    $this->addFieldtoParagraphType('text_paragraph', 'field_text', 'string');
    $this->createEntityReferenceField('node', 'article', 'field_related', 'Related', 'node', 'default', [], FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED);

    FieldStorageConfig::create([
      'field_name' => 'field_attachment',
      'entity_type' => 'node',
      'type' => 'file',
      'settings' => ['uri_scheme' => 'private'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_attachment',
      'entity_type' => 'node',
      'bundle' => 'article',
    ])->save();

    $this->author = $this->drupalCreateUser(['access content']);
    $this->drupalLogin($this->drupalCreateUser($this->permissions));
  }

  /**
   * Test cloning an entity the user cannot view.
   */
  public function testCloneUnviewableEntity() {
    // A private file only used by an unpublished node the user cannot view.
    $file = $this->createPrivateFile();
    $node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Unpublished node',
      'uid' => $this->author->id(),
      'status' => FALSE,
      'field_attachment' => [['target_id' => $file->id()]],
    ]);

    $this->drupalGet('node/' . $node->id());
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('entity_clone/node/' . $node->id());
    $this->assertSession()->statusCodeEquals(403);
    $this->assertSession()->pageTextNotContains('Unpublished node');

    $this->drupalGet($file->createFileUrl(FALSE));
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('entity_clone/file/' . $file->id());
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Test cloning references to entities the user cannot view.
   */
  public function testCloneUnviewableReferences() {
    $this->setFormSettings([
      'node' => ['default_value' => 1, 'disable' => 0, 'hidden' => 0],
      'file' => ['default_value' => 1, 'disable' => 1, 'hidden' => 0],
    ]);
    $file = $this->createPrivateFile();
    $unpublished = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Unpublished node',
      'uid' => $this->author->id(),
      'status' => FALSE,
      'field_attachment' => [['target_id' => $file->id()]],
    ]);
    $published = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Published node',
      'uid' => $this->author->id(),
    ]);
    $node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Node with references',
      'uid' => $this->author->id(),
      'field_related' => [$unpublished, $published],
    ]);

    // Only the referenced entity the user can view is offered, the other one
    // is shown as restricted, without its label.
    $this->drupalGet('entity_clone/node/' . $node->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Published node');
    $this->assertSession()->fieldExists('recursive[node.article.field_related][references][' . $published->id() . '][clone]');
    $this->assertSession()->pageTextNotContains('Unpublished node');
    $this->assertSession()->fieldNotExists('recursive[node.article.field_related][references][' . $unpublished->id() . '][clone]');
    $this->assertSession()->pageTextContainsOnce('Restricted access: the clone references the original entity.');
    $this->submitForm([], 'Clone');

    // The referenced entity the user cannot view is not cloned, even though
    // its type is cloned by default, nor is its file.
    $clone = $this->loadNodeByTitle('Node with references - Cloned');
    $related_ids = array_column($clone->get('field_related')->getValue(), 'target_id');
    $this->assertEquals($unpublished->id(), $related_ids[0], 'The clone references the original unpublished node.');
    $this->assertNotEquals($published->id(), $related_ids[1], 'The clone references a clone of the published node.');
    $this->assertNull($this->loadNodeByTitle('Unpublished node - Cloned'));
    $files = \Drupal::entityTypeManager()
      ->getStorage('file')
      ->loadByProperties(['filename' => 'attachment.txt - Cloned']);
    $this->assertEmpty($files, 'The file was not cloned.');
  }

  /**
   * Test cloning paragraphs owned by the cloned entity.
   */
  public function testCloneOwnedParagraphs() {
    $this->setFormSettings([
      'paragraph' => ['default_value' => 1, 'disable' => 0, 'hidden' => 0],
    ]);
    $node = $this->drupalCreateNode([
      'type' => 'paragraphed',
      'title' => 'Node with paragraphs',
      'uid' => $this->author->id(),
      'field_paragraphs' => [
        Paragraph::create([
          'type' => 'text_paragraph',
          'field_text' => 'Unpublished paragraph',
          'status' => FALSE,
        ]),
      ],
    ]);

    // An unpublished paragraph is cloned with its node, not shared.
    $this->drupalGet('entity_clone/node/' . $node->id());
    $this->submitForm([], 'Clone');
    $clone = $this->loadNodeByTitle('Node with paragraphs - Cloned');
    $this->assertNotEquals($node->get('field_paragraphs')->target_id, $clone->get('field_paragraphs')->target_id, 'The cloned node has its own paragraph.');
  }

  /**
   * Sets the entity clone form settings.
   *
   * @param array $settings
   *   The form settings, keyed by entity type ID.
   */
  protected function setFormSettings(array $settings) {
    \Drupal::service('config.factory')->getEditable('entity_clone.settings')->set('form_settings', $settings)->save();
  }

  /**
   * Creates a private file owned by the author.
   *
   * @return \Drupal\file\FileInterface
   *   The file.
   */
  protected function createPrivateFile() {
    $file = File::create([
      'uid' => $this->author->id(),
      'filename' => 'attachment.txt',
      'uri' => 'private://attachment.txt',
      'filemime' => 'text/plain',
      'status' => FileInterface::STATUS_PERMANENT,
    ]);
    file_put_contents($file->getFileUri(), 'File content');
    $file->save();
    return $file;
  }

  /**
   * Loads a node by its title.
   *
   * @param string $title
   *   The node title.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The node, or NULL if there is none.
   */
  protected function loadNodeByTitle($title): ?NodeInterface {
    $nodes = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->loadByProperties(['title' => $title]);
    return $nodes ? reset($nodes) : NULL;
  }

}
