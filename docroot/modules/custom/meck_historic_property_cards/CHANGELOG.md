# Changelog

## 1.3.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.3.1 – Dec. 12, 2026

- Fix: pages stopped with a PHP error after Meck Services Listing 1.6.0, which added a Where offered argument to `ServiceSource::cards()`. This module's `cards()` now takes the same argument (not used here). No update hook: run `drush cr`.

## 1.3.0 – Dec. 9, 2026

- Heading style: Heading style, Card title style and Group title style choices next to the heading
  levels (from Meck Services Cards 1.5.0), so the headings can look like any level (the main
  heading can also be screen-reader only) wherever the block is placed. Saved blocks look the
  same.
- Config schema for the block's settings (block.settings.meck_historic_property_cards: every Meck Services Cards setting
  plus this block's own).

## 1.2.2 – Dec. 8, 2026

- The index query asks only for the fields the cards read, not each landmark's rendered page
  (the same memory fix as Meck Facility Cards 1.0.5). The cards are unchanged.

## 1.2.1 – Dec. 1, 2026

- Depends on meck_component_base, so its blocks get the 1rem side gutter
  on phones in a full-width section, like the other Meck components.

## 1.2.0

- `HistoricGis`: county GIS details for Meck Historic Property pages (the
  Local Historic Property layer): matching a page to the layer by name, a
  looser name or street address; Neighborhood with spelling fixes; the
  layer's types sorted into hl.mecknc.gov's ten property types; year
  built, style, designation date and map location. Used by
  `scripts/meck-historic-gis.php`.

## 1.1.0

- New setting **Show**: Historic properties (one card per landmark) or
  **Towns and districts** (one card per town or neighborhood, such as
  Matthews or Plaza Midwood, with its number of historic properties; grouped
  by the town above it, so Charlotte's neighborhoods share a heading).
- Property cards show their **property types** as tags (House, Church…) and
  **Built …** when the page has a Year built.
- This site's Meck Historic Property pages use their own **Area**, **Property
  type** and **Year built** fields (new on the content type); hl.mecknc.gov's
  landmarks use the hub page above them and their categories.

## 1.0.1

- A property imported onto this site and still on hl.mecknc.gov shows once,
  with this site's page as the link (and the hl.mecknc.gov copy's town or
  area). Copies are matched by title.

## 1.0.0

- First release: Layout Builder block **Meck Historic Property Cards**, built
  on Meck Services Cards (1.2.2+): the same card types, settings, hand-picked
  rows and template, with historic properties in place of services and Town
  or area in place of Department.
