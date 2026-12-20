<?php
/**
 * Plugin bootstrap: requirement check and hook registration.
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 */
final class NTMHL_Plugin {

	/**
	 * Registers the hooks of the plugin, or a notice when the site does not
	 * meet the requirements.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! self::meets_requirements() ) {
			add_action( 'admin_notices', array( __CLASS__, 'render_requirements_notice' ) );
			return;
		}

		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'rest_api_init', array( 'NTMHL_REST', 'register' ) );
		NTMHL_Entity_Fields::register_hooks();
		NTMHL_View_Config::register_hooks();
		NTMHL_Admin_Page::register_hooks();
		NTMHL_Admin_Bar::register_hooks();

		// The tree depends on which templates exist: recompute it after a change.
		add_action( 'save_post_wp_template', array( 'NTMHL_REST', 'reset' ) );
		add_action( 'deleted_post', array( 'NTMHL_REST', 'reset' ) );
	}

	/**
	 * Whether the APIs the plugin relies on exist (WordPress 7.2+).
	 *
	 * @return bool
	 */
	public static function meets_requirements() {
		return function_exists( 'wp_register_entity_fields' ) && function_exists( 'get_template_hierarchy' );
	}

	/**
	 * Loads the translations of the plugin.
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'next-template-hierarchy-lens', false, dirname( plugin_basename( NTMHL_FILE ) ) . '/languages' );
	}

	/**
	 * Tells administrators that the plugin is inactive on this WordPress
	 * version, on the Plugins screen only (SPEC 3): the notice goes away once
	 * WordPress is updated or the plugin is deactivated.
	 *
	 * @return void
	 */
	public static function render_requirements_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'NExT Template Hierarchy Lens requires WordPress 7.2 or later. The plugin does nothing on this site until WordPress is updated.', 'next-template-hierarchy-lens' )
		);
	}
}
