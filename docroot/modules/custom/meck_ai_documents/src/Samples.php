<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents;

use Drupal\file\Entity\File;
use Drupal\meck_canvas\TemplateBuilder;
use Drupal\node\Entity\Node;

/**
 * Made-up PDFs, and a page that links to them, for testing A16.
 *
 * Never on Stage or a live site.
 */
final class Samples {

  private const STATE = 'meck_ai_documents.samples';

  private const FILES = [
    'sample-shelter-guide.pdf' => 'Sample shelter rental guide',
    'sample-scanned-notice.pdf' => 'Sample scanned notice',
    'sample-locked-file.pdf' => 'Sample locked file',
  ];

  /**
   * Whether this server may have samples.
   */
  public static function allowed(string|false|null $environment): bool {
    return $environment === FALSE || $environment === NULL || $environment === '' || preg_match('/^(?:ide|dev|local)/i', $environment) === 1;
  }

  /**
   * Adds the files and the page.
   *
   * @return string
   *   The page's path.
   */
  public static function add(): string {
    if (!self::allowed(getenv('AH_SITE_ENVIRONMENT'))) {
      throw new \RuntimeException('Sample PDFs are only for a development site.');
    }
    if (\Drupal::state()->get(self::STATE)) {
      throw new \RuntimeException('The samples are already on this site.');
    }
    $links = '';
    $made = ['files' => [], 'node' => NULL];
    foreach (self::FILES as $name => $label) {
      $uri = \Drupal::service('file_system')->copy(dirname(__DIR__) . "/tests/samples/$name", "public://$name");
      $file = File::create(['uri' => $uri, 'filename' => $name, 'filemime' => 'application/pdf', 'status' => 1]);
      $file->save();
      $made['files'][] = $file->id();
      $links .= '<li><a href="' . htmlspecialchars((string) parse_url(\Drupal::service('file_url_generator')->generateString($uri), PHP_URL_PATH)) . '">' . $label . '</a></li>';
    }
    $builder = \Drupal::service('meck_canvas.pattern_builder');
    $result = \Drupal::service('meck_canvas.layout_converter')->convertSections([
      $builder->section('meck_one_column', [], ['column_one' => [$builder->text("<p>These made-up documents are for testing the PDF check.</p><ul>$links</ul>")]]),
    ]);
    $node = Node::create(['type' => Drafts::BUNDLE, 'title' => 'Sample PDFs (test page)', 'status' => 1, 'uid' => 1, TemplateBuilder::FIELD => $result['tree']]);
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', 'published');
    }
    $node->save();
    $made['node'] = $node->id();
    \Drupal::state()->set(self::STATE, $made);
    return '/node/' . $node->id();
  }

  /**
   * Deletes the samples, and unpublished drafts made from them.
   */
  public static function remove(): void {
    $made = \Drupal::state()->get(self::STATE);
    if (!$made) {
      throw new \RuntimeException('There are no samples on this site.');
    }
    $database = \Drupal::database();
    foreach (File::loadMultiple($made['files']) as $file) {
      $path = (string) parse_url(\Drupal::service('file_url_generator')->generateString($file->getFileUri()), PHP_URL_PATH);
      $row = $database->select('meck_ai_document', 'd')->fields('d')->condition('url_hash', hash('sha256', $path))->execute()->fetchAssoc();
      if ($row) {
        $draft = $row['nid'] ? Node::load($row['nid']) : NULL;
        if ($draft && !$draft->isPublished()) {
          $draft->delete();
        }
        $database->delete('meck_ai_document')->condition('id', $row['id'])->execute();
        $database->delete('meck_ai_document_link')->condition('url_hash', $row['url_hash'])->execute();
      }
      $file->delete();
    }
    if ($made['node']) {
      Node::load($made['node'])?->delete();
      $database->delete('meck_ai_document_page')->condition('nid', $made['node'])->execute();
    }
    \Drupal::state()->delete(self::STATE);
  }

}
