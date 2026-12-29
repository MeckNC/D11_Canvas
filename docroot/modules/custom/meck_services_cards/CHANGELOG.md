# Changelog

## 1.7.6 – Dec. 29, 2026

- The services listing's saved copy can ask for every county site and know a service's other addresses. No change to pages.

## 1.7.5 – Dec. 26, 2026

- A search server that cannot be reached is logged, not shown to visitors.

## 1.7.4 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.7.3 – Dec. 16, 2026

- Card and department images offer several sizes, so phones load a small one (also the Meck
  Facility Listing and Meck Historic Property Cards, which use this template).

## 1.7.2 – Dec. 15, 2026

- Cropped images keep the image's focal point in view, when an editor set one.

## 1.7.1 – Dec. 13, 2026

- Wide (list) cards in a narrow column, as on phones: the photo kept its full height and ran
  under the category tag and title, because the theme's `.layout-content img { height: auto }`
  won. The photo frame now crops it (Meck Facility Listing and Meck Services Cards).

## 1.7.0 – Dec. 13, 2026

- The card component can show grid / list icons (`switcher`), hidden until its script runs;
  Meck Facility Listing turns them on. Services blocks are unchanged.

## 1.6.1 – Dec. 13, 2026

- Card color and Department color pickers offer every Meck Colors group, Park and Rec included
  (were County 2027 and County 2020 only). Meck Facility Listing gets the same. Saved colors are
  unchanged.



## 1.6.0 – Dec. 12, 2026

- Facility filter as checkboxes (Mike, Dec. 12): Filters > Facility lists Online and every county
  facility (the shared Facilities list services pick from in "Where offered", Meck Service
  Locations 1.1.0) as checkboxes, like the other filters, and keeps only the services offered at
  the ticked places. A facility's name on a card links to the page set on its term.
  The older Facility box (a page reference, empty on the sites) shows only on blocks that already
  use it.

## 1.5.1 – Dec. 10, 2026

- The block is now "Meck Services Listing" (was Meck Services Cards), in the "Meck Listings" category in Layout Builder. Saved blocks are unchanged.

## 1.5.0 – Dec. 9, 2026

- Heading style: a Heading style choice next to the heading level, and Card title style and Group
  title style choices next to the card title and group heading levels, so each can look like any
  level (the main heading can also be screen-reader only) wherever the block is placed. Saved
  blocks look the same.

## 1.4.5 – Dec. 8, 2026

- ServiceSource::cardFieldIds(): the index fields a card reads, for index queries' retrieved
  field values (used by Meck Facility Cards and Meck Historic Property Cards).

## 1.4.4 – Dec. 8, 2026

- The services listing asks the index for every field cards read (audience, category, location and
  the rest), not only the view's own fields, so Find a Service's Audience, Category and Facility
  filters fill in.

## 1.4.3 – Dec. 7, 2026

- Card titles are kept whole (up to 255 characters, a page title's own limit). They were cut
  mid-word at a shorter limit when saved and when shown.

## 1.4.2 – Dec. 7, 2026

- Department: when the old Department field is empty (all but one service on Stage), the
  service's Departments (shared terms, by UUID), else the department whose site the service is on
  (the shared department terms' Department URL; the site's home wins over a page in it).
- Cards carry `service_types` (Service type names, already in the index) for the services
  listing's Category filter.

## 1.4.1

- The services_listing view filtered on the D10 content type "service", so
  it returned nothing and every services listing was empty. A post-update
  adds the D11 type meck_service (the old type stays in the filter).

## 1.3.2

- Installs on a site without the Department vocabulary. The Department
  color field's files moved from config/install to config/department, so
  Drupal no longer forces them in (and fails) on install; the module adds
  the field itself when the vocabulary exists, now also when the vocabulary
  is created later. Sites that already have the field keep it.

## 1.3.1

- Cards read the shared category and audience keys and Meck Service Locations from the index (fields added by scripts/meck-service-index-fields.php): facility links come from the locations when indexed (else the old Facility field), plus an Online flag and the keys. Nothing changes until those index fields exist.

## 1.3.0

- Template: optional card tags (pills above the title) and details (lines
  under the title, each with an optional icon and link), and the
  `facilities_label` variable (text above a card's links), for blocks built
  on this one (Meck Facility Cards). Services cards are unchanged.

## 1.2.2

- Template variable `label`: the section's accessible name when it has no
  heading (default "Services"), for blocks built on this one (Meck Historic
  Property Cards).

## 1.2.1

- Hand-picked rows: on a row that is a live service, a title, summary or image
  entered on the row replaces the service's own (the link and locations stay
  live), so a page can keep www's own card wording and images.

## 1.2.0

- Services shown: **By filters** (as before) or **Hand-picked**: rows of
  cards, in order, added and removed in the form (up to 24). A row with a
  service's page address shows that service live (title, summary, image and
  locations from the index); any other link makes a manual card from the
  title, summary and DAM image entered, in the same style. For www's
  hand-built service lists (for example Services for Seniors).

## 1.1.2

- In a Card container (the only section type that allows it), the block spans the whole card row instead of one card cell; it lays out its own cards.

## 1.1.1

- Reads every matching service, in pages of 200. With no pager the search returned only its first 100 services (A to Z), so the Department filter and grouping missed most services.

## 1.1.0

Every option and field of the old "Services listing" block, so its placements can move to this block:

- Group results by: None, or Department: a heading for each department (linked to its Department URL, with an accent bar), departments A to Z. Heading level is its own setting.
- Display department description (beside the cards on wide screens) and Display department image (above the cards), when grouped.
- Display service image now includes services from other county sites (their indexed image).
- Summary: short (about 220 characters) or the whole summary, as the old listing showed.
- "Show where each service is available": "This service is available at:" and a link to each facility in the service's Facility field. Links sit above the card's whole-card link, so each is its own target.
- Department filter, listing the departments that have services in the index (every county site it includes), matched by name.
- Department colors: each department's heading bar and card accent line use, in order, this block's color for it, the Department term's new Department color, or the Card color. The County 2020 palette (Poppy red adjusted, Gold) is offered with County 2027.
- New Department color field (field_meck_color, a Meck palette ref edited with the Meck color picker) on Department terms, added by a post-update. Department headings use the term's URL, description and image when the index has none.
- scripts/meck-www-departments.php imports Department terms from www.mecknc.gov (and --also= other county sites): description, Department URL, image (same DAM asset) and www's highlight color as the Department color.
- Regular cards end with a short accent line, as on www.

## 1.0.1

- Default image: the Meck DAM image picker (Acquia DAM first, as in most Meck components). Shown on cards whose service has no image, including services from another county site. Decorative.
- Card color: the Meck color picker (County 2027 palette) for card borders, card titles and the See More link. Default County Blue.

## 1.0.0

- New "Meck Services Cards" block (Mecklenburg Components), from the Figma "Services Search" page.
- Card type: Wide (list), one service per row with a navy border, or Regular cards in a grid of 2–4 per row. Regular cards have no date.
- Show images on or off. Images come from each service's Image field; services from another county site show none.
- Reads views.view.services_listing (Ungrouped, A–Z), so it searches this site or every county site per Configuration > Search > Meck > Listing settings (Services listing), filtered by Service type, Program type, Age group and Facility.
- Summaries are shown as plain text (old-site markup such as `<p>` and `&nbsp;` is cleaned), cut at about 220 characters. A service published on two sites shows once.
- Optional heading, number of services (3–12 or all) and "See More" link.
