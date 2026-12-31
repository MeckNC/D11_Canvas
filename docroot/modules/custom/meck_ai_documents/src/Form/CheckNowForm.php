<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Form;

use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\meck_ai_documents\Documents;

/**
 * "Check now" on the PDF Check. Uses no AI and changes no page.
 */
final class CheckNowForm extends FormBase {

  /**
   * Pages read and PDFs checked at most in one go. Cron does the rest.
   */
  private const PAGES = 300;
  private const FILES = 200;

  public function getFormId(): string {
    return 'meck_ai_documents_check_now';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['check'] = [
      '#type' => 'submit',
      '#value' => $this->t('Check now'),
      '#attributes' => ['data-meck-ai' => '', 'class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    batch_set((new BatchBuilder())
      ->setTitle($this->t('Checking PDFs'))
      ->setInitMessage($this->t('Looking for PDFs.'))
      ->setProgressMessage('')
      ->setErrorMessage($this->t('The check stopped. What was found so far is saved.'))
      ->setFinishCallback([self::class, 'finish'])
      ->addOperation([self::class, 'work'])
      ->toArray());
  }

  /**
   * Finds the files, then reads pages, then checks files, a few each time.
   */
  public static function work(array|\ArrayAccess &$context): void {
    @set_time_limit(300);
    /** @var \Drupal\meck_ai_documents\Documents $documents */
    $documents = \Drupal::service('meck_ai_documents.documents');
    $s = &$context['sandbox'];
    $s += ['step' => 'find', 'pages' => 0, 'files' => 0];
    $context['results'] += ['pages' => 0, 'files' => 0];
    try {
      if ($s['step'] === 'find') {
        $documents->find();
        $s['step'] = 'pages';
        $context['finished'] = 0.05;
        return;
      }
      if ($s['step'] === 'pages') {
        $n = $documents->readPages(10, 15);
        $s['pages'] += $n;
        $context['results']['pages'] = $s['pages'];
        if ($n && $s['pages'] < self::PAGES) {
          $context['message'] = t('Web pages read: @n.', ['@n' => $s['pages']]);
        }
        else {
          $s['step'] = 'files';
        }
        $context['finished'] = 0.05 + 0.45 * min(1, $s['pages'] / self::PAGES);
        return;
      }
      $n = count($documents->checkDue(5, 15));
      $s['files'] += $n;
      $context['results']['files'] = $s['files'];
      if ($n && $s['files'] < self::FILES) {
        $context['message'] = t('PDFs checked: @n.', ['@n' => $s['files']]);
        $context['finished'] = 0.5 + 0.49 * $s['files'] / self::FILES;
        return;
      }
    }
    catch (\Throwable $e) {
      $context['results']['error'] = $e instanceof \RuntimeException ? $e->getMessage() : (string) t('Something went wrong.');
      \Drupal::logger('meck_ai_documents')->warning('Check now stopped: @m', ['@m' => $e->getMessage()]);
    }
    $context['finished'] = 1;
  }

  public static function finish(bool $success, array $results, array $operations): void {
    if (!empty($results['error'])) {
      \Drupal::messenger()->addError(t('The check stopped: @why', ['@why' => $results['error']]));
      return;
    }
    \Drupal::messenger()->addStatus(t('Done. Web pages read: @pages. PDFs checked: @files.', ['@pages' => $results['pages'] ?? 0, '@files' => $results['files'] ?? 0]));
  }

}
