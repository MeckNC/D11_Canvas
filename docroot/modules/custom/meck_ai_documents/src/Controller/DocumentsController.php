<?php

declare(strict_types=1);

namespace Drupal\meck_ai_documents\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_ai_documents\Dam;
use Drupal\meck_ai_documents\DocumentRules;
use Drupal\meck_ai_documents\Documents;
use Drupal\meck_ai_documents\Drafts;
use Drupal\meck_ai_documents\Form\CheckNowForm;
use Drupal\meck_ai_documents\Form\FilterForm;
use Drupal\meck_component_base\ApDate;
use Drupal\responsive_table_builder\TableData;
use Drupal\responsive_table_builder\TableRenderer;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * PDF Check: every PDF on the site with its grade (A16).
 */
final class DocumentsController extends ControllerBase {

  /**
   * Rows on one page. The County table takes 30 with its header.
   */
  private const SIZE = 25;

  public function __construct(
    private readonly Documents $documents,
    private readonly Drafts $drafts,
    private readonly PagerManagerInterface $pager,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_documents.documents'), $container->get('meck_ai_documents.drafts'), $container->get('pager.manager'));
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

  /**
   * Grade => what it means.
   */
  public static function grades(): array {
    return [
      'A' => t('No problems found'),
      'B' => t('One small problem'),
      'C' => t('Several small problems'),
      'D' => t('Some people miss part of it'),
      'F' => t('Screen readers can’t use it'),
    ];
  }

  /**
   * What the grade of one document says.
   */
  public static function meaning(array $row): TranslatableMarkup|string {
    return self::grades()[$row['grade']] ?? self::states()[$row['state']] ?? $row['state'];
  }

  /**
   * What is wrong with a DAM link, or ''.
   */
  public static function link(array $row): TranslatableMarkup|string {
    return match ($row['link']) {
      Dam::VIEWER => t('Wrong DAM link: it opens a viewer page, not the PDF.'),
      Dam::COPY => t('Wrong DAM link: it opens a copy that the DAM made without accessibility tags.'),
      default => '',
    };
  }

  /**
   * "Reviewed by NAME, Oct. 6, 2026", or ''.
   */
  public static function review(array $row): TranslatableMarkup|string {
    if (!$row['reviewed']) {
      return '';
    }
    $name = \Drupal::entityTypeManager()->getStorage('user')->load($row['reviewer'])?->getDisplayName() ?? t('a former user');
    return t('Reviewed by @name, @date', ['@name' => $name, '@date' => ApDate::date((int) $row['reviewed'])]);
  }

  public function list(Request $request): array {
    $query = $request->query->all();
    $filter = [
      'show' => is_string($query['show'] ?? NULL) ? $query['show'] : '',
      'text' => is_string($query['text'] ?? NULL) ? mb_substr(trim($query['text']), 0, 100) : '',
      'used' => in_array($query['used'] ?? '', ['yes', 'no'], TRUE) ? $query['used'] : '',
    ];
    $views = ['' => $this->t('All')];
    foreach (array_reverse(DocumentRules::GRADES) as $grade) {
      $views[$grade] = $this->t('Grade @grade', ['@grade' => $grade]);
    }
    $views += ['none' => $this->t('No grade'), 'wrong' => $this->t('Wrong DAM link')];
    $show = $filter['show'] = isset($views[$filter['show']]) ? $filter['show'] : '';
    $more = array_filter(['text' => $filter['text'], 'used' => $filter['used']], static fn($v) => $v !== '');

    $n = $this->documents->grades($more);
    $counts = ['none' => $n[''] ?? 0, 'wrong' => $n['wrong']];
    unset($n[''], $n['wrong']);
    $counts += $n + ['' => array_sum($n) + $counts['none']];

    $build = ['#type' => 'container', '#attributes' => ['class' => ['meck-documents', 'meck-documents--list']], '#attached' => ['library' => ['meck_ai_documents/documents']], '#cache' => ['max-age' => 0]];
    $build['intro'] = ['#markup' => '<p>' . $this->t('Every PDF on this site, the worst grades first. The grades come from automatic checks for WCAG 2.2 AA. Even an A is not proof that a PDF meets it. That takes a person.') . '</p>'];
    $legend = [];
    foreach (self::grades() as $grade => $text) {
      $legend[] = ['#markup' => '<strong>' . $grade . ':</strong> ' . $text . '. ' . match ($grade) {
        'A' => $this->t('A person still has to try it with a screen reader.'),
        'B', 'C' => $this->t('For example, it has no real title, language, headings or bookmarks.'),
        'D' => $this->t('A picture has no alt text, a table has no header cells or a form field has no label.'),
        'F' => $this->t('It is a scan, has no tags or has text that cannot be read out.'),
      }];
    }
    $build['legend'] = ['#type' => 'details', '#title' => $this->t('What the grades mean'), 'list' => ['#theme' => 'item_list', '#items' => $legend]];
    $build['dam'] = ['#markup' => '<p>' . $this->t('To add or replace a PDF, use the DAM.') . '</p>'];

    $config = $this->config('meck_ai_core.settings');
    if (\Drupal::service('meck_ai_core.gate')->stopped() && !empty(($config->get('enabled') ?? [])[Documents::AGENT])) {
      $build['off'] = ['#markup' => '<p><strong>' . $this->t('AI is turned off on this site, so no PDFs are being checked.') . '</strong></p>'];
      $build['check'] = $this->formBuilder()->getForm(CheckNowForm::class);
    }
    elseif (empty(($config->get('enabled') ?? [])[Documents::AGENT])) {
      $build['off'] = ['#markup' => '<p><strong>' . $this->t('The document agent (A16) is off, so nothing is being checked.') . '</strong></p>'];
    }
    else {
      $found = (int) $this->state()->get('meck_ai_documents.found', 0);
      $unread = $this->documents->unread();
      $text = [$found ? $this->t('Last look for PDFs: @date.', ['@date' => ApDate::dateTime($found)]) : $this->t('This site has not been checked yet.')];
      if ($unread) {
        $text[] = $this->formatPlural($unread, '1 page has not been read for PDFs yet. More are read each hour.', '@count pages have not been read for PDFs yet. More are read each hour.');
      }
      $build['status'] = ['#plain_text' => implode(' ', $text), '#prefix' => '<p>', '#suffix' => '</p>'];
      $build['check'] = $this->formBuilder()->getForm(CheckNowForm::class);
    }

    $items = [];
    foreach ($views as $id => $label) {
      $items[] = [
        '#type' => 'link',
        '#title' => $this->t('@view: @n', ['@view' => $label, '@n' => number_format($counts[$id] ?? 0)]),
        '#url' => Url::fromRoute('meck_ai_documents.list', [], ['query' => ($id === '' ? [] : ['show' => $id]) + $more]),
        '#attributes' => (string) $id === $show ? ['aria-current' => 'page'] : [],
      ];
    }
    $build['views'] = ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['meck-documents__states']]];
    if ($n_wrong = $this->documents->grades(['used' => 'yes'])['wrong']) {
      $build['fix'] = [
        '#type' => 'link',
        '#title' => $this->formatPlural($n_wrong, 'Fix 1 wrong link', 'Fix all @count wrong links'),
        '#url' => Url::fromRoute('meck_ai_documents.fix_links'),
        '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
      ];
    }
    $build['filter'] = $this->formBuilder()->getForm(FilterForm::class, $filter);

    $total = $counts[$show] ?? 0;
    $page = $this->pager->createPager($total, self::SIZE)->getCurrentPage();
    $build['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $show === '' ? $this->t('All PDFs') : (self::grades()[$show] ?? NULL ? $this->t('Grade @grade: @text', ['@grade' => $show, '@text' => self::grades()[$show]]) : $views[$show])];
    if ($show === 'wrong' && $total) {
      $build['wrong'] = ['#markup' => '<p>' . $this->t('These links were copied from the DAM with the wrong share method. The button above fixes them all, without opening the pages.') . '</p>'];
    }
    if (!$total) {
      $build['none'] = ['#markup' => '<p>' . ($more || $show !== '' ? $this->t('There are none.') : $this->t('No PDFs have been found so far.')) . '</p>'];
      return $build;
    }
    $grade = $show === 'wrong' ? '' : $show;
    $build['table'] = $this->table($this->documents->search(['grade' => $grade, 'link' => $show === 'wrong' ? 'wrong' : ''] + $more, $page, self::SIZE, TRUE), (string) $build['title']['#value']);
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

  /**
   * The County responsive table: rows become cards on a phone.
   */
  private function table(array $rows, string $caption): array {
    $make = (bool) $this->drafts->types();
    $cells = [];
    foreach ($rows as $row) {
      $url = Url::fromRoute('meck_ai_documents.document', ['id' => $row['id']]);
      $facts = array_filter([
        $row['pages'] ? (string) $this->formatPlural($row['pages'], '1 page', '@count pages') : '',
        $row['bytes'] ? (string) ByteSizeMarkup::create((int) $row['bytes']) : '',
        Dam::is($row['url']) ? (string) $this->t('DAM') : '',
      ]);
      $extra = count($row['problems']) - 3;
      $problems = [...array_filter([self::link($row)], static fn($t) => (string) $t !== ''), ...array_slice($row['problems'], 0, 3), ...($extra > 0 ? [$this->formatPlural($extra, 'And 1 more.', 'And @count more.')] : [])];
      $review = self::review($row);
      $cells[] = [
        [
          'link' => ['#type' => 'link', '#title' => $row['title'], '#url' => $url],
          'facts' => $facts ? ['#type' => 'html_tag', '#tag' => 'div', '#attributes' => ['class' => ['meck-documents__small']], 'text' => ['#plain_text' => implode(', ', $facts)]] : [],
        ],
        [
          'badge' => self::badge($row),
          'review' => (string) $review !== '' ? ['#type' => 'html_tag', '#tag' => 'div', '#attributes' => ['class' => ['meck-documents__small']], 'text' => ['#plain_text' => $review]] : [],
        ],
        $problems ? ['#theme' => 'item_list', '#items' => $problems] : ['#plain_text' => $row['state'] === DocumentRules::OK ? $this->t('None found') : self::meaning($row)],
        ['#plain_text' => $row['uses'] ? $this->formatPlural($row['uses'], '1 web page', '@count web pages') : $this->t('No page links to it')],
        $this->action($row, $url, $make),
      ];
    }
    $head = [$this->t('PDF'), $this->t('Grade'), $this->t('Problems'), $this->t('Used on'), $this->t('Web page version')];
    $data = ['caption' => $caption, 'caption_display' => 'hidden', 'header_row' => TRUE, 'header_col' => TRUE, 'mobile_mode' => 'stack', 'breakpoint' => 1024] + TableData::defaults();
    $data['rows'] = [array_map(static fn($t) => ['text' => Html::escape((string) $t)], $head)];
    foreach ($rows as $row) {
      $data['rows'][] = array_fill(0, count($head), ['text' => 'x', 'valign' => 'top']);
    }
    $build = TableRenderer::build($data, 'meck_ai_documents');
    // The builder's own cells take only a few tags. These have buttons.
    foreach ($cells as $r => $row) {
      foreach ($row as $c => $cell) {
        $build['#props']['body_rows'][$r]['cells'][$c]['content'] = $cell;
      }
    }
    return $build;
  }

  /**
   * The letter and what it means, so the color is never the only sign.
   */
  public static function badge(array $row): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['meck-documents__grade']],
      'letter' => $row['grade'] === '' ? [] : ['#type' => 'html_tag', '#tag' => 'strong', '#value' => $row['grade'], '#attributes' => ['class' => ['meck-documents__letter', 'meck-documents__letter--' . strtolower($row['grade'])]]],
      'text' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => self::meaning($row)],
    ];
  }

  private function action(array $row, Url $url, bool $make): array {
    $hidden = static fn($t) => ['#type' => 'html_tag', '#tag' => 'span', '#value' => ': ' . Html::escape($t), '#attributes' => ['class' => ['visually-hidden']]];
    $node = $this->documents->webPage($row);
    if ($node) {
      $text = $node->isPublished() ? $this->t('Published') : $this->t('Draft');
      return [
        'link' => $node->access('view') ? ['#type' => 'link', '#title' => ['text' => ['#plain_text' => $node->isPublished() ? $this->t('Open the web page') : $this->t('Open the draft')], 'name' => $hidden($row['title'])], '#url' => $node->toUrl()] : ['#plain_text' => $text],
        'note' => $row['changed'] ? ['#type' => 'html_tag', '#tag' => 'div', '#attributes' => ['class' => ['meck-documents__small']], '#value' => $this->t('The PDF changed after it was made.')] : [],
      ];
    }
    $why = $this->drafts->refuse($row);
    if ($why !== '') {
      return ['#plain_text' => $why];
    }
    return $make ? [
      '#type' => 'link',
      '#title' => ['text' => ['#plain_text' => $this->t('Convert to HTML')], 'name' => $hidden($row['title'])],
      '#url' => (clone $url)->setOption('fragment', 'convert'),
      '#attributes' => ['data-meck-ai' => '', 'class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
    ] : ['#plain_text' => $this->t('None')];
  }

}
