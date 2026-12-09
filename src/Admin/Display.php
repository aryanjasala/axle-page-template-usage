<?php
/**
 * Small pieces of markup the screens share.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * The allowed list for wp_kses() where helper markup is printed, so every
 * value is escaped at the point it is printed.
 */
final class Display {

	/**
	 * The tags and attributes helper markup may hold, such as AxleUi::relative_time().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'time' => array(
				'class'    => true,
				'datetime' => true,
				'title'    => true,
			),
			'span' => array(
				'class' => true,
			),
		);
	}
}
