<?php

namespace Drupal\Tests\asset_injector\Kernel;

use Drupal\asset_injector\AssetInjectorAccessControlHandler;
use Drupal\asset_injector\AssetInjectorManager;
use Drupal\asset_injector\Entity\AssetInjectorCss;
use Drupal\asset_injector\Entity\AssetInjectorJs;
use Drupal\asset_injector\Hook\AssetInjectorHooks;
use Drupal\Core\Asset\AttachedAssets;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which assets are attached to a page, and the page's cacheability.
 */
#[Group('asset_injector')]
#[RunTestsInSeparateProcesses]
class AssetInjectorAttachmentTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'asset_injector',
    'path_alias',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->container->get('theme_installer')->install(['stark']);
  }

  /**
   * Gets the CSS asset access handler.
   */
  protected function accessHandler(): AssetInjectorAccessControlHandler {
    $access_handler = $this->container->get('entity_type.manager')
      ->getAccessControlHandler('asset_injector_css');
    $this->assertInstanceOf(AssetInjectorAccessControlHandler::class, $access_handler);
    return $access_handler;
  }

  /**
   * Runs hook_page_attachments() for the current user.
   *
   * @return array
   *   The page attachments.
   */
  protected function pageAttachments(): array {
    $this->container->get(AssetInjectorManager::class)->resetCache();
    $attachments = [];
    $this->container->get(AssetInjectorHooks::class)
      ->pageAttachments($attachments);
    return $attachments;
  }

  /**
   * Creates a CSS asset limited to a new role.
   *
   * @return string
   *   The role ID.
   */
  protected function createRoleAsset(): string {
    $role = $this->createRole([], 'editor');
    AssetInjectorCss::create([
      'id' => 'editor_css',
      'label' => 'Editor CSS',
      'code' => 'body { color: red; }',
      'conditions' => [
        'user_role' => [
          'id' => 'user_role',
          'roles' => [$role => $role],
          'negate' => FALSE,
          'context_mapping' => ['user' => '@user.current_user_context:current_user'],
        ],
      ],
    ])->save();
    // Use up user 1, so the test users are ordinary accounts.
    $this->setUpCurrentUser([], [], FALSE);
    return $role;
  }

  /**
   * Tests that condition cache contexts reach the page attachments.
   *
   * Each user is tested in its own method because core keeps the current
   * user context for the rest of the request.
   */
  public function testConditionCacheabilityWithRole(): void {
    $role = $this->createRoleAsset();
    $editor = $this->createUser();
    $editor->addRole($role)->save();
    $this->setCurrentUser($editor);
    $attachments = $this->pageAttachments();
    $this->assertContains('asset_injector/css.editor_css', $attachments['#attached']['library']);
    $this->assertContains('user.roles', $attachments['#cache']['contexts']);
    $this->assertContains('config:asset_injector.css.editor_css', $attachments['#cache']['tags']);
    $this->assertContains('library_info', $attachments['#cache']['tags']);
  }

  /**
   * Tests the cacheability for users the role condition leaves out.
   *
   * Users without the role don't get the asset, and the page still varies by
   * role so they don't get the editors' cached version either.
   */
  public function testConditionCacheabilityWithoutRole(): void {
    $this->createRoleAsset();
    $this->setCurrentUser($this->createUser());
    $attachments = $this->pageAttachments();
    $this->assertNotContains('asset_injector/css.editor_css', $attachments['#attached']['library'] ?? []);
    $this->assertContains('user.roles', $attachments['#cache']['contexts']);
  }

  /**
   * Tests that disabled assets are not attached.
   */
  public function testDisabledAsset(): void {
    AssetInjectorJs::create([
      'id' => 'disabled_js',
      'label' => 'Disabled JS',
      'code' => 'var disabled;',
      'status' => FALSE,
    ])->save();
    $attachments = $this->pageAttachments();
    $this->assertNotContains('asset_injector/js.disabled_js', $attachments['#attached']['library'] ?? []);
    $this->assertContains('config:asset_injector.js.disabled_js', $attachments['#cache']['tags']);
  }

  /**
   * Tests theme conditions, including legacy multi-theme configuration.
   */
  public function testThemeCondition(): void {
    $theme_manager = $this->container->get('theme.manager');
    $theme_manager->setActiveTheme($this->container->get('theme.initialization')
      ->initTheme('stark'));
    $access_handler = $this->accessHandler();

    $cases = [
      'single_match' => [
        'theme' => 'stark',
        'negate' => FALSE,
        'expected' => TRUE,
      ],
      'single_other' => [
        'theme' => 'olivero',
        'negate' => FALSE,
        'expected' => FALSE,
      ],
      'single_negated' => [
        'theme' => 'stark',
        'negate' => TRUE,
        'expected' => FALSE,
      ],
      'legacy_match' => [
        'theme' => [
          'olivero' => 'olivero',
          'stark' => 'stark',
        ],
        'negate' => FALSE,
        'expected' => TRUE,
      ],
      'legacy_other' => [
        'theme' => [
          'olivero' => 'olivero',
          'claro' => 'claro',
        ],
        'negate' => FALSE,
        'expected' => FALSE,
      ],
      'legacy_negated' => [
        'theme' => [
          'olivero' => 'olivero',
          'stark' => 'stark',
        ],
        'negate' => TRUE,
        'expected' => FALSE,
      ],
      'legacy_empty' => ['theme' => [], 'negate' => FALSE, 'expected' => TRUE],
    ];
    foreach ($cases as $id => $case) {
      $asset = AssetInjectorCss::create([
        'id' => $id,
        'label' => $id,
        'code' => 'body {}',
        'conditions' => [
          'current_theme' => [
            'id' => 'current_theme',
            'theme' => $case['theme'],
            'negate' => $case['negate'],
          ],
        ],
      ]);
      $instance_ids = array_keys(iterator_to_array($asset->getConditionsCollection()));

      // Evaluating twice gives the same answer and doesn't add condition
      // instances to the asset.
      for ($i = 0; $i < 2; $i++) {
        $this->assertSame($case['expected'], $access_handler->shouldAttach($asset)
          ->isAllowed(), $id);
      }
      $this->assertSame($instance_ids, array_keys(iterator_to_array($asset->getConditionsCollection())), $id);
    }
  }

  /**
   * Tests that the require-all setting combines theme and other conditions.
   */
  public function testThemeConditionLogic(): void {
    $this->container->get('theme.manager')
      ->setActiveTheme($this->container->get('theme.initialization')
        ->initTheme('stark'));
    $access_handler = $this->accessHandler();

    // The request path condition fails on the kernel test request.
    $conditions = [
      'current_theme' => [
        'id' => 'current_theme',
        'theme' => 'stark',
        'negate' => FALSE,
      ],
      'request_path' => [
        'id' => 'request_path',
        'pages' => '/does-not-match',
        'negate' => FALSE,
      ],
    ];
    foreach ([TRUE => FALSE, FALSE => TRUE] as $require_all => $expected) {
      $asset = AssetInjectorCss::create([
        'id' => 'logic',
        'label' => 'logic',
        'code' => 'body {}',
        'conditions_require_all' => (bool) $require_all,
        'conditions' => $conditions,
      ]);
      $this->assertSame($expected, $access_handler->shouldAttach($asset)
        ->isAllowed());
    }
  }

  /**
   * Tests that asset CSS is moved after the theme CSS.
   */
  public function testCssGroup(): void {
    AssetInjectorCss::create([
      'id' => 'grouped',
      'label' => 'Grouped',
      'code' => 'body { color: blue; }',
    ])->save();

    $assets = AttachedAssets::createFromRenderArray([
      '#attached' => [
        'library' => [
          'asset_injector/css.grouped',
          'asset_injector/ace-editor',
        ],
      ],
    ]);
    $css = $this->container->get('asset.resolver')
      ->getCssAssets($assets, FALSE);

    $grouped = array_filter($css, fn($key) => str_contains($key, 'asset_injector/css/grouped-'), ARRAY_FILTER_USE_KEY);
    $this->assertCount(1, $grouped);
    $this->assertSame(999, reset($grouped)['group']);

    // CSS from the module's own libraries is left alone.
    $path = $this->container->get('extension.list.module')
      ->getPath('asset_injector');
    $module_css = $path . '/css/asset_injector.css';
    $this->assertArrayHasKey($module_css, $css);
    $this->assertNotSame(999, $css[$module_css]['group']);
  }

}
