<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Upkeep;
use Drupal\meck_component_base\ApDate;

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
      '#title' => $this->t('Emails and shared accounts'),
      '#open' => FALSE,
    ];
    $form['team']['email'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Also email, for every page on this site'),
      '#description' => $this->t('A group mailbox or other addresses, separated by commas. They get every review reminder and broken-link email, with each page\'s owner. Pages can add more under their Review tab.'),
      '#default_value' => (string) \Drupal::state()->get(ContentHealth::TEAM, ''),
      '#maxlength' => 500,
    ];
    if (Upkeep::on()) {
      $form['team']['shared'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Shared accounts'),
        '#description' => $this->t('User names, separated by commas, that do not count as a page owner. Their pages are listed under "No owner".'),
        '#default_value' => implode(', ', Upkeep::sharedAccounts()),
        '#maxlength' => 500,
      ];
      $form['team']['monthly'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Send the monthly emails'),
        '#description' => $this->t('On the first working day of each month, every owner gets one email with their pages, and the team address gets a summary. This replaces the separate email for each overdue page. Leave it off until staff agree the lists are right.'),
        '#default_value' => (bool) \Drupal::state()->get(Upkeep::MONTHLY, FALSE),
      ];
    }
    $form['team']['save'] = ['#type' => 'submit', '#value' => $this->t('Save')];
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
    if (Upkeep::on()) {
      $state = \Drupal::state();
      $state->set(Upkeep::SHARED, trim((string) $form_state->getValue('shared')));
      $monthly = (bool) $form_state->getValue('monthly');
      if ($monthly && !$state->get(Upkeep::MONTHLY, FALSE)) {
        // Turned on part of the way through a month: start next month.
        $state->set(Upkeep::MONTHLY_SENT, ApDate::toDate(\Drupal::time()->getRequestTime())->format('Y-m'));
      }
      $state->set(Upkeep::MONTHLY, $monthly);
    }
    $this->messenger()->addStatus($this->t('Saved.'));
  }

}
