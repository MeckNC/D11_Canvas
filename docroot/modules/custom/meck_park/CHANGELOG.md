# Changelog

## 1.4.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.4.0 – Dec. 15, 2026

- Park contact block: choose the heading level and the heading style. Contact titles sit one level
  below the heading. Saved blocks do not change.

## 1.3.0 – Dec. 14, 2026

- Park amenities are managed on the Parks site only (Mike, Dec. 14). Meck Park is on every site, so its Park amenities vocabulary is on every site too. On every site except Parks, the vocabulary is now:
  - left out of Structure › Taxonomy and Gin's Taxonomy menu;
  - closed for adding, editing and deleting terms, admins included.
- Showing amenities is unchanged. The Parks site is recognized by its address (`parks-…` on Stage, `parkandrec.mecknc.gov`); `$settings['meck_park_parks_site']` overrides that. Drush without an address counts as Parks.

## 1.2.2 – Dec. 13, 2026

- Park and Meck Facility edit forms no longer show the Location field ("Freedom Park"): it
  repeated the title or the address. Saved values are kept.
