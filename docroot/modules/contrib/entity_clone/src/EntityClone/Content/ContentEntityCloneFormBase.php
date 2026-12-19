<?php

namespace Drupal\entity_clone\EntityClone\Content;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslationManager;
use Drupal\entity_clone\EntityClone\EntityCloneFormInterface;
use Drupal\entity_clone\EntityCloneClonableFieldInterface;
use Drupal\entity_clone\EntityCloneSettingsManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Class Content Entity Clone Form Base.
 */
class ContentEntityCloneFormBase implements EntityHandlerInterface, EntityCloneFormInterface {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\StringTranslation\TranslationManager
   */
  protected $translationManager;

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManager
   */
  protected $entityTypeManager;

  /**
   * The entity clone settings manager service.
   *
   * @var \Drupal\entity_clone\EntityCloneSettingsManager
   */
  protected $entityCloneSettingsManager;

  /**
   * Entities we've found while cloning.
   *
   * @var \Drupal\Core\Entity\ContentEntityInterface[]
   */
  protected $discoveredEntities = [];

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The entity clone clonable field service.
   *
   * @var \Drupal\entity_clone\EntityCloneClonableFieldInterface
   */

  protected $entityCloneClonableField;

  /**
   * Constructs a new ContentEntityCloneFormBase.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\StringTranslation\TranslationManager $translation_manager
   *   The string translation manager.
   * @param \Drupal\entity_clone\EntityCloneSettingsManager $entity_clone_settings_manager
   *   The entity clone settings manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\entity_clone\EntityCloneClonableFieldInterface $entity_clone_clonable_field
   *   The entity clone clonable field service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, TranslationManager $translation_manager, EntityCloneSettingsManager $entity_clone_settings_manager, ConfigFactoryInterface $config_factory, EntityCloneClonableFieldInterface $entity_clone_clonable_field) {
    $this->entityTypeManager = $entity_type_manager;
    $this->translationManager = $translation_manager;
    $this->entityCloneSettingsManager = $entity_clone_settings_manager;
    $this->configFactory = $config_factory;
    $this->entityCloneClonableField = $entity_clone_clonable_field;
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('string_translation'),
      $container->get('entity_clone.settings.manager'),
      $container->get('config.factory'),
      $container->get('entity_clone.clonable_field')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(EntityInterface $entity, $parent = TRUE, &$discovered_entities = []) {
    $form = [
      'recursive' => [],
    ];

    if ($entity instanceof FieldableEntityInterface) {
      $discovered_entities[$entity->getEntityTypeId()][$entity->id()] = $entity;
      foreach ($entity->getFieldDefinitions() as $field_id => $field_definition) {
        $field = $entity->get($field_id);
        if ($this->entityCloneClonableField->isClonable($field_definition, $field)) {
          $field_handler_settings = $field_definition->getSetting('handler_settings');
          $bundles = $field_handler_settings['target_bundles'] ?? [];
          if ($this->shouldRecurse($field->getSetting('target_type'), $bundles)) {
            $form['recursive'] = array_merge(
              $form['recursive'],
              $this->getRecursiveFormElement($field_definition, $field_id, $field, $discovered_entities)
            );
          }
        }
      }

      if ($parent) {
        $form = array_merge([
          'description' => [
            '#markup' => $this->getFormDescription($form, $entity),
            '#access' => TRUE,
          ],
        ], $form);
      }
    }

    return $form;
  }

  /**
   * Get the recursive form element.
   *
   * @param \Drupal\Core\Field\FieldConfigInterface $field_definition
   *   The field definition.
   * @param string $field_id
   *   The field ID.
   * @param \Drupal\Core\Field\FieldItemListInterface $field
   *   The field item.
   * @param array $discovered_entities
   *   List of all entities already discovered.
   *
   * @return array
   *   The form element for a recursive clone.
   */
  protected function getRecursiveFormElement(FieldConfigInterface $field_definition, $field_id, FieldItemListInterface $field, array &$discovered_entities) {
    $form_element = [
      '#tree' => TRUE,
    ];

    $cloneable_entities = $this->configFactory->get('entity_clone.cloneable_entities')->get('cloneable_entities') ?? [];
    $is_cloneable = in_array($field_definition->getFieldStorageDefinition()->getSetting('target_type'), $cloneable_entities);

    $form_element[$field_definition->id()] = [
      '#type' => 'fieldset',
      '#title' => $this->translationManager->translate('Entities referenced by field <em>@label (@field_id)</em>.', [
        '@label' => $field_definition->label(),
        '@field_id' => $field_id,
      ]),
    ];

    $fieldset_access = FALSE;

    foreach ($field as $value) {
      // Check if we're not dealing with an entity
      // That has been deleted in the meantime.
      $entity_target = $value->get('entity')->getTarget();
      if (!$entity_target) {
        continue;
      }
      /** @var \Drupal\Core\Entity\ContentEntityInterface $referenced_entity */
      $referenced_entity = $entity_target->getValue();

      $fieldset_access = $fieldset_access || !$this->entityCloneSettingsManager->getHiddenValue(
        $referenced_entity->getEntityTypeId(), $referenced_entity->bundle());

      if (isset($discovered_entities[$referenced_entity->getEntityTypeId()]) && array_key_exists($referenced_entity->id(), $discovered_entities[$referenced_entity->getEntityTypeId()])) {
        $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['is_circular'] = [
          '#type' => 'hidden',
          '#value' => TRUE,
        ];
        $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['circular'] = [
          '#type' => 'item',
          '#markup' => $this->translationManager->translate('Circular reference detected'),
        ];
      }
      else {
        // Only offer referenced entities the user may view in every language.
        // Entities owned by their parent, such as paragraphs, follow the
        // parent. An entity the user cannot view is shown as restricted and
        // never cloned, the clone references the original instead.
        $is_owned = (bool) $referenced_entity->getEntityType()->get('entity_revision_parent_id_field');
        $is_viewable = $is_owned || _entity_clone_view_access($referenced_entity)->isAllowed();
        $default_value = $is_viewable && $is_cloneable && $this->entityCloneSettingsManager->getDefaultValue($referenced_entity->getEntityTypeId(), $referenced_entity->bundle());

        $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['clone'] = [
          '#type' => 'checkbox',
          '#title' => $this->translationManager->translate('Clone entity <strong>ID:</strong> <em>@entity_id</em>, <strong>Type:</strong> <em>@entity_type - @bundle</em>, <strong>Label:</strong> <em>@entity_label</em>', [
            '@entity_id' => $referenced_entity->id(),
            '@entity_type' => $referenced_entity->getEntityTypeId(),
            '@bundle' => $referenced_entity->bundle(),
            '@entity_label' => $referenced_entity->label(),
          ]),
          '#default_value' => $default_value,
          '#access' => $is_viewable,
        ];
        $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['restricted'] = [
          '#type' => 'item',
          '#markup' => $this->translationManager->translate('Restricted access: the clone references the original entity.'),
          '#access' => !$is_viewable,
        ];

        if ($this->entityCloneSettingsManager->getDisableValue($referenced_entity->getEntityTypeId(), $referenced_entity->bundle())) {
          $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['clone']['#attributes'] = [
            'disabled' => TRUE,
          ];
          $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['clone']['#value'] = $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['clone']['#default_value'];
        }

        $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['target_entity_type_id'] = [
          '#type' => 'hidden',
          '#value' => $referenced_entity->getEntityTypeId(),
        ];

        $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['target_bundle'] = [
          '#type' => 'hidden',
          '#value' => $referenced_entity->bundle(),
        ];
        if ($is_viewable && $referenced_entity instanceof ContentEntityInterface) {
          $form_element[$field_definition->id()]['references'][$referenced_entity->id()]['children'] = $this->getChildren($referenced_entity, $discovered_entities);
        }
      }
    }

    $fieldset_access = $fieldset_access && $is_cloneable;
    $form_element[$field_definition->id()]['#access'] = $fieldset_access;
    $form_element[$field_definition->id()]['#description_should_be_shown'] = $fieldset_access;

    return $form_element;
  }

  /**
   * Fetches clonable children from a field.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $referenced_entity
   *   The field item list.
   * @param array $discovered_entities
   *   List of all entities already discovered.
   *
   * @return array
   *   The list of children.
   */
  protected function getChildren(ContentEntityInterface $referenced_entity, array &$discovered_entities) {
    /** @var \Drupal\entity_clone\EntityClone\EntityCloneFormInterface $entity_clone_handler */
    if ($this->entityTypeManager->hasHandler($referenced_entity->getEntityTypeId(), 'entity_clone_form')) {
      // Record that we've found this entity.
      $discovered_entities[$referenced_entity->getEntityTypeId()][$referenced_entity->id()] = $referenced_entity;

      $entity_clone_form_handler = $this->entityTypeManager->getHandler($referenced_entity->getEntityTypeId(), 'entity_clone_form');
      return $entity_clone_form_handler->formElement($referenced_entity, FALSE, $discovered_entities);
    }

    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getValues(FormStateInterface $form_state) {
    return $form_state->getValues();
  }

  /**
   * Get the clone form confirmation page description.
   *
   * If there are no recursive elements visible, the default description should
   * be shown.
   *
   * @param array $form
   *   The clone form.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   Description to be shown
   */
  protected function getFormDescription(array $form, EntityInterface $entity) {
    $has_recursive = FALSE;
    $elements_visible = FALSE;

    if (isset($form['recursive'])) {
      $has_recursive = TRUE;
    }

    array_walk_recursive($form['recursive'], function ($item, $key) use (&$elements_visible) {
      if ($key === '#description_should_be_shown') {
        $elements_visible = ($elements_visible || $item);
      }
    });

    if ($has_recursive && $elements_visible) {
      return $this->translationManager->translate("
            <p>Specify the child entities (the entities referenced by this entity) that should also be cloned as part of
            the cloning process. If they're not included, these fields' referenced entities will be the same as in the
            original.  In other words, fields in both the original entity and the cloned entity will refer to the same
            referenced entity. Examples:</p>

            <p>If you have a Paragraph field in your entity, and you choose not to clone it here, deleting the original
            or cloned entity will also delete the Paragraph field from the other one. So you probably want to clone
            Paragraph fields.</p>

            <p>However, if you have a User reference field, you probably don't want to clone it here because a new User
            will be created for referencing by the clone.</p>

            <p>Some options may be disabled here, preventing you from changing them, as set by your administrator. Some
            options may also be missing, hidden by your administrator, forcing you to clone with the default settings.
            It's possible that there are no options here for you at all, or none need to be set, in which case you may
            simply hit the <em>Clone</em> button.</p>
          ");
    }
    else {
      return $this->translationManager->translate("<p>Do you want to clone the <em>@type</em> entity named <em>@title</em>?</p>", [
        "@type" => $entity->getEntityType()->getLabel(),
        "@title" => $entity->label(),
      ]);
    }

  }

  /**
   * Determines if the entity type / bundles need to be recursed into.
   *
   * @param string $entity_type_id
   *   The entity type to check.
   * @param array $bundles
   *   The content entity bundles.
   *
   * @return bool
   *   TRUE if recursion should happen, FALSE otherwise.
   */
  protected function shouldRecurse($entity_type_id, $bundles = []) {
    if ($this->isRecursePossible($entity_type_id)) {
      return TRUE;
    }

    foreach ($bundles as $bundle) {
      if ($this->isRecursePossible($entity_type_id, $bundle)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Determines if the entity type and bundle need to be recursed into.
   *
   * @param string $entity_type_id
   *   The entity type to check.
   * @param string $bundle
   *   The content entity bundle.
   *
   * @return bool
   *   TRUE if recursion should happen, FALSE otherwise.
   */
  protected function isRecursePossible($entity_type_id, $bundle = NULL) {
    $default = $this->entityCloneSettingsManager->getDefaultValue($entity_type_id, $bundle);
    $disable = $this->entityCloneSettingsManager->getDisableValue($entity_type_id, $bundle);
    $hidden = $this->entityCloneSettingsManager->getHiddenValue($entity_type_id, $bundle);

    return $default || (!$disable && !$hidden);
  }

}
