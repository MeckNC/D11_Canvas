# Changelog

## 1.4.0 – Dec. 25, 2026

- The translation notice is managed in Content > Global alerts (Mike, Dec. 25): on or off, the English wording, the contact address and every translation, in one form.
- New English wording is translated by AI (A02) on save. A person's corrections stay until the English changes. The starting wording keeps the translations it already has.
- www's settings travel in its alerts feed and apply to every site, read only there. Until www publishes them, a site uses its own.

## 1.3.0 – Dec. 25, 2026

- Translation notice on every translated page (Mike, Dec. 25): "Some content was translated using AI. Questions or issues? Contact us | View in English". One light blue row in the alerts strip, under any alerts. It does not count toward the three alerts and is not in www's feed.
- "Contact us" goes to the address in the page feedback settings (CharMeck 311 by default). "View in English" opens the same page in English, also for visitors who saved another language. Closing the notice hides it for that visit.
- New text: run `drush meck-canvas:translate-site` to translate it at once; otherwise cron does.

## 1.2.4 – Dec. 20, 2026

- Alert translations write dates in the target language, not as English AP dates.

## 1.2.3 – Dec. 20, 2026

- Save stays at the bottom of the alert form (Gin's fixed button bar sat under Drupal's top bar).

## 1.2.2 – Dec. 20, 2026

- Alerts translate while saving, with a message saying how many languages or why not. The after-response translation never ran on Acquia (tested on the IDE); "Translate now" proved the AI works.

## 1.2.1 – Dec. 20, 2026

- Start and End can stay blank (show from now, no end). Core's date widget saved the current time for a blank timestamp, so both became "now" and failed "End must be after Start".
- Translations: the last problem shows on the alert form, with a "Translate now" button; red alerts get a message when approved translations are saved.
- No request for www's feed while www has none (HTTP 404), so pages log no console error; cron checks again.

## 1.2.0 – Dec. 20, 2026

- Alerts in Spanish and Vietnamese (Mike, Dec. 20): AI (A02) translates an alert right after it is saved. Blue and yellow alerts show the translation at once; red alerts show in English until a person ticks "Approved" in the alert's Translations section. A person's edits are kept until the English changes. Translations travel in www's feed.

## 1.1.0 – Dec. 11, 2026

- Site alerts (Mike, Dec. 11): administrators on any site can now add alerts there (Content >
  Global alerts). Away from www they show only on that site, beside www's global alerts: up to
  three in all, red first, then yellow, blue, green, and within a color www's before the site's.
  The browser keeps them when it redraws the strip from www's feed. They are never sent to
  other sites. On www nothing changes.

## 1.0.1 – Dec. 10, 2026

- Alerts sit below Drupal's fixed admin top bar for signed-in editors (Layout Builder included)
  instead of under it: the script gives them the bar's real height as top margin (the bar can
  wrap to two rows) and drops the page's own offset under them, so there is no extra gap.
