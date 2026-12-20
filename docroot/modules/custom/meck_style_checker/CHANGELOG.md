# County Style Checker changelog

## 1.2.1 – Dec. 20, 2026

- Clean paste runs: its listener had low priority, which runs after CKEditor has already inserted the paste, so nothing was ever cleaned. It now runs at normal priority, after Paste from Office and before the insert (found testing on the IDE).

## 1.2.0 – Dec. 20, 2026

- Clean paste: in an editor that cannot hold headings (such as Canvas's Text), a pasted heading becomes its own bold paragraph instead of running into the paragraph before it; a table becomes one paragraph per row.

## 1.1.1 – Dec. 19, 2026

- New library ap_rules (the AP date and time rules alone), for the Canvas page check.

## 1.1.0 – Dec. 19, 2026

- Clean paste (Mike, Dec. 19): text pasted from Word, Outlook or Google Docs loses the other program's fonts, sizes, colors, spacing, spans and empty paragraphs, in every editor. Lists, headings, links, tables, bold and italic stay. It runs after CKEditor's own Paste from Office, with no button and no settings.

## 1.0.4 – Dec. 1, 2026

- Muted text uses the theme's muted color (var(--meck-block-muted, #5d594d))
  instead of a hard-coded gray, so it follows palette changes.

## 1.0.3 – Nov. 22, 2026

- Reuse the Meck Text AP transform for weekday, date and time suggestions
  in the existing Check style UI.
- Drop the current year in specific dates in paragraph copy, preserve
  month-year dates, and use hyphens for time ranges.
- Keep existing format assignments and AP group settings.
