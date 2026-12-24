# Reference

## WP-CLI

```sh
wp axle-page-template-usage list [--post_type=<type>] [--status=<status>] [--format=<format>]
```

Lists every template with the number of items that use it. `--status` is `default`, `used`, `unused` or `missing`. `--format` is `table` (default), `csv`, `json`, `yaml` or `count`.

```sh
wp axle-page-template-usage reassign <from> <to> [--post_type=<type>]
```

Moves every item from one template to another, 100 at a time, with no limit. `<from>` is a template file or slug, `default`, or `missing` for every template the theme no longer has. `<to>` is a template the theme offers, or `default`. `--post_type` defaults to `page`.

The Move button on Appearance > Template Usage moves at most 500 items per click, skips items you are not allowed to edit, and says how many are left. Every move gets a batch ID, shown on the Move notice and printed by the command.

```sh
wp axle-page-template-usage missing [--post_type=<type>] [--format=<format>]
```

Looks at the pages now and lists every template that items use but the active theme lacks: post type, template, item count, since when, and the suggested replacement with the reason (`same_file`, `same_name` or `default`). Changes nothing. Exits with code 1 when any template is missing and 0 when none is, so a deploy pipeline can fail on it.

```sh
wp axle-page-template-usage missing-alert <on|off> [--to=<email>]
```

Turns the email about missing templates on or off, and sets who gets it. The email is off by default and goes to the site admin address unless you give one.

```sh
wp --user=<user> axle-page-template-usage preview-url <post_id> <template>
```

Prints a front end link that shows the page with that template. The link works for the user given with `--user`, for one day, and saves nothing. The command fails when that user may not edit the page or the theme lacks the template.

```sh
wp axle-page-template-usage check-theme <theme> [--post_type=<type>] [--format=<format>]
```

Lists what would lose its template if the installed theme `<theme>` (not the active one) became active: one row per post type and template, with the item count, whether the template is already missing now (`already_missing`), and what the saved plan uses instead (`planned`). Changes nothing.

```sh
wp axle-page-template-usage import-check <file> [--map=<pairs>] [--to-default] [--save] [--format=<format>]
wp axle-page-template-usage import-plan [--clear]
```

`import-check` reads a WordPress export file and lists the templates it expects: post type, template, item count, whether the active theme has it (`exists`), the closest template it does have (`suggest`) and what the plan uses (`use`). It changes nothing unless `--save` is given, and exits with code 1 when a missing template has no replacement. `--map` takes `template=replacement` pairs, `--to-default` sends the rest to the default template, and `--save` keeps the plan for the next import. `import-plan` shows the plan, or removes it with `--clear`.

```sh
wp axle-page-template-usage pattern-usage <pattern> [--fail-if-used] [--format=<format>]
```

Lists where a synced pattern (its ID or slug) is used: one row per post type with the count and the IDs, then the templates, template parts and other patterns that show it. Patterns inside patterns are followed. WP-CLI has no user, so every item counts. The files of the theme are not searched, only templates and parts saved in the Site Editor. `--fail-if-used` exits with code 1 when anything shows the pattern, so a deploy can stop before one goes away.

```sh
wp axle-page-template-usage set-mapping <theme> <from> <to> [--post_type=<type>]
wp axle-page-template-usage apply-mapping
```

`set-mapping` saves one entry of the plan for `<theme>`: items on `<from>` (a template, or `missing` for every template the theme lacks) get `<to>` (a template of that theme, or `default`). A choice for one template always wins over `missing`, whatever order the entries were saved in.

Core runs the plan by itself on the first request after a theme switch. After `wp theme activate` that request is the next WP-CLI command, and in WP-CLI the plan moves every item at once, as one batch. So a deploy script needs nothing more than:

```sh
wp axle-page-template-usage set-mapping twentytwentyfive templates/landing.php default
wp theme activate twentytwentyfive
wp axle-page-template-usage apply-mapping   # reports the run: moved N item(s), and the batch to undo
```

`apply-mapping` exits 0 and reports the run that already happened, or runs the plan of the **active** theme with no limit when it has not run yet (the `axle_page_template_usage_apply_on_switch` filter held it back), or finishes a switch from wp-admin that left items for the background, in the same batch. It fails only when the active theme has no plan and no run to report.

Deleting a theme removes its plan, so installing it again later moves nothing by surprise.

```sh
wp axle-page-template-usage check-update [<theme>] [--cached] [--format=<format>]
wp axle-page-template-usage plan-update <theme> [<from>] [<to>] [--post_type=<type>] [--clear]
wp axle-page-template-usage apply-update-plan
```

`check-update` downloads the waiting update of the active theme (or its parent) to a temporary file, reads its template names without running any theme code, deletes it, and lists the templates in use that the update takes away, with item counts. It installs and moves nothing. It exits with code 1 when any item would lose its template. `--cached` reuses the last check (kept for a day). `plan-update` saves what to use instead for one template (`--clear` removes the whole plan). The pages move right after the update is installed, as one history batch (source `theme_update`) with Undo. `apply-update-plan` runs a plan whose update is already installed, for when the `axle_page_template_usage_apply_on_update` filter turned the automatic run off. A plan only runs while its theme is still the active theme or its parent: switching to another theme drops it, as an update of a theme pages do not use cannot take their template.

```sh
wp axle-page-template-usage export-usage [--post_type=<type>]
wp axle-page-template-usage check-folder <folder>... [--post_type=<type>] [--ignore=<template>] [--format=<format>]
```

`export-usage` prints the templates pages use as JSON: for each post type and template the number of items, and whether the template is saved in the Site Editor (`saved`, which a theme change cannot remove). It holds no titles, URLs or authors, so it is safe to keep as a build artifact. Counts cover every item, as WP-CLI has no user. `check-folder` reads one or more theme folders (a child theme and its parent) the way the plugin reads a theme update, without running theme code, and lists the templates pages use that none of them offers. It exits with code 1 when any is missing. `--ignore` leaves out templates that are meant to go.

For a build with no WordPress and no database, `bin/check-template-usage.php` in the plugin repository runs the same check against a saved manifest:

```sh
php bin/check-template-usage.php --manifest=usage.json --theme=wp-content/themes/my-theme [--theme=<parent>] [--ignore=<template>] [--format=text|json|github]
```

Exit code 0 when every template pages use is still there, 1 when some are gone, 2 for wrong use. `--format=github` prints workflow annotations. A GitHub Actions job that does this is in `docs/examples/template-usage-check.yml`.

```sh
wp axle-page-template-usage template-usage <template> [--format=<format>]
```

Lists the items that use a template, for the post types and counts the Site Editor shows after a delete. A template the theme still offers breaks nothing and lists no items. After a template is deleted, this lists what fell back to the default layout (exit code 1 when there are any), and `reassign <template> default` moves them as one batch with Undo.

```sh
wp axle-page-template-usage history [--post=<id>] [--source=<source>] [--user_id=<id>] [--batch=<batch>] [--limit=<n>] [--format=<format>]
wp axle-page-template-usage undo <id>
wp axle-page-template-usage undo-batch <batch>
```

`history` lists recorded changes, newest first, and whether each can still be undone. `--user_id` lists the changes of one user, 0 for WP-CLI and other system changes. Up to 3.3.0 this was `--user`, which WP-CLI keeps for itself, so the filter never reached the command. `undo` undoes one change if the page still has the template it set. `undo-batch` undoes a whole batch (one move, one theme switch), skipping pages that changed since. WP-CLI has no user, so no edit checks and no limit.

```sh
wp axle-page-template-usage parts [--format=<format>]
```

Lists every template part of the active block theme: key, title, area, whether the theme has it (`exists`), the number of items that show it (`total`, every item, as WP-CLI has no user), the counts per post type (`items`, such as `page:12, post:40`) and the templates that show it. An item shows a part when the template it is shown with has the part, directly, inside another part, in a pattern or in a synced pattern. A part block that points at a part the theme does not have, or at another theme, renders nothing: it is listed with `exists` = `no`, and the command exits with code 1 when any item shows one.

## Template part usage

An item's template is worked out the way core's template loader picks it, without loading the page: the posts page (`home`, else `index`), the front page (`front-page`) and the privacy policy page (`privacy-policy`) first, then the item's own template, then `page-{slug}` and `page-{id}` for pages or `single-{type}-{slug}` for other post types, then `page` or `single-{type}` and `single`, then `singular` and `index`. Templates saved in the Site Editor replace the theme's files, as `get_block_templates()` returns them. Runtime filters on the template hierarchy (`page_template_hierarchy` and the like) are not applied.

Items are counted with one grouped query per post type, plus one small query for the items a slug or ID template picks out. Counts cover the post types the person can edit, and the items they could see in the list, like every other count of the plugin.

`GET /wp-json/axle-page-template-usage/v1/template-part-usage?id=<theme//slug>` answers the Site Editor's "Where it shows" panel: `key`, `title`, `exists`, `total`, `items` (post type, count, text, list URL) and `templates` (slug, title). It needs the Axle Page Template Usage capability. Lists narrow to the items that show a part with `edit.php?post_type=<type>&axle_ptu_part=<slug>`.

When a template is deleted in the Site Editor (`DELETE /wp/v2/templates/<theme>//<slug>`), the response carries `axle_page_template_usage`: `slug`, `total`, `items` (post type, label, count) and `restore_url` (Axle Trash, when it is active). Only people with the Axle Page Template Usage capability get it, only for post types they can edit and only for the items they could see in the list screen, and a template the theme still offers breaks nothing. The Site Editor shows it as a snackbar with **Move to Default** and **Undo**, which call these routes, all needing the same capability:

- `GET /wp-json/axle-page-template-usage/v1/template-usage?template=<slug>` returns the same object.
- `POST /wp-json/axle-page-template-usage/v1/template-move` with `template`, `post_type`, optional `to` (default `default`), `batch` and `after` moves up to 500 items per call off a template the theme no longer has (the default template, an empty value and `__missing` get a 400), skipping the ones the person cannot edit and returns `moved`, `skipped`, `remaining`, `batch` and `next`. A call stops after looking at five times the limit, so a person who can edit few of the items never holds up one request. Call it again with the batch and `after` set to `next` while `remaining` is above 0 and `next` is above 0 or items moved.
- `GET /wp-json/axle-page-template-usage/v1/pattern-usage?id=<pattern ID>` answers the editor's **Where it shows** panel for a synced pattern: `id`, `title`, `total`, `items` (post type, count, text, list link), `templates`, `parts`, `patterns` (titles) and `truncated`. It needs the right to edit that pattern. Deleting a pattern with `DELETE /wp/v2/blocks/<id>` adds the same answer as `axle_page_template_usage_pattern` to the response, with `restore_url` when Axle Trash is active.
- `POST /wp-json/axle-page-template-usage/v1/template-undo` with `batch` undoes a move, for the post types the person can edit.

Revisions keep the template: it is added to core's revisioned meta keys (`wp_post_revision_meta_keys`) for post types with revisions that offer templates, without being registered for REST. Restoring a revision gives the page the template it had, as one history entry with the source `revision`. A revision saved before the plugin kept templates has none and leaves the page's template alone. A revision that was saved while the page used the default template carries the mark `_axle_page_template_usage_tracked`, which uninstalling removes. A template the theme no longer has is not restored.

## Hooks

| Hook | Type | Use |
| --- | --- | --- |
| `axle_page_template_usage_scan_schedule` | filter | `( string $schedule )`. How often the theme's template list is compared with the last scan. Default `daily` |
| `axle_page_template_usage_scanned` | action | `( array $state, array $new, string $source )`. Fires after a scan. `$new` holds the templates that went missing since the last one |
| `axle_page_template_usage_missing_detected` | action | `( array $new, array $state )`. Fires when pages point at a template the theme lost since the last scan. Not fired by the first scan, which only sets the baseline |
| `axle_page_template_usage_alert_capability` | filter | `( string $capability )`. Who may turn the email on and choose who gets it. Default `manage_options` |
| `axle_page_template_usage_alert_recipients` | filter | `( string[] $recipients, array $new )`. Who gets the missing template email |
| `axle_page_template_usage_alert_email` | filter | `( array $mail, array $new )`. Subject and plain text body of the email |
| `axle_page_template_usage_alert_sent` | action | `( string[] $recipients, array $new )`. Fires after the email was sent |
| `axle_page_template_usage_missing_suggestion` | filter | `( array $suggestion, string $post_type, string $slug, array $available )`. The template suggested for pages on a lost template, `template` and `reason`. A template the theme does not offer falls back to the default |
| `axle_page_template_usage_suggestion_reasons` | filter | `( array $labels )`. The labels that say why a template is suggested |
| `axle_page_template_usage_missing_notice_message` | filter | `( string $message, array $rows, int $total )`. The sentence of the missing template notice on Appearance > Template Usage |
| `axle_page_template_usage_move_preview_size` | filter | `( int $size )`. Example pages the Missing tab lists before a move. Default 10 |
| `axle_page_template_usage_health_result` | filter | `( array $result, array $rows )`. The Site Health result for missing templates |
| `axle_page_template_usage_missing_view` | filter | `( bool $show, string $post_type, int $count )`. Whether a list screen gets the "Missing template (N)" view next to All and Published. Shown while items the user can see are on a missing template |
| `axle_page_template_usage_can_preview` | filter | `( bool $allowed, WP_Post $post )`. Last word on whether the user may preview a page. The default needs access to the post type and the right to edit the page. The posts page is never offered: WordPress shows it in the blog's template |
| `axle_page_template_usage_preview_lifetime` | filter | `( int $seconds )`. How long a preview link works. Default one day |
| `axle_page_template_usage_preview_message` | filter | `( string $message, int $post_id, string $template )`. The sentence on the preview bar |
| `axle_page_template_usage_preview_started` | action | `( int $post_id, string $template )`. Fires when a page is shown with another template as a preview |
| `axle_page_template_usage_preview_applied` | action | `( int $post_id, string $template, string $previous )`. Fires after "Use this template" saved it |
| `axle_page_template_usage_part_post_types` | filter | `( string[] $post_types )`. Post types whose items are counted for template part usage. Default every public post type but attachments, then only the ones the person can edit |
| `axle_page_template_usage_part_usage` | filter | `( array $usage )`. Where every part shows: part key => key, slug, title, area, exists, templates, items (post type => count), total |
| `axle_page_template_usage_part_slug_items` | filter | `( int $limit, string $post_type )`. Most items a template made for one slug (such as `page-about`) picks out per post type. Default 500 |
| `axle_page_template_usage_parts_health_result` | filter | `( array $result, string[] $missing )`. The Site Health result for templates that show a part the theme does not have |
| `axle_page_template_usage_post_types` | filter | `( string[] $post_types )`. Post types to look at. Types without templates are left out on their own |
| `axle_page_template_usage_sortable` | filter | `( bool $sortable, string $post_type )`. Return `false` to turn off sorting by template, which reads each item's template from postmeta and is slow on very large sites |
| `axle_page_template_usage_capability` | filter | `( string $capability )`. Who may open Appearance > Template Usage. Default `edit_pages` |
| `axle_page_template_usage_move_limit` | filter | `( int $limit, string $post_type )`. Items one Move click handles. Default 500 |
| `axle_page_template_usage_reassign_scan_factor` | filter | `( int $factor, string $post_type )`. A move looks at up to this many times its limit in items, moved or skipped, before it stops. Default 5 |
| `axle_page_template_usage_before_reassign` | action | `( string $post_type, string $from, string $to, int $limit )`. Fires before items move, from the screen or WP-CLI |
| `axle_page_template_usage_reassigned` | action | `( string $post_type, string $from, string $to, int[] $post_ids )`. Fires for every batch of items moved |
| `axle_page_template_usage_update_check_capability` | filter | `( string $capability )`. Who may check a theme update and plan its moves. Needs the report and theme check capabilities too. Default `update_themes` |
| `axle_page_template_usage_update_package` | filter | `( string $package, string $stylesheet, array $info )`. The address of the package an update would install. Premium themes can supply one |
| `axle_page_template_usage_update_max_package_size` | filter | `( int $bytes )`. Largest update package that is read. Default 100 MB |
| `axle_page_template_usage_update_max_files` | filter | `( int $limit )`. Most files a package may hold before it is refused. Default 20000 |
| `axle_page_template_usage_update_check_lifetime` | filter | `( int $seconds )`. How long a check of an update is trusted. Default one day |
| `axle_page_template_usage_update_checked` | action | `( array $result, string $stylesheet )`. Fires after an update was read. The result holds template names only |
| `axle_page_template_usage_update_check_message` | filter | `( string $summary, string $stylesheet, array $report )`. The sentence that says what an update would do to the pages |
| `axle_page_template_usage_update_plan_saved` | action | `( string $stylesheet, array $map )`. Fires after the plan for an update was saved. An empty map means it was cleared |
| `axle_page_template_usage_update_plan_lifetime` | filter | `( int $seconds )`. How long a plan waits for its update. Default 14 days |
| `axle_page_template_usage_apply_on_update` | filter | `( bool $apply )`. Return `false` to keep a plan until `apply-update-plan` runs it |
| `axle_page_template_usage_update_health_result` | filter | `( array $result, string[] $affected, string[] $unchecked )`. The Site Health result for an update that takes away templates. `$unchecked` names the themes with a waiting update nobody checked while pages use templates, which is reported as recommended too |
| `axle_page_template_usage_counts_cover_all` | filter | `( bool $all, string $post_type, int $user )`. Whether counts cover every item for the current user. By default only users who can edit others' items and read private ones, and WP-CLI and cron, see every item |
| `axle_page_template_usage_preview_options` | filter | `( array $options, int $post_id, string $template )`. The templates the preview bar offers to try next |
| `axle_page_template_usage_preview_switched` | action | `( int $post_id, string $template )`. Fires when someone picks another template in the preview bar |
| `axle_page_template_usage_theme_check_capability` | filter | `( string $capability )`. Who may save or remove a plan for a theme. Default `switch_themes` |
| `axle_page_template_usage_theme_templates` | filter | `( array $templates, string $stylesheet, string $post_type, WP_Theme $theme )`. Templates a theme that is not active offers, when checking it |
| `axle_page_template_usage_theme_check_sample_size` | filter | `( int $size )`. Example items listed under each template in the check. Default 5 |
| `axle_page_template_usage_theme_mapping` | filter | `( array $mapping, string $stylesheet )`. The plan used on activation, `post type => ( from => to )`. `missing` as `from` means every template the theme lacks |
| `axle_page_template_usage_switch_batch_size` | filter | `( int $size, string $stylesheet )`. Items moved per request after a theme switch. Default 500, the rest follows in the background. WP-CLI has no limit |
| `axle_page_template_usage_apply_on_switch` | filter | `( bool $apply, string $stylesheet )`. Return `false` to keep the plan and run it by hand |
| `axle_page_template_usage_show_switch_notice` | filter | `( bool $show, array $state )`. Whether the notice with the Undo shows after a switch |
| `axle_page_template_usage_mapping_saved` | action | `( string $stylesheet, array $mapping )`. Fires after a plan is saved, removed or dropped with its deleted theme (empty mapping). Saving from the screen keeps the entries of post types the person cannot edit |
| `axle_page_template_usage_mapping_applied` | action | `( string $stylesheet, array $state )`. Fires after items moved to match a theme that was just activated, once per run |
| `axle_page_template_usage_history_cap` | filter | `( int $cap )`. Changes the history keeps, oldest dropped first. Default 10000, minimum 100 |
| `axle_page_template_usage_history_retention_days` | filter | `( int $days )`. Days an entry is kept. Default 365, 0 for no age limit |
| `axle_page_template_usage_network_user_sites` | filter | `( int[] $site_ids, int $user_id )`. On multisite, the sites whose history forgets a user deleted from the network. Default every site, on every network. Sites without the history table are skipped |
| `axle_page_template_usage_history_should_record` | filter | `( bool $record, array $entry )`. Return `false` to leave a change out of the history |
| `axle_page_template_usage_history_recorded` | action | `( array $entry )`. Fires when a change is recorded, before it is written |
| `axle_page_template_usage_history_per_page` | filter | `( int $per_page )`. Entries per page on the History tab. Default 20 |
| `axle_page_template_usage_history_source_labels` | filter | `( array $labels )`. Names shown for the source of a change |
| `axle_page_template_usage_can_undo` | filter | `( bool $allowed, object $entry )`. Last word on whether an entry may be undone |
| `axle_page_template_usage_undo_limit` | filter | `( int $limit )`. Changes one "Undo this batch" click handles. Default 500 |
| `axle_page_template_usage_undone` | action | `( object $entry )`. Fires after one change was undone |
| `axle_page_template_usage_batch_undone` | action | `( string $batch, array $summary )`. Fires after a batch was undone, in whole or in part |
| `axle_page_template_usage_revision_template` | filter | `( bool $track, string $post_type )`. Whether the revisions of a post type keep the template and restore it. Default true for post types with revisions that offer templates |
| `axle_page_template_usage_restore_revision_template` | filter | `( bool $restore, int $post_id, int $revision_id, string $template )`. Whether restoring a revision also restores its template |
| `axle_page_template_usage_revision_template_restored` | action | `( int $post_id, int $revision_id, string $template, string $previous, string $batch )`. Fires after a restored revision gave its template to the page |
| `axle_page_template_usage_revision_template_skipped` | action | `( int $post_id, int $revision_id, string $template, WP_Error $error )`. Fires when the template of a restored revision could not be put back, for example because the theme lost it |
| `axle_page_template_usage_usage_manifest` | filter | `( array $manifest )`. The manifest `export-usage` prints: version, generated, theme and templates (post_type, template, count, saved) |
| `axle_page_template_usage_usage_check_missing` | filter | `( array $missing, string[] $folders )`. The templates `check-folder` found missing from the theme folders |
| `axle_page_template_usage_template_delete_impact` | filter | `( array $impact, string $slug )`. What deleting a template breaks, as the Site Editor and REST show it: slug, total, items and restore_url |
| `axle_page_template_usage_template_restore_url` | filter | `( string $url )`. The link to where a deleted template can be restored. Axle Trash when it is active, else empty |
| `axle_page_template_usage_template_move_limit` | filter | `( int $limit )`. Most items one move request from a deleted template changes. Default 500 |
| `axle_page_template_usage_template_deleted` | action | `( string $slug, array $impact )`. Fires after a template is deleted that pages still use, which now show the default layout |
| `axle_page_template_usage_pattern_usage` | filter | `( array $usage, int $pattern )`. Where a synced pattern is used, as the panel and REST show it |
| `axle_page_template_usage_pattern_scan_limit` | filter | `( int $limit )`. Most rows one lookup of where a pattern is used reads. Default 2000, at least 50. The answer says when it was cut short |
| `axle_page_template_usage_pattern_removed` | action | `( int $pattern, array $found )`. Fires after a synced pattern is trashed or deleted while places still show it |
| `axle_page_template_usage_can_import_check` | filter | `( bool $allowed )`. Whether the current user may check an export file and keep a plan for its import. Default: the `import` capability and the plugin one |
| `axle_page_template_usage_import_statuses` | filter | `( string[] $statuses )`. The item statuses an import check looks at and the plan changes. Default publish, future, private, pending |
| `axle_page_template_usage_import_plan_days` | filter | `( int $days )`. How many days a checked file waits for its import. Default 7 |
| `axle_page_template_usage_import_template` | filter | `( string $to, string $from, string $post_type, int $post_id )`. The template an imported item gets instead of the one in the file. Must be a template the theme has, or default |
| `axle_page_template_usage_import_checked` | action | `( array $result )`. Fires after an export file was read: rows, items and ignored |
| `axle_page_template_usage_import_plan_saved` | action | `( array $map )`. Fires after the plan for an import was saved |
| `axle_page_template_usage_import_plan_cleared` | action | `()`. Fires after the plan for an import was removed |
| `axle_page_template_usage_import_mapped` | action | `( int $post_id, string $from, string $to, string $post_type )`. Fires when an imported item got another template than the file named |
| `axle_page_template_usage_import_applied` | action | `( int $applied, string $batch )`. Fires when an import that had a plan is over, with the History batch to undo |
| `axle_page_template_usage_works_with` | filter | `( array $pair )`. The "Works well with Axle Trash" line above the footer: `name`, `url` and `text`, where `%s` becomes the linked name. It is hidden once that plugin is active. Return an empty array to hide it always |
| `axle_page_template_usage_before_footer` | action | Fires above the footer of the plugin's own screens |

The templates themselves come from core, so the core `theme_{$post_type}_templates` filter adds or removes them everywhere, including in this plugin.

## Abilities

On WordPress 6.9 and later, Axle Page Template Usage registers read-only [abilities](https://developer.wordpress.org/apis/abilities/), which AI agents find and run through the [MCP adapter](https://github.com/WordPress/mcp-adapter) and anything else through the REST API under `/wp-abilities/v1/`. Each one is marked public, which the MCP adapter needs before it lists an ability. Handy after a theme switch.

None of them changes anything. Moving items, undoing changes, saving plans and checking a theme update happen only in wp-admin, behind a nonce and a capability check, or with WP-CLI.

| Ability | Does | Needs |
| --- | --- | --- |
| `axle-page-template-usage/get-report` | Every template for `post_type` (default `page`) with how many items use it, and the number on missing templates | the Axle Page Template Usage capability, and `edit_posts` on the post type |
| `axle-page-template-usage/get-missing` | Templates that items point at but the theme lacks, with the item count, since when, and the suggested replacement. Only covers post types the user can edit | the Axle Page Template Usage capability, and `edit_posts` on `post_type` when one is given |
| `axle-page-template-usage/get-preview-url` | A front end link that shows `post_id` with `template`, for the current user only, saving nothing | the right to edit that page, and access to its post type |
| `axle-page-template-usage/check-theme` | For an installed theme that is not active (`theme`), which items would lose their template, grouped by template with counts, and what a saved plan uses instead. Only covers post types the user can edit | the Axle Page Template Usage and theme check capabilities, and `edit_posts` on `post_type` when one is given |

## PHP API

```php
$templates = AryanX\Axle\PageTemplateUsage\Plugin::instance()->templates();

$templates->get_report( 'page' );                     // one row per template: slug, name, count, status
$templates->get_missing_counts( 'page' );             // [ 'templates/old.php' => 3 ]
$templates->reassign( 'page', 'templates/old.php', 'default' );        // [ 'moved' => n, 'skipped' => 0, 'remaining' => 0 ] or WP_Error
$templates->reassign( 'page', 'templates/old.php', 'default', 500, true ); // at most 500, skipping items the current user cannot edit

$plugin = AryanX\Axle\PageTemplateUsage\Plugin::instance();
$plugin->theme_check()->check( 'twentytwentyfour' );   // what would lose its template, grouped by post type and template
$plugin->history()->query( array( 'post_id' => 42 ) ); // [ 'items' => rows, 'total' => n ]
$plugin->history()->undo_batch( $batch );              // [ 'undone' => n, 'skipped' => n, 'remaining' => n, 'batch' => id ]
$plugin->missing()->get_missing( array( 'page' ) );    // templates pages use but the theme lacks, with a suggestion each
$plugin->missing()->suggest( 'page', 'templates/old.php' ); // [ 'template' => ..., 'reason' => 'same_file' | 'same_name' | 'default' ]
$plugin->preview()->url( 42, 'page-wide' );            // front end link for the current user, or '' when not allowed
```

`Templates::MISSING` and `Templates::DEFAULT_TEMPLATE` are the special values for `reassign()` and `meta_query_for()`.

## Data

Templates come from `wp_get_theme()->get_page_templates()` and usage from the `_wp_page_template` post meta WordPress already keeps. For a theme that is not active, templates come from its PHP files (`Template Name`, `Template Post Type`), `customTemplates` in its `theme.json` (and its parent's), and custom templates saved for it in the Site Editor.

The plugin stores these:

- **History**: one row per template change in the `{prefix}axle_ptu_history` table (post, old and new template, user ID, source, batch, time, whether it was undone). Rows are written in groups, one query per 100 changes. The table keeps the latest 10,000 rows and is trimmed every 50 inserts, and a daily event deletes rows older than 365 days. Both limits have filters. The user ID is covered by the personal data exporter, the eraser (the rows stay, the user becomes 0) and the privacy policy text, and deleting a user clears their ID from the history.
- **Saved plans**: the option `axle_page_template_usage_theme_maps` (not autoloaded), one plan per theme. A plan is removed once it has been applied.
- **Last switch result**: the option `axle_page_template_usage_switch_result`, for the notice with the Undo. It goes when you dismiss the notice or undo the switch.
- **Missing template record**: the option `axle_page_template_usage_missing_state` (not autoloaded). A hash of the theme's template list, the names of the templates it offered, and which templates are missing since when. A scan compares the hash first, so a day with no change costs one option read.
- **Email settings**: the option `axle_page_template_usage_missing_alert`, off by default, with the address.
- **Import plan**: the option `axle_page_template_usage_import_plan` (not autoloaded). The templates the last checked export file expects, and the choices saved for them. It is removed when the import ends, after the days the filter allows, or with Remove the plan.
- **Dismissed notice**: the user meta `axle_page_template_usage_missing_dismissed`, a short code of the missing set that user dismissed. The notice comes back when something new goes missing.

The scan runs after a theme update (a minute later, in its own request), after a theme switch, and once a day from WP-Cron (`axle_page_template_usage_scan`). The Check now button runs it at once. WordPress keeps a lost template in the page's meta and shows the default layout, so nothing is changed by a scan.

A preview link is the page's own address plus two arguments: the template, and a token signed for the user, the page, the template and an expiry time. For that one request the page's stored template reads as the previewed one, which works for classic template files and block templates alike. The response is `noindex` and not cached.

Uninstalling the plugin drops the table, removes the options and the user meta, and clears the scheduled events.

Counts come from one grouped query per post type and stay in the object cache until a template or a post status changes, and an hour at most. Busy sites that save posts all day keep their cache.
