<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Form;

use Drupal\ai\Exception\AiRateLimitException;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\Url;
use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_ai_documents\Controller\DocumentsController;
use Drupal\meck_ai_documents\DocumentRules;
use Drupal\meck_ai_documents\Documents;
use Drupal\meck_ai_documents\Drafts;
use Drupal\meck_component_base\ApDate;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One PDF: its problems, where it is used, and "Draft a web page" (A16).
 */
final class DocumentForm extends FormBase {

  /**
   * Tries again after a dropped connection, for each part.
   */
  private const RETRIES = 3;

  /**
   * Seconds to wait before the first new try (more before the next ones).
   */
  public static int $pause = 5;

  /**
   * Waits for the AI service's limit for each minute, 20 seconds at a time.
   */
  private const WAITS = 20;

  public function __construct(
    private readonly Documents $documents,
    private readonly Drafts $drafts,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_documents.documents'), $container->get('meck_ai_documents.drafts'));
  }

  public function getFormId(): string {
    return 'meck_ai_document';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $id = ''): array {
    $row = $this->documents->load((int) $id);
    if (!$row) {
      throw new NotFoundHttpException();
    }
    $form_state->set('id', (int) $row['id']);
    $form['#title'] = $row['title'];
    $form['#attributes']['class'][] = 'meck-documents';
    $form['#attached']['library'][] = 'meck_ai_documents/documents';
    $form['#cache'] = ['max-age' => 0];

    $facts = array_filter([
      $row['pages'] ? (string) $this->formatPlural($row['pages'], '1 page', '@count pages') : '',
      $row['bytes'] ? (string) ByteSizeMarkup::create((int) $row['bytes']) : '',
      $row['checked'] ? (string) $this->t('checked @date', ['@date' => ApDate::dateTime((int) $row['checked'])]) : '',
    ]);
    $url = str_starts_with($row['url'], '/') ? Url::fromUri('base:/', ['absolute' => TRUE])->toString() : '';
    $url = $url === '' ? $row['url'] : preg_replace('#^(https?://[^/]+).*#', '$1', $url) . $row['url'];
    $form['file'] = [
      '#type' => 'container',
      'link' => UrlHelper::isValid($url, TRUE) ? Link::fromTextAndUrl($this->t('Open the PDF'), Url::fromUri($url))->toRenderable() : [],
      'facts' => ['#plain_text' => $facts ? ' (' . implode(', ', $facts) . ')' : ''],
    ];
    $form['state'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => DocumentsController::states()[$row['state']] ?? $row['state']];
    if ($row['problems']) {
      $form['problems'] = ['#theme' => 'item_list', '#items' => $row['problems']];
    }
    elseif ($row['state'] === DocumentRules::OK) {
      $form['problems'] = ['#markup' => '<p>' . $this->t('Code found nothing wrong. A person still has to try it with a screen reader before anyone says it is accessible.') . '</p>'];
    }

    $node = $this->documents->webPage($row);
    if ($node) {
      // Ordinances and policies have their own edit form, not Canvas.
      $sections = in_array($node->bundle(), Drafts::SECTIONED, TRUE);
      $form['page'] = [
        '#type' => 'container',
        'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $node->isPublished() ? $this->t('Its web page') : $this->t('Its draft web page')],
        'text' => ['#markup' => '<p>' . ($node->isPublished()
          ? $this->t('The web page is published. Change the links on the pages below so they lead to it.')
          : $this->t('Visitors cannot see the draft. Compare it with the PDF, fix what is wrong, then publish it.')) . '</p>'],
        'changed' => $row['changed'] ? ['#markup' => '<p><strong>' . $this->t('The PDF changed after this page was made. Compare them again.') . '</strong></p>'] : [],
        'notes' => $row['notes'] && !$node->isPublished() ? ['#theme' => 'item_list', '#title' => $this->t('Check these first'), '#items' => $row['notes']] : [],
        'open' => $node->access('update') ? [
          '#type' => 'link',
          '#title' => $node->isPublished() ? ($sections ? $this->t('Edit the web page') : $this->t('Open the web page in Canvas')) : $this->t('Open the draft'),
          '#url' => $sections ? $node->toUrl($node->isPublished() ? 'edit-form' : 'canonical') : Url::fromRoute('canvas.boot.entity', ['entity_type' => 'node', 'entity' => $node->id()]),
          '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
        ] : ($node->access('view') ? $node->toLink()->toRenderable() : ['#plain_text' => $node->label()]),
      ];
    }
    else {
      $why = $this->drafts->refuse($row);
      $form['draft'] = ['#type' => 'container', 'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Make a web page from it')]];
      if ($why === '' && !\Drupal::entityTypeManager()->getAccessControlHandler('node')->createAccess(Drafts::BUNDLE) && !$this->drafts->types()) {
        $why = (string) $this->t('Your account cannot create pages on this site.');
      }
      if ($why !== '') {
        $form['draft']['no'] = ['#markup' => '<p>' . $why . '</p>'];
      }
      else {
        $form['draft']['how'] = ['#markup' => '<p>' . $this->t('AI adds the headings, lists and tables. Code compares every word and number with the PDF. You get an unpublished draft. Nothing is published until a person publishes it.') . '</p>'];
        if ($scans = count($row['facts']['scans'] ?? [])) {
          $form['draft']['scans'] = ['#markup' => '<p><strong>' . $this->formatPlural($scans, 'One page is a scan. AI reads it twice and code compares the readings, but compare every line with the PDF.', '@count pages are scans. AI reads each one twice and code compares the readings, but compare every line with the PDF.') . '</strong></p>'];
        }
        $form['draft']['title_text'] = [
          '#type' => 'textfield',
          '#title' => $this->t('Page title'),
          '#default_value' => mb_substr(($row['facts']['title'] ?? '') ?: $row['title'], 0, 200),
          '#maxlength' => 200,
          '#size' => 40,
          '#required' => TRUE,
        ];
        $types = $this->drafts->types();
        $guess = count($types) > 1 ? $this->drafts->guess($row) : '';
        $form['draft']['type'] = count($types) > 1 ? [
          '#type' => 'radios',
          '#title' => $this->t('Page type'),
          '#options' => $types,
          '#default_value' => isset($types[$guess]) ? $guess : array_key_first($types),
          '#description' => $this->t('Ordinances and policies are split into sections, with a Contents list, a filter and a link to each section. The choice above is a guess from the first page of the PDF. Change it if it is wrong.'),
          '#required' => TRUE,
        ] : ['#type' => 'value', '#value' => (string) array_key_first($types)];
        $form['draft']['make'] = [
          '#type' => 'submit',
          '#value' => $this->t('Draft a web page'),
          '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
        ];
      }
    }

    $links = [];
    foreach ($this->documents->usedOn($row) as $page) {
      $links[] = $page->access('view') ? $page->toLink() : $page->label();
    }
    $form['used'] = [
      '#type' => 'container',
      'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Pages that link to it')],
      'list' => $links ? ['#theme' => 'item_list', '#items' => $links] : ['#markup' => '<p>' . $this->t('No published page was found.') . '</p>'],
    ];
    $form['back'] = ['#type' => 'link', '#title' => $this->t('Back to the PDF check'), '#url' => Url::fromRoute('meck_ai_documents.list')];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = (int) $form_state->get('id');
    $row = $this->documents->load($id);
    if (!$row || $this->documents->webPage($row) || $this->drafts->refuse($row) !== '') {
      return;
    }
    $type = (string) $form_state->getValue('type');
    if (!isset($this->drafts->types()[$type])) {
      return;
    }
    $batch = (new BatchBuilder())
      ->setTitle($this->t('Making a web page from "@title"', ['@title' => $row['title']]))
      ->setInitMessage($this->t('Reading the PDF. This can take a few minutes. Keep this page open.'))
      ->setProgressMessage('')
      ->setErrorMessage($this->t('Something went wrong. Nothing was saved.'))
      ->setFinishCallback([self::class, 'finish'])
      ->addOperation([self::class, 'work'], [$id, trim((string) $form_state->getValue('title_text')), $type]);
    batch_set($batch->toArray());
  }

  /**
   * One AI call for each run: scanned pages, then the parts, then the draft.
   */
  public static function work(int $id, string $title, string $type, array|\ArrayAccess &$context): void {
    @set_time_limit(300);
    $drafts = \Drupal::service('meck_ai_documents.drafts');
    $row = \Drupal::service('meck_ai_documents.documents')->load($id);
    $s = &$context['sandbox'];
    $s += ['todo' => array_map(static fn($p) => $p - 1, $row['facts']['scans'] ?? []), 'scans' => [], 'reading' => [], 'spots' => [], 'text' => NULL, 'done' => [], 'finished' => NULL, 'pictures' => [], 'summary' => NULL, 'failed' => 0, 'waits' => 0];
    // Pages that a stopped run has read already.
    $kept = \Drupal::service('keyvalue.expirable')->get('meck_ai_documents.pages');
    $context['results']['id'] = $id;
    try {
      $s['key'] ??= $id . ':' . md5($drafts->file($row)) . ':';
      if ($s['todo']) {
        $page = $s['todo'][0];
        $s['reading'] = $s['reading'] ? $drafts->scan($row, $page, $s['reading']) : ($kept->get($s['key'] . $page) ?? $drafts->scan($row, $page));
        $s['failed'] = $s['waits'] = 0;
        if (array_key_exists('text', $s['reading'])) {
          $s['scans'][$page] = $s['reading']['text'];
          $kept->setWithExpire($s['key'] . $page, $s['reading'], 86400);
          $s['spots'][$page] = $s['reading']['spots'];
          $s['reading'] = [];
          array_shift($s['todo']);
        }
        $context['message'] = t('Reading page @n.', ['@n' => $page + 1]);
        $context['finished'] = 0.4 * count($s['scans']) / (count($s['scans']) + count($s['todo']));
        return;
      }
      $s['text'] ??= $drafts->text($row, $s['scans']) + ['spots' => $s['spots']];
      $parts = $s['text']['parts'];
      $n = count($s['done']);
      if ($n < count($parts)) {
        $s['done'][] = $drafts->part($parts[$n], $title, $n === 0, $type);
        $s['failed'] = $s['waits'] = 0;
        $context['message'] = t('Part @n of @all is ready.', ['@n' => $n + 1, '@all' => count($parts)]);
        $context['finished'] = 0.4 + 0.55 * ($n + 1) / count($parts);
        return;
      }
      if (!$s['finished']) {
        // After the last try, code alone sets the headings.
        $s['finished'] = $drafts->finish($s['done'], $title, $s['failed'] < self::RETRIES);
        $context['message'] = t('Checking the headings and links.');
        $context['finished'] = 0.97;
        return;
      }
      if ($s['summary'] === NULL && in_array($type, Drafts::SECTIONED, TRUE)) {
        $s['summary'] = $s['failed'] < self::RETRIES ? $drafts->summary($title, $s['finished']['html'], $type) : '';
        $s['failed'] = $s['waits'] = 0;
        $context['message'] = t('The summary is ready.');
        $context['finished'] = 0.97;
        return;
      }
      if (!isset($s['text']['slips']) && in_array($type, Drafts::SECTIONED, TRUE)) {
        // A help for the person, so the draft does not wait for it.
        $s['text']['slips'] = $s['failed'] < self::RETRIES ? $drafts->slips($s['finished']['html'], $type) : [];
        $s['failed'] = $s['waits'] = 0;
        $context['message'] = t('Looking for mistakes in the PDF itself.');
        $context['finished'] = 0.97;
        return;
      }
      foreach ($s['text']['pictures'] as $number => $info) {
        if (!array_key_exists($number, $s['pictures'])) {
          $s['pictures'][$number] = $drafts->picture($row, $number, $info, $s['finished']['html'], $s['pictures']);
          $s['failed'] = $s['waits'] = 0;
          $context['message'] = t('Picture @n of @all is ready.', ['@n' => count($s['pictures']), '@all' => count($s['text']['pictures'])]);
          $context['finished'] = 0.97;
          return;
        }
      }
      $read = array_keys(array_filter($s['scans'], static fn($t) => trim((string) $t) !== ''));
      $context['results']['nid'] = $drafts->save($row, $title, $s['text'], $s['done'], array_map(static fn($p) => $p + 1, $read), $s['finished'], $s['pictures'], $type, (string) $s['summary'])->id();
      // The next draft reads the pages again.
      $kept->deleteMultiple(array_map(static fn($p) => $s['key'] . $p, array_keys($s['scans'])));
    }
    catch (\Throwable $e) {
      // The AI service can drop a connection. Try that part again, and keep
      // the parts that are ready.
      $asking = $s['todo'] || ($s['text'] && (!$s['finished'] || ($s['summary'] === NULL && in_array($type, Drafts::SECTIONED, TRUE)) || (!isset($s['text']['slips']) && in_array($type, Drafts::SECTIONED, TRUE)) || count($s['pictures']) < count($s['text']['pictures'])));
      if ($asking && ($e instanceof AiRateLimitException || str_contains(strtolower($e->getMessage()), 'rate limit')) && ++$s['waits'] <= self::WAITS) {
        sleep(4 * self::$pause);
        $context['message'] = t('The AI service is busy. Waiting to go on. Nothing is lost.');
        $context['finished'] = $s['todo'] ? 0.4 * count($s['scans']) / (count($s['scans']) + count($s['todo'])) : 0.4 + 0.55 * count($s['done']) / max(1, count($s['text']['parts'] ?? []));
        return;
      }
      if ($asking && !$e instanceof GateDeniedException && ++$s['failed'] <= self::RETRIES) {
        \Drupal::logger('meck_ai_documents')->notice('A16 tries a part again: @m', ['@m' => $e->getMessage()]);
        sleep(self::$pause * $s['failed']);
        $context['message'] = t('The AI service did not answer. Trying again.');
        $context['finished'] = 0.4;
        return;
      }
      $context['results']['error'] = $e instanceof GateDeniedException
        ? (string) t('The document agent cannot run now: @why. A web administrator can change this in the County AI Center.', ['@why' => rtrim($e->getMessage(), '.')])
        : (string) t('No draft was made. @why', ['@why' => preg_replace('/\bsk-[\w-]{8,}/', '[key]', $e->getMessage())]);
      \Drupal::logger('meck_ai_documents')->warning('A16: @type: @m', ['@type' => get_class($e), '@m' => $context['results']['error']]);
    }
    $context['finished'] = 1;
  }

  /**
   * Back to the document, with the result.
   */
  public static function finish(bool $success, array $results, array $operations): ?RedirectResponse {
    if (!empty($results['error'])) {
      \Drupal::messenger()->addError($results['error']);
    }
    elseif (!empty($results['nid'])) {
      \Drupal::messenger()->addStatus(t('The draft is ready. Compare it with the PDF before you publish it.'));
    }
    return isset($results['id']) ? new RedirectResponse(Url::fromRoute('meck_ai_documents.document', ['id' => $results['id']])->toString()) : NULL;
  }

}
