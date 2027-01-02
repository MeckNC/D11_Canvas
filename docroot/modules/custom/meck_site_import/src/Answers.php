<?php

declare(strict_types=1);

namespace Drupal\meck_site_import;

/**
 * What was decided, site by site, for the few things code cannot know.
 *
 * Kept here so that bringing a site over again gives the same page.
 */
final class Answers {

  /**
   * Links to pages that are gone: site => lower-case path => the live page to
   * go to instead. Empty: the link comes off and its words stay.
   */
  private const LINKS = [
    // Mike, Jan. 1, 2027.
    'bocc' => [
      '/node/271' => '/arthur-griffin',
      '/town-hall-policy' => '/Community-Meeting-Policy',
    ],
    // Where the live site sends these. 531 is not published.
    'aq' => [
      '/education-engagement/air-pollution-reduction-tips' => '/education-engagement/sources-reduction-tips',
      '/data/aqi' => '/aqi',
      '/service/aqhelp' => '/service/get-help-air-quality-concern',
      '/aqhelp' => '/service/get-help-air-quality-concern',
      '/node/311' => '/service/get-help-air-quality-concern',
      '/regulated-industry/compliance-assistance' => '/compliance',
      '/node/531' => '',
    ],
  ];

  /**
   * Live pages that get another content type: site => live number => type.
   */
  private const TYPES = [
    // Advisory Board Appointment Policy, Community Meeting Policy and Code of
    // Ethics. Mike, Jan. 1, 2027.
    'bocc' => [216 => 'policy', 226 => 'policy', 196 => 'policy'],
    // The director's page was saved as a service.
    'afm' => [166 => 'meck_page'],
  ];

  /**
   * Live pages that stay behind: site => live number => why. Links to them
   * come off, and their words stay.
   */
  private const LEAVE = [
    // Elaine Powell, Pat Cotham, Vilma D. Leake and Laura Meier. Mike, Jan. 1,
    // 2027.
    'bocc' => [
      256 => 'a former commissioner',
      266 => 'a former commissioner',
      276 => 'a former commissioner',
      286 => 'a former commissioner',
    ],
    // Services: setup notes for staff, left from the template site.
    // Events: empty on the live site, and not in its menu. Mike, Jan. 1, 2027.
    'afm' => [76 => 'a 404, test or template page', 156 => 'an empty page'],
    // About: about the Public Information Department, left from the template
    // site. MeckTV, and a Public Health building: the same. Services: an
    // automatic list, not in the menu.
    'aq' => [
      41 => 'a 404, test or template page',
      76 => 'a 404, test or template page',
      116 => 'a 404, test or template page',
      641 => 'a 404, test or template page',
      // "Odor, Dust, & Visible Emission Complaints": "Get Help with an Air
      // Quality Concern" says the same and is newer. Mike, Jan. 1, 2027.
      311 => 'an older copy of another page',
    ],
    // "Women, Infants and Children (WIC) - Cloned": a copy, hidden from search.
    // Mike, Jan. 1, 2027.
    'health' => [3251 => 'a copy of another page'],
  ];

  /**
   * Pages on other websites that are gone: part of the address. The link or
   * button comes off.
   */
  private const DEAD = [
    // "Performance Data" on the page of the director of Asset and Facility
    // Management. "Can't access this content?" on Jan. 1, 2027.
    'hub.arcgis.com/pages/ba3774d3100e45ebb017f7d06c8a635f',
    // Air Quality, all "Content Unavailable" or 404 on Jan. 1, 2027: three
    // presentations of the 2024 forum, and EPA's Advance Program.
    'mecknc.widen.net/s/lv6xqc66lb/',
    'mecknc.widen.net/s/h9xmv7kqpd/',
    'mecknc.widen.net/s/q5wwrqfmqq/',
    'www.epa.gov/advance/basic-information',
  ];

  /**
   * Addresses that changed: part of the old one => the new one. Checked on Jan.
   * 1, 2027.
   */
  private const MOVED = [
    'mecknc.widen.net/s/wgpmspgfns/' => 'https://mecknc.widen.net/s/5hg8rdkgmm/air-5yr-network-assessment',
    'mecknc.widen.net/s/jmtxfvdknl/' => 'https://mecknc.widen.net/s/xzhtdh5bdd/air-annual-monitoring-network-plan',
    'mecknc.widen.net/s/xtpgdjx8z9/' => 'https://mecknc.widen.net/s/hltjwbbcgn/2019-asbestos-neshapbrochure',
    'www.scdhec.gov/HomeAndEnvironment/Air' => 'https://des.sc.gov/programs/bureau-air-quality',
    'deq.nc.gov/about/divisions/energy-mineral-land-resources/weatherization-assistance-program' => 'https://www.deq.nc.gov/energy-climate/state-energy-office/weatherization-assistance-program',
    'www.sharetheridenc.org/' => 'https://goperks.org/',
    'epicweb.mecklenburgcountync.gov/Source/Map/ViewMap.aspx' => 'https://mcaq-public.govonlinesaas.com/pub/pub-rcd/home',
    'www.mecknc.gov/LUESA/AirQuality/MobileSources/Pages/HeavyDutyIdling.aspx' => 'https://airquality.mecknc.gov/Vehicles-Equipment/idling',
  ];

  public static function moved(string $url): ?string {
    foreach (self::MOVED as $old => $new) {
      if (stripos($url, $old) !== FALSE) {
        return $new;
      }
    }
    return NULL;
  }

  /**
   * Words for links that said only "here" or an address: site => part of the
   * address => words.
   */
  private const LINK_WORDS = [
    'aq' => [
      '/FAR' => 'on our Contests page',
      'servicerequest.charlottenc.gov' => 'on the city’s service request page',
      '/education-engagement/asbestos' => 'on our Asbestos page',
      '/regulated-industry/asbestos-neshap' => 'our Asbestos NESHAP page',
      '/node/186' => 'on our Air Quality Data page',
      'arcg.is/zXnrq3' => 'on the historical stations map',
      'epa.gov/ozone-pollution' => 'EPA’s ozone pollution page',
      'epa.gov/pm-pollution' => 'EPA’s particulate matter pollution page',
      'epa.gov/co-pollution' => 'EPA’s carbon monoxide pollution page',
      'epa.gov/so2-pollution' => 'EPA’s sulfur dioxide pollution page',
      'epa.gov/no2-pollution' => 'EPA’s nitrogen dioxide pollution page',
      'epa.gov/lead-air-pollution' => 'EPA’s lead air pollution page',
    ],
  ];

  public static function linkWords(string $site, string $href): string {
    foreach (self::LINK_WORDS[$site] ?? [] as $part => $words) {
      if (str_contains($href, $part)) {
        return $words;
      }
    }
    return '';
  }

  /**
   * Sites approved before a rule came that changes tables of staff, dates and
   * bold lines. They stay as approved.
   */
  public static function tables(string $site): bool {
    return in_array($site, ['bocc', 'afm'], TRUE);
  }

  public static function dead(string $url): bool {
    return array_filter(self::DEAD, static fn(string $part): bool => str_contains($url, $part)) !== [];
  }

  public static function leave(string $site, int $nid): ?string {
    return self::LEAVE[$site][$nid] ?? NULL;
  }

  public static function type(string $site, int $nid): ?string {
    return self::TYPES[$site][$nid] ?? NULL;
  }

  /**
   * New titles: site => live number => title. The address stays.
   */
  private const TITLES = [
    // The title in the live banner. Mike, Jan. 1, 2027.
    'bocc' => [
      201 => 'County Ordinances',
    ],
  ];

  public static function title(string $site, int $nid, string $title): string {
    // Subscribe, on every site. Mike, Jan. 1, 2027.
    $title = preg_match('/^subscribe to receive e-?mails?$/i', $title) ? 'Subscribe to Mecklenburg County' : $title;
    return self::TITLES[$site][$nid] ?? $title;
  }

  /**
   * New summaries: site => live number => words.
   */
  private const SUMMARIES = [
    // The live one is "ewd". Mike, Jan. 1, 2027.
    'bocc' => [
      201 => 'Research and review Mecklenburg County ordinances.',
      // Live: two typos, and too long for a search result.
      16 => 'The Mecklenburg Board of County Commissioners is the governing body of Mecklenburg County. Its nine members are elected in November of even-numbered years.',
      // The live one is "go".
      166 => 'See what each committee of the Mecklenburg Board of County Commissioners does.',
      // The live one is about the fiscal year 2022 budget.
      176 => 'Responsible for recommending how to use the money budgeted for equity investments.',
      // Commissioners: for search results only. The title band shows the
      // office. No roles such as chair, and no population, which go out of date.
      251 => 'George Dunlap represents District 3 on the Mecklenburg Board of County Commissioners. He was first elected in 2008.',
      261 => 'Leigh Altman is an at-large member of the Mecklenburg Board of County Commissioners, representing all of Mecklenburg County.',
      281 => 'Mark Jerrell represents District 4, in eastern Mecklenburg County, on the Board of County Commissioners. He was first elected in 2018.',
      291 => 'Susan Rodriguez-McDowell represents District 6, in southern Mecklenburg County, on the Board of County Commissioners. She was first elected in 2018.',
      321 => 'Yvette Townsend-Ingram is an at-large member of the Mecklenburg Board of County Commissioners. She was first elected in 2024.',
      351 => 'Arthur Griffin is an at-large member of the Mecklenburg Board of County Commissioners. He was first elected in 2022.',
      356 => 'Morris “Mac” McAdoo represents District 1, in northern Mecklenburg County, on the Board of County Commissioners. He was first elected in 2026.',
      361 => 'Charles DeLoach represents District 5, in southern Mecklenburg County, on the Board of County Commissioners. He was first elected in 2026.',
      366 => 'Monifa “Mo” Drayton represents District 2, in western Mecklenburg County, on the Board of County Commissioners. She was first elected in 2026.',
      // It was the same as the first paragraph.
      211 => 'Standards and a template for presentations to the Board.',
      326 => 'Recommendations to improve the health and well-being of Mecklenburg County seniors.',
    ],
    'afm' => [
      16 => 'Mecklenburg County Asset and Facility Management buys and manages County real estate and designs, builds and maintains County buildings.',
      41 => 'What each part of Asset and Facility Management does.',
      166 => 'Mark P. Hahn is the director of Mecklenburg County Asset and Facility Management.',
    ],
    // Live: empty, cut off, a list, or not a full sentence.
    'aq' => [
      121 => 'Leslie Rhodes is the director of Mecklenburg County Air Quality.',
      186 => 'See the air quality in Mecklenburg County now, with readings from each monitoring station, weather, a camera and a map.',
      246 => 'Where air pollution in Mecklenburg County comes from, and what you can do to reduce it.',
      286 => 'The Air Quality Commission promotes the protection, preservation and enhancement of the air in Mecklenburg County.',
      386 => 'Air Quality news and hot topics.',
      406 => 'An annual meeting on how Mecklenburg County meets and maintains the health-based National Ambient Air Quality Standards.',
      426 => 'Pay Air Quality fees online: annual administering invoices, asbestos NESHAP, registrations, applications and penalties.',
      466 => 'Resources that may help with your air pollution needs and concerns.',
      571 => 'The federal Risk Management Program requires facilities that use extremely hazardous substances to have a plan to prevent chemical accidents.',
      581 => 'Title V air quality permits issued in the previous 12 months.',
      591 => 'Forms for air quality permits, registration, notices and reports.',
      606 => 'Mecklenburg County Air Quality monitors the air, runs programs to reduce emissions, and oversees permits and compliance.',
      631 => 'Compliance assistance workshops and other training for industry from Mecklenburg County Air Quality.',
      656 => 'Use MeckAIR to apply for air permits, submit compliance and emission reports, and pay air quality invoices online.',
    ],
  ];

  public static function summary(string $site, int $nid): ?string {
    return self::SUMMARIES[$site][$nid] ?? NULL;
  }

  /**
   * Pages where a bold line above a list is a heading: site => title pattern.
   */
  private const LABELS = [
    // "Members" and "Committee Staff." Mike, Jan. 1, 2027.
    'bocc' => '/\bCommittee\b/',
    'afm' => '/\bHahn\b/',
    'aq' => '/\bRhodes\b/',
  ];

  public static function labels(string $site, string $title): bool {
    return isset(self::LABELS[$site]) && preg_match(self::LABELS[$site], $title) === 1;
  }

  /**
   * What an events listing says when it has none: site => words.
   */
  private const NO_EVENTS = [
    // Mike, Jan. 1, 2027.
    'bocc' => 'No Meetings Currently Scheduled',
  ];

  public static function noEvents(string $site): string {
    return self::NO_EVENTS[$site] ?? '';
  }

  /**
   * Sites whose sections are all white, whatever their live color.
   */
  private const WHITE = [
    // Mike, Jan. 1, 2027.
    'bocc',
    'afm',
    'aq',
  ];

  public static function white(string $site): bool {
    return in_array($site, self::WHITE, TRUE);
  }

  /**
   * Typos and dated wording on live pages to correct: site => live number => wrong => right.
   *
   * Never in official text.
   */
  private const TYPOS = [
    // Advisory Boards. Mike, Jan. 1, 2027.
    'bocc' => [
      76 => ['suporting' => 'supporting', 'value value' => 'value'],
      // Contact: her address as on her own page.
      331 => [
        'Yvette.Townsend-Ingram@' => 'Yvette.TownsendIngram@',
        'commissionercfor' => 'commissioner for',
        'inquries' => 'inquiries',
      ],
      // Clerk: two phone numbers and emails as on Contact, and a clearer icon for "Sign
      // Up to Speak".
      246 => [
        '980-704-7894' => '980-314-2914',
        '980-314-2855' => '704-572-0048',
        'Andrea.Stradford@mecklenburgcountync.gov' => 'Andrea.Stradford@MeckNC.gov',
        'barbara.felder@mecklenburgcountync.gov' => 'Barb.Felder@MeckNC.gov',
        'podium' => 'microphone',
      ],
      // Wording that does not go out of date. Mike, Jan. 1, 2027.
      281 => ['is serving his fifth term representing District 4' => 'represents District 4'],
      251 => [
        'is currently the president of' => 'has served as president of',
        'currently sits on various boards' => 'has served on various boards',
      ],
      261 => ['Altman currently serves on' => 'Altman has served on'],
      321 => ['Priorities for Yvette in her first term on' => 'Priorities for Yvette on'],
      // Past and Present Commissioners.
      316 => [
        '2010 - 2024' => '2010 - Present',
        'Dec2, 1996' => 'Dec. 2, 1996',
        'Dec.r 5, 1994' => 'Dec. 5, 1994',
        'Dec. 8, 2020 Dec. 5, 2022' => 'Dec. 8, 2020 - Dec. 5, 2022',
      ],
    ],
    'afm' => [
      16 => ['parks, and greenways' => 'parks and greenways'],
      41 => ['service areas:.' => 'service areas:'],
      166 => ['American institute of Architects' => 'American Institute of Architects'],
    ],
    'aq' => [
      // For the director card.
      121 => ['Leslie Rhodes, Division Director' => 'Leslie Rhodes, Air Quality Director'],
      106 => ['launched an innovated air' => 'launched an innovative air'],
      241 => ['TheMagicSchoolBus Video' => 'The Magic School Bus video', 'ElAutobusMagico Video' => 'El Autobús Mágico video (Spanish)', 'ineterested' => 'interested'],
      366 => ['Ground Level Ozone image' => 'Ozone formation: sunlight plus nitrogen oxides plus volatile organic compounds equals ozone'],
      441 => ['November 5,2025' => 'November 5, 2025'],
      591 => ['Section B -Process' => 'Section B - Process'],
      181 => ['has seen sustain improvement' => 'has seen sustained improvement'],
      631 => ['Permitting ans Enforcement' => 'Permitting and Enforcement', 'Accidentally Prepared- A Workshop' => 'Accidentally Prepared: A Workshop'],
      216 => ['tracked in real-time and in communicated using' => 'tracked in real time and communicated using'],
      286 => ["receive the AQC's month agenda" => "receive the AQC's monthly agenda"],
      476 => ['on the basis of color, or national origin' => 'on the basis of race, color or national origin'],
      406 => ['North Carolina Division of Air Quality was provided' => 'North Carolina Division of Air Quality were provided'],
    ],
  ];

  /**
   * Headings at a level that is not that of the ones beside them: site =>
   * live number => heading => level.
   */
  private const LEVELS = [
    'aq' => [
      446 => ["Electronic Reporting Through EPA's CDX System" => 2, 'Stack Testing' => 2],
      451 => ['How Does MCAQ Regulate Stationary Engines?' => 2],
      461 => ['Drycleaner Registration Information' => 2, 'Dry Cleaner Application Forms' => 2, 'Applicable Regulations' => 2, 'Helpful Information' => 2],
    ],
  ];

  public static function level(string $site, int $nid, string $heading): ?int {
    return self::LEVELS[$site][$nid][str_replace("\u{2019}", "'", $heading)] ?? NULL;
  }

  public static function typos(string $site, int $nid, string $text): string {
    return strtr($text, self::TYPOS[$site][$nid] ?? []);
  }

  /**
   * Accordion panels to add: site => live number => the panel they go above =>
   * title => HTML.
   */
  private const PANELS = [
    // Past and Present Commissioners. Sworn in on Dec. 2, 2024, and Dec. 7,
    // 2026: pi.mecknc.gov/top-stories/top-stories-dec-4-2024 and the County's
    // news of Dec. 8, 2026. Mike, Jan. 1, 2027.
    'bocc' => [
      316 => [
        'Dec. 6, 2022 - Dec. 2, 2024' => [
          'Dec. 7, 2026 - Present' => '<ul>'
          . '<li><a href="/mark-jerrell">Mark D. Jerrell</a> (D) District 4 – Chair</li>'
          . '<li><a href="/leigh-altman">Leigh Altman</a> (D) (At-Large) – Vice Chair</li>'
          . '<li><a href="/arthur-griffin">Arthur Griffin</a> (D) (At-Large)</li>'
          . '<li><a href="/yvette-townsend-ingram">Yvette Townsend-Ingram</a> (D) (At-Large)</li>'
          . '<li><a href="/morris-mcadoo">Morris McAdoo</a> (D) District 1</li>'
          . '<li><a href="/monifa-drayton">Monifa Drayton</a> (D) District 2</li>'
          . '<li><a href="/george-dunlap">George Dunlap</a> (D) District 3</li>'
          . '<li><a href="/charles-deloach">Charles DeLoach</a> (D) District 5</li>'
          . '<li><a href="/susan-rodriguez-mcdowell">Susan Rodriguez-McDowell</a> (D) District 6</li>'
          . '</ul>',
          'Dec. 2, 2024 - Dec. 7, 2026' => '<ul>'
          . '<li><a href="/mark-jerrell">Mark D. Jerrell</a> (D) District 4 – Chair</li>'
          . '<li><a href="/leigh-altman">Leigh Altman</a> (D) (At-Large) – Vice Chair</li>'
          . '<li><a href="/arthur-griffin">Arthur Griffin</a> (D) (At-Large)</li>'
          . '<li><a href="/yvette-townsend-ingram">Yvette Townsend-Ingram</a> (D) (At-Large)</li>'
          . '<li>Elaine Powell (D) District 1</li>'
          . '<li>Vilma D. Leake (D) District 2</li>'
          . '<li><a href="/george-dunlap">George Dunlap</a> (D) District 3</li>'
          . '<li>Laura J. Meier (D) District 5</li>'
          . '<li><a href="/susan-rodriguez-mcdowell">Susan Rodriguez-McDowell</a> (D) District 6</li>'
          . '</ul>',
        ],
      ],
    ],
  ];

  public static function panels(string $site, int $nid, string $above): array {
    return self::PANELS[$site][$nid][$above] ?? [];
  }

  /**
   * Scripts made for one page that are not needed: site => words in the script.
   */
  private const NO_SCRIPT = [
    // The home page's banner. Mike, Jan. 1, 2027.
    'bocc' => ['fm-banner-root'],
  ];

  /**
   * Websites that may be shown inside a page.
   */
  private const FRAMES = [
    // The boards directory. Mike, Jan. 1, 2027.
    'granicus.com',
    // Readings of the Air Quality Learning Station.
    'meck-sus-aqls-web-tst.azurewebsites.net',
  ];

  /**
   * Titles for image cards that had only words: site => how the words start =>
   * title.
   */
  private const CARD_TITLES = [
    'aq' => [
      'Telework' => 'Change Your Commute',
      'Bring your lunch' => 'Bring Your Lunch',
      'Plan ahead' => 'Combine Trips',
      'Help reduce idling' => 'Avoid Idling',
      'Keep vehicles' => 'Maintain Your Vehicle',
      'Use electric' => 'Mow Green',
      'Buy energy efficient' => 'Use LED Lighting',
      'Turn off lights' => 'Turn Off Lights',
      'Never burn trash' => 'Never Burn Trash',
      'Install programmable' => 'Use a Programmable Thermostat',
    ],
  ];

  public static function cardTitle(string $site, string $text): string {
    foreach (self::CARD_TITLES[$site] ?? [] as $start => $title) {
      if (str_starts_with($text, $start)) {
        return $title;
      }
    }
    return '';
  }

  /**
   * Meck components for things that were scripts or other websites' frames.
   *
   * Site => live number => pattern in the old component => what it is now and
   * the new blocks. No blocks: it is left out, because the new component has
   * it already.
   *
   * @return array{0: string, 1: array, 2?: string}|null
   *   The name of the new component, its blocks, and why there are none.
   */
  public static function instead(string $site, int $nid, string $json): ?array {
    if ($site !== 'aq') {
      return NULL;
    }
    $block = static fn(string $id, string $heading, string $level, array $more = []): array => [[$id, ['heading' => $heading, 'heading_level' => $level] + $more]];
    $gone = ['', []];
    $script = ['', [], 'Left out: a script that is no longer needed'];
    $all = [
      // Air Quality Data.
      186 => [
        'aq-dial-widget' => ['Current AQI indicator', $block('maq_current', 'Air Quality Index Now', '2', [
          'display_style' => 'dial',
          'intro' => 'Mecklenburg County Air Quality maintains a network of real-time, federally-approved monitoring stations that measure the amount of pollution in our outdoor air. The data collected from the monitoring stations is used to generate an Air Quality Index value that allows county residents to make informed decisions to protect their health.',
        ])],
        'Air Quality maintains a network' => $gone,
        '"Current Air Quality"' => $gone,
        'id=\\\\"currentaqi' => ['Monitoring-site AQI', $block('maq_stations', 'Current Air Quality', '2')],
        '"Meteorological Data"' => $gone,
        'Current Meterological Data' => ['Meteorological data', $block('maq_weather', 'Meteorological Data', '2')],
        '"Visibility Camera"' => $gone,
        'mecksusftp001' => ['Visibility camera', $block('maq_camera', 'Visibility Camera', '2')],
        'Example of Good Conditions|Good AQ Image|Visible Landmarks|Landmarks Image' => $gone,
        '<script' => $script,
        'Interactive Map of Air Quality' => ['Air quality station map', $block('maq_map', 'Interactive Map of Air Quality', '2')],
        'gispub\\.epa\\.gov' => $gone,
      ],
      // Education and Engagement.
      216 => [
        'aq-dial-widget' => ['Current AQI indicator', $block('maq_current', 'Air Quality Index Now', '2', ['display_style' => 'dial'])],
      ],
      // Air Pollution Sources & Reduction Tips: the numbers of the bar chart.
      246 => [
        'apexcharts' => ['Responsive table', [['responsive_table_builder', [
          'table' => self::numbers('Percent of each pollutant by type of source, Mecklenburg County, 2020', [
            ['Pollutant', 'On-road mobile', 'Non-road mobile', 'Area sources', 'Point sources'],
            ['Carbon monoxide (CO)', '50%', '45%', '4%', '1%'],
            ['Nitrogen dioxide (NO2)', '59%', '30%', '7%', '4%'],
            ['Particulate matter (PM2.5)', '6%', '8%', '81%', '5%'],
            ['Volatile organic compounds (VOC)', '16%', '19%', '58%', '7%'],
            ['Sulfur dioxide (SO2)', '17%', '58%', '7%', '18%'],
          ]) + ['chart' => 'stacked'],
          'width' => 'full',
          'heading_none' => TRUE,
        ]]]],
      ],
      // Recent AQI.
      306 => [
        '<script[^>]*recentcalendar|id=\\\\"calendar' => ['Recent AQI calendar', $block('maq_recent', 'Daily Air Quality Index', '2')],
        '<script|<table' => $script,
      ],
      // Monitoring Stations: small maps that Google maps replaced.
      361 => ['<script' => $script],
      // The home page.
      606 => [
        '"Air Quality Data"' => $gone,
        'aqiwidget' => ['Air quality', $block('meck_air_quality', 'Air Quality Data', '2')],
      ],
    ];
    foreach ($all[$nid] ?? [] as $pattern => $new) {
      if (preg_match("~$pattern~", $json)) {
        return $new;
      }
    }
    return NULL;
  }

  /**
   * A table with a heading for each row and column.
   */
  private static function numbers(string $caption, array $rows): array {
    foreach ($rows as $r => $row) {
      foreach ($row as $c => $text) {
        $rows[$r][$c] = ['text' => $text, 'type' => $r && $c ? 'td' : 'th', 'scope' => $r && $c ? 'auto' : ($r ? 'row' : 'col')];
      }
    }
    return ['caption' => $caption, 'caption_display' => 'visible', 'header_row' => TRUE, 'header_col' => TRUE, 'rows' => $rows];
  }

  /**
   * Alt text for pictures with none, or only a file name, in the DAM: DAM
   * number => words.
   */
  private const ALT = [
    'gncmkkvsze' => 'The nine members of the Mecklenburg Board of County Commissioners stand in a row outside the Meeting Chamber',
    'a3oqhvvnra' => 'Portrait of Commissioner Arthur Griffin',
    '6qtui32vub' => 'Portrait of Commissioner George Dunlap',
    'rnpobvyuhj' => 'Portrait of Commissioner Leigh Altman',
    'cdk2ih5xxq' => 'Portrait of Commissioner Mark Jerrell',
    'mlva7fhs5i' => 'Portrait of Commissioner Susan Rodriguez-McDowell',
    'qxzlhkl14x' => 'Portrait of Commissioner Yvette Townsend-Ingram',
    '8sps7mwgic' => 'Portrait of Elaine Powell',
    'ze330m4fmi' => 'Portrait of Vilma D. Leake',
    // The same pictures by their asset number, when the DAM has no alt text here.
    'd8e28bf3-7786-42f1-a308-4d085018f1e4' => 'Fresh Air Rides, Aug. 3-30. Cartoon of a road and sidewalk with a bus, bicyclist, scooters, a carpool and walkers',
    // Air Quality.
    '97a2069d-d66c-4c5d-bbe3-6690da482885' => 'Mecklenburg County Air Quality GRADE sticker: Funding for this equipment provided by Grants to Replace Aging Diesel Engines',
    'd08c72fc-cdcb-4ee1-b347-7d0a2f47c9e2' => 'The Friendship Park air monitor inside a chain-link fence next to a baseball field',
    '35717d7f-11d4-437b-9463-303d54ff89b3' => 'The Garinger High School air monitoring station, a fenced shelter with instruments on the roof and a tall mast',
    '4af19225-fe8f-4200-ac5a-c524d9854fb9' => 'The Ramblewood Park air monitor in a chain-link cage in a grass field',
    '21f21f9f-8414-4b0f-913c-3cf249f3b591' => 'The Remount air monitoring station, a fenced shelter with a tall mast next to a road',
    '7a4b9239-d108-4974-9cea-ea27f5e1a86a' => 'The University Meadows air monitoring station, a white shelter in a fence on a grass field',
    'e8fae3f9-2d99-4fcb-96c3-ea4ca8f9079f' => 'People at long tables watch two speakers at the 2024 Air Quality Forum',
    '497a31f4-a47d-4f60-8a52-96e5c776ab62' => 'The I-85 Equipment Drive air monitoring station, a fenced white trailer next to the highway',
    'dno4gcxl7d' => 'A microphone in front of a room of people',
    '9ernerzrcd' => 'A microphone in front of a room of people',
    'exsew2trqa' => 'Portrait of Laura Meier',
    'unncwadyat' => 'Portrait of Commissioner Morris McAdoo',
    'wyulpowcip' => 'Portrait of Commissioner Charles DeLoach',
    'zqgoujxuoi' => 'Portrait of Commissioner Monifa Drayton',
  ];

  /**
   * The party shown on a Commissioner card: name => party.
   *
   * The live site does not say. All nine won as Democrats on Nov. 3, 2026.
   */
  private const PARTY = [
    'Mark Jerrell' => 'democrat',
    'Leigh Altman' => 'democrat',
    'Arthur Griffin' => 'democrat',
    'Yvette Townsend-Ingram' => 'democrat',
    'Morris McAdoo' => 'democrat',
    'Monifa Drayton' => 'democrat',
    'George Dunlap' => 'democrat',
    'Charles DeLoach' => 'democrat',
    'Susan Rodriguez-McDowell' => 'democrat',
  ];

  public static function party(string $name): string {
    return self::PARTY[$name] ?? 'none';
  }

  /**
   * Phone and email for a Commissioner card when the person's page has none.
   *
   * New commissioners keep the phone of the person they replaced, which is also
   * what the live Contact page shows (Jan. 1, 2027). Email is
   * First.Last@MeckNC.gov.
   */
  private const CONTACT = [
    'Morris McAdoo' => ['phone' => '980-314-2876', 'email' => 'Morris.McAdoo@MeckNC.gov'],
    'Monifa Drayton' => ['phone' => '980-314-2875', 'email' => 'Monifa.Drayton@MeckNC.gov'],
    'Charles DeLoach' => ['phone' => '980-314-2877', 'email' => 'Charles.DeLoach@MeckNC.gov'],
  ];

  public static function contact(string $name): array {
    return self::CONTACT[$name] ?? [];
  }

  public static function alt(string $external): string {
    return self::ALT[strtolower($external)] ?? '';
  }

  /**
   * Where a link to a page that is gone goes, or NULL when nobody has said.
   */
  public static function link(string $site, string $path): ?string {
    return self::LINKS[$site][$path] ?? NULL;
  }

  public static function dropScript(string $site, string $code): bool {
    foreach (self::NO_SCRIPT[$site] ?? [] as $words) {
      if (str_contains($code, $words)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  public static function frame(string $url): bool {
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    foreach (self::FRAMES as $site) {
      if (str_starts_with($url, 'https://') && ($host === $site || str_ends_with($host, ".$site"))) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
