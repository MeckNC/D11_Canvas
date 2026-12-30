<?php

declare(strict_types=1);

namespace Drupal\meck_listing_filter;

/**
 * Stage site addresses and the live addresses they stand for (1.6.0).
 *
 * A MEO Stage or Dev site (<site>-mecklenburgmeostage.prod.acquia-sites.com)
 * is live at <site>.mecknc.gov, except the sites below (Mike, Dec. 4, 2026;
 * the same list as scripts/meck-content-compare.php). Any other address is
 * already a live one and is used as it is.
 */
final class LiveHosts {

  /**
   * Stage site => live name before .mecknc.gov; NULL: no live site.
   */
  public const EXCEPTIONS = [
    'county' => 'www',
    'countynews' => 'news',
    'hlc' => 'hl',
    'parks' => 'parkandrec',
    'aq' => 'airquality',
    'aud' => 'audit',
    'covid19' => 'covid-19',
    'dssmain' => 'dss',
    'dss' => 'cfas',
    'ele' => 'vote',
    'esp2' => 'esp',
    'meckeffect' => 'themeckeffect',
    'mswcd' => 'conserve',
    'omb' => 'budget',
    'photos' => 'media',
    'recycle' => 'wipeoutwaste',
    'tao' => 'tax',
    'spe' => 'strategy',
    'stormwater' => 'stormwaterservices',
    'template' => NULL,
    'hub' => NULL,
    'qol' => NULL,
  ];

  /**
   * The live address for a host, or NULL when the Stage site has none.
   */
  public static function live(string $host): ?string {
    $host = strtolower(trim($host));
    if (!preg_match('/^([a-z0-9]+)-mecklenburgmeo(?:stage|dev|test)\.prod\.acquia-sites\.com$/', $host, $m)) {
      return $host !== '' ? $host : NULL;
    }
    $site = $m[1];
    if (array_key_exists($site, self::EXCEPTIONS)) {
      return self::EXCEPTIONS[$site] === NULL ? NULL : self::EXCEPTIONS[$site] . '.mecknc.gov';
    }
    return $site . '.mecknc.gov';
  }

}
