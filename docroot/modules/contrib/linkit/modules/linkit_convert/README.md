INTRODUCTION
------------
The Linkit link converter converts plain internal links in formatted text
fields into Linkit links: in existing content with a bulk conversion, and in
new content when it is saved.

The "Linkit URL converter" filter only processes links that were inserted with
Linkit: they have the `data-entity-type` and `data-entity-uuid` attributes.
Plain internal links like `<a href="/node/123">`, from older content,
migrations, pasted or typed by hand, are left as they are. After the
conversion, they are rendered like Linkit links: with the current URL alias,
the title of the linked entity (if enabled in the filter) and the cache
dependencies on it.

Key features:

 * Bulk conversion of existing content with a preview, in the admin UI, with
   Drush or with the Drupal core console (`dr`)
 * Conversion of links when content is saved (enabled by default)
 * Selection of entity types, bundles, fields and text formats
 * Keeps the "changed" date of converted content (can be turned off)
 * Converts drafts of Content Moderation (optional)
 * Ignores links matching a CSS selector
 * Converts links to redirects of the Redirect module into links to their
   target (optional)
 * Treats additional URLs of the site and the local paths of Pathologic as
   this site


WHAT IS CONVERTED
-----------------
A link is converted if its href points to an entity Linkit can reference:

 * internal paths like `/node/123` or `node/123`
 * URL aliases like `/about-us`, in the language of the translation
 * paths with a URL language prefix, like `/de/node/123` or `/de/my-alias`;
   the alias is looked up in the language of the prefix
 * paths that include the base path of the site, if it is installed in a
   sub-directory
 * absolute and protocol-relative URLs to the host of the site and to the
   additional URLs of the site (host names, base URLs or base paths)
 * URLs of public and private managed files
 * with the Redirect option: source paths of redirects to one of the above

A converted link keeps its href, including the query string and the fragment,
and gets the `data-entity-type`, `data-entity-uuid` and
`data-entity-substitution` attributes. A link to a redirect gets the internal
path of the redirect target as new href, with the query string and fragment
of the link.

These links are not changed:

 * links that already are Linkit links
 * links with the `data-linkit-ignore` attribute, or matching the CSS
   selector of the settings or the conversion (e.g.
   `.no-linkit, [target="_blank"], .external a`)
 * external links, links to the front page and links whose target is not an
   entity

Only formatted text fields (Text (formatted), Text (formatted, long) and Text
(formatted, long, with summary)) are converted. By default, only values in
text formats that have the "Linkit URL converter" filter enabled are
converted; the bulk conversion can select other text formats, too. All
translations are converted. Changed entities are saved as a new revision where
supported, by default without updating their "changed" date.

Entities with a newer pending revision than the default one (e.g. a draft of
Content Moderation) are skipped and reported, because saving the default
revision would replace the draft as the latest revision. With Content
Moderation, the "Include drafts" option converts the draft, too, and saves it
as a new draft.

The Linkit attributes make a converted value longer. Values that would exceed
the maximum length of their field (e.g. a "Text (formatted)" field with the
default maximum length of 255 characters) are left unchanged and reported. If
saving an entity fails, the error is logged, its links are reported as failed
and the conversion continues with the next entity.

Non-reusable (inline) content blocks, e.g. the ones of Layout Builder, are not
converted by the bulk conversion: Layout Builder shows the block revision
stored in the layout, so a new revision of the block would not be shown and
would be replaced when the layout is saved again. With "Convert links when
content is saved", an inline block is converted when it is edited in the
layout.


SUPPORTED MODULES
-----------------
These optional modules are supported when they are installed. The settings
page and the conversion form list them with their status.

 * Path alias: links to URL aliases are converted.
 * File: links to public and private managed files are converted, with the
   file substitution.
 * Redirect: optionally, links to the source path of a redirect are converted
   into links to the redirect target.
 * Content Moderation: optionally, pending revisions (drafts) are converted,
   too.
 * Pathologic: the URLs the Pathologic filter of a text format considers local
   ("Also considered local") are treated as links to this site.


REQUIREMENTS
------------
Linkit, with the "Linkit URL converter" filter enabled for the text formats to
convert.


CONFIGURATION
-------------
Go to Configuration » Content authoring » Linkit » Convert existing links »
Settings (`/admin/config/content/linkit/convert-links/settings`). This
requires the "Convert existing links to Linkit links" permission.

 * **Convert links when content is saved** (enabled by default): converts the
   links in formatted text fields with a text format that has the Linkit
   filter enabled whenever content is saved, e.g. pasted absolute or relative
   links to the site. Content saved by a migration or another synchronization
   is not changed.
 * **Ignore links matching this CSS selector**, e.g.
   `.no-linkit, [target="_blank"]`
 * **Additional URLs of this site**: host names, base URLs or base paths, e.g.
   an old domain or the URL of the live site on a development copy. The URL
   of the current request is always included. For text formats with the
   Pathologic filter enabled, its local paths ("Also considered local") are
   included, too, so they don't need to be repeated here.
 * **Follow redirects** (requires Redirect)

The ignore selector, the additional URLs and the redirect option are also the
defaults of the bulk conversion.


USAGE
-----
Preview the conversion first, to see which links would be converted.

**Form:** go to Configuration » Content authoring » Linkit and click
"Convert existing links" (`/admin/config/content/linkit/convert-links`). This
requires the "Convert existing links to Linkit links" permission. Select the
entity types and, optionally, bundles and fields, the text formats and the
options. "Preview" lists the links that would be converted in a table,
"Convert links" converts them. The table of the last run (up to 1000 links)
and the settings are kept for the current user.

**Drush:**

    # List the links that would be converted.
    drush --uri=https://example.com linkit:convert-links --dry-run

    # Convert the links in the body field of basic pages.
    drush --uri=https://example.com linkit:convert-links --entity-type=node --bundle=page --field-name=body

    # Also convert links to other host names and follow redirects.
    drush --uri=https://example.com linkit:convert-links --additional-url=www.example.com,old.example.com --redirects

    # Convert the links in all text formats, except external ones.
    drush --uri=https://example.com linkit:convert-links --text-format=_ANY_ --ignore-selector='.external a'

**Drupal core console** (Drupal 11.4 and later), with the same options:

    vendor/bin/dr --url=https://example.com linkit:convert-links --dry-run
    vendor/bin/dr --url=https://example.com linkit:convert-links --yes

Options (the same as on the form):

 * `--entity-type`, `--bundle`, `--field-name`: comma-separated lists. If
   omitted, all.
 * `--text-format`: comma-separated text formats. If omitted, the text formats
   with the Linkit filter enabled. `_ANY_` selects all text formats.
 * `--ignore-selector`: CSS selector of links that are not converted. If
   omitted, the one of the settings.
 * `--additional-url`: comma-separated additional URLs of the site, added to
   the ones of the settings and the local paths of Pathologic.
 * `--redirects`: follow redirects (requires Redirect).
 * `--include-drafts`: convert drafts, too (requires Content Moderation).
 * `--update-changed`: update the "changed" date of saved entities. By
   default, it is kept.
 * `--batch-size`, `--dry-run`, `--format`, and `--yes` to skip the
   confirmation (`dr`; Drush has its own `--yes`).

Use `--uri` (Drush) or `--url` (`dr`) so that absolute links to the site's
host are recognized: without it, the site URL is unknown and the command shows
a warning.
