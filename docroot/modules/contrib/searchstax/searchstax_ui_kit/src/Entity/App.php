<?php

namespace Drupal\searchstax_ui_kit\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\searchstax_ui_kit\AppInterface;
use Drupal\searchstax_ui_kit\Controller\AppListBuilder;
use Drupal\searchstax_ui_kit\Controller\ProxyRequestController;
use Drupal\searchstax_ui_kit\Form\AppDeleteConfirmForm;
use Drupal\searchstax_ui_kit\Form\AppDisableConfirmForm;
use Drupal\searchstax_ui_kit\Form\AppForm;
use Symfony\Component\Routing\Exception\ExceptionInterface;

/**
 * Defines the SearchStax App config entity type.
 *
 * @ConfigEntityType(
 *   id = "searchstax_ui_kit_app",
 *   label = @Translation("SearchStax app"),
 *   label_collection = @Translation("SearchStax apps"),
 *   label_singular = @Translation("SearchStax app"),
 *   label_plural = @Translation("SearchStax apps"),
 *   config_prefix = "app",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label",
 *     "uuid" = "uuid",
 *     "status" = "status",
 *   },
 *   handlers = {
 *     "list_builder" = "Drupal\searchstax_ui_kit\Controller\AppListBuilder",
 *     "form" = {
 *       "default" = "Drupal\searchstax_ui_kit\Form\AppForm",
 *       "edit" = "Drupal\searchstax_ui_kit\Form\AppForm",
 *       "delete" = "Drupal\searchstax_ui_kit\Form\AppDeleteConfirmForm",
 *       "disable" = "Drupal\searchstax_ui_kit\Form\AppDisableConfirmForm",
 *       "clear" = "Drupal\searchstax_ui_kit\Form\AppClearConfirmForm",
 *     },
 *   },
 *   links = {
 *     "canonical" = "/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}",
 *     "add-form" = "/admin/config/search/searchstax-ui-kit/add-app",
 *     "edit-form" = "/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/edit",
 *     "delete-form" = "/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/delete",
 *     "disable" = "/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/disable",
 *     "enable" = "/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/enable",
 *   },
 *   admin_permission = "administer site configuration",
 *   label_count = @PluralTranslation(
 *     singular = "@count SearchStax app",
 *     plural = "@count SearchStax apps",
 *   ),
 *   config_export = {
 *     "id",
 *     "label",
 *     "model",
 *     "searchURL",
 *     "suggesterURL",
 *     "authType",
 *     "searchAuth",
 *     "analyticsBaseUrl",
 *     "trackApiKey",
 *     "relatedSearchesURL",
 *     "relatedSearchesAPIKey",
 *     "questionURL",
 *     "geocodingURL",
 *   },
 * )
 */
// phpcs:ignore
#[ConfigEntityType( id: 'searchstax_ui_kit_app', label: new TranslatableMarkup('SearchStax app'), label_collection: new TranslatableMarkup('SearchStax apps'), label_singular: new TranslatableMarkup('SearchStax app'), label_plural: new TranslatableMarkup('SearchStax apps'), config_prefix: 'app', entity_keys: [ 'id' => 'id', 'label' => 'label', 'uuid' => 'uuid', 'status' => 'status'], handlers: [ 'list_builder' => AppListBuilder::class, 'form' => [ 'default' => AppForm::class, 'edit' => AppForm::class, 'delete' => AppDeleteConfirmForm::class, 'disable' => AppDisableConfirmForm::class]], links: [ 'canonical' => '/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}', 'add-form' => '/admin/config/search/searchstax-ui-kit/add-app', 'edit-form' => '/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/edit', 'delete-form' => '/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/delete', 'disable' => '/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/disable', 'enable' => '/admin/config/search/searchstax-ui-kit/app/{searchstax_ui_kit_app}/enable'], admin_permission: 'administer site configuration', label_count: [ 'singular' => '@count SearchStax app', 'plural' => '@count SearchStax apps'], config_export: [ 'id', 'label', 'model', 'searchURL', 'suggesterURL', 'authType', 'searchAuth', 'analyticsBaseUrl', 'trackApiKey', 'relatedSearchesURL', 'relatedSearchesAPIKey', 'questionURL', 'geocodingURL'])]
class App extends ConfigEntityBase implements AppInterface {

  /**
   * The app ID.
   */
  protected ?string $id = NULL;

  /**
   * The human-readable label of the app.
   */
  protected ?string $label = NULL;

  /**
   * The model that should be used.
   */
  protected ?string $model = NULL;

  /**
   * The Select Endpoint URL.
   */
  protected ?string $searchURL = NULL;

  /**
   * The Auto-Suggest Endpoint URL.
   */
  protected ?string $suggesterURL = NULL;

  /**
   * The authentication type.
   *
   * @var 'token'|'basic'|null
   */
  protected ?string $authType = NULL;

  /**
   * The read-only token or credentials for the app.
   */
  protected ?string $searchAuth = NULL;

  /**
   * The Analytics Tracking URL.
   */
  protected ?string $analyticsBaseUrl = NULL;

  /**
   * The Analytics Tracking Key.
   */
  protected ?string $trackApiKey = NULL;

  /**
   * The Related Searches API Endpoint.
   */
  protected ?string $relatedSearchesURL = NULL;

  /**
   * The Discovery API Key.
   */
  protected ?string $relatedSearchesAPIKey = NULL;

  /**
   * The endpoint to use for the AI answer widget.
   */
  protected ?string $questionURL = NULL;

  /**
   * The Geocoding Endpoint.
   */
  protected ?string $geocodingURL = NULL;

  /**
   * {@inheritdoc}
   */
  public function getUiKitConfig(): array {
    // Return an array containing all property values that are specific to this
    // type and not NULL.
    $generic_properties = [
      ...array_values($this->getEntityType()->getKeys()),
      'dependencies',
      'langcode',
      'third_party_settings',
      '_core',
    ];
    return array_filter(
      array_diff_key(
        $this->toArray(),
        array_flip($generic_properties),
      ),
      function ($value) {
        return "$value" !== '';
      },
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getUiKitConfigWithProxyEndpoints(): array {
    $app_id = $this->id();
    if (!$app_id) {
      return [];
    }

    $config = array_filter([
      'analyticsBaseUrl' => $this->get('analyticsBaseUrl'),
      'trackApiKey' => $this->get('trackApiKey'),
    ]);
    foreach (ProxyRequestController::ENDPOINTS as $key => $endpoint) {
      $url_property = $endpoint['url_property'];
      if (!$this->get($url_property)) {
        continue;
      }
      try {
        $route_name = 'searchstax_ui_kit.proxy_request';
        $config[$url_property] = Url::fromRoute($route_name, [
          'searchstax_ui_kit_app' => $app_id,
          'endpoint' => $key,
        ])
          ->setAbsolute()
          ->toString();
      }
      catch (ExceptionInterface $ignored) {
        // Ignore, just do not include the property.
      }
    }

    return $config;
  }

}
