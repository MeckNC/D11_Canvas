# Changelog

## 1.4.0 – Dec. 19, 2026

- Tiles per row set to 2, 3 or 4: the columns now fill the region and match in every Quick links block, so blocks line up down the page (Mike, Dec. 19). A block with fewer tiles than columns leaves the rest of its row empty. "Automatic" is unchanged.

## 1.3.3 – Dec. 16, 2026

- The tile markup is shared with the Drupal Canvas Quick link component. No change to pages.

## 1.3.2 – Dec. 12, 2026

- #1020 (Mike's decision): "Width in the column" and "Place the block" (Look), like Meck Text
  (Meck Component Base `BlockWidth`). A new block starts at 75%; saved blocks keep their width
  (100% when none was saved).

## 1.3.1 – Dec. 12, 2026

- #988: the tiles per row follow the number of tiles, so no tile sits alone on the last row
  (7 tiles as 4 + 3, 4 as 2 + 2; Meck Component Base `GridColumns`). The kernel test also checks
  the 1.3.0 row class.
- #993: two-line tile labels have a 1.4 line height (was 1.33).

## 1.3.0 – Dec. 11, 2026

- Tile width (Mike, Dec. 11): a tile is as wide as its text instead of filling the column, and
  every tile in a block is as wide as the widest one. Tiles per row follow the column setting
  (Auto: up to 3), never more than there are tiles; 4 tiles make 2 rows of 2. When the tiles
  would be wider than the region, they shrink evenly and the text wraps. Replaces the 1.2.1
  centered rows. No update hook; saved blocks change only in layout.

## 1.2.1 – Dec. 10, 2026

UX/UI round 3 (Mike, Dec. 10):

- Balanced rows on desktop for a set column count (C-3): a short last row is centered, and 4
  tiles in a 3-per-row block make 2 rows of 2. A narrow block still gets fewer per row; phones
  and the automatic layout are unchanged.

## 1.2.0 (Dec 9, 2026)
- Heading style: a Heading style choice next to the heading level, so the
  heading can look like any level (or be screen-reader only) wherever the
  block is placed. It does not change the heading level. Saved blocks look
  the same (empty style: no class).

## 1.1.0 (Dec 9, 2026)
- Optional icon per tile (Mike, Dec. 9): each tile row has a Meck Font Awesome
  icon picker ("No icon" by default). A chosen icon shows at the left of the
  tile in a circle of the trim color with a white icon; it is decorative, so
  screen readers still hear only the tile text. Tiles without an icon look as
  before, and a block can mix both. The circle is a little smaller on phones.

## 1.0.4 (Dec 8, 2026)
- Space above the tiles: when Quick links follows another block in the same
  region (for example a Text block, as on the Historic Landmarks property
  pages), it now sits 1.5rem below it. Before, the tiles touched the text
  above. A Quick links block that is first in its region is unchanged.

## 1.0.3 (Nov 26, 2026)
- Editor form: in the narrow Layout Builder tray, each link tile is now a card
  with its own "Tile n text" and "Tile n link" labels and full-width fields, so
  nothing is cut off. On wide screens (Block layout) it stays a table. The front
  end's usa-table borders no longer apply to the tile list. Builder library 1.0.1.

## 1.0.0 (Nov 16, 2026)
- New: Quick links block and SDC (optional heading H1-H6 + intro, any number of
  whole-tile links, Auto or fixed 1-4 columns that fill the region and drop to
  one column on phones, equal-height tiles, one palette trim color for the left
  edge and arrow with 3:1 blocking, optional outline Browse all button with
  on/off toggle, label and link).
- How-to video (mp4 + captions + transcript) in `howto/`.
