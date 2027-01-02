# Department director card (meck_director_card) 1.0.0

A Layout Builder block for a department director's bio page, in the style of
the Commissioner cards: a rounded card with a color bar on top, the photo
beside the text (above it in a narrow column), a large serif name, the title,
a short underline, the department with its icon, an email icon, an optional
phone and an optional workplan button.

## Using it

1. In Layout Builder, **Add block → Mecklenburg Components → Department
   director card**.
2. **Director:** name (required), title ("Director"), department ("Asset and
   Facility Management"), a department icon (Meck Font Awesome picker; it
   takes the place of the Commissioner card's party icon), and a photo
   (Acquia DAM first, then the Media Library) with its alt text.
3. **Contact and workplan:** email (the address beside a round icon), phone (optional, a
   link that calls it), and the workplan link and button text (optional).
4. **Look:** the card color from the Meck palette (default County 2020
   Purple, #211746; only colors that keep white text at 4.5:1 or more are
   offered), the name's heading level (H2 on a bio page) and style.

## Notes

- The card is drawn by the Commissioner cards template and stylesheet (it is
  their featured "Chair" card), so a change to their design shows here too.
  `css/director-card.css` adds only the card color, the wrapping department
  name and the button.
- The button is a Meck button in the card color. Only the button links to
  the workplan; the rest of the card does not.
- The color is stored as a palette ref and printed as its `var(--meck-…)`
  value with the hex as fallback.

## Requires

meck_commissioner_cards 1.12.0+, meck_buttons 1.1.0+, meck_colors,
meck_component_base 1.6.6+, meck_fontawesome, staff_directory 1.5.5+ and
core Media.
