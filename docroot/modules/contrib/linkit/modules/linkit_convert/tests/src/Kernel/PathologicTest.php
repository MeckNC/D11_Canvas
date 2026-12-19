<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\filter\Entity\FilterFormat;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the local paths of the Pathologic filter are this site.
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class PathologicTest extends LinkConvertKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['pathologic'];

  /**
   * Tests the global and the per text format settings of Pathologic.
   */
  public function testLocalPaths(): void {
    $this->config('pathologic.settings')
      ->set('local_paths', "https://global.example.com/\r\n\r\n  https://www.example.com/drupal/  ")
      ->save();
    FilterFormat::load('linkit_html')
      ->setFilterConfig('filter_pathologic', [
        'status' => TRUE,
        'settings' => ['settings_source' => 'global'],
      ])
      ->save();
    FilterFormat::load('other_html')
      ->setFilterConfig('filter_pathologic', [
        'status' => TRUE,
        'settings' => [
          'settings_source' => 'local',
          'local_settings' => ['local_paths' => 'https://local.example.com/'],
        ],
      ])
      ->save();
    FilterFormat::create([
      'format' => 'disabled_pathologic',
      'name' => 'Disabled Pathologic',
      'filters' => [
        'filter_pathologic' => [
          'status' => FALSE,
          'settings' => [
            'settings_source' => 'local',
            'local_settings' => ['local_paths' => 'https://local.example.com/'],
          ],
        ],
      ],
    ])->save();

    $id = $this->target->id();
    $links = [
      'https://global.example.com/node/' . $id,
      'https://www.example.com/drupal/node/' . $id,
      'https://www.example.com/node/' . $id,
      'https://local.example.com/node/' . $id,
    ];
    $body = implode(' ', array_map(static fn (string $href): string => '<a href="' . $href . '">Link</a>', $links));
    $node = $this->createPage('', [
      'body' => [
        ['value' => $body, 'format' => 'linkit_html'],
        ['value' => $body, 'format' => 'other_html'],
        ['value' => $body, 'format' => 'disabled_pathologic'],
      ],
    ]);

    $rows = $this->converter->convertEntity($node, ['body'], ['linkit_html', 'other_html', 'disabled_pathologic'], [], TRUE);
    $this->assertSame([
      // Global settings: the global local paths.
      'https://global.example.com/node/' . $id,
      'https://www.example.com/drupal/node/' . $id,
      // Local settings: only the local paths of the format.
      'https://local.example.com/node/' . $id,
    ], array_column($rows, 'href'));

    // The local URLs of the options are added.
    $rows = $this->converter->convertEntity($node, ['body'], ['linkit_html'], ['local_urls' => ['www.example.com']], TRUE);
    $this->assertSame([
      'https://global.example.com/node/' . $id,
      'https://www.example.com/drupal/node/' . $id,
      'https://www.example.com/node/' . $id,
    ], array_column($rows, 'href'));

    $this->assertTrue($this->converter->getIntegrations()['pathologic']['installed']);
  }

}
