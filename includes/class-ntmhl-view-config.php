<?php
/**
 * View configuration of the templates and template parts lists (SPEC 7.4).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Patches the view configuration of `wp_template` and `wp_template_part`,
 * through the filters of WordPress 7.1+. It only adds to what core provides.
 */
final class NTMHL_View_Config {

	/**
	 * Schema version of the view configuration the patches are written for.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Slug of the view of edited templates (F2).
	 */
	const CUSTOMIZED_VIEW = 'ntmhl-customized';

	/**
	 * Slug of the hierarchy view (F3).
	 */
	const TREE_VIEW = 'ntmhl-tree';

	/**
	 * Templates per page of the hierarchy view: enough for a group not to be
	 * split across pages on most sites.
	 */
	const TREE_PER_PAGE = 100;

	/**
	 * Registers the hooks. Runs after core's own callback (priority 10).
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_filter( 'get_entity_view_config_posttype_wp_template', array( __CLASS__, 'patch_templates' ), 20 );
		add_filter( 'get_entity_view_config_posttype_wp_template_part', array( __CLASS__, 'patch_template_parts' ), 20 );
	}

	/**
	 * Shows the customization status in the default view of templates, and
	 * adds the views of edited templates and of the hierarchy to the sidebar.
	 *
	 * @param WP_View_Config_Data $data The view configuration of templates.
	 * @return WP_View_Config_Data
	 */
	public static function patch_templates( $data ) {
		if ( ! $data instanceof WP_View_Config_Data ) {
			return $data;
		}

		$patch = self::status_column_patch();

		$views = self::enabled_views();
		if ( array() !== $views ) {
			// A list of views merges by slug: these are appended after the
			// views of core.
			$patch['view_list'] = $views;
		}

		$data->merge( $patch, self::SCHEMA_VERSION );

		return $data;
	}

	/**
	 * Shows the customization status in the default view of template parts
	 * (F5).
	 *
	 * No view is added to the sidebar: the list of template parts (the
	 * Patterns screen) applies none of the filters of the views of its
	 * sidebar. It only lists the parts whose area is the slug of the view,
	 * so a "Customized" view would always be empty (SPEC R8).
	 *
	 * @param WP_View_Config_Data $data The view configuration of template parts.
	 * @return WP_View_Config_Data
	 */
	public static function patch_template_parts( $data ) {
		if ( ! $data instanceof WP_View_Config_Data ) {
			return $data;
		}

		$data->merge( self::status_column_patch(), self::SCHEMA_VERSION );

		return $data;
	}

	/**
	 * Returns the patch adding the status field to the default view.
	 *
	 * @return array
	 */
	private static function status_column_patch() {
		return array(
			'default_view' => array(
				// A list of names merges by value: this appends the field.
				'fields' => array( NTMHL_Entity_Fields::STATUS_FIELD ),
			),
		);
	}

	/**
	 * Returns the views to add to the sidebar, in sidebar order. The
	 * `ntmhl_enabled_views` filter can leave some of them out (SPEC 7.5).
	 *
	 * @return array[]
	 */
	public static function enabled_views() {
		$views = array(
			self::CUSTOMIZED_VIEW => self::customized_view(),
			self::TREE_VIEW       => self::tree_view(),
		);

		/**
		 * Filters the views the plugin adds to the sidebar of templates.
		 *
		 * @param string[] $slugs Slugs of the views: `ntmhl-customized`, `ntmhl-tree`.
		 */
		$slugs = apply_filters( 'ntmhl_enabled_views', array_keys( $views ) );
		if ( ! is_array( $slugs ) ) {
			return array_values( $views );
		}

		// Only known slugs, in the order of the sidebar.
		return array_values( array_intersect_key( $views, array_flip( array_filter( $slugs, 'is_string' ) ) ) );
	}

	/**
	 * Returns the view of edited templates: the default view, with a filter
	 * the user cannot remove (F2).
	 *
	 * @return array
	 */
	public static function customized_view() {
		return array(
			'title' => __( 'Customized', 'next-template-hierarchy-lens' ),
			'slug'  => self::CUSTOMIZED_VIEW,
			'view'  => array(
				'filters' => array(
					array(
						'field'    => NTMHL_Entity_Fields::STATUS_FIELD,
						'operator' => 'isAny',
						'value'    => NTMHL_Status_Resolver::edited(),
						'isLocked' => true,
					),
				),
			),
		);
	}

	/**
	 * Returns the hierarchy view: a table grouped by post type and sorted in
	 * tree order, with the tree as its title (F3).
	 *
	 * @return array
	 */
	public static function tree_view() {
		return array(
			'title' => __( 'Template hierarchy', 'next-template-hierarchy-lens' ),
			'slug'  => self::TREE_VIEW,
			'view'  => array(
				'type'            => 'table',
				'titleField'      => NTMHL_Entity_Fields::TREE_FIELD,
				'showMedia'       => false,
				// The description of core would break the lines of the tree.
				'showDescription' => false,
				'groupBy'         => array(
					'field'     => NTMHL_Entity_Fields::GROUP_FIELD,
					'direction' => 'asc',
					'showLabel' => false,
				),
				'sort'            => array(
					'field'     => NTMHL_Entity_Fields::TREE_FIELD,
					'direction' => 'asc',
				),
				'fields'          => array(
					NTMHL_Entity_Fields::STATUS_FIELD,
					NTMHL_Entity_Fields::FALLBACK_FIELD,
				),
				'perPage'         => self::TREE_PER_PAGE,
			),
		);
	}
}
