# Changelog

## 1.7.0 – Dec. 20, 2026

- Content list: the Language filter starts on English, so each page shows once (translations were each their own row). Pick another language or "- Any -" to see translations. Post update content_list_english; config/default updated to match.

## 1.6.2 – Dec. 20, 2026

- Phones: Drupal's Navigation top bar wraps and the Edit button shows its icon only below 600px, so the page no longer scrolls sideways for signed-in staff.

## 1.6.1 – Dec. 19, 2026

- Fixed the warning 'Undefined array key "route_name"' that came with hiding the Pages tab: Views changed the tab after it was removed. The change now runs last.

## 1.6.0 – Dec. 19, 2026

- No CMS group in the left menu (Mike, Dec. 19). Overview, the content list, is now the first item under Create, and Global alerts moved there too.
- Manage tasks, which stayed on the seal menu after 1.5.0, is gone.

## 1.5.0 – Dec. 19, 2026

- Blocks, Files and Media move from CMS to the seal menu (Mike, Dec. 19).
- The seal menu no longer shows Logout (it's still in the user menu) or the translation-job Cart, Providers, Manage tasks and Settings.

## 1.4.0 – Dec. 19, 2026

- Create now has "Global alert," which opens the new global alert form (Mike, Dec. 19).
- The left menu no longer shows "Pages" (Canvas's own page type, which the county doesn't use) or "Translation" (the older translation-job system, replaced by AI translation and the MeckNC Translation Glossary). The "Pages" tab on Content is gone too. Nothing is uninstalled, and the pages still open from their addresses.

## 1.3.0 – Dec. 14, 2026

- Gin's admin menu now lists up to 50 items of each type (vocabularies, content types and so on), up from 20 (Mike, Dec. 14). On Parks, the Structure › Taxonomy menu stopped before "Park amenities" and a few other vocabularies. The change is Admin Toolbar Extra Tools' `max_bundle_number`, set by update 10001 (and on install).
