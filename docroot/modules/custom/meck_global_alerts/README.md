# Meck Global Alerts

Alerts across the very top of every page on every county site (Figma
"Global Alert"): red, yellow, blue or green bar, Font Awesome icon in a
white square (picked with the Meck Font Awesome picker), optional heading,
a message with bold, italic and links, and an optional button.

- **Who:** administrators (the administrator role has every permission,
  including "Post global alerts"; give it to no other role).
- **Site alerts (1.1.0):** an alert written on any site other than www shows
  only on that site, beside www's global alerts (up to three in all: red
  first, then yellow, blue, green; within a color www's first). It is never
  sent to other sites.
- **Where:** Content > Global alerts: add, edit, switch on or off,
  duplicate (as a switched-off copy) and delete. Keep ready-made alerts
  switched off and switch them on when needed. Optional start and end times.
- **Showing:** up to three at once, red first, then newest. Red cannot be
  closed; others can be closed by a visitor until the alert changes.
- **On every site, at once:** the alert strip is always in the page (empty
  and hidden when nothing shows). As each page loads, the browser asks www
  (`/meck-global-alerts.json`, cached 60 seconds) and shows or hides alerts,
  so switching one on or off reaches every site within about a minute.
  Cron keeps a copy on each site for visitors without JavaScript. Alerts
  that are switched off are never published to other sites.
- **Translation notice (1.3.0):** pages shown in another language have a
  light blue row under the alerts: "Some content was translated using AI.
  Questions or issues? Contact us | View in English". It is not an alert,
  does not count toward the three, and can be closed for the visit. Set it
  up in Content > Global alerts > Translation notice (1.4.0): on or off,
  wording, contact address (blank uses the page feedback form's) and
  translations. www's settings apply to every site, read only there.
