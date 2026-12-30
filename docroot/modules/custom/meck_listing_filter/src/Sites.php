<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\meck_services_cards\ServiceSource;

/**
 * Which county sites a services block lists (1.9.0; Mike, Dec. 29, 2026).
 *
 * "Automatic" (the site the block is on, www included), "All County sites" or
 * "Chosen sites". A site is known by its live address
 * (health.mecknc.gov), so a choice made on a Stage site still holds on the
 * live one. The sites offered are read from the listing's own saved copy:
 * every site that has a service in it, with nothing to keep up by hand.
 */
final class Sites {

  public const AUTO = 'auto';

  public const ALL = 'all';

  public const CHOSEN = 'chosen';

  /**
   * Listings that can be kept to some sites (the others are one site's own).
   */
  public const SOURCES = ['services'];

  /**
   * The site an address is on, as its live address; '' when it has none.
   */
  public static function key(string $url): string {
    $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
    if ($host === '') {
      return '';
    }
    $host = LiveHosts::live($host) ?? $host;
    return $host === 'mecknc.gov' ? 'www.mecknc.gov' : $host;
  }

  /**
   * Site addresses, cleaned, sorted and once each.
   *
   * @return string[]
   *   For example ['health.mecknc.gov'].
   */
  public static function clean(mixed $sites): array {
    $out = [];
    foreach (is_array($sites) ? $sites : [] as $site) {
      $site = is_string($site) ? strtolower(trim($site)) : '';
      if ($site !== '' && strlen($site) <= 253 && preg_match('/^[a-z0-9][a-z0-9.-]*$/', $site)) {
        $out[$site] = $site;
      }
    }
    sort($out);
    return array_values($out);
  }

  /**
   * The sites a block keeps to; NULL for every site.
   *
   * @return string[]|null
   *   Site addresses, or NULL.
   */
  public static function fromConfig(array $config, string $source): ?array {
    if (!in_array($source, self::SOURCES, TRUE)) {
      return NULL;
    }
    return match (self::choice($config)) {
      self::AUTO => self::current(\Drupal::request()->getHost()),
      self::CHOSEN => self::clean($config['sites'] ?? []),
      default => NULL,
    };
  }

  /**
   * A block's choice.
   *
   * A new block starts on Automatic. A block saved before 1.9.0 has no choice
   * and goes on listing every site until someone changes it.
   */
  public static function choice(array $config): string {
    $choice = (string) ($config['sites_from'] ?? '');
    if (in_array($choice, [self::AUTO, self::ALL, self::CHOSEN], TRUE)) {
      return $choice;
    }
    return ($config['source'] ?? '') === '' ? self::AUTO : self::ALL;
  }

  /**
   * The addresses of the site at a host: its own and its live one.
   *
   * @return string[]
   *   For example ['health.mecknc.gov'].
   */
  public static function current(string $host): array {
    $sites = [self::key('https://' . $host)];
    if (str_ends_with($host, '.ahdev.cloud')) {
      // An Acquia Cloud IDE's address is an ID: its site name tells which
      // site it is a copy of; www when the name is not a department's.
      return self::clean([...$sites, self::byName((string) \Drupal::config('system.site')->get('name')) ?? 'www.mecknc.gov']);
    }
    $name = function_exists('meck_meo_site_key') ? (string) meck_meo_site_key($host) : '';
    if (preg_match('/^[a-z0-9]+$/', $name)) {
      $live = array_key_exists($name, LiveHosts::EXCEPTIONS) ? LiveHosts::EXCEPTIONS[$name] : $name;
      // A live address is already right (dss.mecknc.gov is not Stage's "dss").
      if ($live !== NULL && !preg_match('/^' . $name . '\.mecknc\.gov$/', $host)) {
        $sites[] = $live . '.mecknc.gov';
      }
    }
    return self::clean($sites);
  }

  /**
   * Every address an item has: its own, then the same item on other sites.
   *
   * @return string[]
   *   Addresses.
   */
  public static function urls(array $item): array {
    return array_values(array_filter(array_map('strval', [$item['url'] ?? '', ...(array) ($item['also'] ?? [])])));
  }

  /**
   * The items on the chosen sites.
   *
   * A service published on two sites is listed once. When only its second
   * site is chosen, it is listed with that site's address.
   *
   * @param array[] $items
   *   Snapshot items.
   * @param string[]|null $sites
   *   Site addresses; NULL for every site.
   */
  public static function filter(array $items, ?array $sites): array {
    if ($sites === NULL) {
      return $items;
    }
    $wanted = array_flip($sites);
    $out = [];
    foreach ($items as $item) {
      foreach (self::urls($item) as $i => $url) {
        if (isset($wanted[self::key($url)])) {
          if ($i > 0) {
            $item['url'] = $url;
            $item['id'] = PopularItems::key($url);
          }
          $out[] = $item;
          break;
        }
      }
    }
    return $out;
  }

  /**
   * The ?sites= part of the suggestions and counts addresses.
   */
  public static function parameters(?array $sites): array {
    return $sites === NULL ? [] : ['sites' => implode(',', $sites)];
  }

  /**
   * The sites a suggestions or counts request asks for; NULL for all.
   */
  public static function fromParameter(mixed $value): ?array {
    return is_string($value) ? self::clean(array_slice(explode(',', $value), 0, 200)) : NULL;
  }

  /**
   * The sites to offer: address => "Public Health: health.mecknc.gov (42)".
   *
   * @param array[] $items
   *   The listing's saved copy.
   * @param string[] $saved
   *   Sites already chosen, always offered.
   */
  public static function options(array $items, array $saved = []): array {
    $counts = [];
    foreach ($items as $item) {
      foreach (array_unique(array_map([self::class, 'key'], self::urls($item))) as $site) {
        if ($site !== '') {
          $counts[$site] = ($counts[$site] ?? 0) + 1;
        }
      }
    }
    $names = self::names();
    // No copy yet: the County's department list, by its web addresses.
    $sites = $counts ? array_keys($counts) : array_filter(array_keys($names), static fn($s) => str_ends_with((string) $s, '.mecknc.gov'));
    $out = [];
    foreach (array_unique([...$sites, ...self::clean($saved)]) as $site) {
      $label = $names[$site] ?? '';
      $out[$site] = ($label !== '' ? $label . ': ' : '') . $site
        . ($counts ? ' (' . (isset($counts[$site]) ? $counts[$site] : 'no services now') . ')' : '');
    }
    natcasesort($out);
    return $out;
  }

  /**
   * Site names by address, from the County's department list.
   *
   * @return array<string, string>
   *   Address => name.
   */
  public static function names(): array {
    $names = ['www.mecknc.gov' => 'Mecklenburg County'];
    if (method_exists(ServiceSource::class, 'departmentSites')) {
      foreach (ServiceSource::departmentSites() as $host => $name) {
        $names[self::key('https://' . $host)] ??= $name;
      }
    }
    return $names;
  }

  /**
   * The address of the site with a name, or NULL.
   *
   * "Public Information Department" is the list's "Public Information".
   */
  public static function byName(string $name): ?string {
    $plain = static fn(string $s): string => trim((string) preg_replace('/\b(?:mecklenburg|county|department|office|of|the)\b|[^a-z0-9]+/', ' ', mb_strtolower($s)));
    $words = static fn(string $s): string => (string) preg_replace('/\s+/', ' ', $plain($s));
    if ($words($name) === '') {
      return NULL;
    }
    foreach (self::names() as $site => $label) {
      if ($words($label) === $words($name)) {
        return $site;
      }
    }
    return NULL;
  }

  /**
   * Sites as choices: address => "Public Health: health.mecknc.gov".
   */
  public static function labels(array $sites, array $saved = []): array {
    $names = self::names();
    $sites = $sites ?: array_filter(array_keys($names), static fn($s) => str_ends_with((string) $s, '.mecknc.gov'));
    $out = [];
    foreach (array_unique([...array_values($sites), ...self::clean($saved)]) as $site) {
      $out[$site] = (isset($names[$site]) ? $names[$site] . ': ' : '') . $site;
    }
    natcasesort($out);
    return $out;
  }

  /**
   * The "Services from" settings of a block form.
   */
  public static function formElements(array $config, array $items, TranslatableMarkup $note): array {
    $saved = self::clean($config['sites'] ?? []);
    $service = [];
    foreach (self::SOURCES as $source) {
      $service[] = ['value' => $source];
    }
    return [
      'sites_from' => [
        '#type' => 'radios',
        '#title' => new TranslatableMarkup('Services from'),
        '#options' => [
          self::AUTO => new TranslatableMarkup('Automatic: this site only'),
          self::ALL => new TranslatableMarkup('All County sites'),
          self::CHOSEN => new TranslatableMarkup('Chosen sites'),
        ],
        '#default_value' => self::choice($config),
        '#description' => $note,
        '#states' => ['visible' => [':input[name="settings[source]"]' => $service]],
      ],
      'sites' => [
        '#type' => 'checkboxes',
        '#title' => new TranslatableMarkup('Sites'),
        '#options' => self::options($items, $saved),
        '#default_value' => $saved,
        '#description' => new TranslatableMarkup('Every County site that has a service, with how many it has. The list updates by itself.'),
        '#states' => ['visible' => [
          ':input[name="settings[source]"]' => $service,
          ':input[name="settings[sites_from]"]' => ['value' => self::CHOSEN],
        ]],
      ],
    ];
  }

  /**
   * "Chosen sites" needs at least one site.
   */
  public static function validate(FormStateInterface $form_state): void {
    if (in_array($form_state->getValue('source'), self::SOURCES, TRUE)
      && $form_state->getValue('sites_from') === self::CHOSEN
      && !self::clean(array_filter((array) $form_state->getValue('sites')))) {
      $form_state->setErrorByName('sites', new TranslatableMarkup('Choose at least one site, or pick All County sites.'));
    }
  }

  /**
   * The submitted settings.
   */
  public static function submitted(array $values): array {
    $choice = self::choice(array_intersect_key($values, ['sites_from' => 1]));
    return [
      'sites_from' => $choice,
      'sites' => $choice === self::CHOSEN ? self::clean(array_filter((array) ($values['sites'] ?? []))) : [],
    ];
  }

}
