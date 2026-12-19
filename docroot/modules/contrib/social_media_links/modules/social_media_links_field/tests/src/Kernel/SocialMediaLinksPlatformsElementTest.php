<?php

declare(strict_types=1);

namespace Drupal\Tests\social_media_links_field\Kernel;

use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element\FormElementBase;
use Drupal\KernelTests\KernelTestBase;
use Drupal\social_media_links_field\Element\SocialMediaLinksPlatforms;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the social_media_links_platforms form element.
 *
 * @group social_media_links
 */
#[Group('social_media_links')]
#[RunTestsInSeparateProcesses]
final class SocialMediaLinksPlatformsElementTest extends KernelTestBase implements FormInterface {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'social_media_links',
    'social_media_links_field',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_media_links_platforms_element_test';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['select'] = [
      '#type' => 'social_media_links_platforms',
      '#available_platforms' => [
        'twitter' => 'Twitter',
        'youtube' => 'Youtube',
      ],
      '#default_value' => ['platform' => 'youtube', 'value' => 'example'],
    ];
    $form['single'] = [
      '#type' => 'social_media_links_platforms',
      '#available_platforms' => ['twitter' => 'Twitter'],
      '#default_value' => ['value' => 'example'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {}

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

  /**
   * Tests that the element is built without the deprecated base class.
   */
  public function testElement(): void {
    $element = $this->container->get('plugin.manager.element_info')
      ->createInstance('social_media_links_platforms');
    $this->assertInstanceOf(SocialMediaLinksPlatforms::class, $element);
    // The element must not extend FormElement, which is deprecated in
    // drupal:10.3.0 and removed in drupal:12.0.0.
    $this->assertSame(FormElementBase::class, get_parent_class($element));

    $form = $this->container->get('form_builder')->getForm($this);

    // With several platforms available, a platform select is shown next to
    // the value of the selected platform.
    $this->assertSame('select', $form['select']['platform']['#type']);
    $this->assertSame('Twitter', $form['select']['platform']['#options']['twitter']);
    $this->assertSame('Youtube', $form['select']['platform']['#options']['youtube']);
    $this->assertSame('youtube', $form['select']['platform']['#default_value']);
    $this->assertSame('textfield', $form['select']['value']['#type']);
    $this->assertSame('example', $form['select']['value']['#default_value']);

    // With a single platform available, only the value is shown.
    $this->assertArrayNotHasKey('platform', $form['single']);
    $this->assertSame('textfield', $form['single']['value']['#type']);
    $this->assertSame('example', $form['single']['value']['#default_value']);
    $this->assertSame('before', $form['single']['value']['#title_display']);
  }

}
