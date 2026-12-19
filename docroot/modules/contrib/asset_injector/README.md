INTRODUCTION
============

This combines the two modules,
[CSS Injector](https://www.drupal.org/project/css_injector) and
[JS Injector](https://www.drupal.org/project/js_injector), into a
single module for simplicity.
As described from those modules, this functions the same. This module is
definitely not a replacement for full-fledged theming, but it provides
site administrators with a quick and easy way of tweaking things without
diving into full-fledged theme hacking.


CSS INJECTOR
------------

Allows administrators to inject CSS into the page output based on
configurable rules. It's useful for adding simple CSS tweaks without
modifying a site's official theme.


JS INJECTOR
-----------

Allows administrators to inject JS into the page output based on
configurable rules. It's useful for adding simple JS tweaks without
modifying a site's official theme.

These configurations uses Drupal 8 Entity API and therefore all
configurations are held in the database. This means they are exportable
using features or custom module installs using yml files.

This is great for multi-site installations where each site may have a
few minor differences. It is sometimes easiest to allow for single site
configurations.


REQUIREMENTS
============
This module requires no other modules. The Ace editor library is optional.

The CSS and JS editor forms use the Ace editor. By default, the module loads it
from cdnjs.cloudflare.com, with Sub-resource Integrity, and without syntax
checking.

To load the Ace editor from your own server, install it in a libraries
directory. This works with a content security policy that doesn't allow the
CDN, and turns on syntax checking. The module uses the first of these files
that exists:

    /libraries/ace-builds/src-min-noconflict/ace.js
    /libraries/ace/src-min-noconflict/ace.js
    /libraries/ace/ace.js

The module also looks in `sites/<site>/libraries/` and in the `libraries/`
directory of the installation profile. Rebuild the caches after you add or
remove the library. The status report shows where the Ace editor is loaded
from.

With Composer, add a package definition to the "repositories" section of your
site's `composer.json`, with the version you need, and run
`composer require ajaxorg/ace-builds`:

```
"ace-builds": {
    "type": "package",
    "package": {
        "name": "ajaxorg/ace-builds",
        "type": "drupal-library",
        "version": "1.45.2",
        "dist": {
            "type": "zip",
            "url": "https://github.com/ajaxorg/ace-builds/archive/refs/tags/v1.45.2.zip"
        }
    }
}
```

This needs the usual `installer-paths` entry for `type:drupal-library`. The
vardot/ace Composer package also works, and installs to `/libraries/ace`:

    composer require vardot/ace

Without Composer, download https://github.com/ajaxorg/ace-builds and extract
it to `/libraries/ace-builds`.

With a local copy, the Ace editor needs these content security policy sources
on the editor forms, besides `'self'` for scripts and workers:

- `style-src 'unsafe-inline'`: Ace adds its styles to the page.
- `img-src data:`: Ace's gutter icons.


INSTALLATION
============

Install as you would normally install a contributed Drupal module. See:
   https://drupal.org/documentation/install/modules-themes/modules-8
   for further information.


CONFIGURATION
=============
1. Configure user permissions in Administration » People » Permissions:
    * Administer CSS Assets
       Add and configure CSS injector configurations
    * Administer JS Assets
       Add and configure JS injector configurations. Give to trusted roles only.
2. Add JS and CSS Assets in Administration » Configuration » Development »
    Asset Injector
    Choose the desired asset to be injected and click to add a new.
    Upon saving a new asset or editing an existing asset, caches will
    automatically be flushed. This may result in a slowly loading page after
    submitting the form.
