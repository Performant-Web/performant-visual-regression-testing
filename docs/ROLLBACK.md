# Rollback

How to go back to an earlier version of Performant Visual Regression Testing, and what the plugin leaves behind when it is switched off or deleted. Every claim here is checked against `uninstall.php`, `src/Lifecycle.php` and the activation and deactivation hooks in `performant-visual-regression-testing.php`.

## Going back to an earlier zip

1. Keep the zip of the version you are going back to. Each release is one zip file.
2. In WordPress, go to Plugins and deactivate the plugin. This cancels a check that is still running (its unfinished results are discarded) and keeps everything else.
3. Go to Plugins → Add New Plugin → Upload Plugin, choose the older zip and press "Replace current with uploaded".
4. Activate the plugin and open Tools → Visual Regression Testing. The Before and the last check are still there.

Do not delete the plugin to go back. Deleting it runs the uninstall, which removes the data (see below) unless "Keep data when the plugin is deleted" was ticked.

## Compatibility between versions

- The database table has one schema version, `perfvrt_db_version` = 1. The unreleased version adds no migration and does not change that number (SPEC §14), so the table has the same shape in both.
- The unreleased version stores two new things: a `tablet` entry in the `perfvrt_settings` option, and a `widths` entry on a page's record in `perfvrt_pages`. An older version that does not know these is not tested here. After going back, open the screen, check the list of widths and the pages' widths, and take the Before again if they look wrong. Taking a new Before does not delete the table.

## What the plugin stores

Everything is on this site (on multisite, each site has its own copy).

- Table: `{prefix}perfvrt_captures`. Holds the Before and the last check for each page and width.
- Options: `perfvrt_db_version`, `perfvrt_state`, `perfvrt_settings`, `perfvrt_keep_data`, `perfvrt_pages`, `perfvrt_run`, `perfvrt_snapshots`, `perfvrt_log`.
- Scheduled events: none. The plugin schedules nothing, so there is nothing to stop.
- Transients, post meta, user meta and cookies: none.

## What deactivating does

- Cancels an active run; its unfinished rows are discarded, as for any unfinished run.
- Keeps everything else: the table, the options, the Before and the last check.

## What deleting does

The uninstall (`Lifecycle::uninstall`) runs only when the plugin is deleted, not on deactivation or on replacing the zip.

| Item | Deleted on delete | Deleted on delete with "Keep data" ticked |
| --- | --- | --- |
| `perfvrt_run`, `perfvrt_db_version`, `perfvrt_keep_data` | yes | yes |
| `perfvrt_pages`, `perfvrt_snapshots`, `perfvrt_state`, `perfvrt_settings`, `perfvrt_log` | yes | no |
| The table `{prefix}perfvrt_captures` | yes | no |

On multisite, the uninstall walks every site, 100 at a time, and applies the same rules to each.

If you delete with "Keep data" ticked, the watched pages, the Before, the last check and the settings stay in the database. The `perfvrt_db_version` and `perfvrt_keep_data` options are removed either way, and the plugin sets the schema up again the next time you install it.

## Before you roll back

- Note the Before date on the screen. A rolled-back version may not compare with a Before taken in another version; take a new Before after rolling back if the results look wrong.
- Use the same browser for the Before and for the check.
