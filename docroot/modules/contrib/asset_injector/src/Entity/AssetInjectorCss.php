<?php

namespace Drupal\asset_injector\Entity;

use Drupal\asset_injector\AssetInjectorAccessControlHandler;
use Drupal\asset_injector\AssetInjectorCssInterface;
use Drupal\asset_injector\AssetInjectorListBuilder;
use Drupal\asset_injector\Form\AssetInjectorCssDuplicateForm;
use Drupal\asset_injector\Form\AssetInjectorCssForm;
use Drupal\asset_injector\Form\AssetInjectorDeleteForm;
use Drupal\asset_injector\Form\AssetInjectorDisableForm;
use Drupal\asset_injector\Form\AssetInjectorEnableForm;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the CSS Injector entity.
 */
#[ConfigEntityType(
  id: 'asset_injector_css',
  label: new TranslatableMarkup('CSS Injector'),
  config_prefix: 'css',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'status' => 'status',
  ],
  handlers: [
    'access' => AssetInjectorAccessControlHandler::class,
    'list_builder' => AssetInjectorListBuilder::class,
    'form' => [
      'add' => AssetInjectorCssForm::class,
      'edit' => AssetInjectorCssForm::class,
      'delete' => AssetInjectorDeleteForm::class,
      'enable' => AssetInjectorEnableForm::class,
      'disable' => AssetInjectorDisableForm::class,
      'duplicate' => AssetInjectorCssDuplicateForm::class,
    ],
  ],
  links: [
    'canonical' => '/admin/config/development/asset-injector/css/{asset_injector_css}',
    'edit-form' => '/admin/config/development/asset-injector/css/{asset_injector_css}',
    'delete-form' => '/admin/config/development/asset-injector/css/{asset_injector_css}/delete',
    'enable' => '/admin/config/development/asset-injector/css/{asset_injector_css}/enable',
    'disable' => '/admin/config/development/asset-injector/css/{asset_injector_css}/disable',
    'collection' => '/admin/config/development/asset-injector/css',
  ],
  admin_permission: 'administer css assets injector',
  list_cache_tags: ['library_info'],
  config_export: [
    'id',
    'label',
    'code',
    'conditions_require_all',
    'conditions',
    'contexts',
    'media',
    'preprocess',
    'ckeditor',
  ]
)]
class AssetInjectorCss extends AssetInjectorBase implements AssetInjectorCssInterface {

  /**
   * Media selector.
   */
  public ?string $media = '';

  /**
   * Preprocess CSS before adding.
   */
  public ?bool $preprocess = TRUE;

  /**
   * Add the CSS to CKEditor 5.
   */
  public ?bool $ckeditor = FALSE;

  /**
   * Gets the file extension of the asset.
   *
   * @return string
   *   Css extension.
   */
  public function extension(): string {
    return 'css';
  }

  /**
   * {@inheritdoc}
   */
  public function libraryInfo(): array {
    $path = $this->filePathRelativeToDrupalRoot();
    $library_info = [
      'css' => [
        'theme' => [
          $path => [
            'weight' => 0,
            'preprocess' => (bool) $this->preprocess,
            'media' => $this->media,
          ],
        ],
      ],
    ];
    return $library_info;
  }

  /**
   * {@inheritdoc}
   */
  public function includeInEditor(): bool {
    return (bool) $this->ckeditor;
  }

}
