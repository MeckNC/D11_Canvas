<?php

namespace Drupal\asset_injector\Form;

use Drupal\Core\Form\FormStateInterface;

/**
 * Form for adding and editing CSS asset injectors.
 *
 * @package Drupal\asset_injector\Form
 */
class AssetInjectorCssForm extends AssetInjectorFormBase {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state) {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\asset_injector\Entity\AssetInjectorCss $entity */
    $entity = $this->entity;

    // Add CSS specific information about the wrapping element:
    $form['code']['#description'] .= ' ' . $this->t('Do NOT include the wrapping %style element.', ['%style' => '<style>']);

    // Advanced options fieldset.
    $form['advanced'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Advanced options'),
      '#collapsible' => TRUE,
      '#collapsed' => FALSE,
      '#tree' => FALSE,
    ];

    $form['advanced']['media'] = [
      '#type' => 'select',
      '#title' => $this->t('Media'),
      '#description' => $this->t('Which media types is the CSS used.'),
      '#options' => [
        'all' => $this->t('All'),
        'print' => $this->t('Print'),
        'screen' => $this->t('Screen'),
      ],
      '#default_value' => $entity->media,
    ];

    $form['advanced']['preprocess'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Preprocess CSS'),
      '#description' => $this->t('If the CSS is preprocessed, and CSS aggregation is enabled, the script file will be aggregated.'),
      '#default_value' => $entity->preprocess,
    ];
    $form['advanced']['ckeditor'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Add to CKEditor 5'),
      '#description' => $this->t('Add this CSS to every page with a CKEditor 5 editor, so content looks the same while editing. It is added whenever the asset is enabled, regardless of its conditions. It also applies to the rest of those pages, including the administration theme, so scope the selectors with %selector.', ['%selector' => '.ck-content']),
      '#default_value' => $entity->includeInEditor(),
    ];
    $form['code']['#attributes']['data-ace-mode'] = 'css';
    return $form;
  }

}
