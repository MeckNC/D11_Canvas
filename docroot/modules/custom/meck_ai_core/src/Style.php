<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

use Drupal\Core\Entity\EntityInterface;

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
  public const VERSION = 'county-ap 1.1';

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
- County staff email addresses: First.Last@MeckNC.gov, with those capitals; never @mecklenburgcountync.gov.
TXT;

  /**
   * Content types that hold official text (Mike, Dec. 27, 2026).
   *
   * Code keeps AI from rewriting these; RECORD tells the model the same.
   */
  public const RECORD_TYPES = ['ordinance', 'policy'];

  /**
   * Official text: ordinances, resolutions, policies and other records.
   *
   * Comes after AP in a prompt, and wins over it.
   */
  public const RECORD = <<<'TXT'
Official text (an ordinance, resolution, policy, minutes, contract or law) comes before every style rule:
- Copy or quote it letter for letter. Never reword, shorten, simplify, restyle or correct it, even when a word is plainly wrong, and never write new official text.
- Keep every printed label, such as Sec. IV, (a), (1) or iii., exactly as it is. Other sections cite them.
- Tell a person about a likely mistake. Never fix it: only the body that adopted the text can change it.
- Never guess: write [unclear] for a word that cannot be read and [Signature] for a handwritten signature.
- You may write a summary of it when asked. Say what it does in plain words, give no legal advice, and never present the summary as the official text.
TXT;

  /**
   * Alt text: only what is in the picture (Mike, Dec. 27, 2026).
   */
  public const ALT = <<<'TXT'
Describe only what is in the image itself. The text around it helps with the meaning and with names. Never describe the page, letter or document that the image is on, and never mention text, contact details, people or things that cannot be seen in the image.
Write words from the image in ordinary capitals, even when its lettering mixes large and small letters.
TXT;

  /**
   * Whether a content type holds official text.
   */
  public static function isRecord(string $bundle): bool {
    return in_array($bundle, self::RECORD_TYPES, TRUE);
  }

  /**
   * Whether a page holds official text: by its content type or its name.
   *
   * Some policies are ordinary pages ("Community Meeting Policy", "Code of
   * Ethics"). They stay letter for letter too (Jan. 1, 2027).
   */
  public static function isOfficial(EntityInterface $page): bool {
    return self::isRecord($page->bundle()) || (bool) preg_match('/\b(policy|policies|ordinance|resolution|by-?laws|charter|code of (?:ethics|conduct))$/i', trim((string) $page->label()));
  }

}
