# Changelog

## 1.1.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.5 – Dec. 16, 2026

- Acquia DAM photos are asked for at quality 80 (`ImageSizes::HERO_QUALITY`).

## 1.1.4 – Dec. 16, 2026

- The image is asked for in the size the screen needs; before, the full-size image was loaded.
- `fetchpriority="high"` is now printed: 1.1.2 added it only to a part of the template that the
  block does not use.

## 1.1.3 – Dec. 15, 2026

- Cropped images keep the image's focal point in view, when an editor set one.

## 1.1.2 – Dec. 14, 2026

- The header image loads first (`fetchpriority="high"`): it is the largest image above the fold.

## 1.1.1 – Dec. 12, 2026

- The headline takes the font, size, weight and line height of its heading level from MeckNC Typography
  (theme meck_uswds 1.0.157, meck-headings.css); the component no longer sets its own heading
  size. Colors are unchanged.

## 1.1.0 – Dec. 9, 2026

- Fixed: the hero always printed its headline as H2 and ignored the saved Heading level. It now
  uses the saved level, H1 to H6. H1 stays tied to the page title: when the page title is hidden,
  the first hero set to H1 becomes the page's H1 (and the hidden title is dropped); otherwise an
  H1 hero prints as H2, so a page never has two H1s.
- Heading style: a new choice after Heading level sets how big the headline looks (like H1 to H6,
  or hidden for screen readers) without changing its level. The default keeps today's hero size;
  saved blocks do not change.

## 1.0.2

- Added the Meck services hero core Single Directory Component to Drupal Canvas.
- Reused the component markup in the Layout Builder block.

## 1.0.1

- Constrained the image panel to its grid track while preserving the rounded
  crop and stacked phone layout.
- Read the Page Title Color hide flag from `field_page_title_color.hide_title`.

## 1.0.0

- Added the Meck services hero block for Layout Builder with palette swatches,
  image selection, an optional Font Awesome icon, and page heading coordination.
