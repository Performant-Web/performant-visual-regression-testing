=== Performant Visual Regression Testing ===
Contributors: performantweb
Tags: visual regression testing, visual regression, updates, layout, testing
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See what an update changed on your pages: parts that moved, vanished or broke. Runs in your own browser. No account, nothing leaves your site.

== Description ==

This is a layout check. It compares where each part of a page sits, its size, colours and fonts, and what failed to load. It does not compare the content of images, video, maps or drawings. It is a layout comparison, not screenshots: the check reads each page in your own browser and takes no pictures.

An update to a plugin, a theme or WordPress can change how a page looks without any error: a stylesheet stops loading, a button disappears, a section collapses, a script fails. This plugin helps you check your site after an update, before your visitors tell you.

= How it works =

1. While the site looks right, open Tools → Visual Regression Testing and press "Take the Before". Your browser loads each watched page and records where every part sits.
2. Run your updates.
3. Press "Check now". Each page is loaded again and compared with the Before.
4. Read the list of what changed on each page, in plain words, beside a drawing of the page before and now, with the updates made in between: the plugins, theme and WordPress versions that changed.
5. Ignore a part that changes for good reasons, or accept the check as the new Before.

You can watch up to 10 pages of your site, the home page first. Each one is checked at a desktop width and at a phone width. A tablet width can be switched on at the foot of the screen, and a page can use its own widths. The Pages tab can suggest pages from your site's own content (the posts page, the pages in the first menu, and the newest published pages and posts); nothing is added until you press Add. Parts that change by themselves, such as a clock or a rotating banner, are found when the Before is taken and left out. New script errors and files that failed to load are listed with the differences.

No account, no key, no outside service. The plugin's own code makes no request to anywhere, and nothing leaves your site.

= What it does not do =

* No pictures: it takes no screenshots and makes no pixel comparison.
* No checks that run by themselves, on a schedule or after automatic updates. A check runs only when you press the button.
* No email alerts.
* No pages behind a login. Every page is loaded as a logged-out visitor would see it.
* No clicking through flows such as a checkout. The check only loads pages.
* No history of results. For each page and width only the Before and the last check are kept. The run log keeps a count per run for 30 days, with no addresses or page text.
* No pages on other sites. Only addresses on this site can be watched.

= Known limits =

* Requests a page's own scripts make after loading (to the REST API or `admin-ajax.php`) are answered as for you, the logged-in owner, not as for a visitor.
* Parts are named by their place in the page, so a new element without an id or class, added before siblings without one, makes those siblings show as changed.
* Use the same browser for the Before and the check, since browsers lay pages out slightly differently.
* Each capture loads the page as a visitor would, so it loads what the page loads from other companies and counts as a visit in your site's own statistics.
* Keep the tab in front during a run, because a browser slows down a tab in the background.

== Frequently Asked Questions ==

= How do I get help? =

Open Tools → Visual Regression Testing, open Diagnostics for support, press Copy diagnostics and paste the block into your support request. It holds no page addresses and no text from your pages.

= Framing blocked =

This site tells browsers not to show its pages in a frame, so they can't be checked here. A security plugin or the server sets that header; the values SAMEORIGIN and frame-ancestors 'self' allow the check.

= What happens when I deactivate or delete the plugin? =

Deactivating cancels a run that is in progress and keeps everything else: the watched pages, the Before, the last check and the settings. Deleting the plugin removes its table and its settings. If you tick "Keep data when the plugin is deleted" on the screen first, the watched pages, the Before, the last check and the settings are kept; the plugin's own data is removed in every case, so you can reinstall it.

= No check mode =

The page came back without the check's marker. A page cache that ignores the extra part of the address, or a theme that doesn't call wp_head, causes this.

= Redirects =

This address sends visitors on to another address, and the check does not follow it. Remove it and watch the address it ends at.

= Other address =

This page is served from a different address than your dashboard, so your browser won't let the check read it.

= Too slow =

The page did not finish loading in 30 seconds.

= Not saved =

This page's capture was refused when it was saved (error 400 or 413), so it was not compared. The other pages are not affected. Use Copy diagnostics when you report this.

= Can it run by itself after automatic updates? =

No. A check needs a browser, and the only one this plugin uses is yours. WordPress can update plugins in the background; check those the next time you open the plugin's screen, which says what was updated since the Before.

== WP-CLI ==

* `wp performant-vrt pages list [--format=table|json|csv]` lists the watched pages, with each page's widths (`site` or a list such as `desktop,phone`) as the last column.
* `wp performant-vrt pages add <url>` watches a page of this site.
* `wp performant-vrt pages remove <id>` stops watching a page.
* `wp performant-vrt pages widths <id> <list|site>` sets the widths a page is checked at: a comma list of `desktop`, `tablet` and `phone`, or `site` for the site's widths.
* `wp performant-vrt results [--format=table|json|csv]` lists the last check's result for each page and width.
* `wp performant-vrt status` shows the status line of the plugin's screen.

No command runs a check: a check needs a browser.

== Hooks for developers ==

* Filter `perfvrt_capability`: the capability needed to use the screen and its REST routes (default `manage_options`).
* Filter `perfvrt_max_pages`: the most pages that can be watched (default 10).
* Filter `perfvrt_tolerance`: how many pixels a position or size may move before it counts as a change (default 2; 0 to 20).
* Filter `perfvrt_widths`: the desktop, tablet and phone widths in pixels (keys `desktop`, `tablet` and `phone`; default 1280, 768 and 390; each 320 to 2,000).
* Filter `perfvrt_timeouts`: the seconds to wait for the first answer, the page load and the settling (keys `precheck`, `load`, `settle`; default 30, 30 and 10; each 1 to 120).
* Filter `perfvrt_suggestions`: the list of suggested pages, each an array with `url` and `title`; at most 10 are kept.
* Action `perfvrt_check_finished`: runs when a check finishes, with the number of watched pages per result.

== External services ==

None.

During a check, your own browser loads your site's own pages, as a logged-out visitor would; nothing is sent to us or to any other service by the plugin.

== Changelog ==

= Unreleased =
* Changed: the download leaves out the security policy and the developer release notes.
* New: a tablet width (768 pixels), off until you tick it at the foot of the screen.
* New: choose the widths each page is checked at, on the Pages tab, or with `wp performant-vrt pages widths <id> <list|site>`. `pages list` shows them in a `widths` column.
* New: Suggest pages, on the Pages tab, offers up to 10 public pages of your site that are not watched yet. Nothing is added until you press Add.
* Changed: an address that leads to an admin, login or API page is refused, including one written with `.` or `..` segments or percent-encoded letters.
* Changed: during a run the Cancel button stays above the page frame, so it is on the first screen at a desktop size.
* Changed: at a phone width the Results and Pages tables scroll inside their own box instead of the whole screen scrolling sideways.
* Changed: the results say "1 part" and "the page", not "1 parts" and "All 1 pages".

= 0.1.0 =
* First release.
* Copy diagnostics at the foot of the screen, for support requests.
