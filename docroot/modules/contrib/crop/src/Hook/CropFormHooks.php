<?php

declare(strict_types=1);

namespace Drupal\crop\Hook;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\media\MediaSourceInterface;
use Drupal\media\MediaTypeInterface;

/**
 * Form hook implementations for crop.
 */
final class CropFormHooks {

  use StringTranslationTrait;

  /**
   * Constructs a CropFormHooks object.
   *
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   */
  public function __construct(
    private readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for media_type_edit_form.
   *
   * Adds crop configuration fields to media form.
   */
  #[Hook('form_media_type_edit_form_alter')]
  public function formMediaTypeEditFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    /** @var \Drupal\media\Entity\MediaType $entity_type */
    $entity_type = $form_state->getFormObject()->getEntity();
    $options = [];
    $allowed_field_types = ['file', 'image'];

    /** @var \Drupal\Core\Field\FieldDefinitionInterface[] $fields */
    $fields = $this->entityFieldManager->getFieldDefinitions('media', $entity_type->id());
    foreach ($fields as $field_name => $field) {
      if (in_array($field->getType(), $allowed_field_types) && !$field->getFieldStorageDefinition()->isBaseField()) {
        $options[$field_name] = $field->getLabel();
      }
    }

    $form['#entity_builders'][] = [self::class, 'mediaTypeFormBuilder'];
    $form['crop'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Crop configuration'),
      '#group' => 'source_dependent',
    ];

    if (empty($options)) {
      $form['crop']['image_field'] = [
        '#type' => 'value',
        '#value' => NULL,
      ];

      $form['crop']['message'] = [
        '#markup' => $this->t('There are no file or image fields on this bundle at the moment. In order to configure crop add at least one such field and come back.'),
      ];

      return;
    }

    $form['crop']['image_field'] = [
      '#type' => 'select',
      '#title' => $this->t('Image field'),
      '#default_value' => $entity_type->getThirdPartySetting('crop', 'image_field'),
      '#options' => $options,
      '#empty_option' => $this->t('- Skip field -'),
      '#empty_value' => MediaSourceInterface::METADATA_FIELD_EMPTY,
      '#description' => $this->t('Select field that stores image which needs to be cropped.'),
    ];
  }

  /**
   * Entity builder for the media type form.
   *
   * Adds third party settings to the media type config entity.
   *
   * @param string $entity_type
   *   The entity type ID.
   * @param \Drupal\media\MediaTypeInterface $bundle
   *   The media type being built.
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @see self::formMediaTypeEditFormAlter()
   */
  public static function mediaTypeFormBuilder(string $entity_type, MediaTypeInterface $bundle, array &$form, FormStateInterface $form_state): void {
    $bundle->setThirdPartySetting('crop', 'image_field', $form_state->getValue('image_field'));
  }

}
