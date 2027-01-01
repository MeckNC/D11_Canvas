# Meck CheckMeck Waste Search

Layout Builder block **CheckMeck Waste Search** (Mecklenburg Components): type
an item and see how to recycle or dispose of it.

- Items: Content > Waste search items (`/admin/content/waste-search`), on the Solid Waste site only,
  for people with "edit waste search items" (webmasters). `WasteList` keeps them in the key-value
  store, with the last 20 versions for Undo. Until the first change the list is `data/items.json`.
- An item has `name`, `ways` (`recycle`, `donate`, `dropoff`, `bulky`, `trash`), `note`, `link` and
  `words` (everyday words people type). The text of each way is in `WasteSearchBlock::ways()`.
- The page has the full list, A to Z. The search shows copies of its items, closest first.
- If no item has all the words typed, it says so and shows the closest items.
- Settings: heading, heading level (H2–H4), heading style, intro.
