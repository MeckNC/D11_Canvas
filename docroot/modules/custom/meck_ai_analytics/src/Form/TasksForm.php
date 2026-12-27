<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\meck_ai_analytics\Google;

/**
 * The tasks that A11 measures: a start page and a finish click for each.
 */
final class TasksForm extends ConfigFormBase {

  private const MAX = 20;

  public function getFormId(): string {
    return 'meck_ai_analytics_tasks';
  }

  protected function getEditableConfigNames(): array {
    return ['meck_ai_analytics.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Pick about 10 of the most important things residents come to do. For each one, give the page where people start and the address that the finish link or button opens. A11 counts how many people get from one to the other. Only checked tasks are measured.') . '</p>',
    ];
    $tasks = array_values((array) $this->config('meck_ai_analytics.settings')->get('tasks'));
    $rows = max(10, min(self::MAX, count($tasks) + 2));
    $form['tasks'] = ['#tree' => TRUE];
    for ($i = 0; $i < $rows; $i++) {
      $t = $tasks[$i] ?? [];
      $form['tasks'][$i] = [
        '#type' => 'details',
        '#title' => !empty($t['label']) ? $this->t('@n. @task (@state)', ['@n' => $i + 1, '@task' => $t['label'], '@state' => empty($t['on']) ? $this->t('not measured') : $this->t('measured')]) : $this->t('@n. Empty', ['@n' => $i + 1]),
        '#open' => !empty($t['label']) && empty($t['on']),
        'on' => ['#type' => 'checkbox', '#title' => $this->t('Measure this task'), '#default_value' => !empty($t['on'])],
        'label' => ['#type' => 'textfield', '#title' => $this->t('Task'), '#description' => $this->t('For example, "Pay a tax bill." Clear it to remove the task.'), '#default_value' => $t['label'] ?? '', '#maxlength' => 120],
        'department' => ['#type' => 'textfield', '#title' => $this->t('Department'), '#description' => $this->t('Whose brief it goes in.'), '#default_value' => $t['department'] ?? '', '#maxlength' => 120],
        'start' => ['#type' => 'textfield', '#title' => $this->t('Start page'), '#description' => $this->t('A County page: a full address, or a path such as /taxes.'), '#default_value' => $t['start'] ?? '', '#maxlength' => 500],
        'finish' => ['#type' => 'textfield', '#title' => $this->t('Finish click'), '#description' => $this->t('The address that the finish link or button opens. Phone and email links cannot be counted.'), '#default_value' => $t['finish'] ?? '', '#maxlength' => 500],
      ];
    }
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach ((array) $form_state->getValue('tasks') as $i => $t) {
      if (trim($t['label']) === '') {
        if ($t['on'] || trim($t['start'] . $t['finish']) !== '') {
          $form_state->setErrorByName("tasks][$i][label", $this->t('Name task @n.', ['@n' => $i + 1]));
        }
        continue;
      }
      if ($t['on'] || trim($t['start']) !== '') {
        [$host, $path] = [strtolower((string) parse_url(trim($t['start']), PHP_URL_HOST)), trim($t['start'])];
        if (!preg_match('~^(https?://|/)~i', $path) || ($host !== '' && !Google::county($host))) {
          $form_state->setErrorByName("tasks][$i][start", $this->t('@task: the start page must be a mecknc.gov address or a path that starts with /.', ['@task' => $t['label']]));
        }
      }
      if (($t['on'] || trim($t['finish']) !== '') && !preg_match('~^(https?://[^\s/]+|/)~i', trim($t['finish']))) {
        $form_state->setErrorByName("tasks][$i][finish", $this->t('@task: the finish click must be a web address or a path that starts with /.', ['@task' => $t['label']]));
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $tasks = [];
    foreach ((array) $form_state->getValue('tasks') as $t) {
      if (trim($t['label']) !== '') {
        $tasks[] = ['on' => (bool) $t['on'], 'label' => trim($t['label']), 'department' => trim($t['department']), 'start' => trim($t['start']), 'finish' => trim($t['finish'])];
      }
    }
    $this->config('meck_ai_analytics.settings')->set('tasks', $tasks)->save();
    parent::submitForm($form, $form_state);
  }

}
