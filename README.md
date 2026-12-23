<p align="center"><img src=".wordpress-org/icon-256x256.png" alt="" width="88"></p>

<h1 align="center">Axle Page Template Usage</h1>

<p align="center">
  <a href="https://try.axlewp.com/axle-page-template-usage"><img src="https://img.shields.io/badge/Try%20in-WordPress%20Playground-3858e9?logo=wordpress&logoColor=white" alt="Try in WordPress Playground"></a>
  <a href="https://github.com/aryanjasala/axle-page-template-usage/releases/latest"><img src="https://img.shields.io/github/v/release/aryanjasala/axle-page-template-usage?label=release&color=2271b1" alt="Latest release"></a>
  <img src="https://img.shields.io/badge/WordPress-6.6%2B-3858e9?logo=wordpress&logoColor=white" alt="WordPress 6.6+">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white" alt="PHP 7.4+">
  <a href="LICENSE.md"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue" alt="License: GPL-2.0-or-later"></a>
  <br>
  <a href="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/phpcs.yml"><img src="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/phpcs.yml/badge.svg" alt="PHPCS"></a>
  <a href="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/phpstan.yml"><img src="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/phpstan.yml/badge.svg" alt="PHPStan"></a>
  <a href="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/unit-tests.yml"><img src="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/unit-tests.yml/badge.svg" alt="Unit tests"></a>
  <a href="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/e2e-tests.yml"><img src="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/e2e-tests.yml/badge.svg" alt="E2E tests"></a>
  <a href="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/plugin-check.yml"><img src="https://github.com/aryanjasala/axle-page-template-usage/actions/workflows/plugin-check.yml/badge.svg" alt="Plugin Check"></a>
</p>

<p align="center">Before you switch or update a theme, see which pages use each template and which would lose theirs.</p>

<p align="center">
  <img src=".github/media/demo.gif" alt="Filtering the Pages list to the pages on a missing template, then moving them to another template from the report" width="880">
</p>

---

WordPress lets you pick a template for each page but never shows which one is in use. After a theme switch, or a renamed or deleted template file, pages silently fall back to the default template. Axle Page Template Usage puts the template on the Pages list, counts how many pages use each one, and moves up to 500 pages off a template per click.

> [!NOTE]
> Free and open source under the GPL. No pro version, no upsells, no ads in wp-admin, no tracking. And it stays that way.
>
> Part of [Axle](https://axlewp.com/) by AryanX, a family of free plugins for running WordPress sites safely.

## Features

- **Template column** on Pages, and on any post type with templates, linked to everything else on that template
- Filter with counts: every template the theme offers and how many pages use it, so 0 means unused
- Sort the list by template
- **Missing templates** flagged in red, with a filter and a **Missing template (N)** view that list them
- Template part usage: with a block theme, every template part (header, footer and the rest) with the pages and posts that show it, from the templates, Site Editor copies, nested parts and patterns. Click a count to list those pages. A **Where it shows** panel says the same in the Site Editor, next to the part you are about to change. Parts that templates point at but the theme lacks are marked **Missing**, and Site Health reports them
- Catch templates that went missing: after a theme update, a theme switch and once a day (for Git and SFTP deploys), the plugin compares the theme's templates with the pages. It shows a notice on Appearance > Template Usage, adds a Site Health test, and can send one email (off by default) with the template names and page counts
- **Missing tab**: each missing template with its pages, since when, and the closest template the theme still has (same file name in another folder, the same template name, or the default). **Preview the move**, then move the pages with an **Undo**. Nothing changes by itself
- **Preview with...**: open a page's front end with another template before you change it. Only for you, nothing is saved, search engines are told to ignore it, and a bar in the colours of the admin bar offers a **Try** select for the next template, **Use this template** and **Close**
- **Appearance > Template Usage**: every template on one screen, with a one-click **Move everything to** for each
- Check a theme update before it runs: on the Check a theme tab, linked from the theme's update notice on the Themes screen, **Which pages lose their template?** reads the update package without installing it or running any of its code, and lists the pages that would lose their template. Pick what they use instead and the move runs right after the update, with an **Undo**
- Counts only for what you can see: a role that cannot read private pages gets counts and titles without them
- Check a theme before switching: lists every page that would lose its template under an installed theme, lets you choose what to use instead, and applies the plan when the theme is activated, with an **Undo**
- **Check an export file before you import it**: on the Check a theme tab, upload a WordPress export file and see each template it expects with the item count and whether this theme has it. Choose a replacement for each missing one, save the plan, and the next import (wp-admin or `wp import`) stores your choice instead, as one history batch with an **Undo**. The file is read one item at a time and not kept. Drafts and post types the theme has no templates for are left alone
- **Where a synced pattern is used**: a **Where it shows** panel in the editor for a synced pattern lists every page, post, template and template part that shows it, including the ones that reach it through another pattern. A list link narrows Pages (or any post type) to the items that show it, and deleting a pattern in the Site Editor leaves a snackbar that says what now shows nothing in its place. Counts follow what you may read, and templates and parts need `edit_theme_options`. `wp axle-page-template-usage pattern-usage` answers the same in a deploy
- Template history: every template change with who, when and where it came from, filters, a link per page, and undo for one change or a whole batch
- **Restoring a revision brings back its template**: the template is saved with each revision, restored with the content as one history entry with an **Undo**, and shown as a **Template** row on the revisions compare screen
- **Deleting a template says what it breaks**: in the Site Editor a snackbar says how many pages still used it, with **Move to Default** (one batch, with **Undo**) and a link to restore it when Axle Trash is active. The same answer over REST and WP-CLI
- **Fail a build that removes a template pages use**: `export-usage` saves the template names and counts of the live site, and `bin/check-template-usage.php` checks a theme folder against them with no WordPress and exits with code 1 when a template pages use is gone
- Classic themes (PHP templates, `Template Post Type`) and block themes (`theme.json` and Site Editor templates)
- No settings. The history keeps the latest 10,000 changes (and deletes entries after a year), and the privacy tools cover it

## Install

1. Download `axle-page-template-usage.zip` from the [latest release](https://github.com/aryanjasala/axle-page-template-usage/releases/latest).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip and activate it.

Or with WP-CLI:

```sh
wp plugin install https://github.com/aryanjasala/axle-page-template-usage/releases/latest/download/axle-page-template-usage.zip --activate
```

Needs WordPress 6.6+ and PHP 7.4+. To try it first, [try.axlewp.com/axle-page-template-usage](https://try.axlewp.com/axle-page-template-usage) opens a private WordPress in your browser with the latest release and some demo content. Nothing to install.

## Quick look

Find every page on a template the theme no longer has, then move them all to the default template:

```sh
wp axle-page-template-usage list --status=missing
wp axle-page-template-usage reassign missing default
```

Fail a deploy when a template went missing (exit code 1):

```sh
wp axle-page-template-usage missing
```

Check a theme before you switch to it, then save what to use instead:

```sh
wp axle-page-template-usage check-theme twentytwentyfour
wp axle-page-template-usage set-mapping twentytwentyfour missing default
```

Before you change a header in the Site Editor, see which pages show it (exit code 1 when pages show a part the theme lacks):

```sh
wp axle-page-template-usage parts
```

Check the waiting update of the active theme before you install it (exit code 1 when pages would lose their template):

```sh
wp axle-page-template-usage check-update
wp axle-page-template-usage plan-update twentytwentyfive templates/landing.php default
```

Fail a theme change in CI when it removes a template pages use (exit code 1), with no WordPress on the build machine:

```sh
wp axle-page-template-usage export-usage > usage.json
php bin/check-template-usage.php --manifest=usage.json --theme=wp-content/themes/my-theme
```

After a template was deleted in the Site Editor, list the pages left on it and move them (one batch, with Undo):

```sh
wp axle-page-template-usage template-usage landing
wp axle-page-template-usage reassign landing default
```

## Screenshots

<table>
  <tr>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-1.png" alt="The Template column and filter on the Pages screen"><br><sub>The Template column and filter on the Pages screen</sub></td>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-2.png" alt="A page whose template no longer exists"><br><sub>A page whose template no longer exists</sub></td>
  </tr>
  <tr>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-3.png" alt="Appearance > Template Usage: every template and how many pages use it"><br><sub>Appearance > Template Usage: every template and how many pages use it</sub></td>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-4.png" alt="The Missing tab, with the closest template for each missing one"><br><sub>The Missing tab, with the closest template for each missing one</sub></td>
  </tr>
  <tr>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-5.png" alt="The History tab, with Undo for one change or a whole batch"><br><sub>The History tab, with Undo for one change or a whole batch</sub></td>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-6.png" alt="The preview bar on the front end, with a select to try the next template"><br><sub>The preview bar on the front end, with a select to try the next template</sub></td>
  </tr>
  <tr>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-7.png" alt="Which pages lose their template under a theme update, on the Check a theme tab"><br><sub>Which pages lose their template under a theme update, on the Check a theme tab</sub></td>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-8.png" alt="Template parts and the pages and posts that show each one, with a part the theme no longer has"><br><sub>Template parts and the pages and posts that show each one, with a part the theme no longer has</sub></td>
  </tr>
  <tr>
    <td width="50%" valign="top"><img src=".wordpress-org/screenshot-9.png" alt="The "Where it shows" panel next to a template part in the Site Editor"><br><sub>The "Where it shows" panel next to a template part in the Site Editor</sub></td>
  </tr>
</table>

## Documentation

| Doc | What it covers |
| --- | --- |
| [Reference](docs/REFERENCE.md) | WP-CLI commands and the PHP API |
| [Development](docs/DEVELOPMENT.md) | Local setup, commands and tests |
| [Contributing](docs/CONTRIBUTING.md) | Pull requests, required checks and PR titles |
| [Releasing](docs/RELEASING.md) | How merged pull requests become releases |
| [Security](docs/SECURITY.md) | Reporting a vulnerability |
| [readme.txt](readme.txt) | What WordPress.org shows, with the FAQ and changelog |

## Project structure

```
axle-page-template-usage.php    plugin header and PSR-4 autoloader
src/
├── Plugin.php               creates the services
├── Templates.php            templates, usage counts, reassigning
├── History.php              template history table, recording, trimming, undo
├── ThemeCheck.php           what a theme switch would lose, saved plans, applying them
├── UpdateCheck.php          reads a waiting theme update, plans moves for after it
├── TemplateFiles.php        template names from a theme folder or zip, without running code
├── Missing.php              scans for lost templates, suggestions, the email
├── Preview.php              front end preview with another template
├── TemplateParts.php        which template each item shows, the parts in each template, counts
├── Revisions.php            the template in page revisions, restored with the content
├── TemplateDelete.php       what deleting a template breaks, the move and its undo
├── UsageManifest.php        the manifest of templates pages use, and the check against a folder
├── UsageCheck.php           builds the manifest from the site, checks theme folders
├── Health.php               Site Health tests
├── Privacy.php              exporter, eraser, policy text
├── Abilities.php            read-only abilities for the Abilities API and MCP
├── Request.php              read-only query arguments of the screens
├── Admin/
│   ├── ListColumn.php       column, filter, sorting, Missing template view, history row action
│   ├── PartsCard.php        template parts card, list filter by part, Site Editor panel loader
│   ├── ReportPage.php       Appearance > Template Usage, tabs, Help tabs
│   ├── Display.php          allowed markup for wp_kses() where helper HTML is printed
│   ├── MissingTab.php       Missing tab, move preview, notice, email settings
│   ├── PreviewTab.php       Preview with... picker
│   ├── ThemeCheckTab.php    Check a theme tab, switch notice, link on Themes
│   ├── UpdatePanel.php      "Which pages lose their template?" for a waiting theme update
│   └── HistoryTab.php       History tab, undo handlers
└── Cli/Command.php          wp axle-page-template-usage
assets/admin.css, admin.js, preview.css, parts-panel.js, template-delete.js
bin/check-template-usage.php    deploy check that needs no WordPress
uninstall.php
tests/
├── Unit/                    PHPUnit
└── e2e/                     Playwright specs and the Docker site
.wordpress-org/              screenshots
docs/                        reference, development, contributing, releasing
```

## More free plugins

Small plugins that each fill one gap in WordPress, all free with no pro version. Try them all together at [demo.axlewp.com](https://demo.axlewp.com/).

| | Plugin | What it does |
| --- | --- | --- |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-staging-guard/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Staging Guard](https://github.com/aryanjasala/axle-staging-guard) | Stops staging copies from emailing real people or getting indexed, and can block live API calls |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-category-tag-trash/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Category & Tag Trash](https://github.com/aryanjasala/axle-category-tag-trash) | A trash for categories, tags and custom terms, with undo and full restore |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-read-only-mode/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Read-Only Mode](https://github.com/aryanjasala/axle-read-only-mode) | Read-only mode for WordPress during migrations and deploys |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-block-restore/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Block Restore](https://github.com/aryanjasala/axle-block-restore) | Restore a single block from an old revision, not the whole post |
| <img src="https://raw.githubusercontent.com/aryanjasala/activity-log-with-undo/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Activity Log with Undo](https://github.com/aryanjasala/activity-log-with-undo) | An activity log where every change you can reverse has an Undo button |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-agent-approvals/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Agent Approvals](https://github.com/aryanjasala/axle-agent-approvals) | Hold risky AI agent calls for approval, preview what they change, and roll back a session |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-ai-guard/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle AI Guard](https://github.com/aryanjasala/axle-ai-guard) | See and control every AI call your plugins make: cost, data sent, budgets and a kill switch |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-config-sync/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Config Sync](https://github.com/aryanjasala/axle-config-sync) | Keep settings in git, diff them against the live site, apply with a preview and undo |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-leftovers/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Leftovers](https://github.com/aryanjasala/axle-leftovers) | Find what deleted plugins and themes left behind, see who owns it and why, and clean it up with undo |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-license-tracker/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle License Tracker](https://github.com/aryanjasala/axle-license-tracker) | See which premium plugins are licensed, which lapsed and stopped getting updates, and what renews when |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-review/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Review](https://github.com/aryanjasala/axle-review) | Share drafts through private links, collect outside feedback as block Notes, and know when an approval is out of date |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-runtime-doctor/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Runtime Doctor](https://github.com/aryanjasala/axle-runtime-doctor) | Check OPcache coverage, the object cache, PHP support and limits, cron and more, with the fix for your host |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-sessions/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Sessions](https://github.com/aryanjasala/axle-sessions) | See every device signed in, sign out one, and limit sessions per role |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-smoke-test/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Smoke Test](https://github.com/aryanjasala/axle-smoke-test) | Check key pages after every update or deploy, see what broke and roll it back |
| <img src="https://raw.githubusercontent.com/aryanjasala/axle-trash/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Axle Trash](https://github.com/aryanjasala/axle-trash) | Everything WordPress deletes for good goes to a trash first, and comes back with its original ID |
| <img src="https://raw.githubusercontent.com/aryanjasala/block-doctor/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Block Doctor](https://github.com/aryanjasala/block-doctor) | Scan the site for broken blocks and fix them in bulk, with undo. See which posts use each block before you switch a plugin off |
| <img src="https://raw.githubusercontent.com/aryanjasala/block-theme-ops/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Block Theme Ops](https://github.com/aryanjasala/block-theme-ops) | Find Site Editor changes that override your theme files, merge a theme update into them, reset them, send them to Git, move them to another site or lock them |
| <img src="https://raw.githubusercontent.com/aryanjasala/role-right-sizer/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Role Right-Sizer](https://github.com/aryanjasala/role-right-sizer) | Recommends the smallest role each user needs, from what they actually do |
| <img src="https://raw.githubusercontent.com/aryanjasala/update-rehearsal/main/.wordpress-org/icon-128x128.png" alt="" width="32"> | [Update Rehearsal](https://github.com/aryanjasala/update-rehearsal) | Try plugin, theme, core and PHP updates, a new plugin, or life without one, on a disposable copy of your site in WordPress Playground first |

## License

Copyright Aryan Jasala. Licensed under [GPL-2.0-or-later](LICENSE.md).
