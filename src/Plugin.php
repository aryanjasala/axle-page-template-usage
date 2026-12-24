<?php
/**
 * Plugin bootstrap.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

use AryanX\Axle\PageTemplateUsage\Admin\FamilyLine;
use AryanX\Axle\PageTemplateUsage\Admin\HistoryTab;
use AryanX\Axle\PageTemplateUsage\Admin\ImportCard;
use AryanX\Axle\PageTemplateUsage\Admin\ListColumn;
use AryanX\Axle\PageTemplateUsage\Admin\MissingTab;
use AryanX\Axle\PageTemplateUsage\Admin\PartsCard;
use AryanX\Axle\PageTemplateUsage\Admin\PreviewTab;
use AryanX\Axle\PageTemplateUsage\Admin\ReportPage;
use AryanX\Axle\PageTemplateUsage\Admin\ThemeCheckTab;
use AryanX\Axle\PageTemplateUsage\Admin\UpdatePanel;
use AryanX\Axle\PageTemplateUsage\Cli\Command;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the services once and registers their hooks.
 */
final class Plugin {

	/**
	 * The running instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Shared template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Template history.
	 *
	 * @var History
	 */
	private History $history;

	/**
	 * Theme check.
	 *
	 * @var ThemeCheck
	 */
	private ThemeCheck $theme;

	/**
	 * Missing template finder.
	 *
	 * @var Missing
	 */
	private Missing $missing;

	/**
	 * Theme update check.
	 *
	 * @var UpdateCheck
	 */
	private UpdateCheck $updates;

	/**
	 * Front end preview.
	 *
	 * @var Preview
	 */
	private Preview $preview;

	/**
	 * Template part usage.
	 *
	 * @var TemplateParts
	 */
	private TemplateParts $parts;

	/**
	 * Count and move after a template is deleted.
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
	 * Services that hook into WordPress.
	 *
	 * @var Service[]
	 */
	private array $services;

	/**
	 * Starts the plugin. Runs on `plugins_loaded`.
	 */
	public static function boot(): void {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->register();
		}
	}

	/**
	 * The running instance, for other plugins that want the template data.
	 *
	 * @return Plugin|null
	 */
	public static function instance(): ?Plugin {
		return self::$instance;
	}

	/**
	 * Template history.
	 *
	 * @return History
	 */
	public function history(): History {
		return $this->history;
	}

	/**
	 * Theme check.
	 *
	 * @return ThemeCheck
	 */
	public function theme_check(): ThemeCheck {
		return $this->theme;
	}

	/**
	 * Missing template finder.
	 *
	 * @return Missing
	 */
	public function missing(): Missing {
		return $this->missing;
	}

	/**
	 * Theme update check.
	 *
	 * @return UpdateCheck
	 */
	public function updates(): UpdateCheck {
		return $this->updates;
	}

	/**
	 * Front end preview.
	 *
	 * @return Preview
	 */
	public function preview(): Preview {
		return $this->preview;
	}

	/**
	 * Check of an export file before it is imported.
	 *
	 * @return ImportCheck
	 */
	public function import_check(): ImportCheck {
		return $this->import;
	}

	/**
	 * Where a synced pattern is used.
	 *
	 * @return PatternUsage
	 */
	public function pattern_usage(): PatternUsage {
		return $this->patterns;
	}

	/**
	 * Template part usage.
	 *
	 * @return TemplateParts
	 */
	public function template_parts(): TemplateParts {
		return $this->parts;
	}

	/**
	 * Builds the services.
	 */
	private function __construct() {
		$this->history   = new History();
		$this->templates = new Templates( $this->history );
		$this->theme     = new ThemeCheck( $this->templates, $this->history );
		$this->updates   = new UpdateCheck( $this->templates, $this->theme );
		$update_panel    = new UpdatePanel( $this->templates, $this->theme, $this->updates );
		$theme_tab       = new ThemeCheckTab( $this->templates, $this->theme, $update_panel );
		$history_tab     = new HistoryTab( $this->templates, $this->history );
		$this->missing   = new Missing( $this->templates );
		$this->preview   = new Preview( $this->templates );
		$missing_tab     = new MissingTab( $this->templates, $this->missing, $this->preview );
		$preview_tab     = new PreviewTab( $this->templates, $this->preview );
		$this->parts     = new TemplateParts( $this->templates );
		$parts_card      = new PartsCard( $this->parts );
		$this->delete    = new TemplateDelete( $this->templates, $this->history );
		$this->import    = new ImportCheck( $this->templates, $this->history, $this->missing );
		$import_card     = new ImportCard( $this->templates, $this->import );
		$this->patterns  = new PatternUsage();
		$this->services  = array(
			$this->history,
			$this->templates,
			$this->theme,
			$this->updates,
			$update_panel,
			new Privacy( $this->history ),
			new Revisions( $this->templates ),
			$this->delete,
			$this->import,
			$this->patterns,
			new ListColumn( $this->templates ),
			$this->missing,
			$this->preview,
			new Health( $this->missing, $this->updates, $this->parts ),
			new ReportPage( $this->templates, $theme_tab, $history_tab, $missing_tab, $preview_tab, $parts_card, $import_card ),
			$import_card,
			$theme_tab,
			$history_tab,
			$missing_tab,
			$this->parts,
			$parts_card,
			new Abilities( $this->templates, $this->theme, $this->missing, $this->preview ),
			new FamilyLine(),
		);
	}

	/**
	 * Template data shared by every screen.
	 *
	 * @return Templates
	 */
	public function templates(): Templates {
		return $this->templates;
	}

	/**
	 * Registers every service, and the WP-CLI command when running in WP-CLI.
	 */
	private function register(): void {
		SiteTables::register();

		foreach ( $this->services as $service ) {
			$service->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'axle-page-template-usage', new Command( $this->templates, $this->theme, $this->history, $this->missing, $this->preview, $this->updates, $this->parts, new UsageCheck( $this->templates, $this->theme ), $this->delete, $this->import, $this->patterns ) );
		}
	}
}
