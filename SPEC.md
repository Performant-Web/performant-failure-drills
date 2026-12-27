# SPEC: Performant Failure Drills

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-failure-drills` (free on WordPress.org, checked 2026-12-24; recheck before submission) |
| Status | draft |
| Category | site-health-performance |
| Last updated | 2026-12-24 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-failure-drills.md` (figures of 2026-12-24) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfdrills_` (options, hooks, table); REST `performant-drills/v1`; namespace `Performant\FailureDrills`; CLI `wp performant-drills` |

## 1. One-liner

On a staging site, switch on one failure at a time (slow or failing outside API, failing mail, stopped WP-Cron, slow queries) and see what broke.

(139 characters.)

## 2. The problem and who has it

A site works while everything around it works. Then an outside API slows down, mail stops going out, or WP-Cron stops running, and the site shows its real behaviour: blocked pages, orders without emails, jobs that never run. Few owners and developers see that before it happens, because nothing in WordPress makes a failure happen on purpose and writes down what followed. We found no forum thread asking for such a tool; the need is inferred from how often these failures hurt (§3).

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Plugin or theme developer | "Does my code survive a failing API or mail call?" | The drill reaches the code through the same WordPress hooks real failures pass through, and the report names what errored |
| Agency or freelancer | Check a client's staging copy before a launch, a handover or a hosting move | One drill at a time, a plain report, and a certainty that production can't be touched |
| Store or site owner | "What happens to my site when my payment or shipping API is down?" | A start button, an end that comes by itself, and a report in plain words |

## 3. Evidence: the pains we fix

No source we found asks for this tool. These are the pains the drills let a person see before a real failure does.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Outside calls are blocking and default to a 5-second timeout, so a slow API can use up PHP workers and hold pages | [Delicious Brains](https://deliciousbrains.com/api-bottlenecks-in-wordpress/), [WordPress VIP docs](https://docs.wpvip.com/databases/optimize-queries/retrieving-remote-data/), core tickets [#27776](https://core.trac.wordpress.org/ticket/27776), [#63547](https://core.trac.wordpress.org/ticket/63547) | The outside API drill (F2): slow, timing out, erroring, or answering 503, with page time against a baseline |
| P2 | A site "works" until one part partly fails; partial failures slow everything quietly | [Kinsta on partial failures](https://kinsta.com/blog/wordpress-performance-partial-failures/) | One failure at a time (Must never 2), so the report says which failure caused what |
| P3 | Core's own tests already mock failures with `pre_http_request`; plugin authors rewrite the same mocks in each project (inferred; no thread found) | [`pre_http_request`](https://developer.wordpress.org/reference/hooks/pre_http_request/) | Mail, cron and query drills (F3 to F5) as ready-made hooks, and WP-CLI commands so a CI job can run them (F7) |

Not in v0.1 but from the same research: a persistent object cache failing quietly ([write-up](https://www.webops.host/blog/silent-redis-cache-failures-plesk-litespeed-extension), core tickets [#33276](https://core.trac.wordpress.org/ticket/33276), [#60011](https://core.trac.wordpress.org/ticket/60011), [#58000](https://core.trac.wordpress.org/ticket/58000)). See "Not doing" in §7.

## 4. Competitors and our angle

Figures read from `api.wordpress.org` on 2026-12-24. None of them injects a failure and reports what followed.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Health Check & Troubleshooting](https://wordpress.org/plugins/health-check/) | 200,000+ | 2024-07-25 | 3.6/5 (181) | Finds common problems; a troubleshooting mode that disables plugins and themes for the current user only | Injects no failure |
| [Query Monitor](https://wordpress.org/plugins/query-monitor/) | 200,000+ | 2026-12-08 | 4.9/5 (471) | Shows queries, outside HTTP calls and hooks | Observes; injects nothing |
| [Check & Log Email](https://wordpress.org/plugins/check-email/) | 90,000+ | 2026-12-09 | 4.8/5 (293) | Sends test mail and logs it | Tests that mail works, not what the site does when it fails |
| [HTTP Requests Manager](https://wordpress.org/plugins/http-requests-manager/) | 1,000+ | 2026-12-04 | 5.0/5 (8) | Logs outside requests and their time; caps timeouts and counts | Limits requests; doesn't simulate failures |
| [Debugger & Troubleshooter](https://wordpress.org/plugins/debugger-troubleshooter/) | 70+ | 2026-12-09 | 5.0/5 (2) | "Simulate plugin and theme changes", error log, slow pages | Doesn't inject API, mail, cron or query failures |

Also: core's `WP_HTTP_BLOCK_EXTERNAL` constant blocks every outside request but can't make one slow or fail on purpose; Polylang's Object Cache Annihilator is a development dependency, not a plugin on WordPress.org.

**Our angle in one sentence:** a safe, self-ending way to make one realistic failure happen on a staging site, with a report of what ran, what broke and what the drill could not cover, and nothing sent off the site.

**Parity with the closest tools' free versions.** The closest are Query Monitor (observation) and HTTP Requests Manager (outside-call log), read from their wordpress.org descriptions in the 2026-12-24 research; no plugin was installed.

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Log of outside requests with host and time (HTTP Requests Manager, Query Monitor) | v0.1, for the requests made while a drill runs | F2, F6 |
| Cap or set timeouts on outside requests (HTTP Requests Manager) | not doing: ours makes them time out, it doesn't tune them | — |
| Errors and slow pages (Debugger & Troubleshooter) | v0.1: new PHP errors and page time during the drill | F6 |
| Send a test email (Check & Log Email) | not doing: a failing send is the drill; testing a working one is theirs | F3 |
| A troubleshooting mode for one user only (Health Check) | v0.1 as the default scope: only the person who started the drill | F1 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | failure drills |
| Tags (up to 5) | simulate, testing, staging, fault injection, debug |
| Other phrases for the readme | simulate a slow API, test wp_mail failure, stop WP-Cron on staging, test how my site handles errors, chaos testing |

How these were chosen: "failure drills" is the name chosen for the idea; the other phrases are the plain-words ways of saying the same thing. A search of WordPress.org on 2026-12-24 found no plugin named for "chaos", "fault injection", "failure drill" or "latency simulator". No search volume was measured.

## 6. Must never

Each rule has a test in §12.

1. **Never run unless `wp_get_environment_type()` is `local`, `development` or `staging`.** No setting, filter, constant or button overrides this. An unconfigured site reports `production` and is refused; the screen says how to set `WP_ENVIRONMENT_TYPE`.
2. **Never run more than one drill at a time** on a site.
3. **Never run a drill without a stored end time, never longer than 15 minutes, and never rely on cron to end it.** Every request compares the time with the end time; after it, no drill filter is added.
4. **Never affect `wp-login.php`, the Failure Drills screen, its start and stop requests, or its WP-CLI commands.** The owner can always stop a drill.
5. **Never affect other people's requests in the default scope.** Only requests carrying the starter's drill cookie are touched. Affecting everyone is a second, separately worded choice (F1), and the WP-Cron drill says it is always site-wide.
6. **Never keep running after deactivation, or after the kill switch.** Deactivating ends the drill; `define( 'PERFDRILLS_DISABLE', true );` in `wp-config.php` stops every drill and blocks new ones.
7. **Never run if the environment type changes to production while a drill is active**: the filters stop that request.
8. **Never make an outside request of our own, and never send telemetry** (STANDARDS N4). The only requests the plugin makes are to the site's own home page for the baseline (F6).
9. **Never give a pass mark, grade or score.** The report states what it saw and what it did not cover (F6).
10. **Never delete, change or restore site data.** The plugin only changes what a filter returns for the length of a drill; what the site's own code does with that failure is the point of the drill, so the screen says to use a copy.
11. **Never modify other plugins' files, options or tables** (STANDARDS N9).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Drill: outside API slow or failing (WordPress HTTP API) | yes |
| Drill: mail failing (`wp_mail`) | yes |
| Drill: WP-Cron stopped | yes |
| Drill: slow database queries | yes |
| Who is affected: only the starter (default) or everyone on this site | yes |
| Report: what ran and when, new PHP errors, failed and slow outside calls, page time against a baseline, "Not covered" | yes |
| WP-CLI: start, stop, status, report, with exit codes | yes |
| Last 10 reports kept | yes |
| Copy diagnostics and Site Health info (CORE C8) | yes |

**v0.2** (written from the "Later" lines below; each is marked **v0.2**):

| Capability | In v0.2 |
| --- | --- |
| **v0.2** Drill: object cache gone (every read misses, writes are dropped), labelled with what it does not cover | yes (F9) |
| **v0.2** Drill: low memory (`memory_limit` lowered for affected requests) | yes, but only after open question 1 is answered (F10) |
| **v0.2** Both new drills in the screen, REST and WP-CLI, and in the report | yes (F9, F10) |
| **v0.2** Parity-table rows marked "later" | none exist in §4 (every row is v0.1 or not doing); nothing to add |
| **v0.2** Pro candidates | none are listed in this file; nothing to add |

**Not doing (v1), and why:**

- **Object cache down.** Replacing `$wp_object_cache` shows only "every get misses". A real Redis or Memcached outage (a connection timeout, an error from the client) needs the drop-in or the server, so a partial drill would suggest more than it tests. Later, and only with a clear label on what it does not cover.
- **Low memory.** `ini_set( 'memory_limit' )` can only matter if code allocates afterwards, a plugin loads after core, and hosts differ. Later, once a test shows it behaves the same across the runs in §11.
- **Failures a plugin cannot cause:** database down or full, disk full, DNS or TLS failure, PHP-FPM worker exhaustion, CDN or proxy down, a real cache outage, out-of-memory kills. The screen and every report list them as "Not covered".
- **Calls that skip the WordPress HTTP API** (a plugin calling cURL or an SDK directly) and calls from a visitor's browser. Also listed under "Not covered".
- **Any setting to run on production,** a "pass mark", and any hosted part or account.

## 8. User flows and acceptance criteria

1. **F1 Start a drill:** Tools → Failure Drills → pick a drill → set options → choose who is affected → Start → the screen shows the drill, a countdown and a Stop button.
   - [ ] Given a site with environment type `staging`, when an administrator starts the mail drill for 5 minutes, then the screen shows it active with its end time, and mail sent from that administrator's requests fails.
   - [ ] Given environment type `production` (or unset), when anyone opens the screen, then it shows "Failure drills only run on local, development and staging sites" with how to set `WP_ENVIRONMENT_TYPE`, and no start control. A start through REST or WP-CLI is refused with the same message.
   - [ ] Given a drill is active, when a second is started, then it is refused and names the active one.
   - [ ] Given a duration over 15 minutes, when starting, then it is refused (the field's maximum is 15; REST and CLI are checked too). The default is 5 minutes.
   - [ ] Given the default scope, when a request without the starter's drill cookie arrives, then nothing is affected. Given "everyone on this site" is chosen (a separate choice with its own warning text), then every front-end and admin request is affected except those in Must never 4.
   - [ ] Given a user without `manage_options`, when they call start, then 403.
2. **F2 Outside API drill:** modes: *Fails at once* (a `WP_Error` as a real failure would give), *Timeout* (waits the request's own timeout, then fails), *Server error* (a 503 response), *Slow* (waits the chosen seconds, then lets the real request go). Optional list of hosts; empty means every host except the site's own.
   - [ ] Given *Fails at once*, when code calls `wp_remote_get( 'https://example.com' )`, then it gets a `WP_Error` with code `http_request_failed` and the call is recorded as injected.
   - [ ] Given *Server error*, then the response code is 503 and nothing is requested.
   - [ ] Given *Slow* with 4 seconds, then the call takes at least 4 seconds and then completes normally.
   - [ ] Given a host list, then a call to another host is untouched, and a call to the site's own host (loopback, including WP-Cron's spawn) is never touched by this drill.
3. **F3 Mail drill:** modes: *Fails at once*, *Fails after N seconds*. The email is never sent.
   - [ ] Given the drill, when code calls `wp_mail()`, then it returns `false`, `wp_mail_failed` fires with a `WP_Error`, and no mail leaves the site.
4. **F4 WP-Cron drill (site-wide only):** modes: *Events never run* and *The spawn fails*.
   - [ ] Given *Events never run*, when a request would run due events, then none run and they stay scheduled.
   - [ ] Given *The spawn fails*, then the loopback request that triggers cron fails.
   - [ ] Given the 15-minute maximum passes with no request and no cron, when the next request arrives, then it is unaffected and the drill shows as ended.
   - [ ] The screen says before start: "WP-Cron drills affect every visitor and every background job on this site".
5. **F5 Slow queries drill:** adds a chosen delay (milliseconds) to each database query of an affected request, in PHP, never inside the database. The total added to one request is capped (10 seconds).
   - [ ] Given 100 ms and a request that runs 20 queries, then it takes at least 2 seconds longer, and the report shows the added time.
   - [ ] Given a request that would add more than the cap, then the added delay stops at the cap and the event is marked "capped".
   - [ ] The plugin's own queries are never delayed.
6. **F6 Report:** after a drill ends (by itself, by Stop, or by deactivation) a report is stored and shown.
   - [ ] The report lists: the drill and options; who started it; start, end and how it ended (time out, Stop, deactivation, kill switch); new PHP errors seen on affected requests (type, message, file relative to the site, line, count); outside calls that failed or took over 1 second, with host, time and whether injected; affected requests' median and slowest page time against the baseline; and the "Not covered" list.
   - [ ] The baseline is the median server time of three loopback requests to the home page made just before the drill starts. If a page cache answered them, the report says "no baseline" and gives page times alone.
   - [ ] The report holds no pass or fail, grade or score, and states "This report describes what happened during the drill. It does not say your site passed or failed."
   - [ ] "Not covered" always lists: database down or full, disk full, DNS and TLS failures, PHP-FPM exhaustion, CDN or proxy down, a real cache outage, and calls that don't use the WordPress HTTP API.
   - [ ] Given a drill with no affected requests, then the report says "No requests were affected", not an empty table.
   - [ ] Given more than 5,000 events, then the first 5,000 are kept and the report says how many more were seen.
7. **F7 WP-CLI:** `wp performant-drills start <http|mail|cron|queries|cache> [--mode=<mode>] [--minutes=<n>] [--seconds=<n>] [--ms=<n>] [--hosts=<list>]`, `stop`, `status [--format=json]`, `report [--drill=<id>] [--format=table|json] [--exit-code-on-errors]`. From the command line the scope is always site-wide (there is no browser cookie), and `start` says so.
   - [ ] Exit codes: 0 done; 1 error or bad input; 2 refused by environment type or kill switch; 3 a drill is already active; 4 nothing to report; 5 only with `--exit-code-on-errors`, when the report holds new PHP errors. The exit code 5 says only that errors were recorded; the report still gives no mark.
   - [ ] Given a CI job that starts a drill, runs its tests, stops it and reads the report as JSON, then all four commands succeed with exit 0 on a staging environment.
8. **F8 Stop:** the Stop button, `wp performant-drills stop`, deactivation, deleting the plugin, and the kill switch each end the drill.
   - [ ] Given a drill that makes every outside call fail, when the administrator opens the screen and presses Stop, then it works while the drill is active, and the next request is unaffected.
   - [ ] Given the WP-Cron drill "Events never run" is active, when Stop is pressed, then it ends without cron.
   - [ ] Given a drill with 10 minutes left, when the plugin is deactivated, then no drill filter runs on the next request and a report is stored with "ended by deactivation".
   - [ ] Given `PERFDRILLS_DISABLE` is true, then the screen says so, the drill state is cleared and start is refused (exit 2).
   - [ ] Given a request to `wp-login.php` during an "everyone" drill that fails every outside call, when a user logs in, then it works and nothing was injected.

**v0.2 features.** The v0.1 text above is unchanged. Everything in F1, F6, F7 and F8 applies to F9 and F10 as it does to F2 to F5, so the lines below give only what is new.

9. **F9 (v0.2) Object cache drill:** mode *Cache unavailable*: for an affected request, `$wp_object_cache` is replaced by an in-memory stand-in that answers every `wp_cache_get()` with a miss, accepts and drops every write, and reports `wp_cache_add()` and `wp_cache_set()` as succeeded. Transients on a site with a persistent cache then also miss. The real cache object, and any Redis or Memcached server behind it, is never called, so nothing in it is read, written or flushed. Site-wide or starter only (F1), like the HTTP drill.
   - [ ] Given the drill, when code calls `wp_cache_set( 'k', 'v' )` then `wp_cache_get( 'k' )`, then the get returns `false` (a miss) and the call is counted.
   - [ ] Given a site with a persistent cache drop-in, when the drill runs, then the drop-in's own object is never called and its stored data is unchanged after the drill (compared before and after).
   - [ ] Given the drill ends or the request is not affected, then `wp_cache_get()` works as before; nothing is restored by us because the replacement lives for one request only.
   - [ ] Before start the screen says: "This drill makes the cache return nothing. It does not test a real Redis or Memcached outage (a connection timeout or an error from the cache client), which needs the server or the drop-in." The same sentence is in the report's "Not covered" for this drill, and in `wp performant-drills start` output.
   - [ ] The report shows, per affected request, the number of cache reads that missed and writes that were dropped, and the page time against the baseline.
   - [ ] Empty state: given no affected requests, the report says "No requests were affected" (as F6).
   - [ ] Error state: given the cache object was already replaced by a plugin after ours loads, then the report says "The cache was replaced after the drill started on N requests" and counts those requests as not covered.
   - [ ] Permission: a user without `manage_options` gets 403 on start.
10. **F10 (v0.2) Low memory drill:** gated on open question 1. Mode *Lower the limit*: at plugin load, for an affected request, `ini_set( 'memory_limit', '<n>M' )` with n chosen from 32 up to the current limit. It never raises a limit and never changes `WP_MAX_MEMORY_LIMIT` or any file or option. If the value in use is already at or below n, the request is recorded as "limit not lowered".
   - [ ] Given the open question has not been answered, then the code does not register this drill and the screen does not list it.
   - [ ] Given 64 and a request whose code allocates beyond that after our plugin loads, then PHP's out-of-memory error is recorded as a new PHP error (type, message, file relative to the site, line) in the report, and the next request is unaffected.
   - [ ] Given an `n` below 32 or above the current limit, then start is refused with the limit shown (REST and CLI too).
   - [ ] Given a request where `ini_set` returned `false`, then the report says the host does not allow it and counts the request as not covered.
   - [ ] Given a request to `wp-login.php`, the screen or its stop request, then the limit is not lowered (Must never 4).
   - [ ] Before start the screen says: "This lowers the limit only for code that allocates after this plugin loads. It does not test a host that kills a process for using too much memory."
   - [ ] Empty and permission states are as in F9.
11. **F11 (v0.2) The new drills in the screen, REST and WP-CLI:** `StartForm` lists the cache drill and, once F10 is allowed, the memory drill; `wp performant-drills start <http|mail|cron|queries|cache|memory> [--mode=<mode>] [--mb=<n>]`.
   - [ ] Given `wp performant-drills start cache` on staging, then it exits 0 and says the scope is site-wide and what is not covered; on production it exits 2; with a drill active it exits 3.
   - [ ] Given `start memory --mb=16`, then it exits 1 with the allowed range.
   - [ ] Given a CI job that starts the cache drill, stops it and reads the report as JSON, then every command exits 0 on staging.

## 9. Design

**Components** (one job each; CORE C1, C2, C3, C4, C6, C8, C12 and C13 are used and not counted):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `EnvironmentGuard` | Answers "may a drill run now?": environment type, kill switch constant. Called on every request and on start | none |
| 2 | `DrillState` | The one active drill: its id, kind, options, scope, end time. Start, stop, expire | 1 |
| 3 | `Scope` | Decides whether this request is affected: the always-open lane (Must never 4), the drill cookie (signed, HttpOnly), site-wide | 2 |
| 4 | `DrillRegistry` | Loads the four drill classes and adds a drill's hooks only when the guard, the end time and the scope all say yes | 1, 2, 3 |
| 5 | `HttpDrill` | `pre_http_request` and `http_request_timeout` | 4 |
| 6 | `MailDrill` | `pre_wp_mail`, then triggers `wp_mail_failed` | 4 |
| 7 | `CronDrill` | `pre_get_ready_cron_jobs`, `cron_request` | 4 |
| 8 | `QueryDrill` | `query` filter that adds a delay, with the cap | 4 |
| 9 | `Recorder` | Events table: an error handler chained to the existing one, shutdown capture of fatals and page time, `http_api_debug` for real calls, row cap | 2, 3 |
| 10 | `Baseline` | Three loopback home page requests carrying a one-time token; the receiving request records its own server time | 2 |
| 11 | `ReportBuilder` | Summarises events into a report; keeps the last 10; the fixed "Not covered" list | 9, 10 |
| 12 | `Actions` | REST routes and admin-post handlers for start, stop, report; capability and nonce | 2, 11 |
| 13 | `Screen` | Tools → Failure Drills: status header, countdown, "Keep my reports". Prints the start form (`StartForm`, `src/Admin/StartForm.php`) and the reports list and one report (`ReportView`, `src/Admin/ReportView.php`), which are its parts | 12 |
| 14 | `Cli` | The `wp performant-drills` commands and their exit codes | 2, 11 |
| 15 | **v0.2** `CacheDrill` | Replaces `$wp_object_cache` for the request with a stand-in that misses every read and drops every write; counts both | 4 |
| 16 | **v0.2** `MemoryDrill` | Lowers `memory_limit` with `ini_set` for the request, never raises it; records when it could not | 4 |

- **How a request is decided:** at plugin load, `EnvironmentGuard` (a function call, no query), then `DrillState` (one autoloaded option), then `Scope`. Only if all three say yes does `DrillRegistry` add the drill's hooks. With no active drill, a request adds nothing else.
- **Early calls:** plugins that make outside calls before ours loads are not covered; listed under "Not covered".
- **v0.2:** `DrillRegistry` also loads `CacheDrill` and `MemoryDrill`, with the same three checks (guard, end time, scope) before any hook. The stand-in cache class lives in `src/Drills/NullCache.php` as part of `CacheDrill` (one job: answer like an empty cache). No new option, table or transient: the events table already holds a kind and call details, and the drill's options fit in `perfdrills_state` (still under 1 KB). Reports and uninstall are unchanged.

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Active drill (kind, options, scope, end time, id) | option `perfdrills_state`, autoload yes (under 1 KB) | none | yes |
| Drill cookie secret | option `perfdrills_secret`, autoload no | made on first start | yes |
| Last 10 reports | option `perfdrills_reports`, autoload no | none | yes, unless "Keep my reports" is ticked |
| Events (per affected request: drill id, time, path without query string, kind, duration ms, error or call details) | table `{prefix}perfdrills_events`, indexed on drill id and time, cap 5,000 rows, rows of a drill removed when its report ages out | none | yes, unless kept |
| "Keep my reports" | option `perfdrills_keep`, autoload no | off | yes, unless ticked (a reinstall then still knows to keep) |
| Events table schema version (CORE C12 versioned migrations; migrations run at activation and on `admin_init` when the guard allows, and the version moves only once the table is verified) | option `perfdrills_db_version`, autoload yes | `1` after activation | yes, unless "Keep my reports" is ticked (a reinstall then migrates the kept table) |
| Baseline token | transient, 60 seconds | none | expires; any `perfdrills_` transient is removed on uninstall |

- **Lifecycle** (`src/Lifecycle.php`, CORE C12): activation, migrations, deactivation, the multisite site hooks (`wp_initialize_site` on a network where the plugin is network-active, `wpmu_drop_tables`) and uninstall, on each site of a network.

- **REST** (`performant-drills/v1`): `POST /start`, `POST /stop`, `GET /status`, `GET /reports`, `GET /reports/<id>`; each needs `manage_options` and a REST nonce; start and stop never run through a drill's own filters. Stop is reachable without the plugin's JavaScript through an admin-post form.
- **Hooks for developers:** `perfdrills_drill_started`, `perfdrills_drill_ended` (id, reason). No filter exists to widen the environment list.
- **Admin UI:** Tools → Failure Drills (one submenu). The status header says either "Drills are available on this staging site" or why they aren't (production, kill switch). When a drill is active the form is replaced by the drill, who is affected, a countdown and Stop. Empty state for reports: "No drills yet". A line that this affects your site's own code, so use a copy. CORE C3 shell, WordPress components, assets loaded on this screen only.
- **Component → flows map:**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Guard/EnvironmentGuard.php` | F1, F8 | administrator, anonymous |
| `src/State/DrillState.php` | F1, F4, F8 | administrator |
| `src/Scope/Scope.php` | F1, F8 | administrator, editor, anonymous |
| `src/Drills/DrillRegistry.php` | F1 to F5, F8 | administrator |
| `src/Drills/HttpDrill.php` | F2 | administrator |
| `src/Drills/MailDrill.php` | F3 | administrator |
| `src/Drills/CronDrill.php` | F4, F8 | administrator, anonymous |
| `src/Drills/QueryDrill.php` | F5 | administrator |
| `src/Report/Recorder.php`, `Baseline.php` | F2 to F6 | administrator |
| `src/Report/ReportBuilder.php` | F6 | administrator |
| `src/Rest/Actions.php` | F1, F6, F8 | administrator, subscriber (refused) |
| `src/Admin/Screen.php` | F1, F6, F8 | administrator |
| `src/Cli/Cli.php`, `src/Cli/ReportText.php` | F7, F8 | WP-CLI; the report as terminal text |
| **v0.2** `src/Drills/CacheDrill.php`, `NullCache.php` | F9, F11 | administrator |
| **v0.2** `src/Drills/MemoryDrill.php` | F10, F11 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, no drill active (active vs inactive plugin) | +0 queries, 0 bytes of our code, no script or style | QUALITY.md §5 |
| Production-type site | the plugin loads the guard only: +0 queries; no option is read | a test with environment type `production` |
| A request that is not affected while a drill runs | +0 queries (the state is autoloaded) | a test counting queries |
| An affected request | adds the injected failure and at most one event row per request (capped at 5,000 per drill) | a test on the request |
| Our admin screen | ≤ 12 queries, ≤ 300 ms on the small fixture; time recorded, judged nightly | a test on the screen |
| Baseline | three loopback requests, 10 s timeout each, at start only | a test |
| Background work | none; no cron, no Action Scheduler | a test that no event is scheduled |
| **v0.2** Request with no drill active, or not affected | unchanged: +0 queries, no extra code loaded for the new drills (their classes are not loaded) | the same tests as above, with the new drills in the registry |
| **v0.2** An affected request, cache drill | no query added by us; a miss costs less than the real cache call; still at most one event row per request | a test on the request |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: Query Monitor (the natural partner for reading a drill), WP Mail SMTP-type plugins (`pre_wp_mail` runs before them), object cache and full-page cache plugins. A page served from a full-page cache never reaches PHP, so a drill can't affect it; logged-in requests usually bypass those caches. An outside API plugin that bypasses the WordPress HTTP API isn't affected (Not covered).
- Multisite: supported per site. The drill, its end time, the events table and reports belong to one site, and each site's administrator starts its own. The environment type is the network's. The cron drill affects that site's events only. Network activation creates tables per site (STANDARDS §5.5).
- Block editor, classic editor, shortcodes, widgets: none used.
- WooCommerce: nothing specific. Its emails go through `wp_mail` and are covered by the mail drill.
- WP-CLI: supported.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| Must never 1, F1 | PHPUnit `EnvironmentGuardTest`: each of `local`, `development`, `staging`, `production`, unset | only the first three allow; no filter changes the answer |
| Must never 1, F1 | PHPUnit `StartRefusedTest`: start by REST and CLI on production | refused with exit 2 and 403/400 |
| Must never 2 | PHPUnit `OneDrillTest` | second start refused |
| Must never 3, F4 | PHPUnit `ExpiryTest`: set end time in the past, no cron run | next request adds no drill hook; state shows ended |
| Must never 3, F1 | PHPUnit `DurationTest` | 16 minutes refused; 15 accepted |
| Must never 4 | PHPUnit `AlwaysOpenLaneTest`: `wp-login.php`, the screen, stop requests, the CLI commands with an "everyone" drill active | nothing injected |
| Must never 5 | PHPUnit `ScopeTest`: with and without the cookie; forged or expired cookie | only a valid cookie is affected |
| Must never 6, F8 | PHPUnit `DeactivationTest`, `KillSwitchTest` | filters absent; report stored |
| Must never 7 | PHPUnit `EnvironmentChangeTest` | filters stop when the type becomes production |
| Must never 8 | outbound-request logger (CORE C14) over every flow | no request except the loopback baseline |
| Must never 9, F6 | PHPUnit `ReportTest`: strings scan | no "pass", "fail", "score" or "grade" in the report data or screen |
| Must never 10 and 11 | leftover scan and diff of options and tables after a drill | only `perfdrills_` rows change |
| P1, F2 | PHPUnit `HttpDrillTest`: the four modes, host list, loopback exclusion | as F2 |
| F3 | PHPUnit `MailDrillTest` | as F3; the mail transport is never called |
| F4 | PHPUnit `CronDrillTest`: events stay scheduled; spawn fails | as F4 |
| F5 | PHPUnit `QueryDrillTest`: delay applied, cap applied, own queries exempt | as F5 |
| F6 | PHPUnit `RecorderTest`, `BaselineTest`, `ReportBuilderTest`: warning, fatal, duplicates, 5,000 cap, page-cache baseline | as F6 |
| F7 | WP-CLI integration `CliTest`: each command and exit code; the CI sequence | as F7 |
| F1, F8 | Playwright `drills-main.spec.ts` (the screen's main flow only before the first release): start, countdown, Stop, report; `axe` on the screen | as F1 and F8; no serious axe violations |
| Budget | perf job (QUALITY.md §5) | as §10 |
| Uninstall | leftover scan | no `perfdrills_` option, table, transient or cookie secret remains, unless "Keep my reports" |
| **v0.2** F9, Must never 10 and 11 | PHPUnit `CacheDrillTest`: miss on get, writes dropped, real object never called, a pre-seeded cache unchanged after, replaced-after case | as F9 |
| **v0.2** F9, F11 | PHPUnit `CacheDrillGuardTest`: environment types, scope, always-open lane, expiry with the drill | nothing injected outside the guard, the end time or the scope |
| **v0.2** F10 | PHPUnit `MemoryDrillTest`: never raises, range refused, `ini_set` false, always-open lane, gate closed while open question 1 stands | as F10 |
| **v0.2** F10 | a test of an allocation after load, in a separate PHP process (the out-of-memory error ends it) | the error is in the report and the next request is clean |
| **v0.2** F11 | WP-CLI integration `CliTest` extended: `start cache`, `start memory`, exit codes 0, 1, 2, 3 | as F11 |
| **v0.2** F9 to F11 | Playwright `drills-main.spec.ts` extended only for the new options in the form; `axe` on the screen | no serious axe violations |
| **v0.2** Must never 8 | the outbound-request logger over F9 to F11 | no request except the loopback baseline |

Edge cases to test: an empty host list; a host list with a typo; a drill started in one tab and a second user opening the screen; a multisite subsite's start affecting only that site; a clock change (end time in the past); the options table unreadable (the drill state is read as "none"); a drill active when WordPress updates the plugin; a request with a huge query count (cap); a PHP fatal during an affected request is recorded and the next request is unaffected by anything but the still-active drill.

## 13. Privacy, security and outside connections

- **External requests: none of ours.** The only request the plugin makes is three loopback requests to the site's own home page at the start of a drill, started by the owner pressing Start. No telemetry, no account, no key. The readme's "External services" section says there are none.
- **Personal data:** the user ID of the person who started a drill, kept in the report. Event rows hold the request path without its query string, and never IP addresses, cookies or email addresses. Error messages are stored with file paths relative to the site. Registered with the exporter and eraser (the eraser sets the starter to 0); retention: the last 10 reports, then removed. The privacy policy suggestion text is added through `wp_add_privacy_policy_content`.
- **Security:** `manage_options` and a nonce (REST nonce or admin-post nonce) on start, stop and report; the drill cookie is signed with a stored secret and expires with the drill; the cookie is `HttpOnly`, `SameSite=Lax`, and holds no personal data. Host lists are sanitised as hostnames. The injected failure never leaks a secret: the response a drill makes up holds only a status and a fixed message.
- **Why no override:** a feature that makes outside calls fail is dangerous on a live store; refusing production in the code, with no switch, is the safest choice.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** creates the events table (verified, STANDARDS §5.1); nothing runs until a drill is started. The plugin adds no notice after activation.
- **Upgrade:** versioned, idempotent migrations (CORE C12). An active drill survives an upgrade or ends at its end time, whichever comes first.
- **Deactivate:** ends any active drill and stores its report; keeps reports and the events table.
- **Uninstall:** removes every option, the events table, transients and the cookie secret, unless "Keep my reports" is ticked.

## 15. Open questions

1. **Does `ini_set( 'memory_limit' )` behave the same across hosts?** Resolves whether the low-memory drill can come later. The developer, with a test on the dev image and two more environments. **Not answered:** `MemoryLimitProbeTest` ran on `most-common` only (PHP 8.3.38, WordPress 7.2, Apache, `memory_limit` 128M). The sandbox's tools start the stack with the `.dev.env` setup and cannot pass `DEV_IMAGE_TAG`, so `oldest-supported` and `newest` were not started; the same test has to be run on them (`bin/dev up DEV_IMAGE_TAG=<setup>`, then `bin/check`). F10 stays closed until it is.

   | Setup | SAPI | (a) `ini_set` returns old value | (b) reads `64M` | (c) fatal seen in `error_get_last()` with type, message, file, line | (d) next request at old limit | Admin raise |
   |---|---|---|---|---|---|---|
   | most-common | CLI | yes | yes | yes | yes | n/a |
   | most-common | apache2handler (loopback) | yes | yes | yes | yes | `wp_raise_memory_limit( 'admin' )` lifts 64M back to 256M |
   | oldest-supported | both | not run | not run | not run | not run | not run |
   | newest | both | not run | not run | not run | not run | not run |

   F10 must therefore lower the limit after core's admin raise (or accept "limit raised again" in the report). A host that forbids `ini_set` (for example `php_admin_value` in a PHP-FPM pool) is what F10's "`ini_set` returned `false`" state already reports; all setups here run PHP under Apache.
2. **Does `pre_get_ready_cron_jobs` return empty stop cron on every WordPress version in the matrix, and does `cron_request` break the spawn on a host that blocks loopback?** The developer, in the first milestone. Answered on the dev image's WordPress version only: `CronDrillTest` shows an empty `pre_get_ready_cron_jobs` stops cron, and an empty `cron_request` URL fails before any connection. Other WordPress versions have not been checked here; `dev-nightly.yml` runs `bin/check --full` on the same dev image, so it does not cover them either.
3. **Can the baseline token reach the home page on sites that need a login or a cookie?** If not, the report says "no baseline" (F6). The developer decides the message wording. Answered: `Baseline::message()` says "No baseline" with the reason (page cache, or the home page unreachable) and that the report gives page times alone.
4. **Which wording makes the "everyone on this site" warning plain enough?** The developer drafts it; the reviewer reads it.
5. **(v0.2) Does replacing `$wp_object_cache` for one request behave the same with the common persistent cache drop-ins?** A drop-in may keep its own connection open or write on shutdown. The developer, in the first v0.2 milestone, with a test on the dev image and each drop-in the compatibility matrix names. If a drop-in writes on shutdown from its original object, F9 is marked "not covered" for that site and the report says so. Answered on the dev image: `CacheDrillTest` installs `FakeDropInCache` (a stand-in that records every call, holds seeded data, and has a `shutdown` write on its own object that acts only while it is the installed cache). After a drill request (reads, writes, `shutdown`, `wp_cache_close()`) it recorded no call and its data was unchanged. So the test shows that while the drill runs, core's `wp_cache_*` functions and `wp_cache_close()` at shutdown no longer reach the installed drop-in. No drop-in detection is built in v0.2. Not covered by this test: a drop-in whose own `shutdown` hook or destructor writes unconditionally from its original object. The fake's shutdown write cannot show that case, because it acts only while it is the installed cache, so the shutdown part of the test does not test the shutdown-write risk. No real drop-in was run in the sandbox; the nightly matrix's Redis object cache entry (`ci.yml`) runs the same `CacheDrillTest`.
6. **(v0.2) Which memory sizes are worth offering?** F10 allows 32 up to the current limit; the developer proposes presets after question 1 is answered.

## 16. Sources

Read 2026-12-24 (factory `research/performant-failure-drills.md`): the plugin pages in §4 through `api.wordpress.org`; the articles and core tickets in §3; the WordPress HTTP API hooks (`pre_http_request`, `pre_wp_mail`, `pre_get_ready_cron_jobs`, `cron_request`, `http_api_debug`, `query`) on developer.wordpress.org; `wp_get_environment_type()` and `WP_ENVIRONMENT_TYPE` in the WordPress handbook.
