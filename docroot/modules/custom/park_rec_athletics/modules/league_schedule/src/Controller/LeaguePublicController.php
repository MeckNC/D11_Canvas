<?php

declare(strict_types=1);

namespace Drupal\league_schedule\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\league_schedule\LeagueRenderer;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Public league page (linked from athletics term pages).
 */
class LeaguePublicController extends ControllerBase {

  public function __construct(protected LeagueRenderer $renderer) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('league_schedule.renderer'));
  }

  /**
   * Title.
   */
  public function title(array $league_schedule_league): string {
    return $league_schedule_league['name'];
  }

  /**
   * The page: standings and schedule; the page title is the H1.
   */
  public function page(array $league_schedule_league, Request $request): array {
    $build = $this->renderer->build($league_schedule_league, [
      'display' => 'both',
      'heading_level' => 'h2',
      'heading_text' => $this->t('Schedule and standings'),
      // The page title already names the league.
      'heading_display' => 'hidden',
      'team' => (int) $request->query->get('ls_team', 0),
    ], $league_schedule_league['status'] === 'draft' || !empty($league_schedule_league['archived']));
    if ($league_schedule_league['status'] === 'draft' || !empty($league_schedule_league['archived'])) {
      $build['#cache']['max-age'] = 0;
    }
    return $build;
  }

}
