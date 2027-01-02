# Changelog

## 1.12.0 – Jan. 1, 2027

- A contact icon can have words beside it. The Department director card uses it for the email address. Commissioner cards
  are as before.

## 1.11.0 – Jan. 1, 2027

- "Card layout": Horizontal (photo beside the text, as before) or Vertical (photo on top, text below), for
  example in the side column of a commissioner's own page.

## 1.10.1 – Jan. 1, 2027

- The bio page is optional, for a card on the commissioner's own page. The card has no button there.
- In a side column the photo stays beside the text on wide screens. Phones are as before.
- One line under the name, not two, when the name is an H2.

## 1.9.0 – Jan. 1, 2027

- The card marked "This is the Chair" has a "Chair" label on the photo and a navy border, at the
  same size as the other cards.

## 1.8.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.8.1 – Dec. 15, 2026

- Cropped images keep the image's focal point in view, when an editor set one.

## 1.8.0 – Dec. 9, 2026

- Name style: under "Name heading level", a "Name style" choice sets how big the commissioner
  names look (like H1 to H6) without changing their level, so the cards fit anywhere on a page.
  "- Same as the heading level -" (the default) keeps today's card name size; saved blocks do not
  change.









## 1.7.1 – Dec. 9, 2026

- Contact section (Mike, Dec. 9): no "Contact me" title. The site's external-link icon no longer
  shows beside the round social icons; each icon's name ends "(link is external)" instead, for
  example "Mark Jerrell on Facebook (link is external)".

## 1.7.0 – Dec. 9, 2026

- Photo alt text (Mike, Dec. 9): under each card's photo, the Meck "Alternative text" choice shows
  the alt text the photo gets from the DAM ("Use the image's own alt text (shows: '…')") and lets
  an editor write different alt text for this card (it starts with the DAM text) or mark the photo
  Decorative. A photo with no DAM alt text needs one of the other two choices to save. Saved cards
  keep using the DAM text.

## 1.6.0 – Dec. 9, 2026

- Contact me (Mike, Dec. 9): under the district, a "Contact me" section. Phone stays text (a
  link that calls it). Email is now a round envelope icon, and each card can have up to four
  social media links, each a network (Facebook, X, LinkedIn, Instagram, Threads or YouTube)
  picked from a drop-down and an https:// address. The icons are white in a circle of the
  card's party color; screen readers hear "Email Mark Jerrell" or "Mark Jerrell on Facebook".
  A card with no phone, email or social links shows no Contact me section.

## 1.5.1 – Dec. 8, 2026

- The Short text migration reads the cards from the block's data.cards (1.5.0's update read the
  wrong key and moved nothing), as a new post-update, `email_phone_cards`. Cards with empty Short
  text are left alone, so pages like the county homepage are not saved again.

## 1.5.0 – Dec. 7, 2026

- "Short text" is replaced by two optional fields on each card: Email (checked as an address,
  shown as a mailto: link) and Phone (a 10-digit number, shown as typed, a tel: link with digits
  only). Each shows on its own line under the district with a visible label; screen readers also
  hear "email for NAME" / "phone for NAME". Links are 24px tall, focusable above the card's link
  area, and wrap at narrow widths. A card with neither shows nothing extra.
- Post-update `email_phone` moves "Email: ..." and "Phone: ..." from each card's Short text into
  the new fields (pages' default and draft revisions, and default layouts; nodes 530 and 533
  skipped) and lists any other Short text it could not keep.

## 1.4.3 – Dec. 7, 2026

- Emails and phone numbers in the card text are links (mailto:, tel:), with the commissioner's name for screen readers. The links sit above the whole-card link area and have a visible focus ring.

## 1.4.2 – Dec. 7, 2026

- The title uses the homepage section heading design (meck_heading: teal, the Typography size of
  its level, Light Orange Darker accent bar), like the other section headings (Mike, Dec. 7).

## 1.4.1 – Dec. 7, 2026

- Photos use their alt text from the DAM (the media's description, AltText::mediaAlt) instead of
  alt="" (Mike, Dec. 7); empty only when the DAM has none. The photo field's help says so.

## 1.4.0 – Dec. 7, 2026

- Reorder cards (Mike, Dec. 7): in the block form each card has a drag handle and Move up /
  Move down buttons. Moving a card renumbers every card's Position select, so the order shown is
  the order saved; the Position selects still work without JavaScript. Moves are announced to
  screen readers and focus stays on the button used (or moves to the other one at the top or
  bottom).

## 1.3.0 – Dec. 7, 2026

- Component title area (Mike, Dec. 7): the shared "Title and intro" group (title, heading level,
  display, highlight, center) plus an optional plain-text intro. With a title the block is a
  section named by its heading, and commissioner names move one level below it when needed.
  An empty title and intro render exactly as before, so existing blocks don't change.

## 1.2.0 – Dec. 4, 2026

- **Card style: Compact** (Layout › Card style). A small square photo at the
  left, the name as the link, and two lines of text; no party bar, party,
  district or button; the whole card is the link's click area. Made for the
  Members list on Meck Event pages (Figma "Members"). Full stays the default,
  so saved blocks look the same.
- Saved as `style` (`full` or `compact`) in the block data.
## 1.0.4

- Phones: one column. Where the grid is one card per row (under 34rem), each card stacks too, with the photo across the top (4:3, cropped toward the face) and the text below, instead of the photo beside the text. The featured Chair card stacks the same way.

## 1.0.3

- The button is a Meck button (meck_buttons 1.1.0, solid style) in the
  party's tone: Democrat Blue, Republican Red, Libertarian Gold, Green Green,
  Unaffiliated Grey, no party Navy. Its colors, hover and focus ring come from
  Meck Buttons, and it is never underlined.
- The top bar, underline and party badge use the same tone, so each card is
  one color.
- Wider portrait (40% of the card) and a little less padding at the edges.
- Party and district each stay on one line ("District 4", "At-Large"); when
  both do not fit side by side, the district moves to the next line and the
  divider is hidden.

## 1.0.2

- Photos fill the full height of the card again (a theme image rule set
  their height back to auto).
- 3 per row from a 64rem wide region and 4 from 84rem, so each card keeps
  room for the photo beside the text; narrower regions show 2 per row.
- Role and title wrap between words, never inside a word.

## 1.0.1

- Links to county sites (*.mecknc.gov), like the bio pages on
  bocc.mecknc.gov, open in the same tab, matching the site's external link
  settings. Other links still open in a new tab.
- The "(opens in a new tab)" note is for screen readers only (it was showing
  on the button). The site's external link module skips these buttons, so the
  note is not read twice.
- 3 per row from a 48rem wide region (was 54rem), so the homepage column
  fits 3.

## 1.0.0

- New block: Commissioner cards. Rounded card with a party-color top bar and
  the photo down the left side; beside it a serif name, bold role, title,
  underline, party badge and district row, and a "View Biography" button
  (text is a block setting). 2, 3 or 4 cards per row.
- Optional: the Chair gets a row of its own with a larger photo (off by
  default; the Chair is otherwise a normal card).
- Bio page link required. Party colors carry white text at 6.0:1 or better
  (checked in tests).
