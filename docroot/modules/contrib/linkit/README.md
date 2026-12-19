INTRODUCTION
------------
Linkit provides an **enriched linking experience for internal and
external linking** with editors by using an autocomplete field. Linkit
has by default support for nodes, users, taxonomy terms, files,
comments and **basic support for all types of entities** that defines a
canonical link template.

 * For a full description of the module, visit the project page:
   https://www.drupal.org/project/linkit

 * To submit bug reports and feature suggestions, or track changes:
   https://www.drupal.org/project/issues/linkit


DRUPAL CORE FEATURE COMPARISON
------------------------------
Drupal core will provide link autocomplete suggestions in CKEditor. See
https://www.drupal.org/project/drupal/issues/3317769

Below is a list of features included in Linkit which will not initially be in
Drupal core.

 * Configurable autocomplete on link fields.
 * Ability to configure metadata (with token support) for autcomplete suggestions
 * Ability to control number of items shown
 * Ability to toggle published/unpublished entities in suggestions
 * IMCE integration
 * Pluggable, configurable, and alterable matchers
 * Pluggable, configurable, and alterable attributes

REQUIREMENTS
------------

No special requirements


INSTALLATION
------------

* Normal module installation procedure. See
https://www.drupal.org/documentation/install/modules-themes/modules-8

* **Enable Linkit**
To enable Linkit, go to `/admin/config/content/formats` and edit the
desired text format you want to enable Linkit for. Linkit will alter
the default link plugin, so make sure that it is enabled. When the
default link plugin is enabled, you will have to select a Linkit
profile to use in the "Drupal link" tab under the toolbar configuration.

* **Enable Linkit filter**
Linkit will insert URLs in a format like "entity:node/1". The Linkit
filter will then transform that URL into a "real" URL when rendering
the text. **Note: The Linkit filter must run before "Limit allowed HTML
tags and correct faulty HTML"**.

* If the **Limit allowed HTML tags and correct faulty HTML** filter is
enabled, add *data-entity-type* and *data-entity-uuid* to the `<a>` tag
in the *Allowed HTML* tags (i.e. `<a href data-entity-type data-entity-uuid>`).

* (optional) **Use automatic titles with the Linkit filter**
If automatic titles is enabled in the Linkit filter settings, and
**Limit allowed HTML tags and correct faulty HTML** is enabled, add
*title*  to the `<a>` tag in the *Allowed HTML* tags (i.e.
`<a href data-entity-type data-entity-uuid title>`).


CONFIGURATION
-------------

A default Linkit profile will have been installed as a step in the
module installation process. The profile will contain information about
which plugins to use.

You can create additional profiles at `/admin/config/content/linkit`.


CONVERTING EXISTING LINKS
-------------------------

The Linkit filter only processes links that were inserted with Linkit. The
included "Linkit link converter" submodule converts plain internal links (e.g.
`/node/123`, URL aliases or absolute links to the site) in formatted text
fields into Linkit links, so they get the current URL alias and title, too.

 * Bulk conversion of existing content with a preview, in the admin UI, with
   Drush or with the Drupal core console (`dr`)
 * Conversion of links when content is saved (enabled by default)
 * Selection of entity types, bundles, fields and text formats
 * Optionally keeps the "changed" date and converts drafts of Content
   Moderation
 * Supports Path alias, File, Redirect (links to redirects are updated to their
   target), Content Moderation and Pathologic

See `modules/linkit_convert/README.md`.


PLUGIN EXAMPLES
---------------

There are plugin implementation examples in the linkit_test module
bundled with Linkit core.


MAINTAINERS
-----------

Current maintainers:
 * Emil Stjerneman (anon) - https://www.drupal.org/user/464598
 * Mark Fullmer (mark_fullmer) - https://www.drupal.org/u/mark_fullmer
