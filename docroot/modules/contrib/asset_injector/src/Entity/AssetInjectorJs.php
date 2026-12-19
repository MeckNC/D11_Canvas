<?php

namespace Drupal\asset_injector\Entity;

use Drupal\asset_injector\AssetInjectorAccessControlHandler;
use Drupal\asset_injector\AssetInjectorJsInterface;
use Drupal\asset_injector\AssetInjectorListBuilder;
use Drupal\asset_injector\Form\AssetInjectorDeleteForm;
use Drupal\asset_injector\Form\AssetInjectorDisableForm;
use Drupal\asset_injector\Form\AssetInjectorEnableForm;
use Drupal\asset_injector\Form\AssetInjectorJsDuplicateForm;
use Drupal\asset_injector\Form\AssetInjectorJsForm;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the JS Injector entity.
 */
#[ConfigEntityType(
  id: 'asset_injector_js',
  label: new TranslatableMarkup('JS Injector'),
  config_prefix: 'js',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'status' => 'status',
  ],
  handlers: [
    'access' => AssetInjectorAccessControlHandler::class,
    'list_builder' => AssetInjectorListBuilder::class,
    'form' => [
      'add' => AssetInjectorJsForm::class,
      'edit' => AssetInjectorJsForm::class,
      'delete' => AssetInjectorDeleteForm::class,
      'enable' => AssetInjectorEnableForm::class,
      'disable' => AssetInjectorDisableForm::class,
      'duplicate' => AssetInjectorJsDuplicateForm::class,
    ],
  ],
  links: [
    'canonical' => '/admin/config/development/asset-injector/js/{asset_injector_js}',
    'edit-form' => '/admin/config/development/asset-injector/js/{asset_injector_js}',
    'delete-form' => '/admin/config/development/asset-injector/js/{asset_injector_js}/delete',
    'enable' => '/admin/config/development/asset-injector/js/{asset_injector_js}/enable',
    'disable' => '/admin/config/development/asset-injector/js/{asset_injector_js}/disable',
    'collection' => '/admin/config/development/asset-injector/js',
  ],
  admin_permission: 'administer js assets injector',
  list_cache_tags: ['library_info'],
  config_export: [
    'id',
    'label',
    'code',
    'conditions_require_all',
    'conditions',
    'contexts',
    'header',
    'preprocess',
    'jquery',
    'noscript',
    'noscriptRegion',
  ]
)]
class AssetInjectorJs extends AssetInjectorBase implements AssetInjectorJsInterface {

  /**
   * Load JS in the header of the page.
   */
  public ?bool $header = FALSE;

  /**
   * Preprocess JS before adding.
   */
  public ?bool $preprocess = TRUE;

  /**
   * Add jQuery as a dependency of the asset.
   */
  public ?bool $jquery = FALSE;

  /**
   * Code for the <noscript> tag.
   */
  public ?string $noscript = NULL;

  /**
   * Region to insert <noscript> code into, keyed by theme.
   *
   * Older configuration stores a single region name as a string.
   *
   * @var array<string, string>|string|null
   */
  public array|string|null $noscriptRegion = [];

  /**
   * Gets the file extension of the asset.
   *
   * @return string
   *   JS extension.
   */
  public function extension(): string {
    return 'js';
  }

  /**
   * {@inheritdoc}
   */
  public function libraryInfo(): array {
    $path = $this->filePathRelativeToDrupalRoot();
    $library_info = [
      'header' => (bool) $this->header,
      'js' => [
        $path => [
          'preprocess' => (bool) $this->preprocess,
        ],
      ],
    ];

    if ($this->jquery) {
      $library_info['dependencies'] = ['core/jquery'];
    }
    return $library_info;
  }

  /**
   * {@inheritdoc}
   */
  public function getNoscript(): string {
    return $this->noscript ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function getNoscriptRegion(string $theme): ?string {
    // Older configuration stores one region name for every theme.
    $region = is_array($this->noscriptRegion) ? ($this->noscriptRegion[$theme] ?? NULL) : $this->noscriptRegion;
    return $region ?: NULL;
  }

}
