# Installation

The Acquia Purge module provides integration with the
[Purge module](https://www.drupal.org/project/purge) and makes it extremely
simple to achieve accurate, efficient cache invalidation on your Acquia Cloud
environment.

Setting it all up shouldn't take long:

1. Download and enable the required modules:

   ```
   drush en acquia_purge --yes
   ```

2. Also enable the necessary Purge components:

   ```
   drush en purge_drush purge_queuer_coretags \
   purge_processor_lateruntime purge_processor_cron purge_ui  --yes
   ```

3. Add the "`Acquia Cloud`" purger to your configuration:

   ```
   drush p:purger-add --if-not-exists acquia_purge
   ```

4. To invalidate your _Acquia Platform CDN_ subscription, add a second purger:

   ```
   drush p:purger-add --if-not-exists acquia_platform_cdn
   ```
   ```
   drush p:purger-ls|grep acquia_platform_cdn
     f0eed62e59   acquia_platform_cdn   Acquia Platform CDN
   ```
   ```
   drush p:purger-mvu f0eed62e59
   ```
   ```
   drush p:purger-ls
    ------------ --------------------- ----------------------------
     Instance     Plugin                Label
    ------------ --------------------- ----------------------------
     f0eed62e59   acquia_platform_cdn   Acquia Platform CDN
     bcddfb627d   acquia_purge          Acquia Cloud
    ------------ --------------------- ----------------------------
   ```

   Two queue processors are enabled here and they complement each other:

   * `purge_processor_cron` processes the queue every time cron runs. This is
     the baseline for every Acquia Cloud site and should always be enabled.
     Note that Acquia Cloud scheduled jobs run at most every few minutes, so
     with cron alone an invalidation can wait that long, or longer when the
     queue holds more items than one cron run can process.
   * `purge_processor_lateruntime` additionally processes the queue at the end
     of every request, so invalidations reach Acquia Cloud almost immediately
     after content changes instead of waiting for the next cron run. Purge
     describes this as being for "high latency configurations", where latency
     means the delay between a change in Drupal and the purge request reaching
     Acquia Cloud, not the network latency of the hosting platform.

   The late runtime processor is optional. It does its work inside the request
   that triggered the invalidation, typically an authenticated editor's, so on
   busy sites with a lot of authenticated traffic or editorial activity it can
   add noticeable load. If that describes your site, disable
   `purge_processor_lateruntime` and rely on the cron processor; Acquia Purge
   only reports this as informational, not as a warning.

5. Verify if purge reports that your setup is working:
   ```
   drush p:diagnostics --fields=title,severity
    ------------------------------ ----------
     Title                          Severity
    ------------------------------ ----------
     Acquia Purge Recommendations   OK
     Acquia Platform CDN            OK
     Acquia Cloud                   OK
     Queuers                        OK
     Page cache max age             OK
     Page cache                     OK
     Purgers                        OK
     Capacity                       OK
     Queue size                     OK
     Processors                     OK
    ------------------------------ ----------
   ```

### Tuning

By strict design and principle, this module doesn't have any UI exposed settings
or configuration forms. The reason behind this philosophy is that - as a pure -
utility module only site administrators should be able to change anything and if
they do, things should be traceable in ``settings.php``. Although Acquia Purge
attempts to stay as turnkey and zeroconf as possible, the following options
exist as of this version and documented below:

```
╔══════════════════════════╦═══════╦═══════════════════════════════════════════╗
║      $settings key       ║ Deflt ║               Description                 ║
╠══════════════════════════╬═══════╬═══════════════════════════════════════════╣
║ acquia_purge_token       ║ FALSE ║ If set, this allows you to set a custom   ║
║                          ║       ║ X-Acquia-Purge header value. This helps   ║
║                          ║       ║ offset DDOS style attacks but requires    ║
║                          ║       ║ balancer level configuration chances for  ║
║                          ║       ║ you need to contact Acquia Support.       ║
║                          ║       ║ $settings['acquia_purge_token'] = 'secret'║
╚══════════════════════════╩═══════╩═══════════════════════════════════════════╝
```

### Local / Non-Acquia Cloud Environments

No configuration is needed to run this module outside of Acquia Cloud, for
example on local development environments, in CI pipelines or on third-party
test hosting. It can stay enabled and configured everywhere; there is no need
for `config_split` or a settings override to turn it off.

The module detects Acquia Cloud through the `reverse_proxies` setting and the
`ah_site_info_keyed()` function (or `$GLOBALS['gardens_site_settings']` on
Site Factory), which only exist on Acquia infrastructure. When these are absent,
the "Acquia Cloud" purger sends no requests at all and marks every invalidation
it is handed as succeeded, so the Purge queue drains normally instead of
accumulating failed items. The Purge diagnostics page reports this as an
informational message: _"Acquia Purge only works on your Acquia Cloud
environment and doesn't work outside of it."_

Note that this applies to the `acquia_purge` purger only. The optional
`acquia_platform_cdn` purger requires its CDN credentials and reports an error
(which halts all Purge processing) when they are missing, so only add that
purger on environments that have Acquia Platform CDN configured.
