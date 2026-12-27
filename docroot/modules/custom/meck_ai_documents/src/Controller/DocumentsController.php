<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Url;
use Drupal\meck_ai_documents\DocumentRules;
use Drupal\meck_ai_documents\Documents;
use Drupal\meck_ai_documents\Form\CheckNowForm;
use Drupal\meck_component_base\ApDate;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Content > PDF check (A16).
 */
final class DocumentsController extends ControllerBase {

  private const SIZE = 25;

  public function __construct(
    private readonly Documents $documents,
    private readonly PagerManagerInterface $pager,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_documents.documents'), $container->get('pager.manager'));
  }

  /**
   * State => its name.
   */
  public static function states(): array {
    return [
      DocumentRules::BLOCKED => t('Screen readers can’t use it'),
      DocumentRules::TROUBLE => t('Hard to use'),
      Documents::UNKNOWN => t('Could not be checked'),
      DocumentRules::OK => t('No problems found'),
      Documents::NEW => t('Waiting to be checked'),
    ];
  }

  public function list(Request $request): array {
    $states = self::states();
    $state = (string) $request->query->get('state', DocumentRules::BLOCKED);
    $state = isset($states[$state]) ? $state : DocumentRules::BLOCKED;
    $all = $request->query->get('all') === '1';
    $counts = $this->documents->counts(!$all);
    $build = ['#type' => 'container', '#attributes' => ['class' => ['meck-documents']], '#attached' => ['library' => ['meck_ai_documents/documents']], '#cache' => ['max-age' => 0]];
    $build['intro'] = ['#markup' => '<p>' . $this->t('PDFs on this site, those on the most pages first. Code looks for what keeps a screen reader from using them. "No problems found" is not proof that a PDF is accessible. That takes a person.') . '</p>'];
    $config = $this->config('meck_ai_core.settings');
    if ($config->get('stop_all') || empty(($config->get('enabled') ?? [])[Documents::AGENT])) {
      $build['off'] = ['#markup' => '<p><strong>' . $this->t('The document agent (A16) is off, so nothing is being checked.') . '</strong></p>'];
    }
    else {
      $found = (int) $this->state()->get('meck_ai_documents.found', 0);
      $unread = $this->documents->unread();
      $text = [$found ? $this->t('Last look for PDFs: @date.', ['@date' => ApDate::dateTime($found)]) : $this->t('This site has not been checked yet.')];
      if ($found && !array_sum($this->documents->counts())) {
        $text[] = $unread ? $this->t('No PDFs have been found so far.') : $this->t('No PDFs were found in the files, the document media or the links on published pages.');
      }
      if ($unread) {
        $text[] = $this->formatPlural($unread, '1 page has not been read for PDFs yet. More are read each hour.', '@count pages have not been read for PDFs yet. More are read each hour.');
      }
      $build['status'] = ['#plain_text' => implode(' ', $text), '#prefix' => '<p>', '#suffix' => '</p>'];
      $build['check'] = $this->formBuilder()->getForm(CheckNowForm::class);
    }
    $items = [];
    foreach ($states as $id => $label) {
      if ($id === Documents::NEW && empty($counts[$id]) && $state !== $id) {
        continue;
      }
      $items[] = [
        '#type' => 'link',
        '#title' => $this->t('@state: @n', ['@state' => $label, '@n' => number_format($counts[$id] ?? 0)]),
        '#url' => Url::fromRoute('meck_ai_documents.list', [], ['query' => ['state' => $id] + ($all ? ['all' => 1] : [])]),
        '#attributes' => $id === $state ? ['aria-current' => 'page'] : [],
      ];
    }
    $build['states'] = ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['meck-documents__states']]];
    $build['all'] = [
      '#type' => 'link',
      '#title' => $all ? $this->t('Show only PDFs that a page links to') : $this->t('Also show PDFs that no page links to'),
      '#url' => Url::fromRoute('meck_ai_documents.list', [], ['query' => ['state' => $state] + ($all ? [] : ['all' => 1])]),
    ];
    $total = $counts[$state] ?? 0;
    $page = $this->pager->createPager($total, self::SIZE)->getCurrentPage();
    $build['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $states[$state]];
    if (!$total) {
      $other = $all ? 0 : ($this->documents->counts()[$state] ?? 0);
      $build['none'] = ['#markup' => '<p>' . ($other
        ? $this->formatPlural($other, 'None that a page links to. There is 1 that no page links to. Use the link above to see it.', 'None that a page links to. There are @count that no page links to. Use the link above to see them.')
        : $this->t('There are none.')) . '</p>'];
    }
    foreach ($this->documents->rows($state, !$all, $page, self::SIZE) as $row) {
      $node = $this->documents->webPage($row);
      $facts = array_filter([
        $row['pages'] ? $this->formatPlural($row['pages'], '1 page', '@count pages') : '',
        $row['uses'] ? $this->formatPlural($row['uses'], 'linked from 1 web page', 'linked from @count web pages') : $this->t('no page links to it'),
        $node && $row['changed'] ? $this->t('the PDF changed after its web page was made') : '',
        $node ? ($node->isPublished() ? $this->t('has a web page') : $this->t('has a draft web page')) : '',
      ], static fn($f) => (string) $f !== '');
      $more = count($row['problems']) - 3;
      $build['list'][$row['id']] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['meck-documents__item']],
        'title' => ['#type' => 'html_tag', '#tag' => 'h3', 'link' => ['#type' => 'link', '#title' => $row['title'], '#url' => Url::fromRoute('meck_ai_documents.document', ['id' => $row['id']])]],
        'facts' => ['#plain_text' => implode(', ', $facts), '#prefix' => '<p>', '#suffix' => '</p>'],
        'problems' => $row['problems'] ? ['#theme' => 'item_list', '#items' => [...array_slice($row['problems'], 0, 3), ...($more > 0 ? [$this->formatPlural($more, 'And 1 more.', 'And @count more.')] : [])]] : [],
      ];
    }
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

}
