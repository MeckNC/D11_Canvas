<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\meck_canvas\Entity\SharedItem;

/**
 * Adds or edits a shared component (0.31.0).
 */
class SharedItemForm extends EntityForm {

  private function options(): array {
    $manager = \Drupal::service('plugin.manager.block');
    $out = [];
    foreach (SharedItem::PLUGINS as $id) {
      if ($manager->hasDefinition($id)) {
        $out[$id] = (string) $manager->getDefinition($id)['admin_label'];
      }
    }
    asort($out);
    return $out;
  }

  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\meck_canvas\Entity\SharedItem $item */
    $item = $this->entity;
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#description' => $this->t('For editors choosing it, for example "Tax office hours".'),
      '#default_value' => $item->label(),
      '#required' => TRUE,
      '#maxlength' => 100,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $item->id(),
      '#machine_name' => ['exists' => [SharedItem::class, 'load'], 'source' => ['label']],
      '#disabled' => !$item->isNew(),
    ];
    $plugin = (string) ($form_state->getValue('plugin') ?? $item->plugin());
    $form['plugin'] = [
      '#type' => 'select',
      '#title' => $this->t('Component'),
      '#options' => $this->options(),
      '#empty_option' => $this->t('- Choose -'),
      '#default_value' => $plugin,
      '#required' => TRUE,
      '#disabled' => !$item->isNew(),
      '#ajax' => ['callback' => '::settingsAjax', 'wrapper' => 'meck-shared-settings'],
    ];
    $form['settings'] = ['#type' => 'container', '#tree' => TRUE, '#attributes' => ['id' => 'meck-shared-settings']];
    if ($plugin !== '' && isset($this->options()[$plugin])) {
      $block = \Drupal::service('plugin.manager.block')->createInstance($plugin, $plugin === $item->plugin() ? $item->settings() : []);
      $form_state->set('meck_block', $block);
      $form['settings'] = $block->buildConfigurationForm($form['settings'], SubformState::createForSubform($form['settings'], $form, $form_state));
      $form['settings']['#tree'] = TRUE;
      $form['settings']['#prefix'] = '<div id="meck-shared-settings">';
      $form['settings']['#suffix'] = '</div>';
      // The block's own title stays hidden: pages show their own headings.
      if (isset($form['settings']['label_display'])) {
        $form['settings']['label_display']['#access'] = FALSE;
      }
    }
    return $form;
  }

  public function settingsAjax(array $form): array {
    return $form['settings'];
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $block = $form_state->get('meck_block');
    if ($block && isset($form['settings'])) {
      $block->validateConfigurationForm($form['settings'], SubformState::createForSubform($form['settings'], $form, $form_state));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);
    $block = $form_state->get('meck_block');
    if ($block && isset($form['settings'])) {
      $block->submitConfigurationForm($form['settings'], SubformState::createForSubform($form['settings'], $form, $form_state));
      $settings = $block->getConfiguration();
      $settings['label_display'] = '0';
      $this->entity->set('settings', $settings);
    }
  }

  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved %label. Every page that shows it now shows the change.', ['%label' => $this->entity->label()]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $result;
  }

}
