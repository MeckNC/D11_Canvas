<?php

declare(strict_types=1);

namespace Drupal\park_rec_athletics\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Schedules & results: one day of league and tournament games to score.
 *
 * Each module adds its games through hook_park_rec_athletics_day_games(),
 * limited to games the current person may score, each with its own score
 * form and Save button.
 */
class SchedulesResultsController extends ControllerBase {

  public function __construct(protected TimeInterface $time) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('datetime.time'));
  }

  /**
   * Today's date (site time zone) as Y-m-d.
   */
  public function today(): string {
    $tz = new \DateTimeZone(date_default_timezone_get());
    return (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($tz)->format('Y-m-d');
  }

  /**
   * A valid Y-m-d date from the request, or today.
   */
  public function requestDate(Request $request): string {
    $date = (string) $request->query->get('date', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !\DateTime::createFromFormat('!Y-m-d', $date)) {
      return $this->today();
    }
    return $date;
  }

  /**
   * AP Style date: "Friday, Oct. 30, 2026".
   */
  public static function apDate(string $ymd): string {
    $d = new \DateTimeImmutable($ymd);
    $month = (int) $d->format('n');
    $m = in_array($month, [3, 4, 5, 6, 7], TRUE) ? $d->format('F') : ($month === 9 ? 'Sept.' : $d->format('M') . '.');
    return $d->format('l') . ', ' . $m . ' ' . $d->format('j, Y');
  }

  /**
   * The page.
   */
  public function page(Request $request): array {
    $missing = $request->query->get('show') === 'missing';
    $date = $missing ? $this->today() : $this->requestDate($request);
    $account = $this->currentUser();
    $items = [];
    foreach ($this->moduleHandler()->invokeAll('park_rec_athletics_day_games', [$missing ? 'missing' : $date, $account]) as $item) {
      $items[] = $item;
    }
    usort($items, static fn($a, $b) => strcmp((string) ($a['sort'] ?? ''), (string) ($b['sort'] ?? '')));
    $d = new \DateTimeImmutable($date);
    $here = fn(string $ymd) => Url::fromRoute('park_rec_athletics.schedules_results', [], ['query' => ['date' => $ymd]]);
    $list = [];
    foreach ($items as $i => $item) {
      $kind = (string) ($item['kind'] ?? 'league');
      $list[] = [
        '#wrapper_attributes' => ['class' => ['pra-result', 'pra-result--' . $kind]],
        'h' => [
          '#type' => 'html_tag',
          '#tag' => 'h3',
          'kind' => [
            '#type' => 'html_tag',
            '#tag' => 'span',
            '#attributes' => ['class' => ['pra-result__kind']],
            '#value' => $kind === 'tournament' ? $this->t('Tournament') : $this->t('League'),
          ],
          'title' => ['#plain_text' => (string) $item['title']],
          'canceled' => empty($item['canceled']) ? [] : ['#type' => 'html_tag', '#tag' => 'strong', '#attributes' => ['class' => ['pra-canceled']], '#value' => $this->t('Canceled')],
        ],
        'meta' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['class' => ['pra-result__meta']],
          'text' => ['#plain_text' => (string) ($item['meta'] ?? '')],
          'link' => !empty($item['link']) ? [
            '#prefix' => ' · ',
            '#type' => 'link',
            '#title' => $item['link_title'] ?? $this->t('Open'),
            '#url' => $item['link'],
          ] : [],
        ],
        'form' => $item['form'] ?? [],
      ];
    }
    return [
      '#attached' => ['library' => ['park_rec_athletics/results']],
      '#cache' => ['max-age' => 0],
      'intro' => [
        '#markup' => '<p>' . $this->t('Type both scores and press Save score. The website changes right away.') . '</p>',
      ],
      'missing' => $missing ? ['#markup' => '<p><a href="' . Url::fromRoute('park_rec_athletics.schedules_results')->toString() . '">' . $this->t("Today's games") . '</a></p>'] : ['#markup' => '<p><a href="' . Url::fromRoute('park_rec_athletics.schedules_results', [], ['query' => ['show' => 'missing']])->toString() . '">' . $this->t('Show every earlier game that has no score') . '</a></p>'],
      'day' => [
        '#access' => !$missing,
        '#type' => 'html_tag',
        '#tag' => 'form',
        '#attributes' => ['method' => 'get', 'class' => ['pra-day'], 'role' => 'search', 'aria-label' => $this->t('Choose a day')],
        'date' => [
          '#type' => 'date',
          '#title' => $this->t('Day'),
          '#value' => $date,
          '#name' => 'date',
          '#id' => 'pra-day',
        ],
        'go' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#attributes' => ['type' => 'submit', 'class' => ['button', 'usa-button']],
          '#value' => $this->t('Show games'),
        ],
        'nav' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#attributes' => ['class' => ['pra-day__nav']],
          'prev' => ['#type' => 'link', '#title' => $this->t('Previous day'), '#url' => $here($d->modify('-1 day')->format('Y-m-d'))],
          'sep' => ['#markup' => ' · '],
          'today' => ['#type' => 'link', '#title' => $this->t('Today'), '#url' => $here($this->today())],
          'sep2' => ['#markup' => ' · '],
          'next' => ['#type' => 'link', '#title' => $this->t('Next day'), '#url' => $here($d->modify('+1 day')->format('Y-m-d'))],
        ],
      ],
      'h' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $missing ? $this->t('Earlier games with no score') : Html::escape(self::apDate($date)) . ($date === $this->today() ? ' ' . $this->t('(today)') : ''),
      ],
      'count' => [
        '#markup' => '<p>' . $this->formatPlural(count($list), '1 game.', '@count games.') . '</p>',
        '#access' => (bool) $list,
      ],
      'list' => $list ? [
        '#theme' => 'item_list',
        '#list_type' => 'ol',
        '#items' => $list,
        '#attributes' => ['class' => ['pra-results']],
      ] : ['#markup' => '<p>' . ($missing ? $this->t('None. Every earlier game has a score.') : $this->t('No games to score on this day. Try another day.')) . '</p>'],
    ];
  }

}
