<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\meck_canvas\ContentHealth;

/**
 * The site's team address for review and broken-link emails (0.31.0).
 */
final class ContentTeamForm extends FormBase {

  public function getFormId(): string {
    return 'meck_canvas_content_team';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['team'] = [
      '#type' => 'details',
      '#title' => $this->t('Team email for every page'),
      '#open' => FALSE,
    ];
    $form['team']['email'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Also email, for every page on this site'),
      '#description' => $this->t('A group mailbox or other addresses, separated by commas. They get every review reminder and broken-link email, with each page\'s owner. Pages can add more under their Review tab.'),
      '#default_value' => (string) \Drupal::state()->get(ContentHealth::TEAM, ''),
      '#maxlength' => 500,
    ];
    $form['team']['save'] = ['#type' => 'submit', '#value' => $this->t('Save team email')];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $list = trim((string) $form_state->getValue('email'));
    if ($list !== '' && count(ContentHealth::addresses($list)) !== count(preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY))) {
      $form_state->setErrorByName('email', $this->t('Check the email addresses: one of them is not valid.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    \Drupal::state()->set(ContentHealth::TEAM, implode(', ', ContentHealth::addresses((string) $form_state->getValue('email'))));
    $this->messenger()->addStatus($this->t('Saved the team email.'));
  }

}
