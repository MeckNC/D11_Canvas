# Meck Site Import

Sandbox tool. Brings one live site at a time over to Canvas, as drafts, with a review screen.

1. Copy the site (reads only, over SSH; stays in `~/site-import`, never in the repository):
   `bash docroot/modules/custom/meck_site_import/scripts/fetch.sh bocc`
2. Make the pages: `drush msi bocc` (`--dry-run` saves nothing; `--pages=251,261` for a few).
   `bocc.mecknc.gov/leigh-altman` becomes `/bocc/leigh-altman`.
3. Review: Content > Live pages to approve. The live page is beside the new one, with what each
   old component became, what needs a look, and Approve or Needs work.

4. Publish: `drush msip bocc` sends every page through the publishing checks and publishes those
   that pass. A page that does not pass stays a draft, with its list.

Running it again updates the pages that it made, but never a page that is approved or was edited by
hand. Other pages are never changed, and no term is ever added. `drush msic bocc` compares again.

No old classes, styles or scripts come over. What has no match is left out and listed on the page.
What was decided for one site (where a dead link goes, a script that is not needed, a website that may be shown
in a page) is in `src/Answers.php`.
