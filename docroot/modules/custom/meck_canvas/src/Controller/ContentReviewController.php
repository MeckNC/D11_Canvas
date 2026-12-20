<?php

declare(strict_types=1);

namespace Drupal\meck_canvas\Controller;

use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\meck_canvas\ContentHealth;
use Symfony\Component\HttpFoundation\Request;

/**
 * Content review: review-by dates and reading grades (0.30.0).
 */
final class ContentReviewController {

  public function page(Request $request): array {
    $sort = $request->query->get('sort') === 'grade' ? 'grade' : 'due';
    $overdue = (bool) $request->query->get('overdue');
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('status', 1)->sort('changed')->range(0, 1000)->execute();
    $grades = \Drupal::keyValue(ContentHealth::GRADE);
    $now = \Drupal::time()->getRequestTime();
    $rows = [];
    $measured = 0;
    foreach (array_chunk($ids, 100) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        $review = ContentHealth::review($node);
        if ($overdue && $review['due'] >= $now) {
          continue;
        }
        $grade = $grades->get((string) $node->id(), FALSE);
        if ($grade === FALSE && $measured < 40) {
          // Pages saved before 0.30.0: measured a few at a time.
          $grade = ContentHealth::updateGrade($node);
          $measured++;
        }
        $owner = \Drupal::entityTypeManager()->getStorage('user')->load($review['owner']);
        $rows[] = [
          'due' => $review['due'],
          'grade' => is_numeric($grade) ? (float) $grade : -1,
          'cells' => [
            Link::fromTextAndUrl($node->label(), $node->toUrl()),
            $node->type->entity ? $node->type->entity->label() : $node->bundle(),
            $owner ? $owner->getDisplayName() : '',
            ['data' => ['#markup' => '<span class="' . ($review['due'] < $now ? 'meck-review-overdue' : '') . '">' . date('M j, Y', $review['due']) . '</span>']],
            is_numeric($grade) ? (string) $grade : '–',
            Link::fromTextAndUrl(t('Review'), Url::fromRoute('meck_canvas.review', ['node' => $node->id()])),
          ],
        ];
      }
      $storage->resetCache($chunk);
    }
    usort($rows, static fn($a, $b) => $sort === 'grade' ? $b['grade'] <=> $a['grade'] : $a['due'] <=> $b['due']);
    $link = static fn(string $label, array $query) => Link::fromTextAndUrl($label, Url::fromRoute('meck_canvas.content_review', [], ['query' => $query]))->toString();
    return [
      'team' => \Drupal::currentUser()->hasPermission('administer nodes') ? \Drupal::formBuilder()->getForm(\Drupal\meck_canvas\Form\ContentTeamForm::class) : [],
      '#attached' => ['library' => ['meck_canvas/content_tools']],
      'filters' => ['#markup' => '<p>' . t('Sort by:') . ' ' . $link((string) t('review date'), ['sort' => 'due', 'overdue' => (int) $overdue]) . ' · ' . $link((string) t('hardest to read'), ['sort' => 'grade', 'overdue' => (int) $overdue]) . ' · ' . ($overdue ? $link((string) t('Show all pages'), ['sort' => $sort]) : $link((string) t('Overdue only'), ['sort' => $sort, 'overdue' => 1])) . '</p>'],
      'table' => [
        '#type' => 'table',
        '#header' => [t('Page'), t('Type'), t('Owner'), t('Review by'), t('Reading grade'), ''],
        '#rows' => array_map(static fn($r) => $r['cells'], $rows),
        '#empty' => t('No pages to review.'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
