# Release read: v0.1

Commit read: `18cbc44` (main, 2026-12-25), plus the fixes in this PR (#131).
Site: the dev stack (WordPress 7.2, PHP 8.3, MariaDB 10.11, single site), Chrome through DevTools, logged in as `admin`.

## Used by hand

Content: the default Sample Page and five generated pages. Watched: the home page (there from activation), `/sample-page/`, and `/lab-stable/` and `/lab-shaky/`, which do not exist on the plain dev site (the visual lab is test-only), so they stood in for pages that answer 404.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| F1 Add pages | The home page is listed from activation. `/sample-page/` and the two lab paths were added by typing a path and pressing Add; each became a full address. | The form and the Pages table were readable, but the table was 503 px wide and the whole screen scrolled sideways (fixed here, below). |
| F4 Take the Before | "Checking…" showed "3 of 8: /sample-page/ (desktop)", Cancel above the frame, the frame below. It finished in a few seconds. Rows read "Before taken December 25, 2026 3:56 am"; the two missing pages read "Desktop: Error 404" with the explanation. | Not run again at this width; the Pages table showed the same rows. |
| F5 Check now | After editing the Sample Page, the header read "2 of 4 pages did not load…", Results listed Same for the home page, Changed (9) for the Sample Page with "This page was edited after the Before was taken", Error 404 for the two missing pages. "Nothing was updated between the Before and this check." | The Results table was 557 px wide and the screen scrolled sideways (fixed here). |
| F6 Review | The view listed nine differences (gone blocks, a new heading, a resize, "18 other parts moved, by up to 407 pixels", "The page is 407 pixels shorter: 1207 → 800", a wording change) beside the Before and Now drawings, numbers matching. It read "(with 1 parts inside it)" (fixed here). "Ignore this part" reloaded the view with eight differences; Pages then showed "1 ignored" with Stop ignoring. | The list wrapped cleanly; each drawing scrolls sideways inside its own box (by design, #133); the screen itself did not. |
| F6 Accept all | Pressed after a run: the header turned green. It read "All 1 pages look the same as the Before" (fixed here). | Not run at this width. |
| Deactivate, uninstall | `wp plugin deactivate`, then `wp plugin uninstall --skip-delete`: no `perfvrt_` option and no `perfvrt` table were left. Reactivated afterwards. | — |

Console: only the admin-bar avatar's `ERR_NAME_NOT_RESOLVED` on every screen. Nothing moved while loading. `debug.log` stayed clean through `bin/check`.

Note: the e2e suite shares the dev site, so a `bin/check` run during the session replaced the watched pages with `/lab-break/`; the Accept all step ran on that state.

## Found

- **Tables wider than a phone screen** (Results and Pages, 390 px): fixed here. Both tables now sit in a box that scrolls sideways on its own. Test: `review.spec.ts` › "draws Before and Now, and the removed part only on Before" (the #131 block).
- **"1 parts", "1 other parts moved"**: fixed here with `_n()`. Test: `ResultsTest::test_line_text_for_each_kind`.
- **"All 1 pages look the same as the Before"**: fixed here; one page reads "The page looks the same as the Before". Test: `StatusTest::test_line_6_green`. SPEC F7's status table updated.
- "1 of 1 pages did not load" and "1 of 1 pages changed" keep the plural: not a defect, decided in #140. They read as "of N pages", as SPEC F7 gives them.
- Every row's link is called "View", so a screen-reader list of links cannot tell them apart: fixed in #141. Each link now has a hidden name with its address and width. Test: `ScreenTest::test_result_links_have_their_own_accessible_names`.

## Must never (SPEC §6)

| Rule | What proves it |
| --- | --- |
| 1 Send anything off the site | `privacy.spec.ts` › "Before, check, Ignore and Accept all ask only the site, and the site asks no one"; `WordingTest::test_external_services_section_says_none`; read: no `wp_remote_*`, `curl_` or HTTP call in `src/` or `uninstall.php`. |
| 2 Capture logged in, or a non-public page | `CaptureModeTest`; `capture-mode.spec.ts`; `PagesTest::test_rejected_addresses` (admin, login, REST refused). |
| 3 Change anything on the page | `before-check.spec.ts` › "stores what each page answers, and never leaves the site or the screen"; `capture-mode.spec.ts`. |
| 4 Change, roll back, deactivate or update | `NoSideEffectsTest::test_source_never_calls_an_upgrader_or_activation_function` and `…leave_plugin_and_theme_state_unchanged`. Seen: the screen has no such button. |
| 5 Unbounded work | `PagesTest::test_cap_and_filter_clamp`; `CaptureSchemaTest::test_size_limit`, `test_els_limits`; `CaptureStoreTest::test_size_limit`; `RunsTest::test_second_start_is_busy`, `test_expired_run_is_no_run`. |
| 6 Run by itself | `fresh-install.spec.ts` › "activation and a plugin update capture and schedule nothing"; read: no `wp_schedule_*` in the code. Seen: nothing ran until a button was pressed. |
| 7 Lose the Before by accident | `RunsTest::test_cancelled_run_leaves_before`, `test_deactivate_cancels_and_keeps_before`; `CaptureStoreTest::test_commit_check_new_keeps_the_before`; `before-check.spec.ts` › "cancel keeps the Before…". |
| 8 Claim more than it checks | `WordingTest` (all four tests). Seen: the layout-check sentence is at the top of every screen. |

## Parity table, v0.1 rows (SPEC §4)

| Row | What proves it |
| --- | --- |
| Home page watched from activation | `PagesTest::test_activation_seeds_home_once`; seen on the fresh screen. |
| Moving parts left out, Ignore this part | `StabilityTest`; `RunsTest::test_check_leaves_out_skip_and_ignores`; `ResultsTest::test_compare_again_on_ignore_and_stop_ignoring`; seen (Ignore by hand). |
| 2-pixel tolerance | `ComparerTest` (nudge and nudge3 cases). |
| List beside two drawings, numbered | `review.spec.ts` (both tests on numbering); seen at both widths. |
| Any public address, up to 10; edited page flagged | `PagesTest`; `ResultsTest::test_edited_after_the_before`; seen ("This page was edited…"). |
| 10 pages, checks at any time | `PagesTest::test_cap_and_filter_clamp`; `before-check.spec.ts` › "five checks in a row…". |
| Tests on demand | seen: Check now. |
| Updates listed since the Before | `ResultsTest::test_updates_text`; `VersionsTest`; seen ("Nothing was updated…"). |

## Security read

- REST (`src/Rest.php`): every route has `permission_callback` `Rest::can` (`manage_options`, filter `perfvrt_capability`); the REST cookie nonce applies. `permissions.spec.ts` covers 401 and 403.
- SQL: `CaptureStore` builds statements with `literal()` (`_real_escape`) and integer casts on its own table; `Lifecycle` drops only its own table name.
- Output: result lines go through `Results::line()`, which escapes every value; the screen escapes the rest.
- WP-CLI (`src/Cli.php`): reads only (pages, results, status).

## Not checked

- Multisite by hand (the multisite PHPUnit run in `bin/check --gate` covers it).
- A real plugin or theme update between Before and check, by hand (the lab plugin case is in `fresh-install.spec.ts` and `VersionsTest`).
- Accept on one page and Cancel by hand; F4 again at 390 px.
- A line-by-line read of every file in `src/`: this read covered routes, SQL, escaping, outgoing requests and scheduling.
