<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\Form\ContentReviewFilterForm;
use Drupal\meck_canvas\Form\ContentTeamForm;
use Drupal\meck_canvas\Upkeep;
use Drupal\meck_component_base\ApDate;
use Symfony\Component\HttpFoundation\Request;

/**
 * Content review: pages that need attention (0.30.0, 0.36.0).
 */
final class ContentReviewController {

  private const PER_PAGE = 50;
  private const MINE = 10;

  public function page(Request $request): array {
    $sort = $request->query->get('sort') === 'grade' ? 'grade' : 'due';
    // "overdue" is the 0.30.0 address.
    $problem = $request->query->get('overdue') ? 'overdue' : (string) $request->query->get('problem', 'any');
    if (!isset(self::problems()[$problem])) {
      $problem = 'any';
    }
    $owner = (int) $request->query->get('owner', 0);

    $all = ContentHealth::pages();
    $owners = array_values(array_unique(array_column($all, 'owner')));
    $pages = array_filter($all, static fn($p) => (!$owner || $p['owner'] === $owner) && match ($problem) {
      'any' => (bool) array_diff($p['reasons'], ['soon']),
      'all' => TRUE,
      default => in_array($problem, $p['reasons'], TRUE),
    });
    $grades = \Drupal::keyValue(ContentHealth::GRADE)->getAll();
    if ($sort === 'grade') {
      uasort($pages, static fn($a, $b) => ($grades[$b['nid']] ?? -1) <=> ($grades[$a['nid']] ?? -1));
    }
    $total = count($pages);
    $pager = \Drupal::service('pager.manager')->createPager($total, self::PER_PAGE);
    $pages = array_slice($pages, $pager->getCurrentPage() * self::PER_PAGE, self::PER_PAGE, TRUE);

    $nodes = \Drupal::entityTypeManager()->getStorage('node')->loadMultiple(array_column($pages, 'nid'));
    $names = self::names($owners);
    // On a phone each row is a card, and each value carries its heading.
    $label = static fn(mixed $data, mixed $heading): array => ['data' => $data, 'data-label' => $heading];
    $rows = [];
    foreach ($pages as $p) {
      $node = $nodes[$p['nid']];
      // Pages saved before 0.30.0 are measured when they are listed.
      $grade = array_key_exists($p['nid'], $grades) ? $grades[$p['nid']] : ContentHealth::updateGrade($node);
      $rows[] = [
        ['data' => $node->toLink()->toRenderable()],
        $label($node->type->entity ? $node->type->entity->label() : $p['type'], t('Type')),
        $label($names[$p['owner']] ?? '', t('Owner')),
        $label(self::reasons($p), t('Why it is listed')),
        $label(ApDate::date($p['due']), t('Review by')),
        $label(is_numeric($grade) ? (string) $grade : '–', t('Reading grade')),
        ['data' => self::reviewLink($p)],
      ];
    }
    $build = [
      '#attached' => ['library' => ['meck_canvas/content_tools']],
      '#cache' => ['max-age' => 0],
      'filters' => \Drupal::formBuilder()->getForm(ContentReviewFilterForm::class, $names, $owner, $problem, $sort),
      'count' => ['#markup' => '<p>' . \Drupal::translation()->formatPlural($total, '1 page', '@count pages') . '</p>'],
      'table' => [
        '#type' => 'table',
        '#attributes' => ['class' => ['meck-review-table']],
        '#header' => [t('Page'), t('Type'), t('Owner'), t('Why it is listed'), t('Review by'), t('Reading grade'), t('Action')],
        '#rows' => $rows,
        '#empty' => t('No pages match.'),
      ],
      'pager' => ['#type' => 'pager'],
      'team' => \Drupal::currentUser()->hasPermission('administer nodes') ? \Drupal::formBuilder()->getForm(ContentTeamForm::class) : [],
    ];
    if (!\Drupal::hasService('meck_ai_quality.links')) {
      $build['note'] = ['#markup' => '<p>' . t('Links and photos are not being checked, because the Meck AI Quality module is off.') . '</p>', '#weight' => -1];
    }
    return $build;
  }

  /**
   * The problem filter.
   */
  public static function problems(): array {
    $upkeep = Upkeep::on() ? [
      'dated' => t('Dates that have passed'),
      'duplicate' => t('Repeats another page'),
      'similar' => t('Same topic as another page'),
      'noowner' => t('No owner'),
      'orphan' => t('Nothing links to it'),
      'quiet' => t('Few visits'),
      'hard' => t('Hard to read'),
    ] : [];
    return [
      'any' => t('Needs attention'),
      'overdue' => t('Overdue for review'),
      'broken' => t('Broken links or photos'),
      'stale' => t('Not updated in two years'),
    ] + $upkeep + [
      'soon' => t('Review due in 30 days'),
      'all' => t('All pages'),
    ];
  }

  /**
   * "My content to review" for a person, or [] if they own no pages.
   */
  public static function mine(int $uid): array {
    $all = ContentHealth::pages($uid);
    if (!$uid || !$all) {
      return [];
    }
    $pages = array_filter($all, static fn($p) => (bool) $p['reasons']);
    $rows = [];
    foreach (array_slice($pages, 0, self::MINE, TRUE) as $p) {
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => $p['title'], '#url' => Url::fromRoute('entity.node.canonical', ['node' => $p['nid']])]],
        ['data' => self::reasons($p), 'data-label' => t('Why it is listed')],
        ['data' => self::reviewLink($p)],
      ];
    }
    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['meck-my-content']],
      '#attached' => ['library' => ['meck_canvas/content_tools']],
      '#cache' => ['contexts' => ['user'], 'max-age' => 0],
      'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => t('My content to review')],
    ];
    if (!$rows) {
      return $build + ['none' => ['#markup' => '<p>' . t('None of your pages need attention.') . '</p>']];
    }
    $build['table'] = [
      '#type' => 'table',
      '#attributes' => ['class' => ['meck-review-table']],
      '#header' => [t('Page'), t('Why it is listed'), t('Action')],
      '#rows' => $rows,
    ];
    $url = Url::fromRoute('meck_canvas.content_review', [], ['query' => ['owner' => $uid]]);
    if (count($pages) > self::MINE && $url->access()) {
      $build['more'] = ['#type' => 'link', '#title' => t('See all my pages on Content review'), '#url' => $url, '#attributes' => ['class' => ['button']]];
    }
    return $build;
  }

  /**
   * Why a page is listed.
   */
  private static function reasons(array $page): array {
    $items = [];
    foreach (ContentHealth::reasonLabels($page) as $reason => $label) {
      $items[] = ['#markup' => $label, '#wrapper_attributes' => ['class' => $reason === 'overdue' ? ['meck-review-overdue'] : []]];
    }
    return $items ? ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['meck-review-why']]] : ['#plain_text' => '–'];
  }

  /**
   * The page's Review tab, for people who can edit the page.
   */
  private static function reviewLink(array $page): array {
    $url = Url::fromRoute('meck_canvas.review', ['node' => $page['nid']]);
    return $url->access() ? [
      '#type' => 'link',
      '#title' => ['#markup' => t('Review<span class="visually-hidden"> @title</span>', ['@title' => $page['title']])],
      '#url' => $url,
      '#attributes' => ['class' => ['button', 'button--small']],
    ] : [];
  }

  /**
   * Names of the page owners, A to Z.
   *
   * @return array<int, string>
   */
  private static function names(array $uids): array {
    $names = array_map(static fn($u) => (string) $u->getDisplayName(), \Drupal::entityTypeManager()->getStorage('user')->loadMultiple($uids));
    natcasesort($names);
    return $names;
  }

}
