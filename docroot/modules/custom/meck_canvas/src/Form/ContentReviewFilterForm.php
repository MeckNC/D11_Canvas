<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\meck_canvas\Controller\ContentReviewController;

/**
 * Owner, problem and sort for Content review (0.36.0).
 */
final class ContentReviewFilterForm extends FormBase {

  public function getFormId(): string {
    return 'meck_canvas_content_review_filter';
  }

  public function buildForm(array $form, FormStateInterface $form_state, array $names = [], int $owner = 0, string $problem = 'any', string $sort = 'due'): array {
    $form['#attributes']['class'][] = 'meck-review-filter';
    $form['problem'] = [
      '#type' => 'select',
      '#title' => $this->t('Show'),
      '#options' => ContentReviewController::problems(),
      '#default_value' => $problem,
    ];
    $form['owner'] = [
      '#type' => 'select',
      '#title' => $this->t('Owner'),
      '#options' => [0 => $this->t('Everyone')] + $names,
      '#default_value' => isset($names[$owner]) ? $owner : 0,
    ];
    $form['sort'] = [
      '#type' => 'select',
      '#title' => $this->t('Sort by'),
      '#options' => ['due' => $this->t('Most urgent'), 'grade' => $this->t('Hardest to read')],
      '#default_value' => $sort,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Filter')];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('meck_canvas.content_review', [], ['query' => array_filter([
      'problem' => $form_state->getValue('problem'),
      'owner' => (int) $form_state->getValue('owner'),
      'sort' => $form_state->getValue('sort') === 'grade' ? 'grade' : NULL,
    ])]);
  }

}
