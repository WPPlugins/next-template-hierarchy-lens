<?php
/**
 * Customization status of a template (SPEC F1).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tells where a template comes from and whether it was edited.
 *
 * {@see self::resolve()} is pure: it reads only the properties it is given.
 * {@see self::filtered()} adds the `ntmhl_template_status` filter on top.
 */
final class NTMHL_Status_Resolver {

	/** Provided by the theme, unchanged. */
	const THEME = 'theme';

	/** Provided by a plugin, unchanged. */
	const PLUGIN = 'plugin';

	/** Provided by the theme or a plugin, then edited (can be reset). */
	const CUSTOMIZED = 'customized';

	/** Created by a user, with no theme file behind it. */
	const USER = 'user';

	/**
	 * Returns every status, in display order.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array( self::THEME, self::PLUGIN, self::CUSTOMIZED, self::USER );
	}

	/**
	 * Returns the statuses of templates stored in the database: the ones of
	 * the "Customized" view (F2).
	 *
	 * @return string[]
	 */
	public static function edited() {
		return array( self::CUSTOMIZED, self::USER );
	}

	/**
	 * Returns the status of a template.
	 *
	 * The rules are evaluated in order, see SPEC F1:
	 * 1. `source = theme`                            → theme
	 * 2. `source = plugin`                           → plugin
	 * 3. `source = custom` and `has_theme_file`      → customized (theme template edited)
	 * 4. `source = custom` and `origin = plugin`     → customized (plugin template edited)
	 * 5. any other `source = custom`                 → user
	 *
	 * @param array $template Template properties: `source`, `origin`, `has_theme_file`.
	 * @return string One of the class constants.
	 */
	public static function resolve( array $template ) {
		$source = isset( $template['source'] ) ? (string) $template['source'] : '';
		$origin = isset( $template['origin'] ) ? (string) $template['origin'] : '';

		if ( 'theme' === $source ) {
			return self::THEME;
		}

		if ( 'plugin' === $source ) {
			return self::PLUGIN;
		}

		if ( ! empty( $template['has_theme_file'] ) ) {
			return self::CUSTOMIZED;
		}

		if ( 'plugin' === $origin ) {
			return self::CUSTOMIZED;
		}

		return self::USER;
	}

	/**
	 * Returns the status of a template or template part, after the
	 * `ntmhl_template_status` filter. Used by the REST fields and by the
	 * template hierarchy screen, so both show the same status.
	 *
	 * @param array  $template  Template properties: `source`, `origin`,
	 *                          `has_theme_file`, and others the filter may read.
	 * @param string $post_type `wp_template` or `wp_template_part`.
	 * @return string One of the class constants.
	 */
	public static function filtered( array $template, $post_type = 'wp_template' ) {
		$status = self::resolve( $template );

		/**
		 * Filters the customization status of a template or template part.
		 *
		 * @since 0.1.0
		 * @since 0.2.0 Also applied to template parts, with `$post_type`.
		 * @since 0.3.0 Also applied on the template hierarchy screen, where
		 *              `$data` holds the properties of the template.
		 * @since 0.4.0 Also applied in the admin bar of public pages, with
		 *              the same properties.
		 *
		 * @param string $status    `theme`, `plugin`, `customized` or `user`.
		 * @param array  $data      Prepared REST response data of the template,
		 *                          or its properties (`id`, `slug`, `title`,
		 *                          `source`, `origin`, `has_theme_file`, `is_custom`).
		 * @param string $post_type `wp_template` or `wp_template_part`.
		 */
		$filtered = apply_filters( 'ntmhl_template_status', $status, $template, $post_type );

		return in_array( $filtered, self::all(), true ) ? $filtered : $status;
	}

	/**
	 * Whether a status means the template is stored in the database.
	 *
	 * @param string $status A status.
	 * @return bool
	 */
	public static function is_edited( $status ) {
		return in_array( $status, self::edited(), true );
	}
}
