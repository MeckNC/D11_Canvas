# Meck Accessibility (meck_accessibility)

A native accessibility panel for the Mecklenburg County D11 sites, meant to
replace the Recite Me toolbar. It opens from the header's existing
accessibility button (desktop and phone menu). There is no floating widget.

## Provider switch

Set in settings.php (never in config, so it can differ per environment):

```php
$settings['meck_accessibility_provider'] = 'native'; // or 'legacy' or 'disabled'
```

| Value      | Header button opens | Recite Me loaded |
|------------|---------------------|------------------|
| `legacy`   | Recite Me           | yes (as before)  |
| `native`   | this panel          | no               |
| `disabled` | nothing (no button) | no               |

Without the setting, the provider is `native` on Acquia IDEs
(`AH_SITE_ENVIRONMENT=ide`) and `legacy` everywhere else, so Dev, Stage and
Prod keep Recite Me until someone sets the value.

### How Recite Me is turned off (not legacy)

meck_reciteme 1.2.0 checks the provider. When it isn't `legacy`:

- `meck_reciteme/a11y` is not attached,
- `asset_injector/js.meck_reciteme` (the loader that fetches
  `api.reciteme.com`) is removed in `hook_page_attachments_alter()`,
- the Recite Me key is not added to drupalSettings,
- the Twig button is not printed.

Nothing is deleted: the key in Meck Keys, the Asset Injector entity and all
settings stay, so setting `legacy` restores Recite Me after `drush cr`.

If Google Tag Manager (GTM-N2WXR4H) also injects Recite Me, that is outside
Drupal and is not changed by this module.

### Turning the native panel off

Set `$settings['meck_accessibility_provider'] = 'legacy';` (or `disabled`) and
run `drush cr`, or uninstall the module (`drush pmu meck_accessibility`), after
which meck_reciteme behaves as before.

## Preferences

- Stored only in the browser: `localStorage['meck.a11y']` (or sessionStorage
  when "Remember on this device" is off). Versioned (`v: 1`). No cookies, no
  server requests, so page caching is untouched.
- A small inline head script applies the saved classes to `<html>` before the
  first paint, so pages don't flash.
- `window.meckA11y.get() / set() / undo() / reset()` for scripting.
- Cross-subdomain sharing (a `.mecknc.gov` cookie or a storage iframe) is not
  built yet; the storage adapter in `js/a11y.js` is where it would go.

## Files

- `js/a11y-head.js`: inlined in `<head>`; applies classes and variables.
- `js/a11y.js` + `css/a11y.css`: the panel and effects (deferred).
- `js/a11y-magnifier.js`: loaded only when the magnifier is turned on.

Sizes (gzip): a11y.js 10.2 KB, a11y.css 5.0 KB, magnifier 5.0 KB (on demand),
head script 2.3 KB inline.

## Known limitations

- **Glass magnifier** shows a copy of the page taken when it starts (re-copied
  after changes settle). Iframes, video and canvas are left out of the copy,
  and the fixed header appears at the top of the copy, not over each area.
- **Reading lens (line)** uses `caretRangeFromPoint`, so it reads text, not
  images or text inside form fields.
- **Color filters** are approximations (daltonization matrices); they help
  tell colors apart but do not restore color vision. Filters don't apply to
  cross-origin iframes (maps, video players).
- **Dark / high contrast themes** override colors with CSS; images, maps and
  embedded content keep their own colors.
- **Fonts**: "Readable" uses Verdana/Tahoma and system fonts. No dyslexia
  font is downloaded (that would add a request and a licence check).
- **Larger cursor** is a CSS cursor image; touch devices have no cursor.
- **Text size** scales the root font size. Parts of a page sized in px (six
  rules in the theme) don't grow.
- Remote header/footer HTML from the County site is styled like the rest of the
  page, but its own scripts are not changed.
