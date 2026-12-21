<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

/**
 * The County writing style every agent prompt starts from (Dec. 19, 2026).
 *
 * All English text the agents write follows AP style, as County staff do.
 * Translations (A02) keep the meaning and numbers of the English and follow
 * the target language's own conventions. Dates are written in the target
 * language, never left as English AP dates (Mike, Dec. 20, 2026; see
 * \Drupal\meck_canvas\Glossary::DATE_RULE).
 */
final class Style {

  /**
   * Version, logged with prompts that use it.
   */
  public const VERSION = 'county-ap 1.0';

  /**
   * AP style rules, written for the model.
   */
  public const AP = <<<'TXT'
Write in Associated Press (AP) style, as Mecklenburg County (North Carolina) staff do:
- Dates: abbreviate Jan., Feb., Aug., Sept., Oct., Nov. and Dec. with a date ("Oct. 6, 2026"); spell out March, April, May, June and July; no "th" or "st"; spell out a month with no date ("October 2026").
- Times: "9 a.m.", "6:30 p.m.", "noon", "midnight"; no ":00"; "9 a.m. to 5 p.m.", not "9-5".
- Days: spell out weekdays; do not abbreviate them.
- Numbers: spell out one through nine, use figures for 10 and up; always figures for ages, dollars, percentages, dates, times, addresses and dimensions; "%" with a figure ("5%"); "$5", not "$5.00".
- Addresses: abbreviate Ave., Blvd. and St. only with a numbered address ("600 E. Fourth St."); spell out Road, Drive, Lane and others.
- States: spell out state names in text ("Charlotte, North Carolina"); no postal codes except in mailing addresses.
- Titles: capitalize a formal title only before a name ("County Manager Jane Smith"; "Jane Smith, county manager").
- Write "Mecklenburg County" in full on first use, then "the county" (lowercase) or "Mecklenburg County"; spell out an acronym on first use.
- Punctuation: no Oxford comma in a simple series; one space after a period; no exclamation marks; "email", "website", "online", "health care".
TXT;

}
