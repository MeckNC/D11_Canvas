# Changelog

## 0.7.3 – Dec. 31, 2026

- While all AI is stopped, the AI buttons stay, grayed out, instead of going away.

## 0.7.1 – Dec. 27, 2026

- The suggestions of the regular form no longer show in Canvas's Page data, where they could not see the page's text. Canvas has "AI suggestions" for the whole page.

## 0.7.0 – Dec. 27, 2026

- AI does not reword ordinances or policies. The plain-language review is not on their forms, and the editor's AI menu refuses there.
- Suggested alt text follows the rules made for PDF pictures: only what is in the picture, in ordinary capitals.

## 0.6.7 – Dec. 26, 2026

- After Replace, the message says how to put the old text back: Ctrl+Z (Command+Z on a Mac). "Undo changes" in Canvas undoes the whole draft.

## 0.6.6 – Dec. 26, 2026

- One selected sentence stays in its paragraph after Replace, and a suggestion with the same words says "It already reads well."

## 0.6.5 – Dec. 26, 2026

- When the AI returns the same words, editors see "It already reads well" instead of a suggestion that changes nothing.

## 0.6.4 – Dec. 26, 2026

- A rewrite that drops a link or an "[Add …]" note for a missing fact is refused. Links to pages on the site keep the page's ID.

## 0.6.3 – Dec. 20, 2026

- AI actions work: this Drupal's CKEditor names the live range class ModelLiveRange, and LiveRange was undefined, so remembering the selection always failed and every action said "Select some text first" (found testing on the IDE).

## 0.6.2 – Dec. 20, 2026

- The AI button is first on the toolbar, so it never folds under "Show more items".
- The selected text is remembered outside the editor instance too: when Canvas rebuilds or resets the field as the AI panel opens, the same words are found again, so "Select some text" no longer shows with text selected.

## 0.6.1 – Dec. 20, 2026

- AI menu: real buttons (Simplify, Shorten, Fix AP style, Make it a list; Replace in teal), with an "AI help" heading. Replace, Try again and Cancel stay hidden until there is a suggestion. The last text you selected is used even if clicking a button cleared the selection (Mike, Dec. 20).

## 0.6.0 – Dec. 19, 2026

- AI menu in every editor's toolbar, in content forms and Drupal Canvas (Mike, Dec. 19). Select text, then choose Simplify, Shorten, Fix AP style or Make it a list. The suggestion shows under the editor with Replace, Try again and Cancel; Undo works after Replace. A suggestion that changes a number, date, phone, email or web address, or adds a link, is refused. Only for people who may use the AI editor (A01, audited).
