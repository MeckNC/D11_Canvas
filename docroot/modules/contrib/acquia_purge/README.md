# Acquia Purge

Top-notch cache invalidation on Acquia Cloud!

The Acquia Purge module invalidates cached content on Acquia Cloud (Varnish)
and, optionally, on Acquia Platform CDN. It builds on the
[Purge](https://www.drupal.org/project/purge) cache invalidation framework and
offers a turn-key experience: once installed, Drupal's own cache tags are used
to invalidate exactly the pages that changed, so you can set the page cache
maximum age to a very high value (such as a year) without serving stale content.

* Project page: <https://www.drupal.org/project/acquia_purge>
* Issue queue: <https://www.drupal.org/project/issues/acquia_purge>
* Acquia documentation: <https://docs.acquia.com/resources/installing-acquia-purge>

## Table of contents

* [Requirements](#requirements)
* [Recommended modules](#recommended-modules)
* [Installation](#installation)
* [Configuration](#configuration)
* [Troubleshooting](#troubleshooting)
* [Submodules](#submodules)
* [Maintainers](#maintainers)

## Requirements

This module requires the following modules:

* [Purge](https://www.drupal.org/project/purge) (`purge` and
  `purge_queuer_coretags`).

Your site must run on Acquia Cloud. The module detects the environment it runs
in; anywhere else it reports an informational diagnostic and does nothing.

## Recommended modules

The following Purge submodules complete a typical setup and are enabled by the
[installation instructions](INSTALL.md):

* `purge_drush`: Drush commands to configure and inspect Purge.
* `purge_processor_lateruntime`: processes queued invalidations at the end of
  each request.
* `purge_processor_cron`: processes the queue on cron runs.
* `purge_ui`: administrative user interface for Purge.

The `purge_queuer_url` module is **not** recommended on Acquia Cloud: it queues
a URL for every cached page and creates a very high load.

## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

Step-by-step instructions, including the Drush commands to add the purgers,
are in [INSTALL.md](INSTALL.md).

## Configuration

Acquia Purge has no configuration forms. Everything it needs about the Acquia
Cloud environment is detected automatically, and the few options that exist are
set in `settings.php` so that changes stay traceable.

### Purgers

Add the "Acquia Cloud" purger, which invalidates Acquia Cloud's Varnish layer:

```
drush p:purger-add --if-not-exists acquia_purge
```

If your subscription includes Acquia Platform CDN, add the "Acquia Platform
CDN" purger as well and move it above the Acquia Cloud purger:

```
drush p:purger-add --if-not-exists acquia_platform_cdn
drush p:purger-ls
drush p:purger-mvu <instance id of acquia_platform_cdn>
```

The Acquia Cloud purger supports the `url`, `wildcardurl`, `tag` and
`everything` invalidation types. The Acquia Platform CDN purger supports
`url`, `tag` and `everything`.

### Diagnostics

Verify that Purge reports your setup as working:

```
drush p:diagnostics --fields=title,severity
```

Acquia Purge adds three diagnostic checks:

* **Acquia Cloud**: validates the detected Acquia Cloud configuration.
* **Acquia Platform CDN**: validates the Platform CDN configuration, when the
  purger is enabled.
* **Acquia Purge Recommendations**: warns about setups that hurt cache
  invalidation, such as basic HTTP authentication, a missing Acquia Cloud
  purger, the `purge_queuer_url` module, or a missing cron or late runtime
  processor.

### Settings

The following `settings.php` options exist:

* `$settings['acquia_purge_token']` (default: not set): sets a custom
  `X-Acquia-Purge` header value on invalidation requests. This helps to offset
  DDOS-style attacks but requires matching balancer-level configuration, so
  contact Acquia Support before using it.
* `$settings['acquia_service_credentials']['platform_cdn']`: Acquia Platform
  CDN vendor and credentials, normally provided by the platform. When set, it
  takes priority over the `acquia_purge.platform_cdn` state value that Acquia
  uses to provision Platform CDN.

## Troubleshooting

* Run `drush p:diagnostics` first; every check should report "OK".
* Enable Purge's debug logging with `drush p:debug-en` (and disable it again
  with `drush p:debug-dis`). The purgers then log every request they make to
  Acquia Cloud and Platform CDN in the Drupal log.
* Inspect the queue with `drush p:queue-stats` and `drush p:queue-browse`.

## Submodules

* **Acquia Purge GeoIP** (`acquia_purge_geoip`): adds the `X-Geo-Country`
  header to Drupal's `Vary` response header so that cached pages vary by the
  visitor's country.

## Maintainers

This module is maintained by [Acquia](https://www.acquia.com). Report bugs
and feature requests in the
[issue queue](https://www.drupal.org/project/issues/acquia_purge).
