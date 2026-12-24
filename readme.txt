=== Axle Page Template Usage ===
Contributors: aryanjasala
Tags: page template, templates, admin columns, block theme, theme switch
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Before you switch or update a theme, see which pages use each template and which would lose theirs.

== Description ==

WordPress lets you pick a template for each page, but the Pages screen never shows which one. To answer "which pages use the Full Width template?" you have to open every page.

Axle Page Template Usage adds a **Template** column to the Pages list and a **template filter** above it.

* The column shows the template name. Click it to see every page that uses the same template.
* The filter lists every template the theme offers, with the number of pages using each one. A count of 0 means the template is unused.
* Click the column heading to sort pages by template.
* **Missing templates** are shown in red, and a **Missing template (N)** view next to All and Published lists those pages. If you switch themes or delete a template file, pages that used it fall back to the default template without any warning. This plugin lists them so you can fix them.

**Appearance > Template Usage** shows every template on one screen: how many pages use it, which templates are unused, and which pages point at templates that no longer exist. Move pages off a template with one click, up to 500 at a time by default, for example from a missing template to the default one, or from an old template you want to delete.

**Check a theme before switching.** Pick an installed theme that is not active, and the plugin lists every page and post that would lose its template under it, grouped by template with counts. For each missing template, choose what to use instead (the default template is preselected) and save the plan. When you activate that theme, the pages move by themselves, in batches, and a notice on Appearance > Template Usage shows the result with an **Undo** button. Appearance > Themes links to the check from each theme's details.

**Where a synced pattern is used.** Before you change or delete a synced pattern, a **Where it shows** panel in the editor lists every page, post, template and template part that shows it, including the ones that reach it through another pattern. A link narrows the Pages list to the items that show it. After a delete in the Site Editor, a snackbar says what now shows nothing in its place. You only see what you may read, and templates and parts need the right to edit the theme.

**Check an export file before you import it.** A file from another site names the template each page used there, and the importer stores it as it is. On the Check a theme tab, upload the file and see each template it expects with the number of items and whether this theme has it. For each one the theme lacks, choose a replacement and save the plan. The next import, in wp-admin or with `wp import`, stores your choice instead, as one batch in the history with an **Undo**. The file is read one item at a time and is not kept.

**Check a theme update before it runs.** When the active theme or its parent has an update waiting, the Check a theme tab of Appearance > Template Usage asks **Which pages lose their template?**, and the theme's update notice on the Themes screen links to it. Click **Check the update** and the plugin downloads the update package to a temporary file. It reads template names from it without unpacking it: the comment header of PHP files, `theme.json` and the block template file names. Then it deletes the file. Nothing is installed, and no code from the theme runs. You see the pages that would lose their template, grouped by template with counts. Choose what each one uses instead, and the pages move right after the update is installed, as one batch with an **Undo**.

**Catch templates that went missing.** A theme update or a deploy can drop a template that pages still use. WordPress keeps the old value and shows the default layout, with no warning. The plugin compares the theme's templates with your pages after a theme update, after a theme switch and once a day, so Git and SFTP deploys are caught too. It adds a notice on Appearance > Template Usage for people who can act, a Site Health test, and an optional email (off by default) with the template names and page counts. The **Missing** tab lists each missing template with its pages and the closest template the theme still has: the same file name in another folder, the same template name, or the default. Preview the move, then move the pages. The move goes through the history, so it has an Undo. Nothing is changed by itself.

**Template part usage.** With a block theme, the Templates tab lists every template part (the header, the footer and the rest) with the pages and posts that show it, worked out from the theme's templates, the ones saved in the Site Editor, the parts inside other parts and the patterns they use. Click a count to see those pages. In the Site Editor, a **Where it shows** panel says the same next to the part you are about to change. A template that points at a part the theme does not have shows nothing in its place, and visitors get no warning: those parts are marked **Missing**, and Site Health reports them.

**Restoring a revision brings back its template.** Core keeps the template out of a page's revisions, so restoring last week's version of the pricing page leaves the new template on old content. Now the template is saved with each revision, restoring a revision gives the page the template it had then, and the revisions compare screen shows a **Template** row. The change goes into the history with the source "Revision restore", so it has an Undo. A revision saved before you updated the plugin has no template to give back and leaves the page's template alone.

**Deleting a template says what it breaks.** When you delete a template in the Site Editor, a message says how many pages still used it and now show the default layout. **Move them to Default** moves them as one batch with an **Undo**, and when Axle Trash is active a link takes you to where the template can be restored. Only the post types you can edit are counted, and only the pages you could see in the list screen.

**Fail a build that removes a template pages use.** Run `wp axle-page-template-usage export-usage > usage.json` on the live site to save the template names and how many pages use each one (no titles or content). A script from the plugin repository, `bin/check-template-usage.php`, needs no WordPress and no database: it reads the theme folder of a branch the same way the plugin reads a theme update and exits with code 1 when a template pages use is gone. A GitHub Actions example is in the repository under `docs/examples`.

**Preview with another template.** Use "Preview with..." in a page row to open the page's front end with a different template before you change anything. The preview is only for you, nothing is saved, search engines are told to ignore it, and a bar at the bottom, in the colours of the admin bar, has a **Try** select to look at the next template without going back, plus "Use this template" and "Close". It works for classic and block templates, and only for pages you can edit.

**Template history.** Every change of a page template is recorded: which page, the old and new template, who made the change, when, and where it came from (the editor, Quick Edit, the Move button, a theme switch or WP-CLI). The **History** tab filters by page, source, user, template and date, and a "Template history" link sits in the row actions on the Pages list. Undo a single change while the page still has the template that change set, or undo a whole batch (one Move click or one theme switch) after a confirm step.

Works with:

* Classic themes (PHP page templates, including `Template Post Type` for posts and custom post types).
* Block themes (custom templates from `theme.json` and templates created in the Site Editor).
* Any post type that has templates.

Free and open source under the GPL. No pro version, no upsells, no ads in wp-admin, no tracking. And it stays that way.

= WP-CLI =

* `wp axle-page-template-usage list` (add `--status=missing` to see only problems)
* `wp axle-page-template-usage reassign missing default` moves every page on a missing template to the default one.
* `wp axle-page-template-usage missing` lists the templates pages use but the theme lacks, with a suggested replacement. It exits with code 1 when any is missing, so a deploy can fail on it. `missing-alert on|off` turns the email on or off.
* `wp --user=<user> axle-page-template-usage preview-url <post_id> <template>` prints a preview link for that user.
* `wp axle-page-template-usage import-check <file>` lists the templates an export file expects before it is imported, and exits with code 1 when one is missing and not planned. `--map`, `--to-default` and `--save` keep a plan for the next import, and `import-plan` shows or removes it.
* `wp axle-page-template-usage pattern-usage <pattern>` lists where a synced pattern is used. `--fail-if-used` exits with code 1 when anything shows it.
* `wp axle-page-template-usage check-theme <theme>` lists what would lose its template under an installed theme.
* `wp axle-page-template-usage set-mapping <theme> <from> <to>` saves what to use instead. In a deploy, `wp theme activate <theme>` then `wp axle-page-template-usage apply-mapping`: the plan runs once, as one batch, on the first command after the switch, and `apply-mapping` reports it.
* `wp axle-page-template-usage check-update` lists what the waiting update of the active theme would take away, and exits with code 1 when any page would lose its template. `plan-update <theme> <from> <to>` saves what to use instead, and `apply-update-plan` runs a plan whose update is installed.
* `wp axle-page-template-usage export-usage` prints the templates pages use, with counts, as a file a build can check a theme against. `check-folder <folder>` checks theme folders against the pages now and exits with code 1 when a template pages use is missing from them.
* `wp axle-page-template-usage template-usage <template>` lists the items that use a template, for example after it was deleted in the Site Editor, and exits with code 1 when there are any.
* `wp axle-page-template-usage history` lists recorded changes, `undo <id>` and `undo-batch <batch>` undo them.
* `wp axle-page-template-usage parts` lists every template part of a block theme with the items that show it, and exits with code 1 when items show a part the theme does not have.

= Privacy =

The history stores the ID of the user who changed a template, with the page, the templates and the time. It keeps the latest 10,000 changes and deletes entries older than a year (both can be changed with filters). It is shown only to users who can edit pages, and each of them only sees the changes of the post types they can edit. Counts and titles follow what the person could see in the pages list: private pages and other people's drafts are left out for roles that cannot read or edit them. The plugin adds this to the privacy policy guide, to the personal data exporter, and to the eraser, which keeps each change but removes the link to the person. Uninstalling the plugin deletes the history table and saved plans.

Besides that, nothing is sent anywhere. Free and open source under the GPL, no tracking.

= External services =

Only **Check the update** makes a request: it downloads the update package of the active theme (or its parent) from the address WordPress's own update check gave for that theme, which is the same file the update would install. It happens only when someone clicks the button or runs `wp axle-page-template-usage check-update`, and the plugin sends nothing but that download request. Premium themes may need a valid license for their package.

**Try it before you install.** [try.axlewp.com/axle-page-template-usage](https://try.axlewp.com/axle-page-template-usage) opens a private WordPress in your browser with this plugin and some demo content.

Part of [Axle](https://axlewp.com/) by AryanX, a family of free plugins for running WordPress sites safely.

== Frequently Asked Questions ==

= How do I list the pages that use a specific template? =

Use the Template filter above the Pages list, or click a template name in the Template column. Appearance > Template Usage shows every template with its page count. `wp axle-page-template-usage template-usage <template>` does it from the command line.

= Can I change the page template for many pages at once? =

Yes. On Appearance > Template Usage, move pages off one template to another, up to 500 per click by default. You can undo each batch from the History tab, for pages whose template has not been changed again since.

= Why did my pages lose their template after I changed theme? =

The page keeps the old template name, the new theme does not have it, and WordPress shows the default layout without a warning. The plugin marks those pages in red, and its Missing tab suggests a replacement. Before you switch, "Check a theme" lists what would be lost and lets you choose replacements. The same happens when a template file is renamed or deleted. You can also pick a new template for one page in the editor or in Quick Edit.

= The template option disappeared after a WordPress update. Will this help? =

It shows which template each page is saved with and whether the active theme offers it, so you can tell a missing template from a hidden dropdown. It does not add templates to a theme.

= Can a theme switch keep each page's template? =

Only for templates the new theme also has. For the others, save a plan before you switch: the pages move to the templates you chose when the theme is activated, with an Undo.

= Who can use it? =

People who can edit pages, which by default means Editors and Administrators. Each person only sees the post types they can edit: someone who cannot edit posts sees nothing about posts, not in the report, the history or the abilities. Checking a theme lists the installed themes, so it is only for people who can switch themes. Both can be changed with filters.

= How do I find out when a theme update removes a template? =

The plugin looks after every theme update and theme switch, and once a day. When pages use a template the theme no longer has, you see a notice on Appearance > Template Usage, a Site Health item, a red badge on the Missing tab, and on the Pages screen the pages are marked in red, with a Missing template view next to All and Published. Site Health also says when a theme update is waiting and nobody checked it, while pages use templates. Turn on the email on the Missing tab to get one message with the template names and page counts. Run `wp axle-page-template-usage missing` in a deploy script to fail the deploy.

= Does the plugin fix missing templates by itself? =

No. It reports them and suggests a replacement. You preview the move and click Move, and the move can be undone from the notice or from the History tab.

= Does a preview change my page? =

No. The preview link works for you only, for one day. It shows the page with the other template for that one request and saves nothing. Use this template on the bar saves it, as a change in the history that you can undo.

= Does checking an export file import anything? =

No. The file is read from where PHP put the upload and is not copied or kept, and nothing is created. Saving a plan stores the template names and counts the file expects. The plan is used by the next import, and removed after it, after seven days, or when you remove it. Drafts, and post types this theme has no templates for, keep what the file says.

= How does it know where a synced pattern is used? =

It searches the content of posts, templates and template parts for the pattern's ID, only when someone opens the pattern or deletes it, and keeps the answer until a post changes. It follows patterns inside patterns, and cuts a very long list short and says so. The files of a theme are not searched, only templates and parts saved in the Site Editor.

= Does checking a theme change anything? =

No. The check only reads. Saving a plan stores it, and it runs only when you activate that theme. Until then no page changes. If you never activate the theme, the plan does nothing, and you can remove it from the same screen.

= What happens on a theme switch with thousands of pages? =

The first 500 pages move during the switch (the number can be changed with the `axle_page_template_usage_switch_batch_size` filter). The rest follows in the background, a minute later, or at once with the "Move the rest now" button in the notice, or with `wp axle-page-template-usage apply-mapping`. A switch with `wp theme activate` moves them all at once, on the next WP-CLI command.

= Why can a change not be undone? =

A change can be undone only while the page still has the template that change set. If the page was changed again since, or deleted, the History tab says so. Undoing is recorded in the history too, so you can undo an undo.

= How much does the history store? =

One small row per change, in one table. It keeps the latest 10,000 changes, drops the oldest first, and deletes entries older than a year. Both limits have filters. Changes are written in groups, so moving thousands of pages stays fast.

= Does it slow down the Pages screen? =

No. It runs one grouped count query when the screen loads and keeps the result until a page's template changes, an hour at most.

= Does checking a theme update install it or run its code? =

No. The package is saved to a temporary file and only read: the first lines of its PHP files (as text), `theme.json` (as data) and the names of its block template files. Nothing in it is unpacked, included or run, and the file is deleted before the page loads again. A plan you save runs only after you install the update yourself, or when a site update installs it, and it can be undone.

= Why does the update check say nothing is lost when pages use a template that a plugin adds? =

The check compares what the installed theme and the updated package offer, both read from files. Templates added by a plugin are on neither side, so an update never takes them away and they are never reported.

= How does it know which pages show a template part? =

It follows WordPress's own template hierarchy without loading any page: the posts page, the front page and the privacy policy page first, then the template chosen for the page, then templates made for its slug or ID, then the general page or single template, then `singular` and `index`. Templates edited in the Site Editor count over the theme's files. Pages are counted with one query per post type, so it stays fast on big sites. A plugin that changes the hierarchy while a page loads is not seen.

= Does restoring a revision change the template of old revisions? =

Only revisions saved after the plugin started keeping the template. An older revision has no template stored, so restoring it leaves the page's template as it is.

= What does the deploy check need? =

A manifest from `wp axle-page-template-usage export-usage` (template names, post types and counts) and PHP on the build machine. It does not need WordPress or a database. Templates that exist only in the Site Editor are marked in the manifest and are never reported, as a theme change cannot remove them.

= Does it work on posts? =

Yes, if your theme offers templates for posts. The column only appears on post types that have templates, or that have posts pointing at a template.

== Screenshots ==

1. The Template column and filter on the Pages screen.
2. A page whose template no longer exists.
3. Appearance > Template Usage: every template and how many pages use it.
4. The Missing tab, with the closest template for each missing one.
5. The History tab, with Undo for one change or a whole batch.
6. The preview bar on the front end, with a select to try the next template.
7. Which pages lose their template under a theme update, on the Check a theme tab.
8. Template parts and the pages and posts that show each one, with a part the theme no longer has.
9. The "Where it shows" panel next to a template part in the Site Editor.

== Changelog ==

= 3.7.0 =
* New: name the plugin it works well with above the footer

= 3.6.2 =
* Fix: undo a batch on databases that require full grouping
* Fix: drop a deleted site's tables on multisite

= 3.6.1 =
* Fix: fail the WP-CLI plan commands when pages could not be moved
* Fix: keep import-check JSON, CSV and YAML output to the list

= 3.6.0 =
* New: see where a synced pattern is used before you change it
* New: check an export file before you import it
* Fix: say what a Site Editor move left alone
* Fix: do not call a part unused when archives show it
* Fix: remove the notice transients on uninstall
* Fix: ask the theme for templates once per save
* Fix: refuse the default template as a move source
* Fix: a bulk move no longer walks the whole table
* Fix: no false template change on the revisions compare screen

= 3.5.0 =
* New: revision templates, delete counts and a deploy check

= 3.4.0 =
* New: show which pages show a template part, before you edit it
* Fix: run a theme switch plan once in a WP-CLI deploy, and show a Missing template view on lists
* Fix: open the phone toolbar's Axle menus from the bar's edge
* Fix: match WordPress core layout on every screen size

= 3.3.1 =
* Fix: rename the history --user flag to --user_id

= 3.3.0 =
* Fix: meet WordPress.org guidelines
* New: check a theme update before it runs

= 3.2.0 =
* Fix: write relative times in lower case so they read well mid-sentence
* New: catch missing templates and preview pages in another template

= 3.1.1 =
* Fix: only show the templates of post types the user can edit

= 3.1.0 =
* New: check a theme before switching and record template history

= 3.0.0 =
* Changed (breaking change): rename to Axle Page Template Usage for WordPress.org

= 2.0.0 =
* Changed (breaking change): rename to Axle Page Template Usage for WordPress.org

= 1.3.0 =
* Fix: make the abilities visible to MCP agents
* New: add abilities so AI agents can audit template usage and move items off missing templates

= 1.2.0 =
* New: add filters for the move limit and the missing-template notice, and an action before a move
* Fix: move templates in batches with a check per post, and keep the counts cached

= 1.1.0 =
* New: Appearance > Axle Page Template Usage report with one-click "move everything to" another template.
* New: sort the list by template.
* New: `wp axle-page-template-usage list` and `wp axle-page-template-usage reassign` commands.
* Rewritten as PSR-4 classes.

= 1.0.0 =
* First release.
