<?php

declare(strict_types=1);

namespace Drupal\park_rec_athletics;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\taxonomy\TermInterface;

/**
 * Reads the shared athletics lists (taxonomy vocabularies).
 *
 * Records (tournaments now, leagues later) store term IDs. Published terms
 * are offered for new choices. Unpublished ("retired") terms are hidden from
 * new choices but still display on records that already use them.
 */
class AthleticsLists {

  use StringTranslationTrait;

  public const SPORT = 'pr_sport';
  public const AGE_GROUP = 'pr_age_group';
  public const SEASON = 'pr_season';
  public const FACILITY = 'pr_facility';

  /**
   * Regions (flat). Facilities point to one region; leagues inherit it.
   */
  public const REGION = 'pr_region';

  /**
   * Region field on facility terms.
   */
  public const REGION_FIELD = 'field_pr_region';

  /**
   * Sport field on age group terms (multi-value). Empty means every sport.
   */
  public const SPORT_FIELD = 'field_pr_sport';

  /**
   * All shared vocabularies.
   */
  public const VOCABULARIES = [self::SPORT, self::AGE_GROUP, self::SEASON, self::FACILITY, self::REGION];

  /**
   * Game length (minutes) when neither the sport nor the site sets one.
   */
  public const DEFAULT_GAME_LENGTH = 60;

  /**
   * Shortest and longest game length the settings accept (minutes).
   */
  public const MIN_GAME_LENGTH = 5;
  public const MAX_GAME_LENGTH = 720;

  /**
   * Static cache of loaded terms by ID (NULL when missing).
   *
   * @var array<int, \Drupal\taxonomy\TermInterface|null>
   */
  protected array $terms = [];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ModuleHandlerInterface $moduleHandler,
    protected ?ConfigFactoryInterface $configFactory = NULL,
  ) {}

  /**
   * Loads terms by ID, cached.
   *
   * @param int[] $tids
   *   Term IDs.
   *
   * @return \Drupal\taxonomy\TermInterface[]
   *   Found terms keyed by ID.
   */
  public function loadTerms(array $tids): array {
    $tids = array_values(array_filter(array_map('intval', $tids)));
    $missing = array_diff($tids, array_keys($this->terms));
    if ($missing) {
      $loaded = $this->entityTypeManager->getStorage('taxonomy_term')->loadMultiple($missing);
      foreach ($missing as $tid) {
        $this->terms[$tid] = $loaded[$tid] ?? NULL;
      }
    }
    $out = [];
    foreach ($tids as $tid) {
      if ($this->terms[$tid]) {
        $out[$tid] = $this->terms[$tid];
      }
    }
    return $out;
  }

  /**
   * One term, or NULL.
   */
  public function term(int $tid): ?TermInterface {
    return $tid ? ($this->loadTerms([$tid])[$tid] ?? NULL) : NULL;
  }

  /**
   * A term's name ('' when empty or deleted).
   */
  public function label(int $tid): string {
    $term = $this->term($tid);
    return $term ? (string) $term->getName() : '';
  }

  /**
   * Where a court is, for people who do not know it: "Northlake, Court 1".
   */
  public function place(int $tid): string {
    $facility = $this->facilityOf($tid);
    $court = $this->label($tid);
    return $facility && $facility !== $tid ? $this->label($facility) . ', ' . $court : $court;
  }

  /**
   * Choices for a select or checkboxes.
   *
   * @param string $vid
   *   Vocabulary ID.
   * @param int[] $keep
   *   Term IDs already on the record. They stay listed even when retired,
   *   marked "(retired)".
   * @param int|null $parent
   *   Only children of this term (courts of a facility). NULL for top-level
   *   terms only; ignored for flat vocabularies.
   *
   * @return array<int, string>
   *   Names keyed by term ID, in vocabulary order.
   */
  public function options(string $vid, array $keep = [], ?int $parent = NULL): array {
    $keep = array_map('intval', $keep);
    $tree = $this->entityTypeManager->getStorage('taxonomy_term')->loadTree($vid, $parent ?? 0, 1, TRUE);
    $out = [];
    foreach ($tree as $term) {
      $tid = (int) $term->id();
      $this->terms[$tid] = $term;
      if ($term->isPublished()) {
        $out[$tid] = (string) $term->getName();
      }
      elseif (in_array($tid, $keep, TRUE)) {
        $out[$tid] = (string) $this->t('@name (retired)', ['@name' => $term->getName()]);
      }
    }
    // Kept terms that moved elsewhere in the tree still show.
    foreach ($this->loadTerms(array_diff($keep, array_keys($out))) as $tid => $term) {
      if ($term->bundle() === $vid) {
        $out[$tid] = $term->isPublished() ? (string) $term->getName() : (string) $this->t('@name (retired)', ['@name' => $term->getName()]);
      }
    }
    return $out;
  }

  /**
   * The facility (top-level term) of a court, or the facility itself.
   */
  public function facilityOf(int $tid): int {
    $term = $this->term($tid);
    if (!$term || $term->bundle() !== self::FACILITY) {
      return 0;
    }
    $parents = $this->entityTypeManager->getStorage('taxonomy_term')->loadAllParents($tid);
    $top = end($parents);
    return $top ? (int) $top->id() : $tid;
  }

  /**
   * Region term ID of a facility or court (0 when none is set).
   */
  public function regionOf(int $tid): int {
    $facility = $this->term($this->facilityOf($tid));
    if (!$facility || !$facility->hasField(self::REGION_FIELD)) {
      return 0;
    }
    return (int) ($facility->get(self::REGION_FIELD)->target_id ?? 0);
  }

  /**
   * Regions of the facilities that a set of courts belong to.
   *
   * A league's region is never stored: it comes from its courts' facility,
   * so moving a facility to another region moves its leagues too.
   *
   * @param int[] $courtTids
   *   Court (or facility) term IDs.
   *
   * @return array<int, string>
   *   Region names keyed by term ID.
   */
  public function regionsFor(array $courtTids): array {
    $out = [];
    foreach (array_unique(array_map('intval', $courtTids)) as $tid) {
      $region = $this->regionOf($tid);
      if ($region && !isset($out[$region])) {
        $out[$region] = $this->label($region);
      }
    }
    return array_filter($out, 'strlen');
  }

  /**
   * Courts (child terms) of a facility.
   *
   * @return array<int, string>
   *   Court names keyed by term ID.
   */
  public function courts(int $facilityTid, array $keep = []): array {
    return $facilityTid ? $this->options(self::FACILITY, $keep, $facilityTid) : [];
  }

  /**
   * Plain-text maps address of a facility (or of a court's facility).
   */
  public function address(int $tid): string {
    $term = $this->term($tid);
    while ($term) {
      if ($term->hasField('field_pr_address') && trim((string) $term->get('field_pr_address')->value) !== '') {
        return trim((string) $term->get('field_pr_address')->value);
      }
      $parent = (int) ($term->get('parent')->target_id ?? 0);
      $term = $parent ? $this->term($parent) : NULL;
    }
    return '';
  }

  /**
   * A sport's defaults.
   *
   * @return array
   *   standings_style ('games_back' or 'points'), ties_allowed (bool),
   *   tiebreak (machine name), score_label (text, "Points" if empty) and
   *   game_length (minutes, see gameLength()).
   */
  public function sportDefaults(int $tid): array {
    $term = $this->term($tid);
    $get = static fn(string $field, $default) => $term && $term->hasField($field) && !$term->get($field)->isEmpty()
      ? $term->get($field)->value
      : $default;
    return [
      'standings_style' => (string) $get('field_pr_standings_style', 'games_back'),
      'ties_allowed' => (bool) $get('field_pr_ties_allowed', FALSE),
      'tiebreak' => (string) $get('field_pr_tiebreak', 'head_to_head'),
      'score_label' => trim((string) $get('field_pr_score_label', '')) ?: (string) $this->t('Points'),
      'game_length' => $this->gameLength($tid),
    ];
  }

  /**
   * Whether a length is in the accepted range.
   */
  public static function validGameLength(int $minutes): bool {
    return $minutes >= self::MIN_GAME_LENGTH && $minutes <= self::MAX_GAME_LENGTH;
  }

  /**
   * Per-sport game lengths set on Park and Rec Athletics Settings.
   *
   * @return array<int, int>
   *   Minutes keyed by sport term ID (only sports with their own length).
   */
  public function sportGameLengths(): array {
    $out = [];
    $rows = $this->configFactory ? $this->configFactory->get('park_rec_athletics.settings')->get('sport_game_lengths') : [];
    foreach (is_array($rows) ? $rows : [] as $row) {
      $sport = (int) ($row['sport'] ?? 0);
      $minutes = (int) ($row['minutes'] ?? 0);
      if ($sport && self::validGameLength($minutes)) {
        $out[$sport] = $minutes;
      }
    }
    return $out;
  }

  /**
   * Site-wide default game length (minutes), 60 when not set.
   */
  public function defaultGameLength(): int {
    $minutes = $this->configFactory ? (int) $this->configFactory->get('park_rec_athletics.settings')->get('default_game_length') : 0;
    return self::validGameLength($minutes) ? $minutes : self::DEFAULT_GAME_LENGTH;
  }

  /**
   * Default game length (minutes) for a sport.
   *
   * The sport's own length from Park and Rec Athletics Settings, else the
   * site default, else 60. Leagues can override this per league.
   */
  public function gameLength(int $sportTid): int {
    return $this->sportGameLengths()[$sportTid] ?? $this->defaultGameLength();
  }

  /**
   * A season's start and end dates (Y-m-d, '' when not set).
   *
   * @return array
   *   start and end.
   */
  public function seasonDates(int $tid): array {
    $term = $this->term($tid);
    $get = static fn(string $field) => $term && $term->hasField($field) ? (string) $term->get($field)->value : '';
    return ['start' => $get('field_pr_start_date'), 'end' => $get('field_pr_end_date')];
  }

  /**
   * How many records use each term, from every module that stores them.
   *
   * Modules report through hook_park_rec_athletics_term_usage().
   *
   * @param string $vid
   *   Vocabulary ID.
   * @param int[] $tids
   *   Term IDs.
   *
   * @return array<int, int>
   *   Use count keyed by term ID (0 when unused).
   */
  public function usage(string $vid, array $tids): array {
    $tids = array_values(array_filter(array_map('intval', $tids)));
    $counts = array_fill_keys($tids, 0);
    if (!$tids) {
      return $counts;
    }
    $this->moduleHandler->invokeAllWith('park_rec_athletics_term_usage', function (callable $hook) use ($vid, $tids, &$counts): void {
      foreach ((array) $hook($vid, $tids) as $tid => $n) {
        if (isset($counts[(int) $tid])) {
          $counts[(int) $tid] += (int) $n;
        }
      }
    });
    return $counts;
  }

  /**
   * Sports an age group belongs to (empty array: every sport).
   *
   * @return int[]
   *   Sport term IDs.
   */
  public function sportsOfAgeGroup(int $tid): array {
    $term = $this->term($tid);
    if (!$term || $term->bundle() !== self::AGE_GROUP || !$term->hasField(self::SPORT_FIELD)) {
      return [];
    }
    $out = [];
    foreach ($term->get(self::SPORT_FIELD) as $item) {
      if ($item->target_id) {
        $out[] = (int) $item->target_id;
      }
    }
    return $out;
  }

  /**
   * Whether an age group can be used with a sport.
   *
   * Age groups with no sport set work with every sport.
   */
  public function ageGroupFitsSport(int $ageTid, int $sportTid): bool {
    $sports = $this->sportsOfAgeGroup($ageTid);
    return !$sports || in_array($sportTid, $sports, TRUE);
  }

  /**
   * Age group choices for one sport.
   *
   * @param int $sportTid
   *   Sport term ID (0: all age groups).
   * @param int[] $keep
   *   Age groups already on the record. They always stay listed.
   *
   * @return array<int, string>
   *   Names keyed by term ID, in vocabulary order.
   */
  public function ageGroupOptions(int $sportTid, array $keep = []): array {
    $keep = array_map('intval', $keep);
    $all = $this->options(self::AGE_GROUP, $keep);
    if (!$sportTid) {
      return $all;
    }
    return array_filter($all, fn($tid) => in_array((int) $tid, $keep, TRUE) || $this->ageGroupFitsSport((int) $tid, $sportTid), ARRAY_FILTER_USE_KEY);
  }

  /**
   * Age groups grouped under their sports, for the settings overview.
   *
   * @return array<int, string[]>
   *   Age group names keyed by sport term ID; key 0 holds the age groups
   *   with no sport set (used by every sport).
   */
  public function ageGroupsBySport(): array {
    $out = [0 => []];
    foreach ($this->options(self::AGE_GROUP) as $tid => $name) {
      $sports = $this->sportsOfAgeGroup((int) $tid);
      foreach ($sports ?: [0] as $sport) {
        $out[$sport][] = $name;
      }
    }
    return $out;
  }

  /**
   * Resets the static term cache (after a term is saved).
   */
  public function resetCache(): void {
    $this->terms = [];
  }

}
