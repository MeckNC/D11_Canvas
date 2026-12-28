<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Search and "Used on" for the PDF Check. The grades are links above it.
 */
final class FilterForm extends FormBase {

  public function getFormId(): string {
    return 'meck_ai_documents_filter';
  }

  public function buildForm(array $form, FormStateInterface $form_state, array $filter = []): array {
    $form['#method'] = 'get';
    $form['#action'] = Url::fromRoute('meck_ai_documents.list')->toString();
    $form['#token'] = FALSE;
    $form['#attributes']['class'][] = 'meck-documents__filter';
    $form['#after_build'][] = [self::class, 'plain'];
    if (($filter['show'] ?? '') !== '') {
      $form['show'] = ['#type' => 'hidden', '#value' => $filter['show']];
    }
    $form['text'] = ['#type' => 'search', '#title' => $this->t('Search titles and addresses'), '#value' => $filter['text'] ?? '', '#size' => 30, '#maxlength' => 100];
    $form['used'] = [
      '#type' => 'select',
      '#title' => $this->t('Used'),
      '#options' => ['' => $this->t('All PDFs'), 'yes' => $this->t('A page links to it'), 'no' => $this->t('No page links to it')],
      '#value' => $filter['used'] ?? '',
    ];
    $form['go'] = ['#type' => 'submit', '#name' => '', '#value' => $this->t('Search')];
    return $form;
  }

  /**
   * Keeps form IDs out of the address.
   */
  public static function plain(array $form): array {
    unset($form['form_id'], $form['form_build_id'], $form['form_token']);
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

}
