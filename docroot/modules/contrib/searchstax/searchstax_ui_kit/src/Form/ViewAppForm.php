<?php

namespace Drupal\searchstax_ui_kit\Form;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\searchstax_ui_kit\AppInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a no-submit form for viewing an app's details.
 */
class ViewAppForm extends FormBase {

  /**
   * The language manager.
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('language_manager'),
    );
  }

  public function __construct(LanguageManagerInterface $languageManager) {
    $this->languageManager = $languageManager;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'searchstax_ui_kit_app_view_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(
    array $form,
    FormStateInterface $form_state,
    ?AppInterface $app = NULL
  ): array {
    if (!$app) {
      return $form;
    }

    if ($app->status()) {
      $form['status'] = [
        '#type' => 'item',
        '#title' => t('App is enabled'),
        '#description' => t('Proxy endpoints are available for this app.'),
      ];
    }
    else {
      $form['status'] = [
        '#type' => 'item',
        '#title' => t('App is disabled'),
        '#description' => t('The proxy endpoints for this app are not available. <a href=":enable-url">Enable the app</a> to make them available.', [
          ':enable-url' => $app->toUrl('enable')->toString(),
        ]),
      ];
    }

    $form['ui_kit_config'] = [
      '#type' => 'details',
      '#open' => TRUE,
      '#title' => t('SearchStax UI Kit Configuration'),
      '#description' => t('Use either of the following JSON objects for configuring the SearchStax UI Kit to use this app.'),
    ];
    $form['ui_kit_config']['proxy'] = [
      '#type' => 'details',
      '#title' => $this->t('Using proxy endpoints'),
    ];
    if ($app->status()) {
      $form['ui_kit_config']['proxy']['#description'] = $this->t('When using this configuration, requests (except tracking) made by the UI Kit will go through this Drupal site. This way, you can avoid exposing your actual SearchStax endpoint URLs and credentials to site visitors. Note that this does not work while the app is disabled (see above).');
      $form['ui_kit_config']['proxy']['json'] = [
        '#markup' => new FormattableMarkup('<pre>@json</pre>', [
          '@json' => $this->jsonEncode($app->getUiKitConfigWithProxyEndpoints()),
        ]),
      ];
    }
    else {
      $form['ui_kit_config']['proxy']['#description'] = $this->t('Not available for disabled apps.');
    }
    $form['ui_kit_config']['raw'] = [
      '#type' => 'details',
      '#title' => $this->t('Using SearchStax endpoints directly'),
      '#description' => $this->t('When using this configuration, the UI Kit will send requests directly to the SearchStax endpoints. This will usually be a bit faster but your configuration details (endpoint URLs and credentials) will be visible to site visitors.'),
      'json' => [
        '#markup' => new FormattableMarkup('<pre>@json</pre>', [
          '@json' => $this->getRawUiConfigJson($app),
        ]),
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): never {
    throw new \AssertionError('Cannot submit ' . static::class);
  }

  /**
   * Retrieves the JSON string to use for the no-proxy configuration.
   *
   * @param \Drupal\searchstax_ui_kit\AppInterface $app
   *   The app.
   *
   * @return string
   *   The JSON string to print.
   */
  public function getRawUiConfigJson(AppInterface $app): string {
    $placeholder = '###LANGUAGE###';
    $raw_ui_config = ['language' => $placeholder] + $app->getUiKitConfig();
    $raw_ui_config_json = $this->jsonEncode($raw_ui_config);
    $placeholder_json = json_encode($placeholder);
    $default_langcode = $this->languageManager->getDefaultLanguage()->getId();
    $dynamic_value = "(drupalSettings && drupalSettings.path && drupalSettings.path.currentLanguage) || '$default_langcode'";
    $raw_ui_config_json = str_replace($placeholder_json, $dynamic_value, $raw_ui_config_json);
    return $raw_ui_config_json;
  }

  /**
   * Encodes an associative array as JSON.
   *
   * @param array $data
   *   The data to encode.
   *
   * @return string
   *   The JSON string.
   */
  protected static function jsonEncode(array $data): string {
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[ERROR]';
  }

}
