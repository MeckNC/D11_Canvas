<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Drush\Commands;

use Drupal\meck_ai_documents\DocumentRules;
use Drupal\meck_ai_documents\Documents;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for A16.
 */
final class DocumentCommands extends DrushCommands {

  /**
   * Finds and checks this site's PDFs now. Uses no AI and changes no page.
   */
  #[CLI\Command(name: 'meck-ai:documents')]
  #[CLI\Option(name: 'pages', description: 'How many web pages to read for links.')]
  #[CLI\Option(name: 'limit', description: 'How many PDFs to check.')]
  public function documents(array $options = ['pages' => 200, 'limit' => 100]): int {
    /** @var \Drupal\meck_ai_documents\Documents $documents */
    $documents = \Drupal::service('meck_ai_documents.documents');
    $out = $this->output();
    try {
      $new = $documents->find();
      $read = $documents->readPages(max(0, (int) $options['pages']));
      $checked = $documents->checkDue(max(0, (int) $options['limit']));
    }
    catch (\RuntimeException $e) {
      $this->logger()->error('Not run: ' . $e->getMessage());
      return self::EXIT_FAILURE;
    }
    $out->writeln("New PDFs in files and media: $new. Web pages read: $read (" . $documents->unread() . ' left). PDFs checked: ' . count($checked) . '.');
    $n = $documents->counts() + [DocumentRules::BLOCKED => 0, DocumentRules::TROUBLE => 0, DocumentRules::OK => 0, Documents::UNKNOWN => 0, Documents::NEW => 0];
    $out->writeln('Screen readers cannot use it: ' . $n[DocumentRules::BLOCKED]);
    $out->writeln('Hard to use: ' . $n[DocumentRules::TROUBLE]);
    $out->writeln('Could not be checked: ' . $n[Documents::UNKNOWN]);
    $out->writeln('No problems found: ' . $n[DocumentRules::OK]);
    $out->writeln('Waiting to be checked: ' . $n[Documents::NEW]);
    foreach ($documents->rows(DocumentRules::BLOCKED, FALSE, 0, 10) as $row) {
      $out->writeln('- ' . $row['title'] . ' (linked from ' . $row['uses'] . ($row['uses'] == 1 ? ' web page' : ' web pages') . '): ' . ($row['problems'][0] ?? ''));
    }
    $out->writeln('See them all at /admin/content/documents');
    return self::EXIT_SUCCESS;
  }

}
