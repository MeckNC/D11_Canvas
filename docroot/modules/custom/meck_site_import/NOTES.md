# Notes for the next import

What was learned on each site, so that the next one starts right. Add a line with every fix.

## Before the import

- Turn AI off on the site, or publishing sets off translation of every page (BOCC, Jan. 1, 2027).
  `drush msip` no longer starts it, but other saves can.
- Ask about these at once: scripts made for one page, frames from other websites, links to pages that
  are gone. The answers go in `src/Answers.php`.
- Ask whether the live site is about to change (BOCC: new committees the week of Jan. 4). Do not
  approve those pages until it has: an approved page is never changed by the import.

## On Dev, Stage or production (not the sandbox)

- First a full copy of production, then the import, site by site (Mike, Jan. 1, 2027).
- Each site has its own address there, so its paths have no "/bocc" in front: set
  `$settings['meck_site_import_own_site']` to the site's key.
- Still to build: after that copy the old page already has the address, and the import skips it. It must become the
  new page in place, with the same node ID (`TypeMover`).
- Never correct an imported page by hand. Put the change in `src/Answers.php`, so that it comes along.

## Done by code for every site

- A page's own search and sharing settings come over, without the old addresses. The new page makes those from its path.
- Headings never skip a level, and keep their look.
- "View All News" goes to the site's own News page, or to https://news.mecknc.gov when it has none.
- A director's page gets the Department director card (`Director`), and is a Meck Page.
- Table title rows become a heading. Quick links with a description become icon cards.
- A link that was only an icon gets words.
- Pictures are found in the DAM by address, then by file name.
- Google My Maps addresses work in the Responsive Google Map.
- A Granicus frame becomes a Web frame. Other websites must be added to `Answers::FRAMES`, to the
  `web_frame` component and to `LayoutConverter::embedCode()`.

## Look at on every site

- Alt text: many DAM pictures have none, or only a file name. The publishing check finds both. Write
  it after looking at the picture, in `Answers::ALT`.
- People who have left: compare the members on inside pages with the home page.
- Run `drush msip SITE` without `--let-through`, so that every page goes through the checks.

## Changes from Mike's review

(Added page by page.)

- Home: listings with no title of their own are called "Events" and "Latest News", as on the live site.
- Commissioner cards: "First elected in 2018" is left out. The role (Chair, Vice-Chair) stays.
- Home: the breadcrumb is at the top of a photo hero, not partway down (theme, every site).
- Home: Commissioner cards get the phone, email and social links from each commissioner's own page. A new
  commissioner with none there gets the phone of the person replaced and first.last@mecknc.gov (`Answers::CONTACT`);
  check both against the live Contact page. Party is not on
  the live site, so it is in `Answers::PARTY`. Look it up in election results, never guess, and check it after every
  election.
- Home: the Chair's card is the same size as the others, with a "Chair" label on the photo and a border.
- Every BOCC page: section background colors from the live site are not kept; sections are white (`Answers::WHITE`).
  Ask for each site.
- Commissioner pages: the photo and contact details are the same Commissioner card as on the home page, with no button,
  in the Vertical layout (photo on top). The home page stays Horizontal.
  The title band says "Commissioner At Large" or "Commissioner, District 2", the second name is gone, and the old
  sentences are the description for search results (`Commissioner`). New commissioners get the phone and email too.
- Former commissioners (Powell, Cotham, Leake, Meier) have no page here (`Answers::LEAVE`). Links to them come off
  and the names stay. To bring one over again, delete its line. After an election, compare with the home page.
- Commissioners' pages: wording that goes out of date ("currently," "is serving his fifth term") is made evergreen
  (`Answers::TYPOS`). On every site, search for such words, show Mike old and new wording, and ask before each change.
- Past and Present Commissioners: three dates are corrected. The 2024-2026 and 2026-2028 boards
  are added (`Answers::PANELS`), with dates from the County's own news. The live page needs all of it.
- BOCC Meetings: the live "Event listing" has no title, a pager and "Displaying 1 - 12 of 57," so the new one does too.
  With no events it says "No Meetings Currently Scheduled" (`Answers::NO_EVENTS`); other sites say "No Events Currently
  Scheduled." The events themselves come from calendar.mecknc.gov with `scripts/meck-event-import.php --categories=`.
- Ordinances: the title is the live banner's, "County Ordinances" (`Answers::TITLES`), and the live summary "ewd" is replaced
  (`Answers::SUMMARIES`). The live page needs the same summary. Look for such stray summaries on every site.
- Bullets: lists in a row become one list, and a bullet holds no paragraph, which spread them apart (`Cleaner::lists()`).
- Presentation Guidelines: the intro under the title was the same as the first paragraph, so it is shorter here
  (`Answers::SUMMARIES`). Look for this on every site.
- Meetings: two typos in place names are corrected and an event listed twice comes over once
  (`scripts/meck-event-import.php`). The live calendar needs both. All-day events say "All day."
- Home: "View All Events" goes to the site's own list of events, or to the County calendar when it has none.
- Committee pages: "Members" and "Committee Staff" were bold text above a list. They are headings (`Answers::LABELS`). Ask
  for each site which pages have such lines.
- Subscribe: the title is "Subscribe to Mecklenburg County" on every site (`Answers::title()`).
- Search descriptions: read every page's (they come from the live summary, which nobody sees on some pages). BOCC had
  "go," "ewd," an old budget year, typos and a former chair. Keep them under about 155 characters, with no roles or figures that go
  out of date (`Answers::SUMMARIES`). Policies and ordinances use their own summary (`meck_ordinance` 1.5.1).
- Advisory Boards: a typo on the live page is corrected (`Answers::TYPOS`). Ask before each one, and never in official
  text. The live page needs the same correction.
- Policies: when the live title band has a longer, formal name than the page, that name is the first heading. Code of
  Ethics has it over its opening text; Community Meeting Policy has it alone, above Purpose.
- Code of Ethics: underlined phrases are not underlined any more: underlined text looks like a link.
- Clerk to the Board: the phones and emails of Yvette Stradford and Barb Felder are the ones on the Contact page. The live Clerk
  page needs the same correction. "Sign Up to Speak" has a microphone icon (`Answers::TYPOS`).
- Text banners: the top and bottom text are one Meck Text, so there is space between them.
- Contact: two typos are corrected. The live page needs the same.
- Morris McAdoo: the live page calls his district map "YouTube video player" for screen readers. A map on a
  commissioner's page is named "Map of District 1"; elsewhere it is named after its heading or page.
- Hidden zero-width characters in live page titles (Mark Jerrell, Leigh Altman) are removed.
- Contact: Yvette Townsend-Ingram's email is Yvette.TownsendIngram@mecknc.gov, with no hyphen (`Answers::TYPOS`).
  The live Contact page needs the same correction.
- Community Meeting Policy: it keeps the official version box.
- BOCC has no site menu: it is a migration test.
- Appointment Policy: it is a Meck Policy now, not a Meck Page (`Answers::TYPES`). Its book and document number is in
  the number field. Ask about each page named Policy, Code of Ethics or Ordinance: its content type is a choice.
- Community Meeting Policy and Code of Ethics are Meck Policies too. The official version note leaves out "Amendment
  notes appear under the sections they changed": the live pages list those dates at the end.
- Community Meeting Policy: its drop-down panels are subsections. A policy has no drop-downs. The import stops rather
  than make a policy that lacks a part of the live page.
- Appointment Policy: lists keep their A, B, C and i, ii, iii labels (they were old inline styles).
- Appointment Policy: a page whose name ends in Policy, Ordinance, Resolution, Bylaws, Charter or Code of Ethics is
  official text. The publishing checks never change its words (`Style::isOfficial()`); bold
  titles still become real headings. Dates had been changed.

### Asset and Facility Management

- Services was setup notes for staff from the template site, live for anyone to read (`Answers::LEAVE`). Look for it on every
  site made from the template: "Services can only be created after a site is cloned."
- "Performance Data" on the director's page goes to a page that is gone (`Answers::DEAD`). Other departments' directors may have
  the same button.
- The site's news category has another name here (`Importer::SAME_TERMS`).

## Air Quality

- Staff tables (Name, Title, Phone) become one Staff Directory, grouped by division (Mike, Jan. 1, 2027). Also on
  the sites after this one. The Commissioners' and Asset and Facility pages stay as approved.
- Old scripts and EPA frames become the Meck air quality components (`Answers::instead()`).
- Left behind: About, Services, MeckTV and Northwest Public Health Department, all from the template site.
- Gone or moved links are in `Answers::DEAD` and `MOVED`; words for "here" links in `LINK_WORDS`.
- On live, "Spray Painting" and "Coating and Printing" on Compliance Assistance open the same PDF. Air Quality must say
  which is right.
- The forecast on the home page needs a free AirNow key in secrets.settings.php.
- Home pages open with "Hero, department home" (Mike, Jan. 1, 2027), on every site.
- Air quality readings use plain words: "Last updated", never caches, retries or retrieval age.
- County emails are First.Last@MeckNC.gov on every site (Mike's rule, Jan. 1, 2027).
- A live chart becomes the responsive table with its chart (Mike, Jan. 1, 2027): bars and numbers, from one set of numbers.
- Air Quality: the older complaint page (/AQHelp) stays behind.
- Videos are always the Responsive YouTube component (Mike, Jan. 1, 2027). One inside an accordion goes right below it.
- A video with no title gets the one it has on YouTube. A first heading that repeats the page title comes off.
- Dates such as 11/1/2026 become Nov. 1, 2026, except in official text.
- After each site, run `scripts/look.php` for weak alt text, repeated headings and dates.
- Mike keeps the even tint on the department hero; he did not like it lighter on the right (Jan. 1, 2027).
- Texts that follow each other become one, or their paragraphs touch (Air Pollutants).
- The live page's own words for a picture are kept when they say what it shows.
- A card's picture with no description, or only a file name, is set to Decorative: its title says it.
- A red alert stays red, and yellow and green ones keep their kind.
- A bold line made into a heading goes one level below the heading above it. Bold in every cell of a table comes off.
- A small table in an alert becomes a list: alerts take text only.
- The old CSS adds the dollar sign to numbers with the class "dollars" (fee tables here and on Health). It is put in the text.
- Table cells take no paragraphs: each becomes a line, with a blank line between groups.
- Headings at the wrong level beside their equals: `Answers::LEVELS`.
- Air Quality calendar: events come with `scripts/meck-event-import.php -- --apply --upcoming '--categories=Air Quality Commission'`.
  The live page hides the cards' pictures, so the new one does too.
