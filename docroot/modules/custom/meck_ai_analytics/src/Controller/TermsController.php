<?php

declare(strict_types=1);

namespace Drupal\meck_ai_analytics\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\meck_ai_analytics\Brief;
use Drupal\meck_ai_analytics\Terms;
use Drupal\meck_component_base\ApDate;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What people search for, by month (A09).
 */
final class TermsController extends ControllerBase {

  public function __construct(
    private readonly Terms $terms,
    private readonly Brief $brief,
  ) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_ai_analytics.terms'), $container->get('meck_ai_analytics.brief'));
  }

  /**
   * One month (the newest by default).
   */
  public function page(string $month = ''): array {
    $months = $this->terms->months();
    $build = ['#type' => 'container', '#attributes' => ['class' => ['meck-brief']], '#attached' => ['library' => ['meck_ai_analytics/brief']], '#cache' => ['max-age' => 0]];
    $build['intro'] = ['#markup' => '<p>' . $this->t('What people typed in the search box of the live site. Totals only: a search is listed when it was made @n times or more, and never with personal information.', ['@n' => Terms::MIN]) . '</p>'];
    if ($this->currentUser()->hasPermission('administer meck ai')) {
      $build['make'] = ['#type' => 'link', '#title' => $this->t('Make last month’s list now'), '#url' => Url::fromRoute('meck_ai_analytics.terms_make'), '#attributes' => ['data-meck-ai' => '', 'class' => ['button', 'button--small']]];
    }
    if (!$months) {
      $build['none'] = ['#markup' => '<p>' . $this->t('There is no list yet. When A09 is on, last month’s list is made on the 3rd of each month.') . '</p>'];
      return $build;
    }
    $data = $this->terms->load($month !== '' ? $month : $months[0]);
    if (!$data) {
      throw new NotFoundHttpException();
    }
    $name = static fn(string $m): string => ApDate::monthYear("$m-01");
    $build['#title'] = $this->t('What people search for: @month', ['@month' => $name($data['month'])]);
    $build['count'] = ['#markup' => '<p>' . $this->t('@n searches for @d different things on @host.', ['@n' => number_format($data['searches']), '@d' => number_format($data['different']), '@host' => $data['host']]) . '</p>'];

    $nothing = array_filter($data['terms'], static fn($t) => ($t['found'] ?? NULL) === 0);
    $build['nothing'] = ['title' => ['#markup' => '<h2>' . $this->t('Searches that find nothing') . '</h2>']];
    if (!$data['checked']) {
      $build['nothing']['text'] = ['#markup' => '<p>' . $this->t('Not checked. Save the Auto-Suggest API address and the Read Only token of the production search on Keys and settings, then make the list again.') . '</p>'];
    }
    elseif (!$nothing) {
      $build['nothing']['text'] = ['#markup' => '<p>' . $this->t('Every search in this list finds something.') . '</p>'];
    }
    else {
      $rows = [];
      foreach ($nothing as $term => $t) {
        $rows[] = [(string) $term, number_format($t['month']), isset($t['other'])
          ? $this->formatPlural($t['other']['found'], '"@words" finds 1 result. Add the two as synonyms in SearchStax, or use the visitor’s word on that page.', '"@words" finds @count results. Add the two as synonyms in SearchStax, or use the visitor’s word on the page they need.', ['@words' => $t['other']['words']])
          : $this->t('Check whether the county has this. If so, add a page, or the word to a page.')];
      }
      $build['nothing']['table'] = $this->table([$this->t('Search'), $this->t('Times'), $this->t('Try this')], $rows);
    }

    $rising = array_filter($data['terms'], static fn($t) => $t['rising']);
    if ($rising) {
      $build['rising'] = [
        'title' => ['#markup' => '<h2>' . $this->t('Searched much more than the month before') . '</h2>'],
        'table' => $this->table([$this->t('Search'), $name($data['month']), $this->t('Month before')], array_map(static fn($term, $t) => [(string) $term, number_format($t['month']), number_format($t['before'])], array_keys($rising), $rising)),
      ];
    }
    if ($data['topics']) {
      $build['topics'] = [
        'title' => ['#markup' => '<h2>' . $this->t('Topics') . '</h2>'],
        'note' => ['#markup' => '<p>' . $this->t('AI put searches that ask for the same thing together. Code added up the counts.') . '</p>'],
        'table' => $this->table([$this->t('Topic'), $this->t('Times'), $this->t('Searches')], array_map(static fn($t) => [$t['topic'], number_format($t['month']), implode(', ', $t['terms'])], $data['topics'])),
      ];
    }
    $header = [$this->t('Search'), $this->t('Times'), $this->t('Month before')];
    if ($data['checked']) {
      $header[] = $this->t('Results');
    }
    $rows = [];
    foreach ($data['terms'] as $term => $t) {
      $row = [(string) $term, number_format($t['month']), number_format($t['before'])];
      if ($data['checked']) {
        $row[] = isset($t['found']) ? number_format($t['found']) : '–';
      }
      $rows[] = $row;
    }
    $build['all'] = ['title' => ['#markup' => '<h2>' . $this->t('Most common searches') . '</h2>'], 'table' => $this->table($header, $rows)];
    $build['made'] = ['#markup' => '<p>' . $this->t('Made @when. Counts are from Google Analytics. Results are what site search finds on all County sites today.', ['@when' => ApDate::dateTime((int) $data['made'])]) . '</p>'];
    if (count($months) > 1) {
      $build['older'] = [
        'title' => ['#markup' => '<h2>' . $this->t('Other months') . '</h2>'],
        'list' => ['#theme' => 'item_list', '#items' => array_map(static fn($m) => Link::fromTextAndUrl($name($m), Url::fromRoute('meck_ai_analytics.terms', ['month' => $m])), array_values(array_diff($months, [$data['month']])))],
      ];
    }
    return $build;
  }

  private function table(array $header, array $rows): array {
    return ['#prefix' => '<div class="meck-brief__scroll">', '#suffix' => '</div>', '#type' => 'table', '#header' => $header, '#rows' => $rows, '#empty' => $this->t('None.')];
  }

  /**
   * Makes last month's list again.
   */
  public function make(): RedirectResponse {
    try {
      $this->terms->make($this->brief->lastMonth());
      $this->messenger()->addStatus($this->t('The list is ready.'));
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addWarning($this->t('The list was not made: @why.', ['@why' => rtrim($e->getMessage(), '.')]));
    }
    return $this->redirect('meck_ai_analytics.terms');
  }

}
