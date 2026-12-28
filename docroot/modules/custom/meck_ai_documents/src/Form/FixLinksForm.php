<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_documents\Documents;
use Drupal\meck_ai_documents\LinkFixBatch;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Every wrong DAM link on one screen, fixed and published with one button
 * (Mike, Dec. 28, 2026: there are a lot, so nobody should open each page).
 */
final class FixLinksForm extends FormBase {

  public function __construct(private readonly Documents $documents) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_documents.documents'));
  }

  public function getFormId(): string {
    return 'meck_ai_documents_fix_links';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'meck-documents';
    $form['#attached']['library'][] = 'meck_ai_documents/documents';
    $options = $about = $alone = $pages = [];
    foreach ($this->documents->search(['link' => 'wrong', 'used' => 'yes'], 0, 0) as $row) {
      $used = array_map(static fn($page) => (string) $page->label(), $this->documents->usedOn($row));
      if ($row['fix'] === '') {
        $alone[] = ['#type' => 'link', '#title' => $row['title'], '#url' => Url::fromRoute('meck_ai_documents.document', ['id' => $row['id']])];
        continue;
      }
      $pages += $used;
      $options[$row['id']] = $row['title'];
      $names = implode(', ', array_slice($used, 0, 3));
      $about[$row['id']]['#description'] = count($used) > 3
        ? $this->t('On @names and @n more', ['@names' => $names, '@n' => count($used) - 3])
        : $this->t('On @names', ['@names' => $names]);
    }
    $form['back'] = ['#type' => 'link', '#title' => $this->t('Back to the PDF Check'), '#url' => Url::fromRoute('meck_ai_documents.list')];
    if ($options) {
      $form['intro'] = ['#markup' => '<p>' . $this->t('@pdfs with a wrong DAM link on @pages. Each right link is tested, put on the pages and published. Only the links change.', [
        '@pdfs' => $this->formatPlural(count($options), '1 PDF', '@count PDFs'),
        '@pages' => $this->formatPlural(count($pages), '1 page', '@count pages'),
      ]) . '</p>'];
      $button = [
        '#type' => 'submit',
        '#value' => $this->t('Fix and publish'),
        '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
      ];
      // Also at the top, so a long list needs no scrolling.
      if (count($options) > 10) {
        $form['top'] = $button + ['#name' => 'top'];
      }
      $form['documents'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('PDFs'),
        '#options' => $options,
        '#default_value' => array_keys($options),
        '#required' => TRUE,
      ] + $about;
      $form['drafts'] = ['#markup' => '<p>' . $this->t('If a page also has an unpublished draft, the draft stays a draft and gets the right link too. The earlier version of each page is kept under Revisions.') . '</p>'];
      $form['fix'] = $button;
    }
    else {
      $form['intro'] = ['#markup' => '<p>' . $this->t('There are no wrong links that can be fixed from here.') . '</p>'];
    }
    if ($alone) {
      $form['alone'] = [
        '#type' => 'container',
        'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('A person has to find these')],
        'text' => ['#markup' => '<p>' . $this->t('The right link was not found in the DAM, or two files have the same name.') . '</p>'],
        'list' => ['#theme' => 'item_list', '#items' => $alone],
      ];
    }
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('meck_ai_documents.list', [], ['query' => ['show' => 'wrong']]);
    if (!LinkFixBatch::start(array_map('intval', array_keys(array_filter($form_state->getValue('documents')))))) {
      $this->messenger()->addStatus($this->t('There was nothing left to fix.'));
    }
  }

}
