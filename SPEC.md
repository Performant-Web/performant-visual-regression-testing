# SPEC: Performant Visual Regression Testing

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-visual-regression-testing` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | site-health-performance |
| Last updated | 2026-12-25 (v0.2 added) |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-visual-regression-testing.md` (2026-12-06), extended in §3, §4 and §16 on 2026-12-19 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfvrt_` (options, hooks, table, query parameter); REST `performant-vrt/v1`; namespace `Performant\VisualRegression`; CLI `wp performant-vrt` |

## 1. One-liner

See what an update changed on your pages: parts that moved, vanished or broke. Runs in your own browser. No account, nothing leaves your site.

(142 characters.)

## 2. The problem and who has it

An update to a plugin, a theme or WordPress can change how a page looks without any error: a stylesheet stops loading, a button disappears, a section collapses, a script fails. The owner finds out when a customer says so. The tools that catch this take pictures of the site from a server somewhere else, so they need an account or a service, and the site has to be reachable from that server.

This plugin does the comparison in the owner's own browser. Before updating, the owner presses one button and the plugin records the layout of each watched page: where every part sits, how big it is, its colours and fonts, which images loaded and which scripts failed. After updating, a second press records it again and lists what is different, in plain words, beside a drawing of the page.

**What it is, and what it is not.** It compares *layout*, read from the real page in a real browser. It does not take or compare pictures: a change inside an image, a video, a map or a drawing is not seen. A check runs only when the owner presses the button, because the only browser the plugin uses is the owner's.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner who runs their own updates | Know within a minute of updating whether the pages still look right | Before, update, Check: a short list of what changed, or "same" |
| Agency or freelancer updating client sites | Update a site and prove nothing moved | Works on staging and on sites behind a firewall or a password, with no account to create per site |
| Developer | See which update is behind a change | The result names the plugins, theme and WordPress versions that changed between the two captures |

## 3. Evidence: the pains we fix

From the wordpress.org pages and support threads read on 2026-12-19 (§16). The factory research of 2026-12-06 scraped no reviews for this category, so every row below was read for this spec.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | An update breaks the design and the owner finds out afterwards: a home page design broken after a page-builder update and rolled back (2024-09-12); a home page with broken CSS after an update, rolled back (2020-09-12) | [thread](https://wordpress.org/support/topic/the-elementor-update-broke-my-site-and-its-entire-design/), [thread](https://wordpress.org/support/topic/broken-css-with-last-update/) | Before and after captures of the watched pages, compared part by part (F4, F5) |
| P2 | The check is done by an outside server: the site must be reachable from it, a firewall has to let it in, and an account or key may be needed. One owner's firewall kept blocking the service until one more address was allowed (2025-01-10) | [VRTs page](https://wordpress.org/plugins/visual-regression-tests/), [thread](https://wordpress.org/support/topic/address-ip-is-blocked-by-cf-waf-rules/), [WebChange Detector page](https://wordpress.org/plugins/webchangedetector/), [Diffy page](https://es-cr.wordpress.org/plugins/diffy/) | The check runs in the owner's browser, which already reaches the site. No account, no key, no service; the plugin's PHP makes no request at all (Must never 1) |
| P3 | False alarms: an alert each time a web font loads and text shifts by a pixel or two (2024-01-31); the same 4-pixel change raising an alert again after being marked as a false alarm (2024-06-21); advert slots that could not be left out (13 replies, 2024) | [thread](https://wordpress.org/support/topic/alerts-trigger-when-fonts-are-loading-in/), [thread](https://wordpress.org/support/topic/false-positive-feature-issue/), [thread](https://wordpress.org/support/topic/new-google-adsense-ad-intent-anchors-arent-excluded/) | Fonts and images are waited for; a 2-pixel tolerance; parts that change between two captures taken moments apart are found when the Before is taken and left out; "Ignore this part" for the rest (F3, F4, F6) |
| P4 | The picture is not what a visitor sees: sections that fade in on scroll come out blank below the top of the page (2026-03-04); icons drawn as rectangles in the test picture (2025-03-12) | [thread](https://wordpress.org/support/topic/scroll-fade-in-animations/), [thread](https://wordpress.org/support/topic/differences-between-test-and-actual-frontend/) | No picture is taken. Positions and sizes are read from the page as the owner's own browser laid it out, whether or not a part has faded in yet (F3) |
| P5 | A page cache hides the breakage: the test sees the stored copy until the cache clears (2023-07-20) | [thread](https://wordpress.org/support/topic/vrt-and-full-page-cache/) | Every capture asks for the page with a one-time value in its address and checks that the page answered in check mode; a stored copy is reported as "No check mode", never compared as if fresh (F2, F3) |
| P6 | Accepting one change let another slip through: the new reference was taken after the alert was approved and already contained a second, unseen change, which stayed unnoticed for four days (2023-09-18) | [thread](https://wordpress.org/support/topic/in-some-cases-a-change-can-go-unnoticed/) | "Accept" makes the capture the owner just reviewed the new Before. Nothing is captured again (F6) |
| P7 | Phone layouts are not checked: asked for on 2024-04-08 and again on 2024-08-27 | [thread](https://wordpress.org/support/topic/mobile-testing-2/) | Every watched page is captured at a desktop width and a phone width (F3) |
| P8 | Small free allowances: three pages, tested once a day; or ten checks a month after a trial | [VRTs page](https://wordpress.org/plugins/visual-regression-tests/), [WebChange Detector page](https://wordpress.org/plugins/webchangedetector/) | Ten watched pages, and a check whenever the owner presses the button, as often as they like (F1, §7) |

## 4. Competitors and our angle

Five plugins carry wordpress.org's `visual-regression` tag (tag page copy of 2026-11-23). The three below are the largest and the nearest in approach. The other two listed there with their figures are [Diffy Visual Regression Testing](https://es-cr.wordpress.org/plugins/diffy/) (10+ installs, no ratings; needs an account, a project and an API key with its service) and VizProof Timeline (10+ installs, no ratings); ArciCode Page Guard (fewer than 10 installs) is on the tag page and its own page was not read.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [VRTs – Visual Regression Tests](https://wordpress.org/plugins/visual-regression-tests/) (version 2.3.0) | 800+ | "2 weeks ago" on the page copy of 2026-12-07 | 4.6/5 (9: 8 five-star, 0, 0, 0, 1 one-star) | Real screenshots compared daily, with an email on a change, a difference view and a comparison slider; no setup | Free covers 3 pages on one domain, tested daily only; tests after updates and tests on demand are in the paid version; screenshots are made on an external server, so the site must be publicly reachable; its page lists no phone-width test |
| [WebChange Detector](https://wordpress.org/plugins/webchangedetector/) (version 4.6.3) | 300+ | "2 weeks ago" on the page copy of 2026-12-19 | 5/5 (4: 4, 0, 0, 0, 0) | Checks around automatic updates and on demand, desktop and phone, lazy-load and slider handling, pixel comparison | Needs an account, created by a signup form and an activation email; screenshots are taken on the vendor's servers; the free plan is 10 checks a month after a 14-day trial, without console-error checks; it sorts real changes from moving parts with an AI classifier |
| [Rehearsr – Site Checks After Updates](https://wordpress.org/plugins/rehearsr/?output_format=md) (version 1.0.1) | fewer than 10 | "4 weeks ago" on the page copy of 2026-12-19 | no reviews | No account and no outside service; server-side checks of status codes, missing files and page structure against a baseline; everything free | Screenshots, script errors and failed requests need a separate browser runner that the owner installs and hosts (Docker, Node.js or GitHub Actions) |

**Our angle in one sentence:** the update check that needs nothing but the browser the owner is already using: what moved, vanished or broke on each page, with no account, no service to let through a firewall, and nothing leaving the site.

We do not try to match the screenshot services on pictures or on unattended runs (§2, §7). Where they are strong, we say so; where owners hurt (§3), the browser-side check is better.

**Parity with the closest competitor's free version** (VRTs, the most installed; page copy of 2026-12-07, read 2026-12-19; the description only, the plugin was not installed). Its paid rows are listed last.

| Their free version | Ours | Where |
| --- | --- | --- |
| No setup: the home page is monitored from activation | v0.1: the home page is the first watched page from activation; the owner takes the Before with one press | F1, F4 |
| Alerts by email to the admin address | not doing: a check runs only while the owner is on the screen, so the result is already in front of them | §7 |
| Chosen posts and pages are screenshotted and compared daily | not doing: a check runs in the owner's browser, when the owner presses the button | §2, §7 |
| Custom CSS and JavaScript per test, to hide or freeze moving parts | v0.1 by other means: animations are frozen during a capture, parts that change by themselves are found and left out, and the owner can ignore any part with one press; no code fields | F2, F4, F6 |
| Click an element before the screenshot (a cookie banner, a modal) | not doing: the check never clicks (Must never 3), and a banner that is there in both captures is not a difference | §6 |
| Alert threshold (1%, 10%, 25%, 50% of the picture) | v0.1: a tolerance of 2 pixels on positions and sizes, changeable with a filter | F5, §9 |
| Fullscreen review with a difference view and a comparison slider | v0.1: the list of differences beside two drawings of the page, before and now, with each difference numbered on both; no slider, since there are no pictures | F6 |
| Mark test runs as read or unread | not doing: only the last check is kept | §7 |
| A test for any post or page; the reference is taken on activation and renewed when the post is saved | v0.1: any public address on the site, up to 10; the Before is taken by the owner, and a page edited since then is flagged on its result | F1, F6 |
| Limits: 3 pages, one domain, daily tests | v0.1: 10 pages, checks at any time, as many as wanted | §7 |
| *Paid:* tests on demand | **free** in ours: every check is on demand | F5 |
| *Paid:* tests after WordPress, plugin, theme and language updates | v0.1 when the owner presses Check after updating: the result lists what was updated since the Before | F5, F6 |
| *Paid:* trigger tests from PHP or WP-CLI | not doing: a check needs the owner's browser; WP-CLI lists pages and results | F7 |
| *Paid:* webhook; notification recipients; 500 pages across domains | not doing | §7 |
| *Not on their free version's list:* checking more screen sizes, or choosing sizes per page | **v0.2:** a tablet width beside the desktop and phone ones, and the widths each page is checked at | F8, F9 |
| *Not on their free version's list:* choosing which pages to watch from the site's own content | **v0.2:** a list of suggested public pages that the owner adds with one press each | F10 |

Two things from the other plugins' pages are also in v0.1, because the threads in §3 ask for them: a phone width beside the desktop one (P7), and new script errors and files that fail to load listed with the differences (F5).

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Visual Regression Testing |
| Tags (up to 5) | visual regression testing, visual regression, updates, layout, testing |
| Other phrases for the readme | check site after update; update broke my site; test updates before customers see them; safe updates; compare pages before and after an update |

How these were chosen: the directory has a `visual-regression` tag page, and two of the five plugins on it, and WebChange Detector, have "visual regression" in their names (§16). The category leader's own FAQ lists DOM-based comparison beside pixel-by-pixel comparison as ways of doing visual regression testing, which is the kind this plugin does. The other phrases are the factory research's seed searches. Volumes were not measured (METHOD.md, known limits). The readme's first paragraph says "layout comparison, not screenshots" so the name promises nothing the plugin doesn't do (Must never 8).

## 6. Must never

On top of STANDARDS §1. Rule 6 (nothing runs by itself) and the absence of pictures differ from what the plugins in §4 offer; §2 and §7 say so plainly, and rule 8 keeps the plugin's own words honest about it.

1. **Send anything off the site.** The plugin's PHP makes no HTTP request, to any host, ever. During a run the plugin's scripts request only addresses on the site's own origin, and never follow a redirect: a watched address that redirects is reported as such and is not loaded (F3). (A watched page loads whatever it loads for any visitor; that is the page's own behaviour, not ours.) Request-log test.
2. **Capture a page as a logged-in user, or a page that is not public.** A capture request is rendered as a logged-out visitor would get it; a page that did not answer in check mode is never captured; admin, login and REST addresses cannot be watched.
3. **Change anything on the page being checked.** The check only loads pages. It never clicks, types or submits, and the frame it loads them in cannot submit forms, open windows or dialogs, or navigate the dashboard away.
4. **Change, roll back, deactivate or update anything.** The plugin reports. It offers no button that updates, rolls back or switches off a plugin, a theme or WordPress (STANDARDS N9).
5. **Do unbounded work** (STANDARDS N8). At most 10 watched pages, 1,500 recorded parts and 524,288 bytes per capture, 200 listed differences per result, 50 ignored parts per page; one run at a time; a run that saves nothing for 10 minutes is discarded.
6. **Run by itself.** No scheduled event, no work when an update runs, no request on activation. Nothing is captured until the owner presses a button on our screen.
7. **Lose the Before by accident.** A run that does not finish changes nothing. The Before is replaced only by a finished Before run or by "Accept".
8. **Claim more than it checks.** The screen and the readme call it a layout check, and name what is not compared (the content of images, video, maps and drawings). It never says it takes or compares screenshots: the word appears only in the sentences that say it does not.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Watched pages: the home page from activation, and any public address on the site | yes, up to 10 |
| The Before: the layout of every watched page at a desktop and a phone width, taken on the owner's press | yes |
| Parts that change by themselves found when the Before is taken, and left out | yes |
| Check: capture again and compare with the Before; pages that fail to load reported with their error | yes, as often as wanted |
| Results: differences in plain words, a drawing of the page before and now, the updates made in between, new script errors and files that failed to load | yes |
| "Ignore this part" and "Accept as the new Before" | yes |
| WP-CLI (pages, results, status), Copy diagnostics, Site Health info | yes |

The plugin does the whole "did my update change anything?" job for one site, and all of it is free: no account, no card, no key, no outside service.

**Not doing (v1), and why:**
- **Pictures (screenshots) and pixel comparison.** A script has no way to take a true picture of a page by itself. The browser's screen-capture feature asks the person to choose what to share on every use and the permission cannot be kept (MDN, §16); libraries that redraw a page from its parts say themselves that the result is not a real screenshot and may not match the page (html2canvas documentation, §16). Reading positions and sizes needs neither, and is exact.
- **Checks that run by themselves:** on a schedule, or after an automatic update. A check needs a browser, and the only one this plugin uses is the owner's. WordPress can update plugins in the background twice a day (§16); the owner checks those the next time they open our screen, which says what was updated since the Before.
- **Email or other alerts.** Nothing runs unattended, so there is nothing to alert about; the result is on the screen.
- **An uptime check.** A site cannot report that it is itself down: WordPress's scheduler runs only when a page is loaded (§16).
- **Rolling back or pausing updates** (Must never 4), **clicking through flows** such as a checkout (Must never 3), **pages behind a login** (Must never 2).
- **A history of checks.** Only the Before and the last check are kept; added later if support threads ask.
- **More widths, tablet sizes, per-page settings:** later, from support requests. The two widths can be changed with a filter.
- **Suggesting pages to watch:** later. The owner pastes addresses.

**v0.2 scope.** Mike decided on 2026-12-25 that the **later** items above become the next version now, without waiting for the first release. The v0.1 lines above are unchanged. v0.2 takes the later items that need no outside connection, no new dependency and no new personal data:

| Capability | In v0.2 |
| --- | --- |
| A tablet width (768 pixels), off until the owner ticks it (the "more widths" line above) | **v0.2**, F8 |
| The widths each page is checked at, chosen per page (the "per-page settings" line above) | **v0.2**, F9 |
| Suggested pages to watch, read from the site's own content (the "suggesting pages" line above) | **v0.2**, F10 |
| A history of checks (the "history" line above) | not in v0.2: it stores more data and changes the table's keys, which Mike decides first |

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\VisualRegression`, under `src/`; scripts under `assets/`), its empty and error states, and what it leaves out. Capability for the screen, every route and every action: `manage_options` (filter `perfvrt_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, `Pages`, `CaptureMode`, `Runs`, `CaptureStore`, `CaptureSchema`, `Versions` (the snapshot), `assets/runner.js`, `assets/collector.js`, `Rest`, the screen's shell with its Pages tab, the visual lab (§12): F1, F2, F3, and F4 with one pass. Milestone 2: `Comparer`, `Stability` (F4's second pass), `Versions`' list of what changed, the check (F5), the Results tab's list and the status header (F7). Milestone 3: the result view with the layout map, Ignore and Accept (F6). Milestone 4: WP-CLI, Copy diagnostics, Site Health, the multisite suite, and the nightly runs in Firefox and WebKit (F7). Open questions 1 to 5 (§15) are settled in milestone 1 and question 6 in milestone 2; each has a stated fallback, so none stops a milestone.

**Words used below.**
- A *watched page* is an address on this site that the owner chose to check.
- A *width* is one of the two frame sizes a page is captured at: `desktop`, 1280 pixels wide, and `phone`, 390 pixels wide; both frames are 800 pixels high (filter `perfvrt_widths` changes the two numbers, 320 to 2,000).
- A *capture* is the record of one watched page at one width at one moment: whether it loaded, and if it did, its *parts* and page facts (F3).
- A *part* is one recorded element of the page.
- *The Before* is the stored capture of each watched page at each width, taken when the site looked right.
- A *check* compares a new capture of every watched page at every width with its Before.
- A *run* is one press of "Take the Before" or "Check now", from start to finish. A *Before run* makes the Before; a *check run* makes a check. A run is *active* from its start until it finishes or is cancelled, as long as its `last` time (its start, or its latest saved capture) is at most 10 minutes old; after that it is *expired*, and every part of the plugin treats it as no run.
- *A Before exists* when at least one `before` row has state `ok`. Pages whose Before did not load are reported on the Pages tab only.
- A *difference* is one line of a comparison (F5).
- *Check mode* is how the site renders a capture request (F2).

**F1 Watched pages.** Code: `Pages`, the Pages tab of `Admin\Screen`, `Rest`. Stored in the option `perfvrt_pages` (§9). On activation, if the option does not exist, the home page (`home_url( '/' )`) is added as page 1. The Pages tab lists the watched pages (address, when its Before was taken or its Before state, how many parts are ignored, Remove) and has one field, "Page address", with an Add button.

Adding a page, in this order; the first failure is shown under the field and nothing is saved:

| Check | Message | REST error |
| --- | --- | --- |
| It parses as an `http` or `https` address, 500 characters at most | "Enter a full address on this site, such as <home URL>about/." | 400 `perfvrt_bad_url` |
| Its scheme, host and port equal the home URL's | "That address is not on this site." | 400 `perfvrt_off_site` |
| Its path is not under the admin folder, is not `wp-login.php`, and is not under the REST prefix | "Admin, login and API addresses can't be watched." | 400 `perfvrt_not_public` |
| No watched page has the same address | "That page is already watched." | 409 `perfvrt_duplicate` |
| Fewer than 10 pages are watched (filter `perfvrt_max_pages`, 1 to 50) | "10 pages is the limit. Remove one first." | 409 `perfvrt_cap` |

Before these checks the address is trimmed, its fragment and any `perfvrt_capture` parameter are removed, and a path-only entry is completed with `home_url( $path )`: `/about/` becomes `https://example.test/about/`, or `https://example.test/blog/about/` on a site whose home URL is `https://example.test/blog/`. A full address on the same origin but outside the site's folder passes the checks; it is not served by this WordPress, so its captures end as `not_marked`. Each page gets the next whole number as its id (ids are never reused) and `post_id`: the result of `url_to_postid()`, or the static front page's id for the home page, or 0. Removing a page deletes its captures and results. Any page can be removed, the home page included.
- [ ] Given a fresh activation, then exactly one watched page exists, the home URL, with id 1.
- [ ] Given `/about/` is entered on a site at `https://example.test`, then `https://example.test/about/` is watched.
- [ ] Given `https://other.test/` is entered, then "That address is not on this site." is shown; given `https://example.test/wp-admin/`, `https://example.test/wp-login.php` and `https://example.test/wp-json/wp/v2/posts` are entered in turn, then each shows "Admin, login and API addresses can't be watched."; no page is added by any of the four.
- [ ] Given 10 watched pages, when an 11th is added, then the cap message is shown and 10 remain.
- [ ] Given a page with a Before and a check result is removed, then no row of `{prefix}perfvrt_captures` has its id.
- [ ] Empty state (no watched pages): "No pages are watched. Add your home page or any other address on this site." with the field.

**F2 Check mode: how the site answers a capture request.** Code: `CaptureMode`. A *capture request* is a front-end request whose `perfvrt_capture` query parameter equals the id of the active run (compared with `hash_equals`; the run is read from the option `perfvrt_run`, and an expired run there is no run). `CaptureMode` looks for the parameter when the plugin loads; a request without it costs one `isset` and nothing else. A request whose value is not the active run's id is served as a normal page, untouched. On a capture request, and only then:
1. The request is rendered logged out: a callback on `determine_current_user` at priority `PHP_INT_MAX` returns `false`, so there is no current user, no admin bar and no content for logged-in users, whatever cookies the browser sent.
2. WordPress's no-cache headers are sent (`nocache_headers()`).
3. At `wp_head`, priority 1, one inline script and one inline style are printed (together 2,048 bytes at most). The script sets `window.perfvrtCapture` to the run id (the *marker*), and starts two lists: `window.perfvrtErrors` (the message of every uncaught script error and unhandled promise rejection) and `window.perfvrtFailed` (the address of every `script` and `link` element whose file fails to load, caught by an `error` listener in the capture phase). The style switches off CSS animations and transitions and smooth scrolling for every element.

Nothing else about the page changes. Requests the page's own scripts make afterwards (to REST or `admin-ajax.php`) do not carry the parameter and are answered as for the logged-in owner; this is a known limit, named in the readme.
- [ ] Given the administrator is logged in and a run is active, when `/lab-private/?perfvrt_capture=<run id>` is requested, then the HTML has "Please log in", has neither the administrator's display name nor `#wpadminbar`, and has the marker.
- [ ] Given no run is active, or a wrong value, when `/lab-private/?perfvrt_capture=abc` is requested by the logged-in administrator, then the page is the normal logged-in page with no marker and no inline script or style of ours.
- [ ] Given a page without the parameter, then our code adds 0 queries and no markup (§10).
- [ ] Given a capture request, then the response has WordPress's no-cache headers.
- [ ] Given a run whose `last` time is 11 minutes old (the lab clock), when its id is sent as the parameter by the logged-in administrator, then the page is the normal logged-in page with no marker.

**F3 One capture, in the owner's browser.** Code: `assets/runner.js` (the loop), `assets/frame.js` (pre-check, frame load, settling), `assets/collector.js` (reading a page into a capture). Started by F4 or F5, which get the run's items from `POST /runs`: one item per watched page and width, with the page's capture address (the page address plus `perfvrt_capture=<run id>`). The runner works through the items one at a time, in page then width order, in one frame shown in a "Checking…" panel with the progress line "<n> of <total>: <path> (<width>)" and a Cancel button.

*Pre-check, once per watched page per run.* The runner requests the capture address with `fetch` (same-origin credentials, `redirect: 'manual'`, no cache). A redirect is never followed: the browser hands back a response of type `opaqueredirect`, with no status, headers or target (§16), and that is all the runner needs to know. The runner sets the state for all of that page's items from the first line that applies; with any state but `ok`, no frame is loaded for that page:

| # | State (stored) | When |
| --- | --- | --- |
| 1 | `off_site` | the capture address's origin is not the dashboard's origin; no request is made |
| 2 | `unreachable` | the request failed with a network error |
| 3 | `timeout` | no response within 30 seconds |
| 4 | `redirected` | the response's type is `opaqueredirect`: the page answered with a redirect, to this site or another |
| 5 | `http_error` | the status is 400 or higher; the status is stored |
| 6 | `blocked` | the response has `X-Frame-Options: DENY` (any letter case), or a `Content-Security-Policy` whose `frame-ancestors` is `'none'` |
| 7 | `ok` | otherwise |

A watched address that redirects is therefore reported, not captured; the owner watches the address it ends at instead. A page that answers the pre-check normally and then redirects the frame load itself cannot be stopped by the runner; its frame cannot be read or has no marker, so it ends as `blocked` or `not_marked` and nothing is captured.

*Frame load, per item and pass.* The frame is an `iframe` with `sandbox="allow-same-origin allow-scripts"`, sized to the width by 800 pixels and scaled down with a CSS transform to fit the panel (the transform does not change the size the page sees). The sandbox is there to stop a page's own scripts from submitting a form, opening a window or dialog, or sending the dashboard elsewhere; it is not a security boundary, since the page is the site's own. The runner sets the frame's address and waits for its `load` event:

| # | State (stored) | When |
| --- | --- | --- |
| 1 | `timeout` | no `load` event within 30 seconds |
| 2 | `blocked` | the frame's document cannot be read (`contentDocument` is null) |
| 3 | `not_marked` | the frame's `window.perfvrtCapture` is not the run id |
| 4 | `ok` | otherwise |

*Settling.* With `ok`, the runner waits for the frame document's `document.fonts.ready`, then until every `img` is complete or 10 seconds have passed since `load`, then two animation frames or 1 second, whichever comes first (a tab in the background gets no animation frames). The three waits (30, 30 and 10 seconds) come from the filter `perfvrt_timeouts`. The runner never scrolls the frame and never moves the pointer over it, so a part that appears only on scroll stays as it is on load, in both captures. The panel says "Keep this tab in front, and use the same browser for the Before and the check."

*Collecting.* `collector.js` walks the frame's document breadth-first from the children of `body` and builds the capture:

```
{ "v": 1, "url": "<final address without the capture parameter>", "title": "<200 characters at most>",
  "docW": 1280, "docH": 3200, "truncated": false,
  "errors": [ "<message>" ], "failed": [ "<address>" ],
  "els": [ { "k": "<key>", "p": <index of the nearest recorded ancestor in els, or -1>,
             "x": 0, "y": 0, "w": 1280, "h": 90,
             "tx": "<own text, 60 characters at most>", "tl": <length of the own text>,
             "c": "rgb(51, 51, 51)", "bg": "rgba(0, 0, 0, 0)", "ff": "inter", "fs": 16, "fw": "400", "op": 1,
             "src": "<image path, 200 characters at most>", "ok": true } ] }
```

- An element is *recorded* (becomes a part) when its box (`getBoundingClientRect()`) is wider and higher than 0 and its computed `visibility` is `visible`. An `img` is recorded whenever its computed `display` is not `none`, at any size. Never recorded: `script`, `style`, `link`, `meta`, `noscript`, `template`, `br`, `wbr`, `option`, and anything inside an `svg` (the `svg` itself is one part). The children of an element that is not recorded are still visited, unless its computed `display` is `none`. Frames inside the page are one part each and are not entered.
- `x` and `y` are the box's left and top plus the page's scroll offsets; `x`, `y`, `w`, `h` are rounded to whole pixels and may be negative. `docW` and `docH` are the document element's scroll width and height.
- *Own text* is the element's direct text nodes joined, runs of white space made one space, trimmed. `tx` and `tl` are left out when it is empty. Form field values are never read.
- `c`, `bg`, `fs` (a number of pixels), `fw` and `op` are the computed `color`, `background-color`, `font-size`, `font-weight` and `opacity`; `ff` is the first family of the computed `font-family`, lower case, without quotes. `src` and `ok` exist only for `img`: the path and query of its current source, and whether it loaded (`naturalWidth` above 0).
- The *key* names a part by where it is. For each element from `body`'s child down to the part, a *step* is: the tag name in lower case; then `#` and the id, when the id has no digit; then `.` and a class name, for up to two of its class names that have no digit (the first two in alphabetical order); then `[n]`, the element's place, counted from 1, among its parent's child elements whose step is otherwise the same. Steps are joined with `>`. A key longer than 300 characters keeps its last 300. A key already used in the capture then gets `~2`, `~3` and so on, added after that cut, so a key is 300 characters plus its suffix; `CaptureSchema` allows 310.
- At most 1,500 parts are recorded; when the walk stops there, `truncated` is `true`. If the capture is still larger than 524,288 bytes as JSON, parts are dropped from the end until it fits and `truncated` is `true`.
- `errors` and `failed` are copied from the frame's two lists: 20 messages and 50 addresses at most, 300 characters each.
- The collector cuts every string to its limit before sending, and `CaptureSchema` enforces the same limits, in characters: `url` 2,000, `title` 200, `k` 310, `tx` 60, `c` and `bg` 50, `ff` 100, `fw` 10, `src` 200, each message and address 300.

*Saving.* The runner posts each item's state, status and capture to `POST /runs/<run>/captures`, then empties the frame (`about:blank`) and moves on. When every item is saved, the runner calls `POST /runs/<run>/finish`. Cancel calls `POST /runs/cancel` and closes the panel with "Cancelled. Nothing was changed." What the runner does with each answer to a save or to `finish`:

| Answer | The runner |
| --- | --- |
| 200 | goes on |
| no answer, or a 5xx | retries once after 2 seconds; if that fails too, stops and shows "The capture could not be saved: <error>." with Retry (resumes at this item) and Cancel |
| 404 `perfvrt_no_run` | stops and shows "That run was cancelled or timed out. Nothing was changed." with Close |
| 400 `perfvrt_bad_capture` or 413 `perfvrt_too_large` to a save that carried a capture | saves that item again with the state `rejected`, the refusal's status (400 or 413) and no capture, and goes on: one page that cannot be saved never stops the run. For a Before run, pass 2 is not made for that item |
| 409 `perfvrt_incomplete`, or a 400 to a save that carried no capture | stops, calls `POST /runs/cancel`, and shows the route's message and "Nothing was changed." with Close |

Out of scope: capturing from a phone or tablet (the screen says "Run checks from a desktop browser" when the window is narrower than 782 pixels and still allows it); more than one frame at a time.
The numbers in the criteria below are for CI's headless Chromium, which draws no scrollbar inside the frame; a browser that draws one makes `docW` smaller by the scrollbar's width.
- [ ] Given `/lab-stable/` at the desktop width, when it is captured, then the capture has `docW` 1280, 12 parts, `truncated` false, no errors, and the part for the lab's `h1` has the key `main#content[1]>h1[1]`, its text in `tx` and the lab's font size in `fs`.
- [ ] Given the same page at the phone width, then `docW` is 390 and the lab's two columns have the same `x` (they stack), while at desktop they differ.
- [ ] Given `/lab-big/` (3,000 elements), then exactly 1,500 parts are recorded and `truncated` is true.
- [ ] Given `/lab-deny/`, `/lab-500/`, `/lab-away/` (answers 302 to `https://elsewhere.invalid/`), `/lab-moved/` (answers 301 to `/lab-stable/`) and `/lab-slow/` with the load wait set to 2 seconds, then their states are `blocked`, `http_error` with status 500, `redirected`, `redirected` and `timeout`; no frame was loaded for the first four; and the request log has no request to `elsewhere.invalid` and no second request for `/lab-stable/`.
- [ ] Given `/lab-buster/` (a script that tries to replace the top window's address, calls `alert()`, and submits a form on load), then the dashboard stays on our screen, no dialog opens, no POST reaches the lab's form target, and the state is `ok`.
- [ ] Given `/lab-cached/` (the lab answers it with a stored copy that has no marker), then the state is `not_marked` and no capture is stored.
- [ ] Given `/lab-lazy/` (an image with `loading="lazy"` 5,000 pixels down), then its part has `ok` true; or, where open question 1 ends in its fallback, `ok` is false in the Before and in the check and the result is `same`.
- [ ] Given another administrator cancels the run while the loop is saving, then the next save answers 404 and the panel shows "That run was cancelled or timed out. Nothing was changed." with Close only.
- [ ] Given a save that fails twice, then the loop stops with the message, and Retry continues from the same item without repeating saved ones.

**F4 Take the Before.** Code: `Runs`, `CaptureStore`, `CaptureSchema`, `Stability`, `Versions`, `Rest`. Started by "Take the Before" on our screen (every watched page) or "Take Before" on one row of the Pages tab (that page only). Order:
1. `POST /runs` with `type: before` (and `pages` for one page). `Runs` refuses with 409 `perfvrt_busy` while another run is active ("A run started by <name> at <time> is in progress." with "Cancel that run"); otherwise it deletes the staged rows of any expired run, makes a run id (32 hexadecimal characters from `random_bytes`), stores the run in `perfvrt_run`, stores the *version snapshot* (`Versions`: the WordPress version, the active theme's and its parent's name and version, and the name and version of each active plugin, the first 300 by file name) in `perfvrt_snapshots` under the run id, and returns the items, each with `passes: 2`.
2. The runner (F3) captures every item twice in a row: pass 1, then pass 2. When a page's pre-check state or an item's pass 1 state is not `ok`, pass 2 is not made for it.
3. `POST /runs/<run>/captures`, pass 1: the runner sends `capture` as a string, the JSON text the collector made. Its size is that string's length in UTF-8 bytes; over 524,288 the answer is 413 `perfvrt_too_large`. `CaptureSchema` decodes it and checks shape, types and every limit of F3; anything outside them (a 1,501st part, a 21st error, a 51st failed address, a string longer than its limit, an unknown field) is refused with 400 `perfvrt_bad_capture`, never cut: cutting is the collector's job. `CaptureStore` writes a *staged* row of kind `before_new` with the state, status, the string exactly as sent, and the row's `parts` count.
4. Pass 2: `Stability` compares pass 2 with the staged pass 1 using F5's rules and tolerance, with nothing left out (the page's ignore list is not applied), and stores in the row's `skip` column, and counts in its `skipped` column (without `@page`), the keys of the *parts that change by themselves*: every key present in only one pass, and every key whose part differs between the passes in any way F5 would list (a moved part included). When `docH` or `docW` differs between the passes by more than the tolerance, the special entry `@page` is added too. Pass 2's capture is not kept. If pass 2's state is not `ok`, the staged row takes that state and its capture is dropped: a page that loads once in two is not a sound Before.
5. `POST /runs/<run>/finish`: refuses with 409 `perfvrt_incomplete` (naming the missing items) unless every item has pass 1 and, where pass 1 was `ok`, pass 2. Then, for the run's pages and the widths the run captured only, the old `before` and `check` rows are deleted and the `before_new` rows become `before` (rows of a width that is switched off are untouched); snapshots no row refers to are removed; the run is cleared; one summary entry goes to the event log (pages, loaded, not loaded, seconds).

A run that is cancelled, or that saves nothing for 10 minutes (*expired*), is discarded: its staged rows are deleted, when it is cancelled or, for an expired run, the next time our screen is opened or a run is started. The Before and the last check are untouched (Must never 7).

After a finished Before run the Pages tab shows, per page: "Before taken <date>" and, when any part changes by itself, "<n> of <m> parts change by themselves and are left out", where n and m are the `skipped` and `parts` of the page's `before` row with the larger `skipped` (when n is more than half of m: "Most of this page changes by itself, so a check can tell you little about it."). State and date belong to a row, and a page has one row per width in use: when either row's state is not `ok`, the page shows the label and fix of the state that comes first in F5's table, with the width it belongs to ("Phone: Too slow"), instead of the date; otherwise it shows the older of the two dates.
- [ ] Given `/lab-stable/` and `/lab-shaky/` are watched, when "Take the Before" finishes, then 2 pre-checks and exactly 8 frame loads were made, 4 `before` rows exist with state `ok`, the two `/lab-shaky/` rows' `skip` lists hold exactly the keys of `#clock` and `.promo` and the entry `@page` (the page's height follows `.promo`), and the two `/lab-stable/` rows' lists are empty.
- [ ] Given a Before exists, when a second Before run is cancelled after 3 items, then the 4 `before` rows are byte-for-byte unchanged and no `before_new` row remains.
- [ ] Given a Before run is left with the tab closed, and the lab clock is moved 11 minutes on, when our screen is opened, then no staged row remains and "Take the Before" starts a new run without a 409.
- [ ] Given a run is active, when a second administrator presses "Take the Before", then the answer is 409 `perfvrt_busy` and the screen shows the busy message.
- [ ] Given "Take Before" on one page's row, then only that page's `before` and `check` rows change.
- [ ] Given a capture body of 600,000 bytes, or one whose `els` is not a list, then the answers are 413 `perfvrt_too_large` and 400 `perfvrt_bad_capture`, and nothing is stored.
- [ ] Given `/lab-500/` is watched, when the Before finishes, then its rows have state `http_error`, no capture, and the Pages tab shows "Error 500" with its fix.

**F5 Check now, and how two captures are compared.** Code: `Runs`, `CaptureStore`, `Comparer`, `Versions`, `Rest`. Started by "Check now" on our screen; always every watched page. `POST /runs` with `type: check` refuses with 409 `perfvrt_no_before` ("Take the Before first.") when no `before` row has state `ok`; otherwise it works as F4's step 1, with `passes: 1`. Each saved capture is written as a staged `check_new` row, and compared at once with its Before by `Comparer`; the row gets its `result`, `diff` and `diff_count`. `finish` requires every item, replaces the `check` rows of the widths the run captured with the `check_new` rows (rows of a width that is switched off are untouched), and logs one summary entry (the count of pages per result). Cancel and expiry are as F4.

*Comparing* a Before capture B with a new capture N. Parts are matched by key. A part is *left out* when its key, or the key of any part above it (following `p`), is in the Before's `skip` list or the page's ignore list (F6). T is the tolerance, 2 pixels (filter `perfvrt_tolerance`, 0 to 20). The differences, in the order they are stored and shown:

| # | Kind (stored) | When | Shown as |
| --- | --- | --- | --- |
| 1 | `script_error` | a message in N's `errors` that is not in B's | "New script error: <message>" |
| 2 | `file_failed` | an address in N's `failed` that is not in B's | "A file no longer loads: <address>" |
| 3 | `image_broken` | a matched `img` with `ok` true in B and false in N | "An image no longer loads: <src>" |
| 4 | `removed` | a part of B with no match in N, whose parent part (`p`) is matched or is -1 | "Gone: <name>" and, when parts inside it are gone too, " (with <n> parts inside it)" |
| 5 | `added` | a part of N with no match in B, whose parent part is matched or is -1 | "New: <name>" and " (with <n> parts inside it)" |
| 6 | `resized` | a matched part whose width or height differs by more than T, that is not `image_broken`, and none of whose child parts (left-out ones included) changed size, was removed or was added | "<name> changed size: <w> × <h> → <w> × <h>" |
| 7 | `restyled` | a matched part with a different `c`, `bg`, `ff`, `fs`, `fw` or `op` | "<name>: <text colour, background, font, text size, text weight or opacity> changed, <from> → <to>" (one line per property) |
| 8 | `moved` | matched parts of the same size (within T) whose `x` or `y` differs by more than T; one line for all of them | "<n> other parts moved, by up to <largest distance> pixels", where a part's distance is the larger of its `x` and `y` differences, in whole pixels |
| 9 | `page_size` | `docH` or `docW` differs by more than T; one line for each | "The page is <n> pixels taller, shorter, wider or narrower: <from> → <to>" |
| 10 | `text` | a matched part whose `tx` or `tl` differs | "<name>: wording changed" |

What a stored difference holds (fields not named are null): `script_error` and `file_failed`: `to`, the message or address. `image_broken`: `key`, `name`, `from` and `to`, the Before's and the new capture's `src`; the line shows `to`. `removed` and `added`: `key`, `name`, and `inside`, the number of parts inside it. `resized`: `key`, `name`, `from` and `to` as "<w> × <h>". `restyled`: `key`, `name`, `prop` (one of `c`, `bg`, `ff`, `fs`, `fw`, `op`), `from`, `to`. `moved`: `inside`, the number of parts, and `to`, the largest distance. `page_size`: `prop` (`height` or `width`), `from`, `to`; one line for each of the two that differs. `text`: `key`, `name`, `from` and `to`, the two `tx` values.

A part's *name* is the last step of its key without `[n]`, followed by the first 40 characters of its own text in quotation marks when it has any: `a.cta "Buy now"`. A matched part can produce several lines. A removed or added part inside another removed or added part is counted in that line's <n>, not listed. A resized part with a resized, removed or added child is not listed: the innermost change is the one shown. Left-out parts count as children here: a part that only grew because a left-out part inside it grew is not listed. The `page_size` line is not made when the Before's `skip` list has `@page` (F4). At most 200 lines are stored per result, in the order above; `diff_count` is the true total and the view ends with "and <n> more".

*The result* of one page at one width is the first line that applies:

| # | Result (stored) | Label, colour | When | Fix shown |
| --- | --- | --- | --- | --- |
| 1 | `unreachable` | "Did not load", red | the new capture's state is `unreachable` | "Your browser could not reach this page. Open it in a new tab to see why." |
| 2 | `http_error` | "Error <status>", red | state `http_error` | "The page answered with error <status>. Open it to see the message. If it started after an update, look first at what was updated (listed above)." |
| 3 | `timeout` | "Too slow", red | state `timeout` | "The page did not finish loading in 30 seconds." |
| 4 | `blocked` | "Framing blocked", grey | state `blocked` | "This site tells browsers not to show its pages in a frame, so they can't be checked here. A security plugin or the server sets that header; the values SAMEORIGIN and frame-ancestors 'self' allow the check." |
| 5 | `off_site` | "Other address", grey | state `off_site` | "This page is served from a different address than your dashboard, so your browser won't let the check read it." |
| 6 | `redirected` | "Redirects", grey | state `redirected` | "This address sends visitors on to another address, and the check does not follow it. Remove it and watch the address it ends at." |
| 7 | `not_marked` | "No check mode", grey | state `not_marked` | "The page came back without the check's marker. A page cache that ignores the extra part of the address, or a theme that doesn't call wp_head, causes this." |
| 8 | `rejected` | "Not saved", grey | state `rejected` | "This page's capture was refused when it was saved (error <400 or 413>), so it was not compared. The other pages are not affected. Use Copy diagnostics when you report this." |
| 9 | `no_before` | "No Before", grey | the page and width have no `before` row, or its state is not `ok` | "Take the Before for this page first." |
| 10 | `changed` | "Changed", amber | at least one difference of a kind other than `text` | "Review the differences. If they are what you expect, accept them as the new Before." |
| 11 | `text_only` | "Wording only", green | every difference is of kind `text` | — |
| 12 | `same` | "Same", green | no difference | — |

A watched page's result is the earlier of its two widths' results in this table. Each fix ends with a "Learn more" link to the matching guide (design-guidance 14). The addresses live in one map in `Status`, result to address, which is empty in v0.1 until the guides exist; a result with no address shows no link.
- [ ] Given the lab set (watched: `/lab-stable/`, `/lab-shaky/`, `/lab-break/`; Before taken with the lab switch at `none`), when "Check now" finishes with the switch still at `none`, then 3 pre-checks and exactly 6 frame loads were made, all 6 results are `same` (the clock and promo of `/lab-shaky/` differ and are left out), and `diff_count` is 0 everywhere.
- [ ] Given the switch at `gone` (the lab leaves out `a.cta`, which sits in a box of fixed height), then both `/lab-break/` results are `changed` with exactly one difference: `removed`, named `a.cta "Buy now"`.
- [ ] Given the switch at `shift` (a bar 40 pixels high is inserted as the first child of `body`), then the differences are exactly: one `added` (`div.notice-bar`), one `moved` line with a largest distance of 40, and one `page_size` line of 40 pixels taller.
- [ ] Given the switch at `css` (the lab's stylesheet link points at a missing file), then the result is `changed`, with at least one `resized` or `restyled` line and one `file_failed` line for that stylesheet (the `file_failed` line is not required in an engine where open question 2 ends in its fallback).
- [ ] Given the switch at `error` (an inline script throws "lab boom"), then the result is `changed` with exactly one difference, a `script_error` containing "lab boom".
- [ ] Given the switch at `image` (an image with width and height attributes points at a missing file), then exactly one difference: `image_broken` with that path, and no `resized` line for it.
- [ ] Given the switch at `text` (the heading's words change, its box does not), then the result is `text_only`.
- [ ] Given the switch at `nudge` (one box moves 2 pixels), then the result is `same`; at `nudge3` (3 pixels), `changed` with one `moved` line.
- [ ] Given the switch at `500`, then both `/lab-break/` results are `http_error` with status 500 and no frame was loaded for that page.
- [ ] Given the lab set and a lab filter that makes the save of `/lab-stable/` at the desktop width answer 400, when "Check now" runs, then the run finishes, that one result is `rejected`, and the other five results are `same`.
- [ ] Given no Before, then "Check now" answers 409 `perfvrt_no_before` and the screen shows "Take the Before first."
- [ ] Given a page added after the Before was taken, then its results are `no_before` and the other pages are compared normally.

**F6 Reviewing a result: the view, Ignore, Accept.** Code: `Results`, `Versions`, `Admin\ResultsTab`, `assets/map.js`, `Rest`.

*The Results tab* shows, above the list, what changed on the site between the Before and the check, from two version snapshots: the check's, and the oldest Before's among the pages that have a `check` row (pages can have Befores of different dates after "Take Before" on one row or Accept on one page). The text is "Since the Before (taken <date>): <name> <from> → <to>; …", or "Since the oldest Before (taken <date>): …" when those dates differ, with plugins or a theme switched on or off named as such, or "Nothing was updated between the Before and this check." The list has one row per watched page and width in use: address, width, result label, number of differences, when checked, and "View". A page and width with no `check` row (the page was added, or its Before retaken, after the last check) shows "Not checked yet" in place of a result; it is not a stored result, it is left out of every count below, and it does not stop the green header line. A row whose page has a `post_id`, and whose post was modified after the Before was taken, adds "This page was edited after the Before was taken, so some changes are expected." Above the list: "Accept all as the new Before". Empty state (a Before, no check yet): "No check yet. Run your updates, then press Check now."

*The view* of one result (address `…&view=<page id>-<width>`; the differences list is printed by the server, the drawing needs JavaScript) shows the result's label and fix, the differences as a numbered list, and the *layout map*: two drawings side by side, "Before" and "Now", each drawn by `map.js` on a canvas from the two captures' boxes (`GET /results/<page>/<width>`). Both are scaled by the same factor so the wider capture is 480 CSS pixels wide, and cut at 4,000 CSS pixels high with "The rest of the page is not drawn." Every part is a thin grey outline. A part named in a listed difference is filled and carries that difference's number, on the side where it exists (removed: Before; added: Now; the others: both). Choosing a list entry scrolls to and outlines its box; the list is the canvas's text equivalent. When the capture is truncated the view says "Only the first 1,500 parts of this page are compared." Each list entry that names a part has "Ignore this part". A result with only one capture, or none, still has its view: the label and fix, no list, the capture that exists drawn on its side, and "Nothing was captured." on the other side (results 1 to 8 have no new capture; `no_before` has no Before). The route returns `null` for a capture that does not exist.

*Ignore this part* adds `{ key, name }` to the page's ignore list, the name copied from the stored difference (both widths; 50 entries at most, then 409 `perfvrt_ignore_cap`: "50 ignored parts is the limit for a page."), and `Results` compares the stored Before and check captures again for both widths, so the result updates at once without a new capture. The Pages tab lists a page's ignored parts by name with "Stop ignoring", which compares again too.

*Accept as the new Before* (one page, from its view, or all, from the list): for each page and width whose result is `changed`, `text_only` or `same`, the check's capture, date and version snapshot replace the Before's; the Before's `skip` list is kept; the result becomes `same` with no differences. Other results are left as they are and named in the answer ("2 pages were not accepted because they did not load."). Nothing is captured again (P6). 409 `perfvrt_no_check` when there is no check.
- [ ] Given the lab set checked with the switch at `gone`, when the view of `/lab-break/` at desktop is opened, then the list has one entry, both canvases are drawn, and the removed part is filled and numbered 1 on the Before canvas only.
- [ ] Given that view, when "Ignore this part" is pressed, then both widths' results become `same` without any frame load, and the Pages tab lists `a.cta "Buy now"` under the page.
- [ ] Given "Stop ignoring" is then pressed, then both results are `changed` again.
- [ ] Given the switch at `gone` and a check, when "Accept as the new Before" is pressed on `/lab-break/` and a new check runs with the switch still at `gone`, then the results are `same`; with the switch back at `none`, the results are `changed` with one `added` line.
- [ ] Given a check where `/lab-break/` is `http_error`, when "Accept all" is pressed, then the other pages' Befores are replaced, `/lab-break/`'s Before is unchanged, and the answer names it.
- [ ] Given a plugin's version differs between the two snapshots (the lab changes a lab plugin's header from 1.0.0 to 1.1.0), then the Results tab says "Lab Plugin 1.0.0 → 1.1.0".
- [ ] Given a watched page whose post was saved after the Before, then its rows carry the "edited after" line.

**F7 Screen, status, WP-CLI.** Code: `Admin\Screen` (CORE C3), `Status`, `Cli`, `Rest`. Tools → Visual Regression Testing, one screen, rendered by the server. Every action (adding and removing a page, runs, Ignore, Accept, the settings) is a call to a REST route from the screen's script; there is no form handler. Without JavaScript the screen is read-only (the header, the lists and a result's list of differences) and says "Checks and the buttons on this screen need JavaScript. You can still read the last results."
- **Under the title, always:** "This is a layout check. It compares where each part of a page sits, its size, colours and fonts, and what failed to load. It does not compare the content of images, video, maps or drawings." (Must never 8.)
- **Status header** (`Status`), the first matching line. <n> and <m> count watched pages by their result (F5): <m> is the number of pages with at least one `check` row, and every count is worked out from the rows when it is shown, never stored. "The last check" is the set of `check` rows. Dates of a Before in these texts are the oldest `ok` Before row's.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the table could not be created | "The plugin's table could not be created: <database error>" | creation succeeds (tried on each visit to our screen) |
| red | in the last check, at least one page is `unreachable`, `http_error` or `timeout` | "<n> of <m> pages did not load when checked on <date>." | a later check, or the page is removed |
| amber | in the last check, at least one page is `changed` | "<n> of <m> pages changed since the Before. Review them below." | accepted, ignored, or a later check |
| amber | in the last check, at least one page is `blocked`, `off_site`, `redirected`, `not_marked`, `rejected` or `no_before` | "<n> of <m> pages could not be checked." | a later check, or the page is removed |
| amber | a Before exists, and the site's versions now differ from the newest snapshot that any `before` or `check` row refers to; <n> is the number of lines `Versions` lists between that snapshot and now | "1 update since your last capture. Check now to see if anything changed." or "<n> updates since your last capture. Check now to see if anything changed." | a check finishes |
| green | a check exists and every page is `same` or `text_only` | "All <m> pages look the same as the Before (checked <date>)." With one page: "The page looks the same as the Before (checked <date>)." | — |
| grey | a Before exists and no check | "Before taken <date>. Run your updates, then press Check now." | — |
| grey | otherwise | "No Before yet. Take one while the site looks right, then check after your next update." | — |

- **Buttons under the header:** "Take the Before", "Check now" (disabled with the reason when there is no Before), and a link "Go to Updates" (WordPress's own Updates screen).
- **Results tab:** F6. **Pages tab:** F1 and F4.
- **Foot of the screen, both tabs:** the two widths as ticked boxes ("Desktop, 1280 pixels" and "Phone, 390 pixels"; at least one stays ticked; a width switched off is left out of later runs and its rows are hidden, not deleted. Hidden rows are left out of every list and count, of a page's result, of "a Before exists" and of Accept; Ignore and Stop ignoring still compare them again, so they are current when the width is switched back on), "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), also in Site Health → Info: the number of watched pages, the Before's date, the last check's date and its count per result, the widths, tolerance and caps in force, whether the home and dashboard hosts are the same, the table's row count and stored bytes, and whether a run is active. No page addresses, no text from captures.

WP-CLI (a person at the shell counts as the owner). There is no command that runs a check, because a check needs a browser; `status` says so.
- `wp performant-vrt pages list [--format=table|json|csv]`: columns `id`, `url`, `post_id`, `ignored`, `before_taken`.
- `wp performant-vrt pages add <url>` and `wp performant-vrt pages remove <id>`: F1's rules and messages.
- `wp performant-vrt results [--format=table|json|csv]`: columns `page_id`, `url`, `width`, `result`, `differences`, `checked`.
- `wp performant-vrt status`: the status header's colour word and text, then "Checks run from the dashboard, in a browser."
- With nothing to list, `table` prints the plain line ("No pages are watched." / "No check yet."); `json` prints `[]`; `csv` prints the header row only.
- Exit codes: 0 when the command finished, whatever the results are; 1 when it stopped on an error (the table is missing, a write failed); 2 for a value we check and refuse (an address F1 refuses, the cap, an unknown id, an unknown `--format`); WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given a subscriber or a logged-out request, then the screen and every REST route answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given a check where every page is `same`, when the lab plugin's version is then changed, then the header is amber with "1 update since your last capture. Check now to see if anything changed."
- [ ] Given `wp performant-vrt pages add https://other.test/`, then the message is F1's and the exit code is 2.
- [ ] Given the screen on a fresh install, then it has the layout-check sentence, the grey "No Before yet" header and one watched page.

### v0.2 features (F8 to F10)

Added 2026-12-25 from the **later** items of §7. v0.2 is done when every box below is ticked and every v0.1 box still is. Nothing above this heading changed. Every F8 to F10 route and action uses the same capability, nonce and busy rules as v0.1 (§9). Nothing here runs by itself (Must never 6), sends anything off the site (Must never 1) or changes anything on a page (Must never 3). All three work in the same two-pass and one-frame loop as F3 to F5: nothing about a capture, the comparison or a result changes except which widths take part.

**Words used in v0.2.** The *widths in use for a page* are its own list when it has one (F9), otherwise the site's widths (F7's two boxes, now three). Where v0.1 says "a width in use" or "the widths in use", it means this, so a hidden row (a width not in use for its page) is left out of every list, count, "a Before exists" and Accept exactly as F7 says, and returns when the width is used again.

**F8 A tablet width.** Code: `Widths` (new, §9), `Admin\Screen`, `Rest`, the runner. `tablet` is a third width, 768 pixels wide and 800 high (the filter `perfvrt_widths` gains the key `tablet`, 320 to 2,000, like the other two). It is **off** on every site until the owner ticks "Tablet, 768 pixels" in the foot of the screen, beside the two v0.1 boxes; "at least one stays ticked" still holds. Nothing is read, written or converted when the plugin is updated: a `perfvrt_settings` option without a `tablet` entry means it is off, so a v0.1 site behaves as before. Switching it on adds a row per watched page and width when the next Before and check run; until the Before is taken for it, its rows are `no_before` ("Take the Before for this page first."), as for a page added late. Switching it off hides its rows and keeps them (F7). All the words, tables and numbers of F3 to F7 apply with `tablet` as a third value of `width`.
- Empty state: no tablet rows exist until a run has captured them; the Results tab shows "Not checked yet" for a tablet row with no `check` row.
- Error state: a value outside 320 to 2,000 from the filter is replaced by 768 for that key; `POST /settings` with `widths` naming an unknown width answers 400 `perfvrt_bad_width` with the field.
- Permission state: `POST /settings` answers 403 or 401 as in F7; while a run is active it answers 409 `perfvrt_busy`.
- [ ] Given a site that ran v0.1, when the plugin is updated, then the screen has the tablet box unticked and the next runs make exactly the frame loads they made before.
- [ ] Given the tablet box is ticked and `/lab-tablet/` is watched, when the Before is taken, then 3 `before` rows exist for it, and its `docW` is 1280, 768 and 390; its `nav.bar` part exists at desktop only, and its menu button part at tablet and phone.
- [ ] Given the Before is taken with tablet on, when tablet is switched off and a check runs, then one frame load per page and width in use is made (2 per page, not 3), the tablet rows are unchanged and hidden, and when tablet is switched on again they are shown with their old results.
- [ ] Given every box would be unticked, then the last ticked box cannot be unticked.
- [ ] Given `perfvrt_widths` returns 100 for `tablet`, then the capture is made at 768.
- [ ] Given a page whose tablet Before has not been taken, when "Check now" runs with tablet on, then its tablet result is `no_before` and its other results are compared normally.

**F9 Widths for one page.** Code: `Widths`, `Pages`, the Pages tab of `Admin\Screen`, `Rest`. Each row of the Pages tab gets "Widths: Same as the site" (the default) and a "Change" control with one ticked box per width (all three offered, whatever the site's boxes say; at least one stays ticked) and "Use the site's widths". A page's list is stored as a `widths` entry in its record in `perfvrt_pages`; a record without it uses the site's widths, so nothing is converted. Choosing a list that equals the site's own widths removes the entry. The effects are those of F7's hidden rows: a width not in use for a page is left out of its runs, lists, counts and Accept, its rows are kept, and "Take Before" on the row and "Take the Before" make rows only for the widths in use for that page. A run's items, and the runner's frame loads, follow each page's own widths. The Pages tab shows a page's widths in use beside its Before date.
- Empty state: a page without its own list says "Same as the site".
- Error state: an empty list or an unknown width answers 400 `perfvrt_bad_width`; an unknown page 404 `perfvrt_no_page`.
- Permission state: 403 or 401 as in F7; while a run is active 409 `perfvrt_busy`.
- [ ] Given `/lab-stable/` is set to "Phone" only and `/lab-shaky/` uses the site's widths (desktop and phone), when the Before is taken, then 2 pre-checks and exactly 6 frame loads are made (2 for `/lab-stable/`, 4 for `/lab-shaky/`) and `wp performant-vrt pages list` shows `phone` and `site`.
- [ ] Given that, when "Use the site's widths" is pressed on `/lab-stable/`, then its desktop row is `no_before` until the next Before run, and its phone row is unchanged.
- [ ] Given the page's list is set to the site's own widths, then its record has no `widths` entry.
- [ ] Given a page set to "Tablet" only while the site's tablet box is unticked, then it is captured at tablet width and the other pages are not.
- [ ] Given a run is active, when a width is changed for a page, then the answer is 409 `perfvrt_busy`.
- [ ] Given a page is removed, then its list goes with it and no row of the table has its id (as F1).
- [ ] Given `wp performant-vrt pages list`, then it has a new last column `widths` (`site` or a comma list); the v0.1 columns and their order are unchanged. Given `wp performant-vrt pages widths <id> <list|site>`, then it applies F9's rules, with exit code 2 for an unknown id or width.

**F10 Suggested pages.** Code: `Suggestions` (new, §9), the Pages tab of `Admin\Screen`, `Rest`. A button "Suggest pages" under the "Page address" field. Pressed, it asks `GET /suggestions`, which reads the site's own content (no request is made to any address, Must never 1) and returns up to 10 public addresses that are not watched yet, each with its title, in this order: the posts page (when the site has one), the pages in the first navigation menu that has items, then published pages by last modified (newest first), then published posts by date (newest first). Only content that visitors can read is offered: status `publish`, no password, and a post type that is publicly viewable. Nothing is added by the button: the owner presses "Add" on a line, which is F1's add with F1's checks and messages,; pages are added one at a time. A suggestion is never stored; the list is worked out when the button is pressed, and nothing is read on a page load.
- Empty state: "Nothing to suggest: every public page of this site that we found is already watched." The same line is shown when the site has no public pages.
- Error state: when the 10-page cap is reached the Add buttons are disabled and the line says F1's cap message; a failed request shows "Suggestions could not be loaded: <error>." with Retry.
- Permission state: 403 or 401 as in F7. The route only reads, so it answers during an active run; "Add" answers 409 `perfvrt_busy` then, as F1.
- Out of scope: reading page builders' own data, suggesting by traffic or by search results, and anything that needs a request to another site.
- [ ] Given a lab site with a published page, a draft, a password-protected page and a private post, when "Suggest pages" is pressed, then only the published page is listed.
- [ ] Given the home page is watched, then it is not listed; given a listed page is added, then it leaves the list and is watched.
- [ ] Given 10 pages are watched, then the cap line is shown and every Add is disabled.
- [ ] Given 40 public pages, then 10 lines are shown in the order above.
- [ ] Given the button is not pressed, then the Pages tab makes none of the suggestion queries and no suggestion route request (§10).
- [ ] Given a subscriber, then `GET /suggestions` answers 403.
- [ ] Given the request log of a suggestion run, then it holds no request for any address.

## 9. Design

- **Components** (19, one job each; CORE excluded): `Lifecycle` (activation, the table, migrations, uninstall, multisite), `Pages` (the watched pages and their ignore lists), `CaptureMode` (check mode on a capture request, F2), `Runs` (the active run: start, expiry, finish, cancel), `CaptureSchema` (checks a posted capture and refuses one outside the limits), `CaptureStore` (the table: staged rows, commit, delete), `Versions` (the version snapshot and the list of what changed between two), `Comparer` (two captures to differences and a result; no database access), `Stability` (two passes to the list of parts that change by themselves), `Results` (reading the last check, comparing again, Accept), `Rest` (the routes), `Admin\Screen` (the shell and the Pages tab), `Admin\ResultsTab` (the Results tab and later the view of one result), `Status` (header, Site Health, diagnostics content), `Cli`, `assets/runner.js` (the run loop), `assets/frame.js` (pre-check, frame load and settling for one item), `assets/collector.js` (a document to a capture; no network), `assets/map.js` (the layout map), `assets/capture-head.js` (the source of the inline script `CaptureMode` prints).
- **CORE:** C1, C2, C3, C4, C6, C8, C12. Not used: C5 (there is no background job: the work happens in the owner's browser, one request at a time), C7 (there is no outside call), C13 (no personal data is stored, §13). How CORE reaches this repo is settled when the repo is created. No third-party library is bundled.
- **Comparison runs on the server, in PHP,** when a capture is saved, so results are stored, WP-CLI can list them, and `Comparer` is tested with PHPUnit on stored captures. The browser only reads pages and draws.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Watched pages: a list of `{ id, url, post_id, ignores[], added }` and the next id | option `perfvrt_pages` (autoload off) | the home page | yes unless "Keep data" |
| Captures, results and staged rows | table `{prefix}perfvrt_captures` | empty | yes unless "Keep data" |
| Version snapshots, by run id: `{ taken, core, theme, parent, plugins }` | option `perfvrt_snapshots` (autoload off); only snapshots a row refers to are kept | empty | yes unless "Keep data" |
| The active run: `{ id, type, user, started, last, items, saved }` | option `perfvrt_run` (autoload off); deleted when the run finishes, is cancelled or expires | none | yes |
| Run state: the last table error, and the time the last Before run and the last check run finished (for diagnostics; results and counts are read from the rows) | option `perfvrt_state` (autoload off) | empty | yes unless "Keep data" |
| Settings: the widths in use | option `perfvrt_settings` (autoload off) | both | yes unless "Keep data" |
| Schema version | option `perfvrt_db_version` (autoload on; CORE C12) | set on activation | yes |
| Keep data on uninstall | option `perfvrt_keep_data` (autoload off) | off | yes |
| Event log (one entry per finished run) | CORE C6 (`src/Core/Events.php`), option `perfvrt_log` (autoload off), 30 days, cap 1,000 | empty | yes unless "Keep data" |

No transient is used. Table `{prefix}perfvrt_captures`: `id` BIGINT UNSIGNED primary key; `page_id` INT UNSIGNED; `width` VARCHAR(10) (`desktop`, `phone`); `kind` VARCHAR(12) (`before`, `check`, `before_new`, `check_new`); `run_id` CHAR(32); `taken` DATETIME (UTC); `state` VARCHAR(12) (F3's states: `ok`, `off_site`, `unreachable`, `timeout`, `redirected`, `http_error`, `blocked`, `not_marked`, `rejected`); `http_status` SMALLINT UNSIGNED, null; `result` VARCHAR(12), null (F5's results; `check` and `check_new` rows); `diff_count` INT UNSIGNED, default 0; `parts` INT UNSIGNED, default 0 (the capture's number of parts); `skipped` INT UNSIGNED, default 0 (the number of keys in `skip`, `@page` not counted); `data` LONGTEXT, null (the capture as JSON); `skip` LONGTEXT, null (a JSON list of keys; `before` and `before_new` rows); `diff` LONGTEXT, null (a JSON list of differences, each `{ kind, key, name, prop, from, to, inside }`; F5 says what each kind puts in them). Unique key `slot` (`page_id`, `width`, `kind`); keys `kind` (`kind`) and `run` (`run_id`). Lists read every column except `data`, `skip` and `diff`.

Caps: the table holds at most 8 rows per watched page (2 widths × 4 kinds), so 80 rows at the default 10 pages; a run cannot add a row beyond that because rows are written by slot. Each `data` value is at most 524,288 bytes, and at most 60 rows hold one at a time (40 committed, and 20 staged by the one active run), so the worst case at the default cap is about 31 MB; the lab's pages use under 100 KB each. `perfvrt_max_pages` raises the page cap to 50 at most.

- **REST**, under `performant-vrt/v1`. Every route needs `manage_options` and the REST nonce; errors use CORE C4's shape. The tabs and the view's list are rendered by the server; routes are for actions and the map's data.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `GET /pages` | the watched pages | — |
| `POST /pages` (`url`) | adds a page (F1) | F1's table |
| `DELETE /pages/<id>` | removes a page and its rows | 404 `perfvrt_no_page` |
| `POST /pages/<id>/ignores` (`key`) | ignores a part, compares again | 404 no page; 409 `perfvrt_ignore_cap` |
| `DELETE /pages/<id>/ignores` (`key`) | stops ignoring, compares again | 404 no page |
| `POST /runs` (`type`, `pages`) | starts a run, returns `{ run, items }` | 409 `perfvrt_busy`; 409 `perfvrt_no_before` (check); 400 `perfvrt_no_pages` (no page is watched); 400 `perfvrt_bad_pages` (an unknown id, or `pages` with a check) |
| `POST /runs/<run>/captures` (`page`, `width`, `pass`, `state`, `status`, `capture`) | stores one capture; a repeat for the same item and pass replaces it | 404 `perfvrt_no_run` (unknown, finished or expired); 413 `perfvrt_too_large`; 400 `perfvrt_bad_capture` |
| `POST /runs/<run>/finish` | commits the run (F4, F5) | 404 `perfvrt_no_run`; 409 `perfvrt_incomplete` |
| `POST /runs/cancel` | discards the active run | 200 even when none runs |
| `GET /results` | the last check: rows, counts, what was updated | — |
| `GET /results/<page>/<width>` | one result: the differences, and for both captures `docW`, `docH` and each part's `k`, `x`, `y`, `w`, `h` | 404 `perfvrt_no_result` |
| `POST /results/accept` (`pages`: ids or `all`) | F6 | 409 `perfvrt_no_check` |
| `POST /settings` | the widths and "Keep data" | 400 with the field |

While a run is active, every route that changes something other than the run itself (`POST /pages`, both `DELETE` routes, `POST /pages/<id>/ignores`, `POST /results/accept`, `POST /settings`) answers 409 `perfvrt_busy` with F4's busy message, and the screen shows that message in place of those buttons. `wp performant-vrt pages add` and `pages remove` print it and exit 1.

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfvrt_capability`; `perfvrt_max_pages`; `perfvrt_tolerance`; `perfvrt_widths( array $pixels )` (keys `desktop` and `phone`); `perfvrt_timeouts( array $seconds )` (keys `precheck`, `load`, `settle`). Action: `perfvrt_check_finished( array $counts )`, with the number of watched pages per result.
- **Admin UI.** One submenu, Tools → Visual Regression Testing (STANDARDS N2). No dashboard widget, no admin-bar item, no notice outside our screen, and nothing on the Updates or Plugins screens.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Pages.php` | F1, F6 (ignore lists) | administrator |
| `src/CaptureMode.php`, `assets/capture-head.js` | F2, F3 | administrator (through the frame), logged-out visitor (parameter ignored) |
| `src/Runs.php`, `src/CaptureStore.php`, `src/CaptureSchema.php` | F3, F4, F5 | administrator |
| `src/Stability.php` | F4 | administrator |
| `src/Comparer.php` | F4, F5, F6 (comparing again) | administrator |
| `src/Versions.php` | F4, F5, F6, F7 (header) | administrator |
| `src/Results.php` | F6, F7 | administrator |
| `src/Admin/ResultsTab.php` | F6, F7 | administrator |
| `assets/runner.js`, `assets/frame.js`, `assets/collector.js` | F3, F4, F5 | administrator |
| `assets/map.js` | F6 | administrator |
| `src/Admin/Screen.php`, `src/Admin/ResultsTab.php`, `src/Status.php` | F1, F4, F6, F7 | administrator, subscriber (refused) |
| `src/Rest.php` | F1, F3 to F7 | administrator, subscriber and logged-out (refused) |
| `src/Cli.php` | F7 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

**v0.2 additions to §9** (nothing above changed).
- **Components** (2 new; 21 in all, CORE excluded): `Widths` (the widths in use for a site and for a page, and their pixel sizes with the filter applied; no database access beyond reading the two options it is given) and `Suggestions` (the list of public addresses worth watching, read from the site's own content). `Runs`, `Rest`, `Pages`, `Admin\Screen`, `Status`, `Cli` and `assets/runner.js` use `Widths` where they read "the widths"; none of them gains a job.
- **Data.** No new option, table or column. `perfvrt_settings` may hold `tablet` beside the two widths (absent means off); a record in `perfvrt_pages` may hold `widths` (absent means the site's widths); the table's `width` column already holds up to 10 characters (`tablet` is 6). No migration: `perfvrt_db_version` is unchanged, and an update from v0.1 changes nothing stored. Uninstall is unchanged: the same options and the table are removed (or kept) as before.
- **Caps with three widths.** At most 12 rows per watched page (3 widths × 4 kinds), so 120 rows at the default 10 pages; at most 90 rows hold a `data` value at once (60 committed and 30 staged by the one active run), so the worst case at the default cap is about 47 MB, and the lab's pages use under 100 KB each. With two widths the v0.1 numbers still hold.
- **REST**, added to the table above:

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /pages/<id>/widths` (`widths`: a list, or `null` for the site's) | sets a page's widths (F9) | 404 `perfvrt_no_page`; 400 `perfvrt_bad_width`; 409 `perfvrt_busy` |
| `GET /suggestions` | up to 10 suggested addresses with titles (F10) | — |

`POST /settings` also takes `tablet` (F8). `POST /runs` builds its items from each page's widths in use, and `GET /results` and the lists use the same rule.
- **Hooks.** The filter `perfvrt_widths` gains the key `tablet`. New filter `perfvrt_suggestions( array $suggestions )`: the list `Suggestions` returns before it is shown, each `{ url, title }`, at most 10 kept.
- **Component → flows map**, added:

| Component (path) | Flows | Roles |
| --- | --- | --- |
| `src/Widths.php` | F8, F9 (and F3 to F7 where they read the widths) | administrator |
| `src/Suggestions.php` | F10 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A capture request (the request where the product does its job) | +1 query of ours at most (reading `perfvrt_run`), one inline script and style of 2,048 bytes together at most, no other markup | a test on that request with the perf mu-plugin |
| A run's load on the site | one request at a time: per watched page, 1 pre-check, then per width 2 frame loads for a Before or 1 for a check. At 10 pages and 2 widths: 50 page requests for a Before, 30 for a check | the lab's request log counts them |
| Saving one capture (`POST /runs/<run>/captures`), comparison included | 8 queries of ours or fewer; under 2 seconds at 1,500 parts against 1,500 parts (nightly) | PHPUnit with the `/lab-big/` captures; the perf mu-plugin |
| `finish`, `accept`, ignoring a part | 12 queries of ours or fewer, plus 4 per watched page | a test on each request |
| Our screen | 14 queries or fewer on a single site, 16 on multisite (the Copy diagnostics block reads the table stats, the event log and the theme; the screen is owner-only, so no caching for it: DECISIONS row 109); the lists never read `data`, `skip` or `diff`; under 300 ms (nightly) | the lab set at 10 pages |
| Scripts and styles | only on our screen: `runner.js`, `frame.js`, `collector.js` and `map.js` together 15 KB or less, our style 3 KB or less, gzipped | the build's size check |
| Stored data | at most 80 rows and 524,288 bytes per capture (§9) | `CaptureStoreTest` |
| Autoloaded options | under 100 bytes (the schema version only) | autoload test (STANDARDS §4.3) |
| Background work | none: no scheduled event is registered | the org pain suite's cron snapshot |

**v0.2 budget lines** (the v0.1 lines above still hold):

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive) | unchanged: +0 queries, no markup of ours; `Widths` and `Suggestions` are not loaded there | the org pain suite's front-end check |
| A run's load on the site, tablet on | per watched page, 1 pre-check, then per width 2 frame loads for a Before or 1 for a check. At 10 pages and 3 widths: 70 page requests for a Before, 40 for a check | the lab's request log |
| `GET /suggestions` | 6 queries of ours or fewer; reads at most 20 posts; under 300 ms at 10,000 published posts (nightly) | PHPUnit and the perf mu-plugin |
| Our screen with suggestions | 0 added queries on a normal load: nothing is suggested until the button is pressed | `ScreenQueryTest` |
| Saving one capture, `finish`, `accept`, ignoring | unchanged per request; `finish` and `accept` still 12 queries plus 4 per watched page | the same tests, run with three widths |
| Scripts and styles | the 15 KB and 3 KB limits still hold with the v0.2 code | the build's size check |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- The owner's browser, for running a check: current Chrome, Edge, Firefox and Safari on a desktop. CI runs every flow in Chromium on each PR, and in Firefox and WebKit nightly. Browsers lay pages out slightly differently, so a Before taken in one browser and a check run in another will show differences that no update caused; v0.1 does not detect this. The run panel (F3) and the readme say to use the same browser for both.
- Runs alongside the factory conflict set; the nightly run has Elementor, LiteSpeed Cache (page cache on), Wordfence and Really Simple Security active. With the page cache on, a capture request is either built fresh or reported as `not_marked`; it is never compared from a stored copy.
- Themes and builders: *the three real pages* are a page in a block theme, a page in a classic theme and an Elementor page; the nightly run takes a Before and a check of each. The capture reads the rendered page, so it does not depend on how the page was built.
- Where it cannot work, and says so: a site whose pages are served from another origin than its dashboard (`off_site`), and a site that forbids framing its own pages (`blocked`). WordPress itself sends `X-Frame-Options: SAMEORIGIN` on admin and login screens only (§16), and that value allows the check.
- Multisite: supported, each site with its own pages, table and options. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates it the first time our screen is opened or a WP-CLI command of ours runs there with no `perfvrt_db_version`. In both cases the site gets the same three things as on activation (§14): the table, the schema version, and the home page as its first watched page when it has no pages option.
- Editors: nothing is added to any editor. WooCommerce: nothing specific; shop pages can be watched like any other.

## 12. Tests that prove it

**The large fixture.** `tests/fixtures/large/seed.php` seeds 10,000 published posts and 500 published pages (the only rows this plugin reads beyond its own option and table; products, orders, cron events, Action Scheduler rows and links do not apply). `tests/phpunit/LargeFixtureTest.php` seeds it and asserts the §10 query budgets for `GET /suggestions`, the screen and a front-end post; time is written to STDERR as `large-fixture: suggestions <ms> ms, screen <ms> ms` and never asserted. It runs in `bin/check` (every PR gate and the nightly). WP-CLI: `wp eval-file tests/fixtures/large/seed.php`.

**The visual lab.** A dev-only mu-plugin and fixture (`tests/fixtures/visual-lab`) on the dev site; CI never contacts another host. It serves fixed pages built from plain HTML and one lab stylesheet, with a lab font file and fixed sizes so every number below is exact. Every lab page is at least 1,200 pixels high at both widths, so its `docH` is its real height and not the frame's 800:

| Lab page | What it is |
| --- | --- |
| `/lab-stable/` | 12 parts, two columns that stack under 600 pixels; identical on every load |
| `/lab-shaky/` | the same, plus `#clock` (text differs on every load) and `.promo`, the last element of `main` (itself the last element of `body`, so nothing sits below it), whose height differs on every load |
| `/lab-break/` | the same as stable, changed by the lab switch (the option `vrtlab_break`, outside the plugin's prefix; the lab deletes it in teardown): `none`, `gone`, `shift`, `css`, `error`, `image`, `text`, `nudge`, `nudge3`, `500` (F5's criteria say what each does) |
| `/lab-private/` | "Please log in" when logged out; the user's display name and an admin-only block when logged in |
| `/lab-500/`, `/lab-deny/`, `/lab-cached/`, `/lab-buster/`, `/lab-big/`, `/lab-lazy/` | as F3's criteria describe |
| `/lab-slow/` | sends its headers at once and its HTML after 5 seconds, so it passes the pre-check and misses a 2-second load wait |
| `/lab-away/`, `/lab-moved/` | answer 302 with `Location: https://elsewhere.invalid/`, and 301 with `Location: /lab-stable/`. `elsewhere.invalid` is a name that never resolves; the lab needs no second host, because the redirect is never followed |
| `/lab-reveal/` | a section kept at opacity 0 by a script until it is scrolled into view, 2,000 pixels down |

The lab also has: a clock the tests can move (run expiry); a lab plugin whose version header the tests change (`Versions`); a request log of every host the browser and the site contact; and stored captures (`tests/fixtures/captures/*.json`) for `Comparer` and `Stability`. "The lab set" is `/lab-stable/`, `/lab-shaky/` and `/lab-break/` watched, with the Before taken at switch `none`.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F4, F5 | Playwright `before-check.spec`, `switches.spec`; PHPUnit `ComparerTest` | every F4 and F5 criterion; each switch value gives exactly the stated differences |
| P2, Must never 1 | Playwright `privacy.spec` with the request log; the org pain suite's outbound check | in every suite, the site's PHP makes no HTTP request to another host and none from our files (WordPress's and other plugins' own loopbacks to the site, such as WP-Cron's, are not ours) and our scripts request only the site's origin; with `/lab-away/` watched, no request for `elsewhere.invalid` is attempted; the only inputs on our screen are "Page address", the two width boxes and "Keep data when the plugin is deleted" |
| P3 | PHPUnit `StabilityTest`, `ComparerTest`; Playwright `before-check.spec` | `/lab-shaky/` is `same` on five checks in a row; `nudge` is `same` and `nudge3` is `changed`; captures wait for the lab font |
| P4 | Playwright `collector.spec` | the hidden section of `/lab-reveal/` is recorded with its box and `op` 0, and two captures of the page have the same keys and boxes |
| P5 | Playwright `capture-mode.spec` | `/lab-cached/` is `not_marked`; a capture request has no-cache headers |
| P6, F6 | Playwright `review.spec`; PHPUnit `ResultsTest` | Accept makes no frame load and the new Before equals the reviewed capture byte for byte |
| P7 | Playwright `collector.spec` | both widths are captured, and the lab's columns stack at the phone width only |
| P8 | PHPUnit `PagesTest`; Playwright `switches.spec` | 10 pages can be watched; ten checks in a row all run |
| Must never 2 | Playwright `capture-mode.spec`; PHPUnit `CaptureModeTest`, `PagesTest` | every F2 criterion; admin, login and REST addresses are refused |
| Must never 3 | Playwright `capture-mode.spec` | `/lab-buster/`: no top navigation, no dialog, no form POST; the request log shows only GET requests from our scripts to watched pages |
| Must never 4 | PHPUnit `NoSideEffectsTest`; a source check in CI | no call to WordPress's upgrader, plugin activation or deactivation functions exists in `src/`; plugin and theme state is identical before and after every suite |
| Must never 5 | PHPUnit `CaptureSchemaTest`, `CaptureStoreTest`, `PagesTest` | each cap of §9 holds: the 11th page, the 1,501st part, the 524,289th byte, the 201st stored difference, the 51st ignored part, a second run |
| Must never 6 | the org pain suite's cron snapshot; `fresh-install.spec` | no scheduled event of ours exists; activation and an update of the lab plugin make no request and write no capture |
| Must never 7 | Playwright `before-check.spec` | F4's cancel and expiry criteria |
| Must never 8 | a text check in CI on the readme and the screen's strings | the layout-check sentence is on the screen and in the readme's first paragraph; every use of "screenshot" in the readme and the plugin's strings is in a sentence on the test's short allow-list of "not screenshots" sentences |
| F1 | PHPUnit `PagesTest`; Playwright `pages.spec` | every F1 criterion and message |
| F2, F3 | PHPUnit `CaptureModeTest`; Playwright `capture-mode.spec`, `collector.spec` | every F2 and F3 criterion; the state tables |
| F6 | Playwright `review.spec`, `a11y.spec`; PHPUnit `ResultsTest`, `VersionsTest` | every F6 criterion; axe-core has no serious or critical finding on the screen, the view included |
| F7 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `CliTest` | the status-header table; 401 and 403 answers; exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14); the multisite suite | the leftover scan is empty after uninstall; with "Keep data", exactly the rows of §9 marked so remain |

Edge cases to test, each with its expected result: a page whose `body` has no recorded part (state `ok`, 0 parts, compares as `same`); a watched page deleted between Before and check (`http_error`, status 404); a watched page that now redirects to the login screen (`redirected`, and no request for the login screen is made); a part whose id holds digits (the id is left out of its key, the classes are used); two sibling parts with the same step (keys end `[1]` and `[2]`); a key longer than 300 characters (its last 300 are kept; a clash gets `~2`, making 302 characters, which the schema accepts); a right-to-left page with negative `x` values (stored and compared as they are); a new `div` without id or class inserted before sibling `div`s without id or class (the later siblings' keys shift by one, so they are compared with their neighbours and listed as changed: a known limit of naming parts by position, named in the readme); a capture string of exactly 524,288 UTF-8 bytes (stored) and one of 524,289 posted directly (413; the collector itself never sends one, because it drops parts until the string fits); a site in a subfolder (`https://example.test/blog/`: `/about/` is watched as `https://example.test/blog/about/`; `https://example.test/other/` is accepted and reports `not_marked`); dashboard on `https` and home on `http` (`off_site`, no request); front pages that send `X-Frame-Options: SAMEORIGIN` (captured normally); two widths where one is switched off (runs make half the frame loads; the hidden rows return when it is switched on again); a Before run for one page while other pages have results (their rows are untouched); a plugin deactivated between Before and check (listed as "switched off").

**v0.2 tests.** Lab additions: `/lab-tablet/` (a navigation bar shown from 900 pixels up, and a menu button shown below 900, so desktop has the bar, and tablet and phone have the button; 12 or more parts; otherwise like `/lab-stable/`), and a lab content set for `Suggestions`: one published page in the first menu, one published page not in it, one draft, one password-protected page, one private post, one published post.

| Flow / rule | Test (type, file) | Passes when |
| --- | --- | --- |
| F8 | PHPUnit `WidthsTest`, `SettingsTest`; Playwright `widths.spec` | every F8 criterion; a v0.1 `perfvrt_settings` gives the v0.1 widths; the filter's out-of-range value is replaced |
| F9 | PHPUnit `WidthsTest`, `PagesTest`, `CliTest`; Playwright `widths.spec` | every F9 criterion; no stored `widths` entry equals the site's widths; the busy and 404 answers |
| F10 | PHPUnit `SuggestionsTest`, `RestTest`; Playwright `suggestions.spec`, `permissions.spec` | every F10 criterion; only published, unprotected, publicly viewable content is listed; order and cap |
| Must never 1 | Playwright `privacy.spec`, extended | with tablet on and after "Suggest pages", the request log holds no request to any host but the site's, and no request for a suggested address |
| Must never 5 | PHPUnit `CaptureStoreTest`, `PagesTest`, extended | with three widths, the 13th row of one page, the 91st row with data, and the 11th suggestion cannot exist |
| Must never 6 | `fresh-install.spec`, extended | updating from v0.1 and ticking tablet write no capture and schedule nothing |
| Upgrade | the upgrade suite (CORE C12) | a site with v0.1 options and rows, updated, has every row and option byte for byte the same, and its first Before and check run as before |
| a11y | `a11y.spec`, extended | no serious or critical axe-core finding with the tablet box, a page's width control and the suggestion list shown |

Edge cases to test: a page set to a width list while the site's box for that width is off (captured at it; the site's box does not hide it); the last ticked site width unticked while a page has its own list (refused: the site keeps one); tablet switched on after a Before and a check exist (new rows `no_before`, the other rows untouched); a page's list changed after its Before (rows of the dropped width hidden, not deleted, and returning when the width is chosen again); a suggestion whose address is already watched with a different trailing slash (treated as watched by F1's duplicate check, so not offered); a site with no public pages (the empty line); a site whose home page is the only public page and is watched (the empty line); a suggestion whose permalink is off the site's origin (left out, never offered).

## 13. Privacy, security and outside connections

- **External requests: none.** The plugin's PHP never makes an HTTP request, not even to the site itself. The readme's "External services" section says "None."
- **Requests made by the owner's browser during a run:** the watched pages of the owner's own site, loaded as a logged-out visitor would get them. Each page loads what it loads for any visitor, including anything it takes from other companies, and counts as a visit in the site's own statistics; the readme says so. Nothing is sent to us.
- **Personal data stored: none that the plugin collects.** Captures hold layout facts and short pieces of text from public pages, rendered logged out, so nothing a visitor could not read. The active run holds the id of the user who started it, deleted when the run ends; the event log holds one line per run. No exporter or eraser is registered. No account with us, no card, no email address asked for.
- **Security beyond STANDARDS §3:**
  - Check mode grants nothing: it only removes the login from one request, and only when the parameter equals the active run's id, which is random, lives at most as long as the run and is known only to the dashboard that started it.
  - A posted capture is untrusted input, although it comes from an administrator's browser: `CaptureSchema` checks its shape and types and refuses anything over a limit or over the size cap; stored text is escaped on output, and the layout map draws from numbers only.
  - Watched addresses must be on the site's own origin and outside the admin, login and REST paths; the browser, not the server, requests them, so there is no server-side request to forge.
  - The frame is sandboxed without forms, pop-ups, dialogs or top navigation (F3). This guards against a page's ordinary scripts; it is not a boundary against the site's own code, which the dashboard already trusts.

**v0.2 additions to §13.** Still no outside request: `Suggestions` reads this site's own database and returns titles and addresses of content that any visitor can read. Nothing it returns is stored. No personal data is added (page titles of public content, shown to the administrator who pressed the button). Changing widths adds no data beyond a width name in an option and a table value.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the table, sets `perfvrt_db_version`, adds the home page as the first watched page if no pages option exists. Makes no request, schedules nothing and shows no notice.
- **Upgrade:** versioned, idempotent migrations keyed on `perfvrt_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** cancels an active run (its staged rows are discarded, as for any unfinished run) and keeps everything else. There is no scheduled work to stop.
- **Uninstall:** drops the table and deletes every option and the event log. With "Keep data" ticked, the rows of §9 marked "unless Keep data" stay.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.
- **Rollback:** how to go back to an earlier zip, and what deactivate and delete leave behind, is in `docs/ROLLBACK.md`; it is checked against this section and `uninstall.php`.

**v0.2 additions to §14.** *Upgrade:* v0.2 adds no migration and does not change `perfvrt_db_version`: every new stored key means the v0.1 behaviour when it is absent. *Uninstall:* the same options and the table; `tablet` and `widths` live inside options that are already removed. *Deactivate:* unchanged.

## 15. Open questions

Each is the developer's to settle in the milestone named, with the lab, and each has a fallback so no milestone waits on it.

1. **Making lazily loaded images load before collecting** (milestone 1). The documentation read says a lazy image is fetched when it nears the visible area, not what makes it load on request. *The developer tries, in Chromium, Firefox and WebKit, setting each image's `loading` to `eager` from the runner before the image wait. Scrolling the frame is not an option (F3). Fallback: an image that has not loaded is recorded with `ok` false in both captures, which is not a difference.*
2. **Whether a capture-phase `error` listener on `window` reports failed `script` and `link` loads in all three engines** (milestone 1). The documentation read says the event does not bubble; it does not say it can be caught while capturing. *Fallback: in an engine where it is not reported, `failed` stays empty there and the readme says failed files are listed in the browsers where the lab test passes.*
3. **Whether returning `false` at priority `PHP_INT_MAX` on `determine_current_user` gives a logged-out render alongside every plugin of the conflict set** (milestone 1), including any that reads the user before plugins have loaded. *Fallback: a capture whose document contains `#wpadminbar` is stored with state `not_marked`, so a logged-in render is never captured.*
   **Checked by `conflict.spec.ts`:** no stored capture has a `div#wpadminbar` part on the block-theme page. The dev image has none of the conflict set (Elementor, LiteSpeed Cache, Wordfence, Really Simple Security), so this is not yet answered for the conflict set; checked on the block-theme page only (factory#292). The main path stays until a run with them.
4. **That a `fetch` with `redirect: 'manual'` makes no request for the redirect's target** (milestone 1). The documentation read says such a response has type `opaqueredirect` with no status or headers; it does not say in so many words that the target is never requested. *The developer confirms it in the three engines with `/lab-away/` and `/lab-moved/` and the request log. Fallback: in an engine where the target is requested, the pre-check uses `redirect: 'error'` there, and a redirect is stored as `unreachable`, whose fix text then adds "or the address redirects".*
5. **Whether WordPress's own canonical redirect leaves a capture address alone** (milestone 1): an added query parameter must not by itself cause a redirect for any address shape (home page, post, page, archive, a paged archive). *The developer tests each shape in the lab. Fallback: on a capture request `CaptureMode` returns `false` from the `redirect_canonical` filter when the address without the parameter would not have redirected.* **Settled (PHPUnit `CaptureModeTest`): none of the five shapes redirects because of the parameter, so the fallback is not shipped.**
6. **The starting numbers** (milestone 2): the 2-pixel tolerance, the 60-character text piece, the "more than half" warning and the 10-second image wait are design values, not measurements. *The developer checks the lab set and the three real pages of §11 five times each, with nothing changed between the Before and the checks, and keeps the values if every result is `same`; otherwise changes the value in the PR and says why.* **Settled for the lab set (before-check.spec, "five checks in a row with nothing changed are all same"): the four values are kept.** Five checks of `/lab-stable/`, `/lab-shaky/` and `/lab-break/` with nothing changed each gave `same` 0 on all six rows. The values are kept for the lab set. The three real pages of §11 are checked by `conflict.spec.ts` (Before and five checks, each `same` or `text_only`) on the block-theme page only; the classic-theme and Elementor pages are still to be checked (factory#292, #80).

7. **Whether 768 pixels is the right tablet width** (v0.2, F8). The number is a design value, not a measurement. *The developer takes a Before and five checks of the three real pages of §11 at tablet width and keeps 768 if every result is `same`; otherwise keeps the number and says in the PR which page layout broke. The filter changes it.*
8. **Whether a block theme's navigation can be read for F10's second source** (v0.2). The first navigation menu's items are read from classic menus; a block theme keeps its navigation in another kind of content. *The developer checks the lab block theme. Fallback: the second source is skipped on a site where no classic menu has items, and suggestions come from the posts page, then recently modified pages, then posts.*

## 16. Sources

- VRTs – Visual Regression Tests: https://wordpress.org/plugins/visual-regression-tests/ (version 2.3.0, 800+ installs, ratings by star, free features and limits, paid features, the external screenshot server, the FAQ's list of ways to do visual regression testing; page copy of 2026-12-07, read 2026-12-19). No price is shown on the page.
- VRTs support forum, page 1 of 2: https://wordpress.org/support/plugin/visual-regression-tests/ (30 thread titles with dates and reply counts; page copy of 2026-11-24, read 2026-12-19). Threads read on 2026-12-19: [fonts loading](https://wordpress.org/support/topic/alerts-trigger-when-fonts-are-loading-in/), [false positives](https://wordpress.org/support/topic/false-positive-feature-issue/), [firewall](https://wordpress.org/support/topic/address-ip-is-blocked-by-cf-waf-rules/), [scroll animations](https://wordpress.org/support/topic/scroll-fade-in-animations/), [test differs from the front end](https://wordpress.org/support/topic/differences-between-test-and-actual-frontend/), [page cache](https://wordpress.org/support/topic/vrt-and-full-page-cache/), [a change unnoticed](https://wordpress.org/support/topic/in-some-cases-a-change-can-go-unnoticed/), [mobile testing](https://wordpress.org/support/topic/mobile-testing-2/). The advert thread is cited from its title, date and reply count on the forum page; it was not opened.
- WebChange Detector: https://wordpress.org/plugins/webchangedetector/ (version 4.6.3, 300+ installs, ratings, features, the free plan and trial, account signup, vendor servers; page copy of 2026-12-19).
- Rehearsr – Site Checks After Updates: https://wordpress.org/plugins/rehearsr/?output_format=md (version 1.0.1, fewer than 10 installs, no reviews, features, the self-hosted browser runner; page copy of 2026-12-19).
- Diffy Visual Regression Testing: https://es-cr.wordpress.org/plugins/diffy/ (version 1.0.0, 10+ installs, account and API key, what is sent to its service; read 2026-12-19).
- The `visual-regression` tag: https://wordpress.org/plugins/tags/visual-regression/ (five plugins with installs and rating counts; page copy of 2026-11-23, read 2026-12-19).
- Updates that broke a design: https://wordpress.org/support/topic/the-elementor-update-broke-my-site-and-its-entire-design/ (2024-09-12) and https://wordpress.org/support/topic/broken-css-with-last-update/ (2020-09-12), read 2026-12-19.
- A `fetch` response to a request with `redirect: 'manual'` that the server redirected has type `opaqueredirect`, status 0, no headers and no body: https://developer.mozilla.org/en-us/docs/web/api/response/type ; the three redirect modes are listed at https://developer.mozilla.org/en-US/docs/Web/API/Request/redirect (both read 2026-12-19; see open question 4).
- A frame's document can be read only by a page of the same origin: https://developer.mozilla.org/docs/Web/API/HTMLIFrameElement/contentDocument (read 2026-12-19).
- `X-Frame-Options` (`DENY` forbids all framing, `SAMEORIGIN` allows the same origin) and `frame-ancestors`: https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Frame-Options (read 2026-12-19).
- The `sandbox` attribute and its tokens, and the note that `allow-scripts` with `allow-same-origin` is not a security boundary for a same-origin document: https://developer.mozilla.org/en-US/docs/Web/HTML/Element/iframe (read 2026-12-19).
- A frame's viewport is the frame's own size, and width media queries inside it follow that size: https://developer.mozilla.org/docs/Web/CSS/Viewport_concepts (read 2026-12-19).
- `document.fonts.ready` resolves when fonts have loaded and layout is done: https://developer.mozilla.org/docs/Web/API/FontFaceSet/ready (read 2026-12-19).
- Lazy image loading: https://developer.mozilla.org/docs/Web/API/HTMLImageElement/loading (read 2026-12-19; see open question 1).
- The `error` event on an element whose file fails to load does not bubble: https://developer.mozilla.org/en-US/docs/Web/API/HTMLElement/error_event (read 2026-12-19; see open question 2).
- Screen capture asks the person every time and the permission cannot be kept; limited availability: https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getDisplayMedia (read 2026-12-19).
- html2canvas does not take a real screenshot and may not match the page: https://html2canvas.hertzen.com/documentation (read 2026-12-19).
- `determine_current_user` (returning `false` leaves no current user; applied in `_wp_get_current_user()`; since 3.9.0): https://developer.wordpress.org/reference/hooks/determine_current_user/ (read 2026-12-19).
- `send_frame_options_header()` sends `X-Frame-Options: SAMEORIGIN` and `frame-ancestors 'self'`: https://developer.wordpress.org/reference/functions/send_frame_options_header/ ; hooked to `admin_init` and `login_form` when it was added: https://core.trac.wordpress.org/changeset/17826/trunk/wp-includes/default-filters.php (both read 2026-12-19; current core's hooks are confirmed by the developer in milestone 1).
- The Customizer shows the site in a frame beside its controls, which is WordPress's own precedent for loading front-end pages in a dashboard frame: https://developer.wordpress.org/themes/customize-api/the-customizer-javascript-api/ (read 2026-12-19).
- WP-Cron runs only when a page is loaded: https://developer.wordpress.org/plugins/cron/ (read 2026-12-19).
- Plugin and theme auto-updates since WordPress 5.5, run twice a day by default: https://wordpress.org/documentation/article/plugins-themes-auto-updates/ (read 2026-12-19).
- Not read on 2026-12-19: the wordpress.org pages of ArciCode Page Guard and VizProof Timeline (figures from the tag page only), and the reviews page of VRTs.
