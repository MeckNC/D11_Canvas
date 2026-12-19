<?php

declare(strict_types=1);

namespace Drupal\linkit_convert\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\linkit_convert\LinkConverterInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures the Linkit link converter.
 */
class SettingsForm extends ConfigFormBase {

  use IntegrationsTrait;

  /**
   * Constructs a SettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\linkit_convert\LinkConverterInterface $linkConverter
   *   The link converter.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected LinkConverterInterface $linkConverter,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('linkit_convert.link_converter'),
      $container->get('module_handler'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'linkit_convert_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['linkit_convert.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('linkit_convert.settings');

    $form['convert_on_save'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Convert links when content is saved'),
      '#description' => $this->t('Converts plain internal links, e.g. pasted absolute or relative links to this site, into Linkit links whenever content is saved. Only formatted text fields with a text format that has the "Linkit URL converter" filter enabled are converted. Content saved by a migration or another synchronization is not changed.'),
      '#default_value' => $config->get('convert_on_save'),
    ];
    $form['ignore_selector'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Ignore links matching this CSS selector'),
      '#description' => $this->t('Optional. Links matching this CSS selector (e.g. <code>.no-linkit, [target="_blank"], .external a</code>) or with the <code>@attribute</code> attribute are not converted. Also the default for the bulk conversion.', ['@attribute' => LinkConverterInterface::IGNORE_ATTRIBUTE]),
      '#default_value' => $config->get('ignore_selector'),
    ];
    $form['local_urls'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Additional URLs of this site'),
      '#description' => $this->t('Optional, one per line: host names (e.g. <code>www.example.com</code>), base URLs (e.g. <code>https://old.example.com/drupal/</code>) or base paths (e.g. <code>/drupal/</code>). Absolute links to these URLs are treated as links to this site. The URL of the current request is always included. If the Pathologic filter is enabled in a text format, its local paths are included for that format, too. Also the default for the bulk conversion.'),
      '#default_value' => implode("\n", $config->get('local_urls') ?? []),
      '#rows' => 3,
    ];
    $redirectInstalled = $this->moduleHandler->moduleExists('redirect');
    $form['redirects'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Follow redirects'),
      '#description' => $redirectInstalled
        ? $this->t('Links to the source path of a redirect are converted into links to the redirect target. Also the default for the bulk conversion.')
        : $this->t('Requires the Redirect module.'),
      '#default_value' => $redirectInstalled && $config->get('redirects'),
      '#disabled' => !$redirectInstalled,
    ];
    $form['integrations'] = $this->buildIntegrations($this->linkConverter->getIntegrations());
    $form['integrations']['#open'] = TRUE;

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);
    $selector = trim((string) $form_state->getValue('ignore_selector'));
    if ($selector !== '' && $error = $this->linkConverter->validateSelector($selector)) {
      $form_state->setErrorByName('ignore_selector', $this->t('The CSS selector is invalid: @error', ['@error' => $error]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $localUrls = preg_split('/\R/', (string) $form_state->getValue('local_urls'));
    $this->config('linkit_convert.settings')
      ->set('convert_on_save', (bool) $form_state->getValue('convert_on_save'))
      ->set('ignore_selector', trim((string) $form_state->getValue('ignore_selector')))
      ->set('local_urls', array_values(array_filter(array_map('trim', $localUrls), 'strlen')))
      ->set('redirects', (bool) $form_state->getValue('redirects'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
