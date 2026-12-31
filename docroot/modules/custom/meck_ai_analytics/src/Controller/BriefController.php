<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\meck_ai_analytics\Brief;
use Drupal\meck_component_base\ApDate;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The monthly brief page (A11).
 */
final class BriefController extends ControllerBase {

  public function __construct(
    private readonly Brief $brief,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_analytics.brief'));
  }

  /**
   * One month's brief (the newest by default).
   */
  public function page(string $month = ''): array {
    $months = $this->brief->months();
    $build = ['#type' => 'container', '#attributes' => ['class' => ['meck-brief']], '#attached' => ['library' => ['meck_ai_analytics/brief']], '#cache' => ['max-age' => 0]];
    $build['intro'] = ['#markup' => '<p>' . $this->t('Where visitors most often got stuck last month, up to three pages for each department. Totals only, never individuals. Code counts. AI groups the comments and words the advice, so check it before you act.') . '</p>'];
    if ($this->currentUser()->hasPermission('administer meck ai')) {
      $build['actions'] = [
        '#type' => 'container',
        'make' => ['#type' => 'link', '#title' => $this->t('Make last month’s brief now'), '#url' => Url::fromRoute('meck_ai_analytics.make'), '#attributes' => ['data-meck-ai' => '', 'class' => ['button', 'button--small']]],
        'tasks' => ['#type' => 'link', '#title' => $this->t('Tasks to measure'), '#url' => Url::fromRoute('meck_ai_analytics.tasks'), '#attributes' => ['class' => ['button', 'button--small']]],
      ];
    }
    if (!$months) {
      $build['none'] = ['#markup' => '<p>' . $this->t('There is no brief yet. When A11 is on, last month’s brief is made on the 3rd of each month.') . '</p>'];
      return $build;
    }
    $b = $this->brief->load($month !== '' ? $month : $months[0]);
    if (!$b) {
      throw new NotFoundHttpException();
    }
    $name = static fn(string $m): string => ApDate::monthYear("$m-01");
    $build['#title'] = $this->t('Analytics brief: @month', ['@month' => $name($b['month'])]);

    $notes = [];
    if ($b['google'] !== '') {
      $notes[] = $this->t('Google Analytics could not be read, so this brief has only page feedback and broken links. @why', ['@why' => $b['google']]);
    }
    if (!$b['ai']) {
      $notes[] = $this->t('AI did not take part (A11 has no AI service or budget), so comments are not grouped.');
    }
    if ($notes) {
      $build['notes'] = ['#theme' => 'item_list', '#items' => $notes];
    }
    if (!empty($b['people']['month'])) {
      $build['people'] = ['#markup' => '<p>' . $this->t('Page visits, counting each person once for each page: @now. The month before: @before. A year earlier: @year.', [
        '@now' => number_format($b['people']['month']), '@before' => number_format($b['people']['before']), '@year' => $b['people']['year'] ? number_format($b['people']['year']) : $this->t('no record'),
      ]) . '</p>'];
    }

    if ($b['tasks']) {
      $rows = [];
      foreach ($b['tasks'] as $t) {
        $rate = static fn(string $when): string => $t['starts'][$when] > 0 ? round(100 * min(1, $t['finishes'][$when] / $t['starts'][$when])) . '%' : '–';
        $rows[] = [$t['label'], number_format($t['starts']['month']), number_format($t['finishes']['month']), $rate('month'), $rate('before'), $rate('mobile'), $rate('desktop')];
      }
      $build['tasks'] = [
        'title' => ['#markup' => '<h2>' . $this->t('Tasks') . '</h2>'],
        'table' => [
          '#prefix' => '<div class="meck-brief__scroll">',
          '#suffix' => '</div>',
          '#type' => 'table',
          '#header' => [$this->t('Task'), $this->t('Started'), $this->t('Clicked through'), $this->t('Rate'), $this->t('Month before'), $this->t('Phones'), $this->t('Computers')],
          '#rows' => $rows,
        ],
        'note' => ['#markup' => '<p>' . $this->t('"Clicked through" means people clicked the finish link. What they did on an outside website, such as a payment page, cannot be seen.') . '</p>'],
      ];
    }

    $build['stuck'] = ['#markup' => '<h2>' . $this->t('Where people got stuck') . '</h2>'];
    if (!$b['departments']) {
      $build['clear'] = ['#markup' => '<p>' . $this->t('No page showed two or more signs of trouble.') . '</p>'];
    }
    foreach ($b['departments'] as $department => $pages) {
      $build['d'][$department]['title'] = ['#markup' => '<h3>' . htmlspecialchars((string) $department) . '</h3>'];
      foreach ($pages as $i => $p) {
        $url = $p['nid'] ? Url::fromRoute('entity.node.canonical', ['node' => $p['nid']]) : Url::fromUri(str_starts_with($p['path'], '/') ? 'https://' . ($b['host'] ?: 'www.mecknc.gov') . $p['path'] : $p['path']);
        $items = array_map(fn($t) => $this->formatPlural($t['count'], '@theme (1 comment)', '@theme (@count comments)', ['@theme' => $t['theme']]), $p['themes']);
        $dl = [
          '#type' => 'inline_template',
          '#template' => '<dl><dt>{{ l1 }}</dt><dd>{{ facts }}</dd>{% if said %}<dt>{{ l2 }}</dt><dd>{{ said }}</dd>{% endif %}{% if reason %}<dt>{{ l3 }}</dt><dd>{{ reason }}</dd>{% endif %}<dt>{{ l4 }}</dt><dd>{{ try }}</dd>{% if tell %}<dt>{{ l5 }}</dt><dd>{{ tell }}</dd>{% endif %}</dl>',
          '#context' => [
            'l1' => $this->t('What happened'), 'l2' => $this->t('What residents said'), 'l3' => $this->t('Likely reason'), 'l4' => $this->t('Try this'), 'l5' => $this->t('How to tell it worked'),
            'facts' => ['#theme' => 'item_list', '#items' => $p['facts']],
            'said' => $items ? ['#theme' => 'item_list', '#items' => $items] : ($p['comments'] ? $this->formatPlural($p['comments'], '1 comment. Read it on the page’s Page feedback tab.', '@count comments. Read them on the page’s Page feedback tab.') : ''),
            'reason' => $p['reason'], 'try' => $p['try'], 'tell' => $p['tell'],
          ],
        ];
        $build['d'][$department][$i] = [
          '#type' => 'container',
          '#attributes' => ['class' => ['meck-brief__page']],
          'title' => ['#type' => 'html_tag', '#tag' => 'h4', 'link' => ['#type' => 'link', '#title' => $p['title'], '#url' => $url]],
          'dl' => $dl,
        ];
      }
    }

    if ($b['said']) {
      $build['said'] = [
        'title' => ['#markup' => '<h2>' . $this->t('What residents said across the site') . '</h2>'],
        'list' => ['#theme' => 'item_list', '#items' => array_map(fn($t) => $this->formatPlural($t['count'], '@theme (1 comment)', '@theme (@count comments)', ['@theme' => $t['theme']]), $b['said'])],
        'note' => ['#markup' => '<p>' . $this->t('From @count comments. Personal information was removed before they were saved.', ['@count' => number_format($b['comments'])]) . '</p>'],
      ];
    }
    if ($b['changed']) {
      $build['changed'] = [
        'title' => ['#markup' => '<h2>' . $this->t('What changed since the last brief') . '</h2>'],
        'list' => ['#theme' => 'item_list', '#items' => $b['changed']],
      ];
    }
    $build['made'] = ['#markup' => '<p>' . $this->t('Made @when.', ['@when' => ApDate::dateTime((int) $b['made'])]) . '</p>'];
    if (count($months) > 1) {
      $build['older'] = [
        'title' => ['#markup' => '<h2>' . $this->t('Other months') . '</h2>'],
        'list' => ['#theme' => 'item_list', '#items' => array_map(static fn($m) => Link::fromTextAndUrl($name($m), Url::fromRoute('meck_ai_analytics.brief', ['month' => $m])), array_values(array_diff($months, [$b['month']])))],
      ];
    }
    return $build;
  }

  /**
   * Makes last month's brief again.
   */
  public function make(): RedirectResponse {
    try {
      $this->brief->make();
      $this->messenger()->addStatus($this->t('The brief is ready.'));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addWarning($this->t('The brief was not made: @why.', ['@why' => rtrim($e->getMessage(), '.')]));
    }
    return $this->redirect('meck_ai_analytics.brief');
  }

}
