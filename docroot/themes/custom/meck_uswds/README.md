# Theme build

The Drupal base theme is USWDS 3.3.1. The `@uswds/uswds` npm package supplies the design system Sass, JavaScript, and shared assets.

```sh
npm install
npm run build
```

For an offline build, cache both npm dependencies first and use `npm install --offline`. With Sass alone available, `npm run build:tokens` builds the Meck stylesheet independently.

The Components namespaces are reserved for migrated Twig files. Attach theme libraries with the `meck_uswds/` prefix. Standard accordion and banner behavior come from the USWDS bundle. Custom chrome can extend the `header` and `footer-v2` entries. Use the Meck Font Awesome module's render element to resolve glyphs and load the site's configured fonts.

## Site chrome

The header, official banner, department mega, phone menu, and footer follow the approved mockups in `/workspace/mockups/new-theme-header/`. Their Sass is in `sass/chrome/`. `npm run build:tokens` compiles `meck-banner.css`, `meck-header.css`, and `meck-footer.css`, which the `banner`, `header`, and `footer-v2` libraries load. The scripts are `js/meck-banner.js`, `js/meck-header.js`, and `js/meck-footer.js`. Optional settings live in `meck_uswds.settings` with no settings UI: `meck_accessibility_url`, and `meck_social` with one URL per network.

## Single-directory components (1.0.29)

The theme follows Main menu mode for department banner links. The Regions settings how-to panel reads `public://meck-regions/how-to.mp4`, with optional `how-to.vtt` captions and `how-to.txt` transcript in the same directory.

Version 1.0.22 is built on the 1.0.21 tree that was rebased onto the IDE's live 1.0.18 theme PHP. It keeps the local `banner-links` menu and the live department header navigation build and cache tags, adds a test-source override and a per-site Main menu mode (inherit or local), and adds the Group 6 SDCs (Mega menu, Social links, and Icons). It also carries forward the Popular Searches bar removal, the transparent page tasks bar with a blue More button, and the 1.0.20 SDC work from groups 3, 4, 5, and 7. Version 1.0.20 was renumbered from 1.0.19 to avoid a collision with the unreleased R12d 1.0.19.

The theme ships core SDCs in `components/`, which Canvas lists under Meck components.

Group 3 cards: `meck_uswds:meck_card` (listing Card), `meck_uswds:meck_parks_card` (Parks card) and `meck_uswds:meck_service_card` (Service card). The Parks and Service cards include `meck_card`, so the card markup has one copy. `templates/content/meck-card.html.twig` now includes the SDC, so existing views includes render the same HTML. Canvas 1.13 rejects object and array-of-objects props, so the card category and amenities are flat props: `category_name` and `category_style`, and `amenity_1_term_name` through `amenity_7_icon`. Views still pass `category` and `amenities`, which win when set. The node service `result_card_content_cta` article template does not use the SDC.

Group 5 chrome: `meck_uswds:meck_official_banner` (Official banner), `meck_uswds:meck_header_brand` (Header brand) and `meck_uswds:meck_search_form` (Search form). `templates/chrome/official-banner.html.twig`, `brand.html.twig` and `search-form.html.twig` now include the SDCs, so `page.html.twig` and the branding block render the same HTML. Flat props for Canvas: the banner takes `banner_icon_path` and a `banner_links` slot; the brand takes `href`, `seal_svg`, `seal_src`, `color` and `show_county_title`; the search form takes `variant` (`header` or `dept`), `id`, `label`, `action` and `param`. The existing includes still pass `chevrons`, `brand` and `search`, which win when set.

Group 4 content and Theme hero (merged into 1.0.20 with no version bump): `meck_uswds:meck_content` (Content / AP date), `meck_uswds:meck_ap_time`, `meck_uswds:meck_ap_time_range`, and `meck_uswds:meck_hero` (Theme hero). Existing date/time templates and `templates/content/meck-uswds-hero.html.twig` (renamed from meck-hero.html.twig in 1.0.57) include the SDCs, so public markup stays the same. The listing card date line also renders through `meck_content`.

Group 7 footer and map: `meck_uswds:meck_site_footer` (Site footer), `meck_uswds:meck_footer_secondary` (Footer secondary) and `meck_uswds:meck_simple_gmap` (Simple Google map). `templates/chrome/site-footer.html.twig`, `templates/chrome/footer-secondary.html.twig` and `templates/simple-gmap-output.html.twig` now include the SDCs, so `page.html.twig`, the footer secondary block templates and simple_gmap fields render the same HTML. The footer lockup is unchanged. The site footer takes `logo_url` and `subscribe_url` props and six region slots. The footer secondary row takes a `links` slot. The map takes the same 17 variables as before. For Canvas 1.13, `zoom` and `static_scale` are integers, the four `include_*` flags are booleans and the rest are strings. The API key stays a template variable only.

Group 6 Mega menu, Social links, and Icons: `meck_uswds:meck_mega_grid`, `meck_uswds:meck_mega_links`, `meck_uswds:meck_mega_promo`, `meck_uswds:meck_social_links`, `meck_uswds:meck_icon`, and `meck_uswds:meck_disclosure_icon`. The existing chrome templates include the SDCs, so public header, mega, and social markup stays the same.


## Retiring the old meck theme (notes, 1.0.55)

The old `meck` theme (`docroot/themes/custom/meck`, base theme Stable 9) is still installed but is not the site theme. Since 1.0.55, nothing on the site needs it to be *installed*. A few things still read files from its *folder*, so remove it in two steps.

**Moved into meck_uswds (1.0.55)**

- The five screen sizes are now `meck_uswds.breakpoints.yml`, with the same media queries as `meck.breakpoints.yml`: mobile, mobile-sm (377px), mobile-lg (480px), desktop (1024px) and widescreen (1400px).
- These responsive image styles use the `meck_uswds` breakpoint group instead of `meck`: `hero`, `hero_with_textbox`, `cta_with_image`, `image_with_textbox` and `department_listing`. Before this, uninstalling `meck` deleted all five styles and changed the image media displays that use them (`default`, `hero`, `cta_with_image`, `image_with_textbox`).

**Step 1: uninstall the theme.** This is safe now.

```
drush theme:uninstall -y meck stable9
drush cex -y
```

Then check the export. It should only remove `meck` and `stable9` from `core.extension.yml`, remove `meck.settings.yml`, and remove blocks placed in the meck theme. If it deletes a responsive image style or changes a media display, stop: something still uses the `meck` breakpoints.

Also delete the three blocks for the meck theme in `config/fresh-install`: `block.block.footer.yml`, `block.block.countyheadermainnav.yml` and `block.block.sitenavigation.yml`.

**Step 2: delete the folder.** Do this only after these are cleared:

- **Meck Hero and Document List icons: done.** Since Meck Hero 1.0.3 and Document List 1.6.0, both use Meck Font Awesome (`meck_fontawesome`) and no longer read the old theme's `icon-fa` library.
- **`meck_component_base.module`.** Its `MECK_COMPONENT_BASE_MISSING_ASSETS` list has `themes/custom/meck/js/accessibility.js`. That script never existed: the old theme's global library listed it, and Drupal logged a PHP warning on every page that aggregated it, so Meck Component Base drops it. It does nothing once the old theme is uninstalled. Remove the line when the folder goes.
- **Lato.** It is replaced by Roboto. The Lato font entry (`meck_typography.font.lato`) was removed from the site configuration in 1.0.55: no text style used it, since 30 use Roboto, 2 Roboto Mono and 1 Merriweather. Meck Typography still ships Lato as a default font for new installs, and its tests expect it there. The Lato files in the old theme folder go with the folder.
- **meck_fontawesome's Shield test.** It lists `/themes/custom/meck/images/mecknc_logo_seal.svg` as a county path. Update it if that logo moves.
- Search the code for `themes/custom/meck/` and `getPath('meck')` once more before deleting.

## Unused USWDS classes

`assets/css/uswds.css` is made from the full stylesheet, `sass/uswds.full.css`, without the helper classes listed in `scripts/data/uswds-removed-classes.txt` (in the repository root). Do not edit it by hand.

- Need a removed class? Delete its line from the list and run `php scripts/meck-trim-css.php`.
- Before a site goes live, run `drush php:script scripts/meck-unused-css.php` on it. It names any removed class that the site's content uses.
- After a new USWDS build, save the build as `sass/uswds.full.css` and run the trim script.
