# Meck CheckMeck Waste Search

Layout Builder block **CheckMeck Waste Search** (Mecklenburg Components): type
an item and see how to recycle or dispose of it.

- Items: `data/items.json`, from the old wipeoutwaste.mecknc.gov widget. `ways` is what to do
  (`recycle`, `donate`, `dropoff`, `bulky`, `trash`), `note` is shown under it, `words` are
  everyday words people may type. The text of each way is in `WasteSearchBlock::ways()`.
- The page has the full list, A to Z. The search shows copies of its items, closest first.
- If no item has all the words typed, it says so and shows the closest items.
- Settings: heading, heading level (H2–H4), heading style, intro.
