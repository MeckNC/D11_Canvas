<?php

declare(strict_types=1);

namespace Drupal\searchstax_test_mock_tracking\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;

/**
 * Hook implementations for searchstax_test_mock_tracking.
 */
class Hooks {

  /**
   * The key-value factory.
   */
  protected KeyValueFactoryInterface $keyValueFactory;

  public function __construct(KeyValueFactoryInterface $keyValueFactory) {
    $this->keyValueFactory = $keyValueFactory;
  }

  /**
   * Implements hook_library_info_alter().
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(&$libraries, $extension): void {
    if ($extension !== 'searchstax') {
      return;
    }
    assert(!empty($libraries['searchstax.tracking']['js']));
    $libraries['searchstax.tracking']['js']['tests/modules/searchstax_test_mock_tracking/js/searchstax_test_mock_tracking.js'] = [];
  }

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$page): void {
    // Adds the following <meta> tag to prevent loading of the actual SearchStax
    // tracking JS code:
    // <meta http-equiv="Content-Security-Policy" content="script-src 'self'" />.
    $content_policy = [
      '#tag' => 'meta',
      '#attributes' => [
        'http-equiv' => 'Content-Security-Policy',
        'content' => "script-src 'self'",
      ],
    ];
    $page['#attached']['html_head'][] = [
      $content_policy,
      'Content-Security-Policy',
    ];
    // Custom config to enable/disable certain track events.
    $key_value = $this->keyValueFactory->get('searchstax_test_mock_tracking');
    $page['#attached']['drupalSettings']['searchstax_test_mock_tracking'] = [
      'reject' => $key_value->get('reject', []),
    ];
  }

}
