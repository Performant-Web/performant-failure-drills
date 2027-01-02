=== Performant Failure Drills ===
Contributors: performantweb
Tags: simulate, testing, staging, fault injection, debug
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

On a staging site, switch on one failure at a time (slow or failing outside API, failing mail, stopped WP-Cron, slow queries) and see what broke.

== Description ==

Performant Failure Drills is in development and not yet released.

== Frequently Asked Questions ==

= Can I run a drill from a CI job? =

Yes. `wp performant-drills start <http|mail|cron|queries|cache>` (with `--mode`, `--minutes`, `--seconds`, `--ms` or `--hosts`), `stop`, `status` and `report` are WP-CLI commands. From the command line a drill affects every request on the site, except sign-in, the Failure Drills screen and these commands. Exit codes: 0 done; 1 bad input or another error; 2 not allowed on this site; 3 a drill is already running; 4 no report to show; 5 with `report --exit-code-on-errors`, when new PHP errors were recorded. A CI job runs `start`, then its tests, then `stop`, then `report`.

= How do I ask for help? =

Open Tools → Failure Drills, press Copy diagnostics and paste the text into your support topic.

== Privacy ==

This site uses Performant Failure Drills on its test copies to make one failure happen on purpose and report what followed. A report keeps the user account that started the drill and the web addresses (without query strings) of the pages affected, and never visitors' IP addresses, cookies or email addresses. The last 10 reports are kept and older ones are removed. Nothing is sent off this site.

Tools → Export Personal Data and Erase Personal Data cover the reports: the export lists the drills a person started, and erasing keeps each report and removes who started it.

== Changelog ==

= 0.1.0 =
* In development.
* Privacy: a personal data exporter and eraser for who started each drill, and suggested privacy policy text.
* WP-CLI: `wp performant-drills start`, `stop`, `status` and `report`, with exit codes.
* WP-CLI: `start cache` makes the object cache return nothing, and says what the drill does not cover.
* Copy diagnostics on the screen and in Site Health → Info: a plain-text block with no personal data.
* Tools → Failure Drills: start a drill, watch its countdown, stop it, and read its report.
