# Changelog

## 1.7.6 – Dec. 26, 2026

- With the title hidden under a Meck Hero, the breadcrumb goes inside the hero, above the title, instead of below it. Other heroes are unchanged.

## 1.7.5 – Dec. 11, 2026

- Meck Facility pages get the Page title color field and the page default band color, like Meck
  Pages (Mike, Dec. 11). Update 10005 adds the field.

## 1.7.4 – Dec. 10, 2026

- Meck Style Guide pages (meck_style_guide 1.0.0) get the page default band color, like Meck
  Pages.

## 1.7.3 – Dec. 9, 2026

- Title band colors (Mike, Dec. 9): the Meck color picker offers the approved palette colors
  (with their shades) again, and every saved band and site default shows as saved. 1.7.2's fixed
  theme list is undone, so no page loses its band color.

## 1.7.2 – Dec. 9, 2026

- Title band colors are the theme palette: teal, orange, navy and blue, plus the
  poppy red and indigo defaults. The picker no longer offers other palette colors.
  A stored color outside that list renders as the site default band.

## 1.7.1 – Dec. 9, 2026

- **News stories: no color band behind the title.** Since 1.6.0 the story's
  H1 got the title color (Light Orange Darker by default) as a strip inside
  the news header's light blue band. The title is now plain dark blue text
  on that band. The Page title color field on Meck News no longer changes
  the story page; Hide page title works as before.

## 1.7.0 – Dec. 9, 2026

- **Hidden title under a hero: the breadcrumb moves below the hero.** With
  Hide page title on and a hero giving the page its H1, the breadcrumb
  stayed in the old title header above the hero. It now sits just below
  the hero (after the hero's layout section), in `div.meck-title-breadcrumb`
  with the page's content gutter, for visitors and for editors. Pages
  without a hero, and pages whose title is shown, are unchanged.

## 1.6.0 – Dec. 5, 2026

- Meck News gets the Page title color field like pages (update 10004): the
  news banner starts with the site's default title color (Appearance › Meck
  page defaults) and editors can pick another per story.

## 1.4.0 – Dec. 3, 2026

- Historic property pages get the Page title color field (update 10002), like pages: Light Orange Darker unless the editor picks another color, plus Hide page title.

## 1.3.0 – Dec. 3, 2026

- A page title hidden with "Hide page title" now shows to people who can edit the page, in place, with the red diagonal stripes, dashed outline and "Hidden" label that hidden Layout Builder blocks get, so editors know visitors do not see it. Visitors' markup is unchanged (the title stays visually hidden). When a hero already provides the H1, the preview title is hidden from screen readers.

## 1.2.11

- Meck Service gets the Meck Page title default.
- `meck_page_title_color_button_tones()`: the approved Meck Button colors, the allowed values of the Title button color field.

## 1.2.10

- Meck Global gets the same page title default as Meck Page (the default title band when no color is chosen).

## 1.2.9

- Meck Event is in the list of types that get the Page title color field on install, matching Event.

## 1.2.8 (Nov. 23, 2026)

- Promote heading-only title bands to the node title header when present.
- Apply the palette foreground to the band heading and summary, including
  when the theme assigns its own title color.

## 1.2.7 (Nov. 23, 2026)

- Apply the 404 title band when Drupal renders a custom error page.
- Register a single-level `meck_not_found` cache context so Drupal can
  compile the container.

## 1.2.6 (Nov. 23, 2026)

- Gave the default system 404 page a Poppy Red (adjusted) title band.

## 1.2.5 (Nov. 23, 2026)

- Aligned title bands with the navbar within the page canvas.

## 1.2.4 (Nov. 23, 2026)

- Applied the selected palette color to one full-width band around the node
  title and summary. Hiding the title also removes the summary.

## 1.2.3 (Nov. 23, 2026)

- Centered title text within the same 90rem width as the header while
  preserving the full-bleed background.

## 1.2.2

- Added the existing page title color picker and hide checkbox to Meck page
  edit forms, with Light Orange Darker as the default.
- Aligned title band text with the header seal while preserving the
  full-width background.
- Added a post-update to configure the Meck page field and widget on
  existing sites.
