<?php
/**
 * Fields of the templates and template parts lists in the Site Editor
 * (SPEC 7.3).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the DataViews fields of templates and template parts with the
 * Entity Fields API of WordPress 7.2, and the script module and stylesheet
 * that render them.
 */
final class NTMHL_Entity_Fields {

	/**
	 * Who registers the fields.
	 */
	const ORIGIN = 'next-template-hierarchy-lens';

	/**
	 * Id of the script module providing the JavaScript parts of the fields.
	 */
	const MODULE_ID = 'next-template-hierarchy-lens/template-fields';

	/**
	 * Handle of the stylesheet of the fields.
	 */
	const STYLE_HANDLE = 'next-template-hierarchy-lens-template-fields';

	/**
	 * Id of the customization status field (F1, F2).
	 */
	const STATUS_FIELD = 'ntmhl_status';

	/**
	 * Id of the tree field, the title of the hierarchy view (F3).
	 */
	const TREE_FIELD = 'ntmhl_tree';

	/**
	 * Id of the group field, the headings of the hierarchy view (F3).
	 */
	const GROUP_FIELD = 'ntmhl_group';

	/**
	 * Id of the fallback field (F4).
	 */
	const FALLBACK_FIELD = 'ntmhl_fallback';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'init', array( __CLASS__, 'register_script_module' ) );
		add_action( 'wp_entity_fields_api_init', array( __CLASS__, 'register_fields' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_style' ) );
	}

	/**
	 * Registers the script module. The editor imports it on demand, through
	 * the import map, when it shows the fields.
	 *
	 * @return void
	 */
	public static function register_script_module() {
		wp_register_script_module(
			self::MODULE_ID,
			NTMHL_URL . 'assets/js/template-fields.js',
			array(),
			self::asset_version( 'assets/js/template-fields.js' )
		);

		wp_set_script_module_translations( self::MODULE_ID, 'next-template-hierarchy-lens', NTMHL_DIR . 'languages' );
	}

	/**
	 * Registers the fields of templates and template parts. Hooked to
	 * `wp_entity_fields_api_init`. Both use the same script module: the
	 * editor only takes from it the fields registered for the entity.
	 *
	 * @return void
	 */
	public static function register_fields() {
		wp_register_entity_fields( self::ORIGIN, 'postType', 'wp_template', self::definitions(), self::MODULE_ID );
		wp_register_entity_fields( self::ORIGIN, 'postType', 'wp_template_part', self::part_definitions(), self::MODULE_ID );
	}

	/**
	 * Returns the serializable part of the fields of templates. Their
	 * `getValue`, `render` and `sort` are in the script module. All of them
	 * are computed from the `ntmhl` REST field, so none of them can be edited.
	 *
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			self::status_definition(),
			array(
				'id'                 => self::TREE_FIELD,
				'type'               => 'text',
				'label'              => __( 'Template hierarchy', 'next-template-hierarchy-lens' ),
				'filterBy'           => false,
				'enableSorting'      => true,
				'enableGlobalSearch' => false,
				// The title of the hierarchy view, not a column of other views.
				'enableHiding'       => false,
				'readOnly'           => true,
			),
			array(
				'id'                 => self::GROUP_FIELD,
				'type'               => 'text',
				'label'              => __( 'Group', 'next-template-hierarchy-lens' ),
				'filterBy'           => false,
				// Grouping sorts by the group field: it must stay sortable.
				'enableSorting'      => true,
				'enableGlobalSearch' => false,
				// Shown as the headings of the hierarchy view, not as a column.
				'enableHiding'       => false,
				'readOnly'           => true,
			),
			array(
				'id'                 => self::FALLBACK_FIELD,
				'type'               => 'text',
				'label'              => __( 'Fallback', 'next-template-hierarchy-lens' ),
				'description'        => __( 'The template WordPress uses instead when this one does not exist.', 'next-template-hierarchy-lens' ),
				'filterBy'           => false,
				'enableSorting'      => true,
				'enableGlobalSearch' => false,
				'enableHiding'       => true,
				'readOnly'           => true,
			),
		);
	}

	/**
	 * Returns the serializable part of the fields of template parts: the
	 * status only, as parts have no place in the hierarchy (SPEC F5).
	 *
	 * @return array[]
	 */
	public static function part_definitions() {
		return array( self::status_definition() );
	}

	/**
	 * Returns the status field (F1, F2), shared by templates and parts.
	 *
	 * @return array
	 */
	private static function status_definition() {
		return array(
			'id'            => self::STATUS_FIELD,
			'type'          => 'text',
			'label'         => __( 'Customization', 'next-template-hierarchy-lens' ),
			'elements'      => self::status_elements(),
			'filterBy'      => array(
				'operators' => array( 'isAny', 'isNone' ),
				'isPrimary' => true,
			),
			'enableSorting' => true,
			'enableHiding'  => true,
			'readOnly'      => true,
		);
	}

	/**
	 * Returns the options of the status field, in display order. The labels
	 * of `customized` and `user` are also the text of the badges.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	public static function status_elements() {
		$labels = array(
			NTMHL_Status_Resolver::THEME      => __( 'Unchanged (theme)', 'next-template-hierarchy-lens' ),
			NTMHL_Status_Resolver::PLUGIN     => __( 'Unchanged (plugin)', 'next-template-hierarchy-lens' ),
			NTMHL_Status_Resolver::CUSTOMIZED => __( 'Customized', 'next-template-hierarchy-lens' ),
			NTMHL_Status_Resolver::USER       => __( 'Created by user', 'next-template-hierarchy-lens' ),
		);

		$elements = array();
		foreach ( NTMHL_Status_Resolver::all() as $status ) {
			$elements[] = array(
				'value' => $status,
				'label' => $labels[ $status ],
			);
		}
		return $elements;
	}

	/**
	 * Loads the stylesheet of the fields in the Site Editor and on the
	 * template hierarchy screen, which shows the same badges and tree.
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public static function enqueue_style( $hook_suffix ) {
		if ( 'site-editor.php' !== $hook_suffix && ! NTMHL_Admin_Page::is_page( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			NTMHL_URL . 'assets/css/template-fields.css',
			array(),
			self::asset_version( 'assets/css/template-fields.css' )
		);
	}

	/**
	 * Returns the version of an asset: its modification time in debug mode,
	 * so browsers do not keep a stale copy while developing.
	 *
	 * @param string $path Path relative to the plugin directory.
	 * @return string
	 */
	public static function asset_version( $path ) {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG && file_exists( NTMHL_DIR . $path ) ) {
			return (string) filemtime( NTMHL_DIR . $path );
		}
		return NTMHL_VERSION;
	}
}
