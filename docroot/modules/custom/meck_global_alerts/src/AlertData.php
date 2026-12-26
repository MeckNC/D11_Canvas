<?php

declare(strict_types=1);

namespace Drupal\meck_global_alerts;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Drupal\meck_fontawesome\AllowedList;
use Drupal\meck_fontawesome\Icon;
use Drupal\meck_global_alerts\Entity\GlobalAlert;
use GuzzleHttp\ClientInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The alerts showing now, as plain data for pages and the feed.
 *
 * On www they come from the alerts themselves. On every other site cron
 * keeps a copy of www's feed, so pages show the alerts without JavaScript;
 * as each page loads, the browser also asks www for the alerts showing now
 * and shows or hides them at once.
 *
 * 1.1.0 (Mike, Dec. 11, 2026): alerts written on another site are site
 * alerts: they show only on that site, with www's alerts (merge()).
 */
class AlertData {

  public const FORMAT = 'meck_global_alerts/1';
  public const FEED_PATH = '/meck-global-alerts.json';

  /**
   * When cron last found no feed on www (HTTP 404), or 0 (1.2.1).
   */
  public const STATE_FEED_MISSING = 'meck_global_alerts.feed_missing';
  public const STATE_COPY = 'meck_global_alerts.copy';
  public const CACHE_TAG = 'meck_global_alert_list';
  public const COPY_TAG = 'meck_global_alerts:copy';
  public const MAX_SHOWN = 3;
  public const FEED_MAX_AGE = 60;
  public const TONE_ORDER = ['red' => 0, 'yellow' => 1, 'blue' => 2, 'green' => 3];

  public function __construct(
    protected AllowedList $fontawesome,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected StateInterface $state,
    protected ClientInterface $httpClient,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $invalidator,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected RequestStack $requestStack,
  ) {}

  /**
   * TRUE on www, where alerts are written.
   */
  public function isSource(): bool {
    return $this->fontawesome->isSource();
  }

  /**
   * The feed address on www.
   */
  /**
   * The feed address for pages to read, or '' while www has no feed.
   */
  public function pageFeedUrl(): string {
    if (!$this->isSource() && (int) $this->state->get(self::STATE_FEED_MISSING, 0) > $this->time->getCurrentTime() - 21600) {
      return '';
    }
    return $this->feedUrl();
  }

  public function feedUrl(): string {
    return $this->isSource() ? self::FEED_PATH : $this->fontawesome->sourceUrl() . self::FEED_PATH;
  }

  /**
   * The alerts to put in a page now (www: live; elsewhere: the copy).
   *
   * @return array[]
   *   Plain alert data (see toArray()).
   */
  public function current(): array {
    if ($this->isSource()) {
      return $this->showing($this->time->getCurrentTime());
    }
    return static::merge($this->copied(), $this->siteAlerts());
  }

  /**
   * www's alerts as last copied here (not on www).
   *
   * @return array[]
   *   Plain alert data.
   */
  public function copied(): array {
    return $this->isSource() ? [] : array_values((array) ($this->state->get(self::STATE_COPY)['alerts'] ?? []));
  }

  /**
   * This site's own alerts showing now (1.1.0; none on www, whose alerts
   * are the global ones).
   *
   * @return array[]
   *   Plain alert data, each with 'site' TRUE.
   */
  public function siteAlerts(): array {
    if ($this->isSource()) {
      return [];
    }
    return array_map(static fn(array $a): array => ['site' => TRUE] + $a, $this->showing($this->time->getCurrentTime()));
  }

  /**
   * www's alerts and this site's together: red first, then yellow, blue,
   * green; within a color www's first; at most three.
   *
   * @return array[]
   *   Plain alert data.
   */
  public static function merge(array $global, array $site): array {
    $all = [];
    foreach (array_values($global) as $i => $alert) {
      $all[] = [$alert, 0, $i];
    }
    foreach (array_values($site) as $i => $alert) {
      $all[] = [['site' => TRUE] + $alert, 1, $i];
    }
    usort($all, static fn(array $a, array $b): int => ((self::TONE_ORDER[$a[0]['tone'] ?? 'blue'] ?? 2) <=> (self::TONE_ORDER[$b[0]['tone'] ?? 'blue'] ?? 2))
      ?: ($a[1] <=> $b[1]) ?: ($a[2] <=> $b[2]));
    return array_slice(array_column($all, 0), 0, self::MAX_SHOWN);
  }

  /**
   * The alerts showing at a time: red first, then newest; at most three.
   *
   * @return array[]
   *   Plain alert data.
   */
  public function showing(int $now): array {
    $alerts = array_filter($this->enabled(), static fn(GlobalAlert $a): bool => $a->isShowing($now));
    usort($alerts, static fn(GlobalAlert $a, GlobalAlert $b): int => (self::TONE_ORDER[$a->tone()] <=> self::TONE_ORDER[$b->tone()])
      ?: ((int) $b->get('changed')->value <=> (int) $a->get('changed')->value));
    return array_map([$this, 'toArray'], array_slice($alerts, 0, self::MAX_SHOWN));
  }

  /**
   * Seconds until an active alert starts or ends (for cache times).
   */
  public function secondsToNextChange(int $now): int {
    $next = PHP_INT_MAX;
    foreach ($this->enabled() as $alert) {
      foreach (['start', 'end'] as $field) {
        $time = (int) $alert->get($field)->value;
        if ($time > $now) {
          $next = min($next, $time - $now);
        }
      }
    }
    return $next;
  }

  /**
   * Switched-on alerts.
   *
   * @return \Drupal\meck_global_alerts\Entity\GlobalAlert[]
   *   The alerts.
   */
  protected function enabled(): array {
    $storage = $this->entityTypeManager->getStorage('meck_global_alert');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->execute();
    return $ids ? array_values($storage->loadMultiple($ids)) : [];
  }

  /**
   * Approved translations, cleaned like the alert itself (1.2.0).
   */
  public static function cleanTranslations(mixed $translations): array {
    $out = [];
    foreach (is_array($translations) ? $translations : [] as $code => $row) {
      if (!is_string($code) || !preg_match('/^[a-z]{2,3}(-[a-z0-9]+)?$/i', $code) || !is_array($row)) {
        continue;
      }
      $heading = mb_substr(trim(strip_tags((string) ($row['heading'] ?? ''))), 0, 120);
      $text = Xss::filter((string) ($row['text'] ?? ''), ['a', 'strong', 'em', 'br', 'p']);
      if ($heading === '' && trim(strip_tags($text)) === '') {
        continue;
      }
      $out[$code] = ['heading' => $heading, 'text' => $text, 'button' => mb_substr(trim(strip_tags((string) ($row['button'] ?? ''))), 0, 60)];
    }
    return $out;
  }

  /**
   * One alert in a language, when it has an approved translation (1.2.0).
   */
  public static function inLanguage(array $alert, string $langcode): array {
    $row = $alert['translations'][$langcode] ?? NULL;
    if (!$row) {
      return $alert;
    }
    $alert['heading'] = $row['heading'] !== '' ? $row['heading'] : $alert['heading'];
    $alert['text'] = trim(strip_tags($row['text'])) !== '' ? $row['text'] : $alert['text'];
    if (!empty($alert['button']) && $row['button'] !== '') {
      $alert['button']['title'] = $row['button'];
    }
    $alert['langcode'] = $langcode;
    return $alert;
  }

  /**
   * One alert as plain data, with links that work on every site.
   */
  public function toArray(GlobalAlert $alert): array {
    $base = $this->baseUrl();
    $text = '';
    if (!$alert->get('text')->isEmpty()) {
      $text = (string) ($alert->get('text')->first()->processed ?? '');
    }
    $button = NULL;
    if (!$alert->get('button')->isEmpty()) {
      $item = $alert->get('button')->first();
      try {
        $url = $item->getUrl()->setAbsolute()->toString();
      }
      catch (\Throwable) {
        $url = '';
      }
      $title = trim((string) $item->title);
      if ($url !== '' && $title !== '') {
        $button = ['title' => $title, 'url' => $url];
      }
    }
    return static::clean([
      'id' => $alert->uuid(),
      'tone' => $alert->tone(),
      'icon' => $alert->icon(),
      'heading' => (string) $alert->get('heading')->value,
      'text' => static::absoluteLinks($text, $base),
      'button' => $button,
      'version' => (int) $alert->get('changed')->value,
      // 1.2.0: approved translations.
      'translations' => AlertTranslations::shown($alert),
    ]);
  }

  /**
   * One alert made safe to show.
   *
   * Known color, plain heading, text with links, bold and italic only,
   * https:// (or site) addresses only, icon markup added.
   *
   * @return array|null
   *   The alert, or NULL when it cannot be shown.
   */
  public static function clean(mixed $alert): ?array {
    if (!is_array($alert) || !is_string($alert['id'] ?? NULL) || !preg_match('/^[0-9a-f-]{36}$/', $alert['id'])) {
      return NULL;
    }
    $tone = isset(GlobalAlert::TONES[$alert['tone'] ?? '']) ? (string) $alert['tone'] : 'blue';
    $text = Xss::filter((string) ($alert['text'] ?? ''), ['a', 'strong', 'em', 'br', 'p']);
    // Only web links: no javascript: or other schemes.
    $text = (string) preg_replace_callback('/<a\s[^>]*>/i', static function (array $m): string {
      if (preg_match('/href\s*=\s*"([^"]*)"/i', $m[0], $href) && preg_match('#^(https?://|/)#i', html_entity_decode($href[1]))) {
        return '<a href="' . Html::escape(html_entity_decode($href[1])) . '">';
      }
      return '<a>';
    }, $text);
    $heading = mb_substr(trim(strip_tags((string) ($alert['heading'] ?? ''))), 0, 80);
    if (trim(strip_tags($text)) === '' && $heading === '') {
      return NULL;
    }
    $button = NULL;
    if (is_array($alert['button'] ?? NULL)) {
      $url = trim((string) ($alert['button']['url'] ?? ''));
      $title = mb_substr(trim(strip_tags((string) ($alert['button']['title'] ?? ''))), 0, 60);
      if ($title !== '' && preg_match('#^(https?://|/)#i', $url) && UrlHelper::isValid($url, str_starts_with($url, 'http'))) {
        $button = ['title' => $title, 'url' => $url];
      }
    }
    $icon = (string) ($alert['icon'] ?? '');
    return [
      'id' => $alert['id'],
      'tone' => $tone,
      'icon' => $icon,
      'icon_html' => static::iconHtml($icon !== '' ? $icon : GlobalAlert::DEFAULT_ICONS[$tone]),
      'heading' => $heading,
      'text' => $text,
      'button' => $button,
      'dismissible' => $tone !== 'red',
      'version' => (int) ($alert['version'] ?? 0),
      'site' => !empty($alert['site']),
      'translations' => static::cleanTranslations($alert['translations'] ?? []),
    ];
  }

  /**
   * Links to this site's own pages made absolute (for other sites).
   */
  public static function absoluteLinks(string $html, string $base): string {
    if ($base === '') {
      return $html;
    }
    return (string) preg_replace('#href="/(?!/)#i', 'href="' . rtrim($base, '/') . '/', $html);
  }

  /**
   * Reads www's feed into this site's copy (cron; not on www).
   *
   * @return bool
   *   TRUE when a good copy was read.
   */
  public function refreshCopy(): bool {
    if ($this->isSource()) {
      return FALSE;
    }
    $url = $this->feedUrl();
    try {
      $scheme = parse_url($url, PHP_URL_SCHEME);
      if (AllowedList::hostOf($url) === '' || ($scheme !== 'https' && !($scheme === 'http' && Settings::get('meck_fontawesome_allow_http', FALSE)))) {
        throw new \RuntimeException('the www address must start with https://');
      }
      $response = $this->httpClient->request('GET', $url, [
        'timeout' => 5,
        'connect_timeout' => 3,
        'allow_redirects' => FALSE,
        'http_errors' => FALSE,
        'headers' => ['Accept' => 'application/json'],
      ]);
      if ($response->getStatusCode() !== 200) {
        // 1.2.1: no feed on www yet (404): pages stop asking for it, so
        // browsers log no error on every page. Cron checks again.
        $missing = $response->getStatusCode() === 404;
        if ($missing !== (bool) $this->state->get(self::STATE_FEED_MISSING, 0)) {
          $this->invalidator->invalidateTags([self::COPY_TAG]);
        }
        $this->state->set(self::STATE_FEED_MISSING, $missing ? $this->time->getCurrentTime() : 0);
        throw new \RuntimeException('www answered HTTP ' . $response->getStatusCode());
      }
      if ($this->state->get(self::STATE_FEED_MISSING, 0)) {
        $this->state->set(self::STATE_FEED_MISSING, 0);
        $this->invalidator->invalidateTags([self::COPY_TAG]);
      }
      $data = json_decode((string) $response->getBody()->read(262145), TRUE, 8);
      if (!is_array($data) || ($data['format'] ?? NULL) !== self::FORMAT || !is_array($data['alerts'] ?? NULL)) {
        throw new \RuntimeException('the alerts were not in the expected format');
      }
      $alerts = array_values(array_filter(array_map([static::class, 'clean'], array_slice($data['alerts'], 0, self::MAX_SHOWN))));
      // 1.4.0: www's translation notice settings (none from an older www).
      $notice = is_array($data['notice'] ?? NULL) ? TranslationNotice::clean($data['notice']) : NULL;
      $old = $this->state->get(self::STATE_COPY);
      $this->state->set(self::STATE_COPY, ['alerts' => $alerts, 'notice' => $notice, 'fetched' => $this->time->getCurrentTime()]);
      if (($old['alerts'] ?? NULL) !== $alerts || ($old['notice'] ?? NULL) !== $notice) {
        $this->invalidator->invalidateTags([self::COPY_TAG]);
      }
      return TRUE;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('meck_global_alerts')->notice('Could not read the global alerts from www (@url): @m. The last copy is kept; pages still check www as they load.', [
        '@url' => $url,
        '@m' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Font Awesome markup for "style:name", or ''.
   */
  public static function iconHtml(string $value): string {
    [$style, $name] = static::splitIcon($value);
    if ($name === '' || !class_exists(Icon::class) || !\Drupal::hasService('meck_fontawesome.catalog')) {
      return '';
    }
    try {
      return Icon::markup($name, $style);
    }
    catch (\Throwable) {
      return '';
    }
  }

  /**
   * A saved icon as [style, name]: "style:name", or a bare name (Solid).
   */
  public static function splitIcon(string $value): array {
    $value = strtolower(trim($value));
    [$style, $name] = str_contains($value, ':') ? explode(':', $value, 2) : ['solid', $value];
    $style = preg_match('/^[a-z]+(-[a-z]+)*$/', $style) ? $style : 'solid';
    $name = preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name) ? $name : '';
    return [$style, $name];
  }

  /**
   * The value to save for a picked icon: "style:name".
   */
  public static function joinIcon(string $name, string $style): string {
    [$style, $name] = static::splitIcon(($style !== '' ? $style : 'solid') . ':' . $name);
    return $name === '' ? '' : $style . ':' . $name;
  }

  /**
   * This site's address (for making links absolute), or ''.
   */
  protected function baseUrl(): string {
    $request = $this->requestStack->getCurrentRequest();
    return $request ? $request->getSchemeAndHttpHost() : '';
  }

}
