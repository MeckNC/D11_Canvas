# Changelog

## 1.4.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.4.0 – Dec. 14, 2026

- New **Filters > Parent location** setting: Any (the default), "This page" (the page the listing is on), or a page that facilities on this site name as their parent location. It shows only the facilities that are part of that page. Example: a park's page lists its dog park. The setting reads Meck Facility's Parent location (Meck Service Categories 1.3.0) from this site's own facility pages.

## 1.3.1 – Dec. 13, 2026

- Filters > Category lists the Facility category taxonomy as a tree (County's shared categories
  and the site's own, Park and Rec with its children indented), then any other category found on
  county facilities. Was only the categories found on facilities in the search index, so new
  categories were missing until facilities were tagged and re-indexed.

## 1.3.0 – Dec. 13, 2026

- Filters: **Amenities** and **Region**, beside Category. Cards carry each facility's amenities
  and region: from the index once it has them (scripts/meck-facility-index-fields.php), and from
  this site's own facility pages meanwhile.

## 1.2.0 – Dec. 13, 2026

- New setting **Show grid and list icons** (after Cards per row): visitors switch between regular
  cards and wide rows, as on Park Search. Off for saved blocks; the page opens with the Card type
  chosen. Cards per row shows when the icons are on.

## 1.1.3 – Dec. 13, 2026

- The Card color and category color pickers offer every Meck Colors group, Park and Rec included
  (from Meck Services Cards 1.6.1).
- Cards no longer show "At <place>" from the facility's Location field; it repeated the title or
  the address. The address and Directions link stay.

## 1.1.2 – Dec. 12, 2026

- Fix: pages stopped with a PHP error after Meck Services Listing 1.6.0, which added a Where offered argument to `ServiceSource::cards()`. This module's `cards()` now takes the same argument (not used here). No update hook: run `drush cr`.

## 1.1.1 – Dec. 10, 2026

- The block is now "Meck Facility Listing" (was Meck Facility Cards), in the "Meck Listings" category in Layout Builder. Saved blocks are unchanged.

## 1.1.0 – Dec. 9, 2026

- Heading style: Heading style, Card title style and Group title style choices next to the heading
  levels (from Meck Services Cards 1.5.0), so the headings can look like any level (the main
  heading can also be screen-reader only) wherever the block is placed. Saved blocks look the
  same.
- Config schema for the block's settings (block.settings.meck_facility_cards: every Meck Services Cards setting
  plus this block's own).

## 1.0.5 – Dec. 8, 2026

- Fixes running out of memory when a page with this block is indexed (Recycling and Disposal
  Centers on recycle, node 271). The block reads every facility and service in the county from the
  search index, and each result came back with its whole rendered page (rendered_item); building
  11 cards took about 270 MB. The index queries now ask only for the fields the cards read
  (ServiceSource::cardFieldIds()): about 38 MB, the same cards and markup.

## 1.0.4 – Dec. 1, 2026

- Depends on meck_component_base, so its blocks get the 1rem side gutter
  on phones in a full-width section, like the other Meck components.

## 1.0.3

- Each card lists every copy's address (`copies`), so scripts/meck-facility-archive.php can find the department-site copies of a building that has a www page.

## 1.0.2

- Partner sites left out by default: facilities whose only category is Ryan
  White Part A Subrecipients (partner clinics, listed with the Location
  directory and map block instead). New filter setting **Include partner
  sites**.

## 1.0.1

- One building under another name merges too: same address and the same
  first two words of the name (ada.mecknc.gov's "Valerie C. Woodard Center").
- Facilities with no category are grouped under "Other facilities" instead of
  a group with no heading.

## 1.0.0

- First release: Layout Builder block **Meck Facility Cards**, built on Meck
  Services Cards (1.3.0+): the same card types, settings, hand-picked rows
  and template, with facilities in place of services and Category in place
  of Department, and each facility's address (Directions link), place,
  category tags and the services offered there.
- One page per building: this site's Meck Facility page wins over the county
  copies; scripts/meck-facility-pages.php builds those pages, one per
  building, from the copy each card picks.
