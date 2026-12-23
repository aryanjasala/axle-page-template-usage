<?php
/**
 * `wp axle-page-template-usage` commands.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Cli;

use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\ImportCheck;
use AryanX\Axle\PageTemplateUsage\Missing;
use AryanX\Axle\PageTemplateUsage\PatternUsage;
use AryanX\Axle\PageTemplateUsage\Preview;
use AryanX\Axle\PageTemplateUsage\TemplateParts;
use AryanX\Axle\PageTemplateUsage\TemplateDelete;
use AryanX\Axle\PageTemplateUsage\Templates;
use AryanX\Axle\PageTemplateUsage\ThemeCheck;
use AryanX\Axle\PageTemplateUsage\UpdateCheck;
use AryanX\Axle\PageTemplateUsage\UsageCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Reports template usage and moves posts between templates.
 */
final class Command {

	/**
	 * Template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Theme check.
	 *
	 * @var ThemeCheck
	 */
	private ThemeCheck $theme_check;

	/**
	 * Template history.
	 *
	 * @var History
	 */
	private History $history;

	/**
	 * Finder of missing templates.
	 *
	 * @var Missing
	 */
	private Missing $missing;

	/**
	 * Front end preview.
	 *
	 * @var Preview
	 */
	private Preview $preview;

	/**
	 * Theme update check.
	 *
	 * @var UpdateCheck
	 */
	private UpdateCheck $updates;

	/**
	 * Template part usage.
	 *
	 * @var TemplateParts
	 */
	private TemplateParts $parts;

	/**
	 * Check of theme folders against the templates pages use.
	 *
	 * @var UsageCheck
	 */
	private UsageCheck $usage;

	/**
	 * What deleting a template breaks.
	 *
	 * @var TemplateDelete
	 */
	private TemplateDelete $delete;

	/**
	 * Check of an export file before it is imported.
	 *
	 * @var ImportCheck
	 */
	private ImportCheck $import;

	/**
	 * Where a synced pattern is used.
	 *
	 * @var PatternUsage
	 */
	private PatternUsage $patterns;

	/**
	 * Sets up the command.
	 *
	 * @param Templates           $templates   Template data.
	 * @param ThemeCheck          $theme_check Theme check.
	 * @param History             $history     Template history.
	 * @param Missing|null        $missing     Finder of missing templates.
	 * @param Preview|null        $preview     Front end preview.
	 * @param UpdateCheck|null    $updates     Theme update check.
	 * @param TemplateParts|null  $parts       Template part usage.
	 * @param UsageCheck|null     $usage       Check of theme folders against the templates pages use.
	 * @param TemplateDelete|null $delete      What deleting a template breaks.
	 * @param ImportCheck|null    $import      Check of an export file before it is imported.
	 * @param PatternUsage|null   $patterns    Where a synced pattern is used.
	 */
	public function __construct( Templates $templates, ThemeCheck $theme_check, History $history, ?Missing $missing = null, ?Preview $preview = null, ?UpdateCheck $updates = null, ?TemplateParts $parts = null, ?UsageCheck $usage = null, ?TemplateDelete $delete = null, ?ImportCheck $import = null, ?PatternUsage $patterns = null ) {
		$this->templates   = $templates;
		$this->theme_check = $theme_check;
		$this->history     = $history;
		$this->missing     = $missing ?? new Missing( $templates );
		$this->preview     = $preview ?? new Preview( $templates );
		$this->updates     = $updates ?? new UpdateCheck( $templates, $theme_check );
		$this->parts       = $parts ?? new TemplateParts( $templates );
		$this->usage       = $usage ?? new UsageCheck( $templates, $theme_check );
		$this->delete      = $delete ?? new TemplateDelete( $templates, $history );
		$this->import      = $import ?? new ImportCheck( $templates, $history, $this->missing );
		$this->patterns    = $patterns ?? new PatternUsage();
	}

	/**
	 * Lists every template with the number of items that use it.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only this post type. Default: every post type with templates.
	 *
	 * [--status=<status>]
	 * : Only rows with this status: default, used, unused or missing.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage list
	 *     wp axle-page-template-usage list --status=missing --format=csv
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		$post_types = isset( $assoc_args['post_type'] ) ? array( $assoc_args['post_type'] ) : wp_list_pluck( $this->templates->get_post_types(), 'name' );
		$rows       = array();

		foreach ( $post_types as $post_type ) {
			foreach ( $this->templates->get_report( $post_type ) as $row ) {
				if ( isset( $assoc_args['status'] ) && $assoc_args['status'] !== $row['status'] ) {
					continue;
				}
				$rows[] = array( 'post_type' => $post_type ) + $row;
			}
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'post_type', 'slug', 'name', 'count', 'status' ) );
	}

	/**
	 * Moves every item from one template to another.
	 *
	 * ## OPTIONS
	 *
	 * <from>
	 * : Template to move away from: a file or slug, "default", or "missing" for every template the theme no longer has.
	 *
	 * <to>
	 * : Template to move to: a file or slug the theme offers, or "default".
	 *
	 * [--post_type=<post_type>]
	 * : Post type.
	 * ---
	 * default: page
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage reassign missing default
	 *     wp axle-page-template-usage reassign templates/full-width.php page-wide
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function reassign( array $args, array $assoc_args ): void {
		list( $from, $to ) = $args;
		$from              = 'missing' === $from ? Templates::MISSING : $from;
		$result            = $this->templates->reassign( $assoc_args['post_type'] ?? 'page', $from, $to, 0, false, 'cli' );

		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		\WP_CLI::success( sprintf( 'Moved %d item(s) to %s.%s', $result['moved'], $to, $result['batch'] ? ' Batch: ' . $result['batch'] : '' ) );
	}

	/**
	 * Lists templates that items use but the active theme no longer has.
	 *
	 * Looks at the pages now and changes nothing. Exits with code 1 when any
	 * template is missing, so a deploy pipeline can fail on it. For each one it
	 * shows the closest template the theme still has.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only this post type. Default: every post type with templates.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage missing
	 *     wp axle-page-template-usage missing --format=json || echo "templates went missing"
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function missing( array $args, array $assoc_args ): void {
		$this->missing->scan( true, 'cli' );
		$rows = array();

		foreach ( $this->missing->get_missing( isset( $assoc_args['post_type'] ) ? array( (string) $assoc_args['post_type'] ) : null ) as $row ) {
			$rows[] = array(
				'post_type'  => $row['post_type'],
				'slug'       => $row['slug'],
				'count'      => $row['count'],
				'since'      => $row['since'] ? gmdate( 'Y-m-d H:i:s', $row['since'] ) : '',
				'suggestion' => $row['suggestion']['template'],
				'reason'     => $row['suggestion']['reason'],
			);
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'post_type', 'slug', 'count', 'since', 'suggestion', 'reason' ) );

		if ( $rows ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Turns the email about missing templates on or off.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : on or off.
	 *
	 * [--to=<email>]
	 * : Who gets it. Default: the site admin email.
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage missing-alert on --to=ops@example.com
	 *     wp axle-page-template-usage missing-alert off
	 *
	 * @subcommand missing-alert
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function missing_alert( array $args, array $assoc_args ): void {
		if ( ! in_array( $args[0], array( 'on', 'off' ), true ) ) {
			\WP_CLI::error( 'Use "on" or "off".' );
		}

		$result = $this->missing->save_alert( 'on' === $args[0], isset( $assoc_args['to'] ) ? (string) $assoc_args['to'] : $this->missing->get_alert()['to'] );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		\WP_CLI::success( 'on' === $args[0] ? 'You get an email when a template goes missing.' : 'No email is sent.' );
	}

	/**
	 * Prints the templates pages use, as a file a build can check a theme against.
	 *
	 * The manifest has template names, post types and counts, and no titles or
	 * other content, so it is safe to keep as a build artifact. Check a theme
	 * folder against it, on a machine with no WordPress, with
	 * bin/check-template-usage.php from the plugin repository.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only this post type. Default: every post type with templates.
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage export-usage > usage.json
	 *     php bin/check-template-usage.php --manifest=usage.json --theme=wp-content/themes/my-theme
	 *
	 * @subcommand export-usage
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function export_usage( array $args, array $assoc_args ): void {
		unset( $args );
		$types = isset( $assoc_args['post_type'] ) ? array( (string) $assoc_args['post_type'] ) : null;

		\WP_CLI::line( (string) wp_json_encode( $this->usage->manifest( $types ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Checks theme folders against the templates pages use now.
	 *
	 * Reads the folders without running any theme code, the way the plugin reads
	 * a theme update. Exits with code 1 when a template pages use is not in any
	 * of the folders. Run it on a staging copy of the site, or use export-usage
	 * and the standalone script when the build has no database.
	 *
	 * ## OPTIONS
	 *
	 * <folder>...
	 * : Theme folder to check. Give a child theme and its parent together.
	 *
	 * [--post_type=<post_type>]
	 * : Only this post type. Default: every post type with templates.
	 *
	 * [--ignore=<template>]
	 * : A template that is meant to go. Comma separated.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage check-folder wp-content/themes/my-theme
	 *     wp axle-page-template-usage check-folder ../branch/my-child ../branch/my-parent --format=json
	 *
	 * @subcommand check-folder
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function check_folder( array $args, array $assoc_args ): void {
		foreach ( $args as $folder ) {
			if ( ! is_dir( (string) $folder ) ) {
				\WP_CLI::error( 'Not a folder: ' . $folder );
			}
		}

		$ignore  = isset( $assoc_args['ignore'] ) ? array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['ignore'] ) ) ) : array();
		$types   = isset( $assoc_args['post_type'] ) ? array( (string) $assoc_args['post_type'] ) : null;
		$missing = $this->usage->missing_in( array_map( 'strval', $args ), $types, $ignore );

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $missing, array( 'post_type', 'template', 'count' ) );

		if ( $missing ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Lists the items that use a template, before it is deleted or after it is gone.
	 *
	 * A template the theme still offers breaks nothing, and shows no items. After
	 * a template is deleted in the Site Editor, the items on it fall back to the
	 * default layout: this lists them, and `reassign` moves them as one batch with
	 * Undo. Counts cover every item, as WP-CLI has no user. Exits with code 1 when
	 * items would be left on a template that is not there.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : The template, as pages store it: a file or a slug.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage template-usage landing
	 *     wp axle-page-template-usage template-usage landing --format=json && wp axle-page-template-usage reassign landing default
	 *
	 * @subcommand template-usage
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function template_usage( array $args, array $assoc_args ): void {
		$impact = $this->delete->impact( (string) $args[0], false );
		$rows   = array();
		foreach ( $impact['items'] as $item ) {
			$rows[] = array(
				'post_type' => $item['post_type'],
				'template'  => (string) $args[0],
				'count'     => $item['count'],
			);
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'post_type', 'template', 'count' ) );

		if ( $rows ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Lists every template part of the active block theme, and the items that show it.
	 *
	 * An item shows a part when the template it is shown with has the part,
	 * directly, inside another part or in a pattern. Parts that templates point
	 * at but the theme does not have render nothing: they are listed with
	 * exists=no, and the command exits with code 1 when any item shows one,
	 * so a deploy pipeline can fail on it. Counts cover every item, as WP-CLI
	 * has no user.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage parts
	 *     wp axle-page-template-usage parts --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function parts( array $args, array $assoc_args ): void {
		unset( $args );
		if ( ! TemplateParts::supported() ) {
			\WP_CLI::error( 'The active theme is not a block theme, so it has no template parts to look at.' );
		}

		$rows   = array();
		$broken = false;
		foreach ( $this->parts->usage() as $key => $row ) {
			$items = array();
			foreach ( $row['items'] as $post_type => $count ) {
				$items[] = $post_type . ':' . $count;
			}
			$rows[] = array(
				'part'      => (string) $key,
				'title'     => $row['title'],
				'area'      => $row['area'],
				'exists'    => $row['exists'] ? 'yes' : 'no',
				'total'     => $row['total'],
				'items'     => implode( ', ', $items ),
				'templates' => implode( ', ', $row['templates'] ),
			);
			$broken = $broken || ( ! $row['exists'] && $row['total'] );
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'part', 'title', 'area', 'exists', 'total', 'items', 'templates' ) );

		if ( $broken ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Prints a front end link that shows a page with another template.
	 *
	 * The link is made for the user given with --user, and works for that user only. Nothing is saved.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : The page.
	 *
	 * <template>
	 * : A template the theme offers, or "default".
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin axle-page-template-usage preview-url 12 templates/full-width.php
	 *
	 * @subcommand preview-url
	 *
	 * @param array $args Positional arguments.
	 */
	public function preview_url( array $args ): void {
		$url = $this->preview->url( absint( $args[0] ), (string) $args[1] );

		if ( '' === $url ) {
			\WP_CLI::error( 'That page cannot be previewed with that template. Run with --user=<admin>, and check the page and the template.' );
		}

		\WP_CLI::line( $url );
	}

	/**
	 * Lists what would lose its template if a theme became active.
	 *
	 * Looks at every item that uses a template, grouped by template, and
	 * leaves out the ones the theme has. Changes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <theme>
	 * : Folder name of an installed theme that is not active.
	 *
	 * [--post_type=<post_type>]
	 * : Only this post type. Default: every post type with templates.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage check-theme twentytwentyfour
	 *     wp axle-page-template-usage check-theme twentytwentyfour --format=json
	 *
	 * @subcommand check-theme
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function check_theme( array $args, array $assoc_args ): void {
		$result = $this->theme_check->check( $args[0], $assoc_args['post_type'] ?? null );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		$mapping = $this->theme_check->get_mapping( $args[0] );
		$rows    = array();
		foreach ( $result['groups'] as $post_type => $group ) {
			foreach ( $group as $row ) {
				$rows[] = array(
					'post_type'       => $post_type,
					'slug'            => $row['slug'],
					'name'            => $row['name'],
					'count'           => $row['count'],
					'already_missing' => $row['already_missing'] ? 'yes' : 'no',
					'planned'         => $mapping[ $post_type ][ $row['slug'] ] ?? '',
				);
			}
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'post_type', 'slug', 'name', 'count', 'already_missing', 'planned' ) );
	}

	/**
	 * Lists what a waiting theme update would take away from pages, before it runs.
	 *
	 * Downloads the update package of the active theme (or its parent) to a
	 * temporary file, reads template names from it without running any theme
	 * code, and deletes it. Nothing is installed or moved. Counts cover every
	 * item, as WP-CLI has no user. Exits with code 1 when any item would lose
	 * its template, so a pipeline can stop before updating.
	 *
	 * ## OPTIONS
	 *
	 * [<theme>]
	 * : Folder name of the active theme or its parent. Default: the active theme.
	 *
	 * [--cached]
	 * : Use the result of the last check instead of downloading the package again.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage check-update
	 *     wp axle-page-template-usage check-update twentytwentyfive --format=json
	 *
	 * @subcommand check-update
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function check_update( array $args, array $assoc_args ): void {
		$stylesheet = $args[0] ?? get_stylesheet();
		if ( ! \WP_CLI\Utils\get_flag_value( $assoc_args, 'cached', false ) || ! $this->updates->get_result( $stylesheet ) ) {
			$checked = $this->updates->check( $stylesheet );
			if ( is_wp_error( $checked ) ) {
				\WP_CLI::error( $checked->get_error_message() );
			}
		}

		$types  = array_map( 'strval', wp_list_pluck( $this->templates->get_post_types(), 'name' ) );
		$report = $this->updates->report( $stylesheet, $types );
		$plan   = $this->updates->get_plan( $stylesheet );
		$rows   = array();
		foreach ( (array) ( $report['groups'] ?? array() ) as $post_type => $group ) {
			foreach ( $group as $row ) {
				$rows[] = array(
					'post_type' => $post_type,
					'slug'      => $row['slug'],
					'name'      => $row['name'],
					'count'     => $row['count'],
					'planned'   => $plan['map'][ $post_type ][ $row['slug'] ] ?? '',
				);
			}
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'post_type', 'slug', 'name', 'count', 'planned' ) );
		if ( $rows ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Saves what to use instead of a template the waiting update takes away.
	 *
	 * Run check-update first. The pages move when the update is installed, as
	 * one batch with Undo in the history.
	 *
	 * ## OPTIONS
	 *
	 * <theme>
	 * : Folder name of the active theme or its parent.
	 *
	 * [<from>]
	 * : Template the update takes away.
	 *
	 * [<to>]
	 * : Template the updated theme offers, or "default".
	 *
	 * [--post_type=<post_type>]
	 * : Post type.
	 * ---
	 * default: page
	 * ---
	 *
	 * [--clear]
	 * : Remove the whole plan for the theme instead.
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage plan-update twentytwentyfive templates/landing.php default
	 *     wp axle-page-template-usage plan-update twentytwentyfive --clear
	 *
	 * @subcommand plan-update
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function plan_update( array $args, array $assoc_args ): void {
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'clear', false ) ) {
			$this->updates->clear_plan( $args[0] );
			\WP_CLI::success( 'The plan was removed.' );
			return;
		}

		if ( count( $args ) < 3 ) {
			\WP_CLI::error( 'Give the theme, the template to replace and the template to use.' );
		}

		$plan                     = $this->updates->get_plan( $args[0] );
		$map                      = $plan['map'] ?? array();
		$type                     = (string) ( $assoc_args['post_type'] ?? 'page' );
		$map[ $type ][ $args[1] ] = $args[2];
		$saved                    = $this->updates->save_plan( $args[0], $map, true );
		if ( is_wp_error( $saved ) ) {
			\WP_CLI::error( $saved->get_error_message() );
		}

		\WP_CLI::success( 'Saved. The pages move when the update is installed.' );
	}

	/**
	 * Runs the saved plan of a theme update that is already installed.
	 *
	 * The plan runs by itself right after the update. Use this when the
	 * axle_page_template_usage_apply_on_update filter turned that off. Moves
	 * every item, with no limit, as one batch with Undo.
	 *
	 * @subcommand apply-update-plan
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function apply_update_plan( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$ran = $this->updates->apply( true );
		if ( ! $ran ) {
			\WP_CLI::warning( 'No plan is waiting for an installed update.' );
			return;
		}

		$failed = array();
		foreach ( $ran as $stylesheet => $state ) {
			if ( ! empty( $state['errors'] ) ) {
				$failed[] = sprintf( '%s: %d move(s) failed, because the theme does not have the template that was chosen. Moved %d, batch %s.', $stylesheet, $state['errors'], $state['moved'], $state['moved'] ? $state['batch'] : '-' );
				continue;
			}
			\WP_CLI::success( sprintf( '%s: moved %d, batch %s.', $stylesheet, $state['moved'], $state['batch'] ) );
		}

		if ( $failed ) {
			\WP_CLI::error( implode( ' ', $failed ) );
		}
	}

	/**
	 * Saves what to use instead of a template when a theme is activated.
	 *
	 * ## OPTIONS
	 *
	 * <theme>
	 * : Folder name of an installed theme that is not active.
	 *
	 * <from>
	 * : Template to replace: a file or slug, or "missing" for every template the theme does not have.
	 *
	 * <to>
	 * : Template of the theme to use, or "default".
	 *
	 * [--post_type=<post_type>]
	 * : Post type.
	 * ---
	 * default: page
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage set-mapping twentytwentyfour missing default
	 *     wp axle-page-template-usage set-mapping twentytwentyfour templates/wide.php page-wide
	 *
	 * @subcommand set-mapping
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function set_mapping( array $args, array $assoc_args ): void {
		list( $theme, $from, $to )      = $args;
		$post_type                      = $assoc_args['post_type'] ?? 'page';
		$mapping                        = $this->theme_check->get_mapping( $theme );
		$mapping[ $post_type ][ $from ] = $to;

		$result = $this->theme_check->save_mapping( $theme, $mapping );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		if ( ! isset( $result[ $post_type ][ $from ] ) ) {
			\WP_CLI::error( sprintf( 'No %s uses "%s", or the theme %s has it already, so there is nothing to plan.', $post_type, $from, $theme ) );
		}

		\WP_CLI::success( sprintf( 'Saved. When %s is activated, %s items on %s move to %s.', $theme, $post_type, $from, $to ) );
	}

	/**
	 * Moves items per the plan saved for the active theme, with no limit, or reports the run that already did.
	 *
	 * The plan runs by itself on the first request after a theme switch. After
	 * `wp theme activate` that is the next WP-CLI command, so in a deploy script
	 * the plan has already run, as one batch, when this command starts, and it
	 * reports that run. It also finishes a switch from wp-admin that left items
	 * for the background, in the same batch, and runs a plan the
	 * axle_page_template_usage_apply_on_switch filter held back. It fails only
	 * when the active theme has no plan and no run to report.
	 *
	 * ## EXAMPLES
	 *
	 *     wp theme activate twentytwentyfour
	 *     wp axle-page-template-usage apply-mapping
	 *
	 * @subcommand apply-mapping
	 */
	public function apply_mapping(): void {
		$last = $this->theme_check->get_result();
		$last = $last && get_stylesheet() === ( $last['stylesheet'] ?? '' ) && 'theme_update' !== ( $last['source'] ?? '' ) ? $last : null;

		if ( $last && ! empty( $last['remaining'] ) ) {
			$state = $this->theme_check->run( $last, 0 );
		} else {
			$state = $this->theme_check->start( 0 );
			// Nothing left to move: say what the run on the switch did.
			if ( $last && ( null === $state || ( ! $state['moved'] && empty( $state['errors'] ) ) ) ) {
				if ( ! empty( $last['errors'] ) ) {
					\WP_CLI::error( sprintf( 'The plan ran when the theme was activated, but %d move(s) failed, because the theme does not have the template that was chosen. Moved %d item(s).', $last['errors'], $last['moved'] ) );
				}
				\WP_CLI::success( sprintf( 'The plan already ran when %s was activated: moved %d item(s). Batch: %s', $last['theme'] ?? get_stylesheet(), (int) $last['moved'], $last['moved'] ? $last['batch'] : '-' ) );
				return;
			}
		}

		if ( null === $state ) {
			\WP_CLI::error( 'No plan is saved for the active theme.' );
		}

		if ( ! empty( $state['errors'] ) ) {
			\WP_CLI::error( sprintf( '%d move(s) failed, because the theme does not have the template that was chosen. Moved %d item(s). Batch: %s', $state['errors'], $state['moved'], $state['moved'] ? $state['batch'] : '-' ) );
		}

		\WP_CLI::success( sprintf( 'Moved %d item(s). Batch: %s', $state['moved'], $state['moved'] ? $state['batch'] : '-' ) );
	}

	/**
	 * Lists recorded template changes, newest first.
	 *
	 * ## OPTIONS
	 *
	 * [--post=<id>]
	 * : Only this post.
	 *
	 * [--source=<source>]
	 * : editor, quick_edit, bulk_move, theme_switch, theme_update, cli, preview, revision, undo or other. `ability` finds moves made by an ability in 3.2.0 and earlier.
	 *
	 * [--user_id=<id>]
	 * : Only changes by this user ID. 0 for WP-CLI and other system changes. Not --user, which WP-CLI keeps for itself: it only sets who runs the command.
	 *
	 * [--batch=<batch>]
	 * : Only this batch.
	 *
	 * [--limit=<number>]
	 * : Most entries to list.
	 * ---
	 * default: 50
	 * ---
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage history --post=42
	 *     wp axle-page-template-usage history --source=theme_switch --format=json
	 *     wp axle-page-template-usage history --user_id=0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function history( array $args, array $assoc_args ): void {
		$query = array(
			'per_page' => max( 1, (int) ( $assoc_args['limit'] ?? 50 ) ),
			'source'   => $assoc_args['source'] ?? '',
			'batch'    => $assoc_args['batch'] ?? '',
		);
		if ( isset( $assoc_args['post'] ) ) {
			$query['post_id'] = (int) $assoc_args['post'];
		}
		if ( isset( $assoc_args['user_id'] ) ) {
			$query['user_id'] = (int) $assoc_args['user_id'];
		}

		$rows = array();
		foreach ( $this->history->query( $query )['items'] as $entry ) {
			$rows[] = array(
				'id'       => (int) $entry->id,
				'when'     => $entry->created,
				'post_id'  => (int) $entry->post_id,
				'from'     => '' === $entry->old_template ? 'default' : $entry->old_template,
				'to'       => '' === $entry->new_template ? 'default' : $entry->new_template,
				'user_id'  => (int) $entry->user_id,
				'source'   => $entry->source,
				'batch'    => $entry->batch,
				'undoable' => $this->history->blocker( $entry, false ) ? 'no' : 'yes',
			);
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'id', 'when', 'post_id', 'from', 'to', 'user_id', 'source', 'batch', 'undoable' ) );
	}

	/**
	 * Undoes one recorded change, if the page still has the template it set.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : History entry ID, from the history command.
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage undo 17
	 *
	 * @param array $args Positional arguments.
	 */
	public function undo( array $args ): void {
		$result = $this->history->undo_entry( (int) $args[0], false );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
		if ( $result ) {
			\WP_CLI::error( $this->history->blocker_message( $result, (object) array( 'new_template' => $this->history->get( (int) $args[0] )->new_template ?? '' ) ) );
		}

		\WP_CLI::success( 'Undone.' );
	}

	/**
	 * Undoes a whole batch: one move or one theme switch.
	 *
	 * Pages that changed since, or are gone, are skipped.
	 *
	 * ## OPTIONS
	 *
	 * <batch>
	 * : Batch ID, from the history command or the output of reassign.
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage undo-batch 3f2a9c0e1b7d4e5f8a6b2c1d0e9f8a7b
	 *
	 * @subcommand undo-batch
	 *
	 * @param array $args Positional arguments.
	 */
	public function undo_batch( array $args ): void {
		$result = $this->history->undo_batch( $args[0], 0, false );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		\WP_CLI::success( sprintf( 'Undone %d change(s), skipped %d.', $result['undone'], $result['skipped'] ) );
	}

	/**
	 * Lists the templates an export file expects, before it is imported.
	 *
	 * Reads the file one item at a time, so a big export needs little memory,
	 * and changes nothing. Shows each template with the number of items, whether
	 * the active theme has it and the closest template it does have. Exits with
	 * code 1 when the file names a template the theme lacks and no plan covers
	 * it. With --save the plan is kept, and the next `wp import` (or the importer
	 * in wp-admin) uses it: the chosen template is stored instead of the one in
	 * the file, as one history batch with the source "Import". Drafts and post
	 * types the theme does not template are left alone.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the export (.xml) file.
	 *
	 * [--map=<map>]
	 * : Comma separated pairs of template=replacement, such as `templates/old.php=page-wide,templates/x.php=default`. Applies to every post type that has the template.
	 *
	 * [--to-default]
	 * : Send every missing template that has no pair in --map to the default template.
	 *
	 * [--save]
	 * : Keep the plan for the import. Without it nothing is stored.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage import-check export.xml
	 *     wp axle-page-template-usage import-check export.xml --map=templates/old.php=page-wide --to-default --save
	 *     wp import export.xml --authors=create
	 *
	 * @subcommand import-check
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function import_check( array $args, array $assoc_args ): void {
		$result = $this->import->scan( (string) $args[0] );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		$pairs = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['map'] ?? '' ) ) ) ) as $pair ) {
			$parts = explode( '=', $pair, 2 );
			if ( 2 === count( $parts ) ) {
				$pairs[ trim( $parts[0] ) ] = trim( $parts[1] );
			}
		}

		$to_default = ! empty( $assoc_args['to-default'] );
		$choices    = array();
		$rows       = array();
		$unplanned  = 0;
		foreach ( $result['rows'] as $row ) {
			$use = '';
			if ( empty( $row['exists'] ) ) {
				$use = $pairs[ $row['template'] ] ?? ( $to_default ? Templates::DEFAULT_TEMPLATE : '' );
				if ( '' !== $use ) {
					$choices[ $row['post_type'] ][ $row['template'] ] = $use;
				} else {
					++$unplanned;
				}
			}

			$rows[] = array(
				'post_type' => $row['post_type'],
				'template'  => $row['template'],
				'count'     => $row['count'],
				'exists'    => $row['exists'] ? 'yes' : 'no',
				'suggest'   => $row['suggest'],
				'use'       => $use,
			);
		}

		// Other formats are read by scripts, so nothing but the list goes to standard output.
		$table = 'table' === ( $assoc_args['format'] ?? 'table' );

		if ( ! empty( $assoc_args['save'] ) ) {
			$this->import->store_check( $result );
			$saved = $this->import->save_map( $choices );
			if ( is_wp_error( $saved ) ) {
				\WP_CLI::error( $saved->get_error_message() );
			}
			if ( $table ) {
				\WP_CLI::log( sprintf( 'Plan saved for %d template(s). It is used by the next import.', array_sum( array_map( 'count', $saved ) ) ) );
			}
			$unplanned = 0;
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'post_type', 'template', 'count', 'exists', 'suggest', 'use' ) );
		if ( $table ) {
			\WP_CLI::log( sprintf( '%d item(s) read, %d left alone (drafts, or a post type the theme has no templates for).', $result['items'], $result['ignored'] ) );
		}

		if ( $unplanned ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Shows or removes the plan kept for the next import.
	 *
	 * ## OPTIONS
	 *
	 * [--clear]
	 * : Remove the plan.
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage import-plan
	 *     wp axle-page-template-usage import-plan --clear
	 *
	 * @subcommand import-plan
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function import_plan( array $args, array $assoc_args ): void {
		if ( ! empty( $assoc_args['clear'] ) ) {
			$this->import->clear_plan();
			\WP_CLI::success( 'The plan was removed.' );
			return;
		}

		$plan = $this->import->get_plan();
		if ( ! $plan || ! $plan['map'] ) {
			\WP_CLI::log( 'No plan is kept for an import.' );
			return;
		}

		$rows = array();
		foreach ( $plan['map'] as $type => $pairs ) {
			foreach ( $pairs as $from => $to ) {
				$rows[] = array(
					'post_type' => $type,
					'template'  => $from,
					'use'       => $to,
				);
			}
		}

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'post_type', 'template', 'use' ) );
	}

	/**
	 * Lists where a synced pattern is used: pages, posts, templates, template parts and other patterns.
	 *
	 * Patterns inside patterns are followed, so a page that shows the pattern through another one is
	 * listed too. WP-CLI has no user, so every item counts. Templates and parts saved in the Site Editor
	 * are listed; the files of the theme are not searched. Exits with code 1 when `--fail-if-used`
	 * is given and anything shows the pattern, so a deploy can stop before a pattern goes away.
	 *
	 * ## OPTIONS
	 *
	 * <pattern>
	 * : The synced pattern: its ID or its slug.
	 *
	 * [--fail-if-used]
	 * : Exit with code 1 when any place shows the pattern.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp axle-page-template-usage pattern-usage 42
	 *     wp axle-page-template-usage pattern-usage call-to-action --fail-if-used
	 *
	 * @subcommand pattern-usage
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function pattern_usage( array $args, array $assoc_args ): void {
		$id = ctype_digit( (string) $args[0] ) ? (int) $args[0] : 0;
		if ( ! $id ) {
			$post = get_page_by_path( (string) $args[0], OBJECT, 'wp_block' );
			$id   = $post instanceof \WP_Post ? $post->ID : 0;
		}

		$pattern = $id ? get_post( $id ) : null;
		if ( ! $pattern instanceof \WP_Post || 'wp_block' !== $pattern->post_type ) {
			\WP_CLI::error( 'That is not a synced pattern.' );
		}

		$found = $this->patterns->find( $id );
		$rows  = array();
		foreach ( $found['items'] as $type => $ids ) {
			$rows[] = array(
				'kind'  => (string) $type,
				'count' => count( $ids ),
				'ids'   => implode( ',', $ids ),
			);
		}
		foreach ( array(
			'template'      => $found['templates'],
			'template_part' => $found['parts'],
			'pattern'       => $found['patterns'],
		) as $kind => $ids ) {
			if ( $ids ) {
				$rows[] = array(
					'kind'  => $kind,
					'count' => count( $ids ),
					'ids'   => implode( ',', $ids ),
				);
			}
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'kind', 'count', 'ids' ) );
		if ( $found['truncated'] ) {
			\WP_CLI::warning( 'The list was cut short. There may be more.' );
		}

		if ( $rows && ! empty( $assoc_args['fail-if-used'] ) ) {
			\WP_CLI::halt( 1 );
		}
	}
}
