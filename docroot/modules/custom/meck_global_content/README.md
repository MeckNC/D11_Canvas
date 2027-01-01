# Meck Global Content

Content every county site shows the same way, chosen on www in
Appearance > Meck Global Content:

- **Shared blocks:** reusable custom blocks (for example the County
  Subscriptions tab on /subscribe). Copied to every site with the same UUID,
  so `block_content:<uuid>` (a page or a Meck Tabs panel) shows the shared
  block everywhere. Read-only away from www.
- **Shared redirects:** `/old-address => https://www.mecknc.gov/new-address`, made on
  every other site with the Redirect module (301).

**When it copies (never on a schedule):**
- on every deploy: the MEO Stage workflow runs `drush meck-global:sync` on
  each site after `updb` and `cr`;
- when someone runs **Global content sync** (admin toolbar > Run cron >
  Global content sync, or `/admin/config/system/global-content-sync`).

www publishes `/meck-global-content.json` (public, read-only). A failed or
bad read changes nothing. Media and other references are matched by UUID;
anything missing on a site is listed in the sync report.
