# Changelog

## 1.2.0

- Follows the accessibility provider switch from meck_accessibility
  ($settings['meck_accessibility_provider']: legacy | native | disabled).
  Unless the provider is "legacy", the Recite Me library is not attached,
  the Asset Injector loader (asset_injector/js.meck_reciteme) is removed
  in hook_page_attachments_alter(), and no Recite Me key reaches
  drupalSettings, so the browser never requests api.reciteme.com.
  The key, the Asset Injector entity and the settings are left as they are.

## 1.1.0

- #879: the Recite Me launcher (div.reciteme-button) gets role="button",
  its accessible name, tabindex="0" and Enter/Space on every page and theme;
  its icon is hidden from assistive tech.

## 1.0.0

- Register the Recite Me browser key with Meck Keys and Settings.
- Provide the optional theme-scoped Asset Injector loader for the masthead.
