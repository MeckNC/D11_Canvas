<?php

declare(strict_types=1);

namespace Drupal\meck_ordinance\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Site-wide ordinance settings.
 */
final class OrdinanceSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_ordinance_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['meck_ordinance.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('meck_ordinance.settings');
    $form['official_note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Default official version note'),
      '#default_value' => $config->get('official_note'),
      '#rows' => 3,
      '#description' => $this->t('Plain text. Shown in the Official version notice on every ordinance that leaves its own note blank, and on the ordinance list.'),
    ];
    $form['policy_official_note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Default official version note for policies'),
      '#default_value' => $config->get('policy_official_note'),
      '#rows' => 3,
      '#description' => $this->t('The same, for policies. Leave it blank to show no notice.'),
    ];
    $form['show_title'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Print the ordinance or policy title as the H1 inside the layout'),
      '#default_value' => (bool) $config->get('show_title'),
      '#description' => $this->t('On (recommended): the ordinance title is the page H1 and the theme page title is hidden on ordinance pages, so there is exactly one H1. Off: the theme page title is used instead.'),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('meck_ordinance.settings')
      ->set('official_note', trim(strip_tags((string) $form_state->getValue('official_note'))))
      ->set('policy_official_note', trim(strip_tags((string) $form_state->getValue('policy_official_note'))))
      ->set('show_title', (bool) $form_state->getValue('show_title'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
