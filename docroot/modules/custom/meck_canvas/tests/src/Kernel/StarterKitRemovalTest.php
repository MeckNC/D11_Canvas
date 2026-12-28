<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_canvas\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\meck_canvas\StarterKitRemoval;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The starter kit goes; the media types, styles and rules it marked stay.
 */
#[Group('meck_canvas')]
#[RunTestsInSeparateProcesses]
final class StarterKitRemovalTest extends KernelTestBase {

  protected static $modules = ['system'];

  protected $strictConfigSchema = FALSE;

  public function testRemoval(): void {
    $factory = \Drupal::configFactory();
    $set = static fn(string $name, array $data) => $factory->getEditable($name)->setData($data)->save();
    $set('media.type.image', ['id' => 'image', 'dependencies' => ['enforced' => ['module' => ['acquia_cms_image']]]]);
    $set('field.storage.media.image', ['id' => 'media.image', 'dependencies' => ['module' => ['image', 'media'], 'enforced' => ['module' => ['acquia_cms_image', 'crop']]]]);
    $set('workbench_email.workbench_email_template.x', ['id' => 'x', 'third_party_settings' => ['acquia_cms_common' => ['workflow_id' => 'editorial'], 'other' => ['a' => 1]], 'dependencies' => ['config' => ['user.role.a'], 'module' => ['acquia_cms_common']]]);
    $set('views.view.search', ['id' => 'search', 'display' => ['default' => ['display_options' => ['empty' => ['main_listing_pages_view' => ['field' => 'main_listing_pages_view', 'plugin_id' => 'main_listing_pages_view', 'content' => ['value' => 'None.', 'format' => 'x']]]]]]]);
    $set('password_policy.password_policy.acquia_cms', ['id' => 'acquia_cms', 'label' => 'Acquia CMS', 'policy_constraints' => [['id' => 'password_length']]]);
    $set('acquia_cms_common.settings', ['acquia_cms_https' => 1]);
    $untouched = ['id' => 'y', 'dependencies' => ['module' => ['media']], 'third_party_settings' => []];
    $set('media.type.y', $untouched);
    $extension = $factory->getEditable('core.extension');
    foreach (['acquia_cms_common', 'acquia_cms_document', 'acquia_cms_image'] as $module) {
      $extension->set("module.$module", 0);
      \Drupal::service('update.update_hook_registry')->setInstalledVersion($module, 8001);
    }
    // Written past the config events: these modules are not in the code here.
    \Drupal::service('config.storage')->write('core.extension', $extension->getRawData());
    $factory->reset();

    $done = StarterKitRemoval::run();
    $this->assertSame(['acquia_cms_common', 'acquia_cms_document', 'acquia_cms_image'], $done['modules']);
    $get = static fn(string $name): array => \Drupal::service('config.storage')->read($name) ?: [];
    $this->assertSame(['id' => 'image', 'dependencies' => []], $get('media.type.image'));
    $this->assertSame(['module' => ['image', 'media'], 'enforced' => ['module' => ['crop']]], $get('field.storage.media.image')['dependencies']);
    $this->assertSame(['id' => 'x', 'third_party_settings' => ['other' => ['a' => 1]], 'dependencies' => ['config' => ['user.role.a']]], $get('workbench_email.workbench_email_template.x'));
    $area = $get('views.view.search')['display']['default']['display_options']['empty']['main_listing_pages_view'];
    $this->assertSame(['area', 'text', 'None.'], [$area['field'], $area['plugin_id'], $area['content']['value']]);
    $this->assertSame($untouched, $get('media.type.y'));
    $this->assertSame([], $get('password_policy.password_policy.acquia_cms'));
    $this->assertSame('password_length', $get('password_policy.password_policy.mecknc')['policy_constraints'][0]['id']);
    $this->assertSame([], $factory->listAll('acquia_cms_'));
    $this->assertStringNotContainsString('acquia_cms', serialize($get('core.extension')));
    $this->assertSame(-1, \Drupal::service('update.update_hook_registry')->getInstalledVersion('acquia_cms_image'));
    // A second run finds nothing.
    $this->assertSame(['released' => [], 'modules' => []], StarterKitRemoval::run());
  }

}
