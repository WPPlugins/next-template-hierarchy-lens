<?php
/**
 * The `ntmhl` REST field of templates and template parts (SPEC 7.2).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the status and tree node of each template to the templates REST API,
 * and the status of each template part to the template parts REST API.
 */
final class NTMHL_REST {

	/**
	 * Name of the REST field.
	 */
	const FIELD = 'ntmhl';

	/**
	 * The builder of the current request, created on first use.
	 *
	 * @var NTMHL_Hierarchy_Builder|null
	 */
	private static $builder = null;

	/**
	 * Registers the REST field. Hooked to `rest_api_init`.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_field(
			'wp_template',
			self::FIELD,
			array(
				'get_callback' => array( __CLASS__, 'get_field' ),
				'schema'       => self::schema(),
			)
		);

		register_rest_field(
			'wp_template_part',
			self::FIELD,
			array(
				'get_callback' => array( __CLASS__, 'get_part_field' ),
				'schema'       => self::part_schema(),
			)
		);
	}

	/**
	 * Properties of a template the field is computed from.
	 */
	const SOURCE_PROPERTIES = array( 'slug', 'source', 'origin', 'has_theme_file', 'is_custom' );

	/**
	 * Properties of a template part the field is computed from.
	 */
	const PART_SOURCE_PROPERTIES = array( 'slug', 'source', 'origin', 'has_theme_file' );

	/**
	 * Computes the field for a template.
	 *
	 * It reads the template from the prepared response. When a request
	 * limited with `_fields` left out some of the properties it needs, it
	 * loads the template by its `id` instead.
	 *
	 * @param array $data Prepared response data of the template.
	 * @return array|null The field, or null when the template cannot be read.
	 */
	public static function get_field( $data ) {
		$data = self::source_properties( $data, 'wp_template', self::SOURCE_PROPERTIES );
		if ( null === $data ) {
			return null;
		}

		return array( 'status' => NTMHL_Status_Resolver::filtered( $data, 'wp_template' ) ) + self::builder()->build( $data );
	}

	/**
	 * Computes the field for a template part: its status only, as parts have
	 * no place in the template hierarchy (SPEC F5).
	 *
	 * @param array $data Prepared response data of the template part.
	 * @return array|null The field, or null when the part cannot be read.
	 */
	public static function get_part_field( $data ) {
		$data = self::source_properties( $data, 'wp_template_part', self::PART_SOURCE_PROPERTIES );
		if ( null === $data ) {
			return null;
		}

		return array( 'status' => NTMHL_Status_Resolver::filtered( $data, 'wp_template_part' ) );
	}

	/**
	 * Returns the properties a field is computed from.
	 *
	 * @param mixed    $data       Prepared response data of the template.
	 * @param string   $post_type  `wp_template` or `wp_template_part`.
	 * @param string[] $properties Properties the field needs.
	 * @return array|null The properties, or null when they cannot be read.
	 */
	private static function source_properties( $data, $post_type, array $properties ) {
		if ( ! is_array( $data ) ) {
			return null;
		}

		$missing = array_diff( $properties, array_keys( $data ) );
		if ( empty( $missing ) && '' !== (string) $data['slug'] ) {
			return $data;
		}

		if ( empty( $data['id'] ) || ! is_string( $data['id'] ) ) {
			return null;
		}

		$template = get_block_template( $data['id'], $post_type );
		if ( ! $template ) {
			return null;
		}

		$loaded = array( 'id' => $template->id );
		foreach ( $properties as $property ) {
			$loaded[ $property ] = $template->$property;
		}
		return $loaded;
	}

	/**
	 * Forgets the builder, so the next field reads the site again. Used when
	 * the templates change during a request, and by tests.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$builder = null;
	}

	/**
	 * Returns the builder of the current request.
	 *
	 * @return NTMHL_Hierarchy_Builder
	 */
	private static function builder() {
		if ( null === self::$builder ) {
			self::$builder = new NTMHL_Hierarchy_Builder( NTMHL_Site_Context::from_wordpress() );
		}
		return self::$builder;
	}

	/**
	 * Returns the JSON schema of the status, shared by both fields.
	 *
	 * @return array
	 */
	private static function status_schema() {
		return array(
			'type' => 'string',
			'enum' => NTMHL_Status_Resolver::all(),
		);
	}

	/**
	 * Returns the JSON schema of the field of template parts.
	 *
	 * @return array
	 */
	public static function part_schema() {
		return array(
			'description' => __( 'Customization status, added by NExT Template Hierarchy Lens.', 'next-template-hierarchy-lens' ),
			'type'        => array( 'object', 'null' ),
			'context'     => array( 'view', 'edit' ),
			'readonly'    => true,
			'properties'  => array(
				'status' => self::status_schema(),
			),
		);
	}

	/**
	 * Returns the JSON schema of the field of templates.
	 *
	 * @return array
	 */
	public static function schema() {
		$slug_and_existence = array(
			'type'       => 'object',
			'properties' => array(
				'slug'   => array( 'type' => 'string' ),
				'exists' => array( 'type' => 'boolean' ),
			),
		);

		return array(
			'description' => __( 'Customization status and position in the template hierarchy, added by NExT Template Hierarchy Lens.', 'next-template-hierarchy-lens' ),
			'type'        => array( 'object', 'null' ),
			'context'     => array( 'view', 'edit' ),
			'readonly'    => true,
			'properties'  => array(
				'status'             => self::status_schema(),
				'group'              => array(
					'type'       => 'object',
					'properties' => array(
						'key'   => array( 'type' => 'string' ),
						'label' => array( 'type' => 'string' ),
						'order' => array( 'type' => 'integer' ),
						'sort'  => array( 'type' => 'string' ),
					),
				),
				'parent'             => array( 'type' => array( 'string', 'null' ) ),
				'ancestors'          => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'slug'   => array( 'type' => 'string' ),
							'title'  => array( 'type' => 'string' ),
							'exists' => array( 'type' => 'boolean' ),
						),
					),
				),
				'depth'              => array( 'type' => 'integer' ),
				'sort_key'           => array( 'type' => 'string' ),
				'related_post_types' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'name'  => array( 'type' => 'string' ),
							'label' => array( 'type' => 'string' ),
						),
					),
				),
				'fallback'           => array(
					'type'       => 'object',
					'properties' => array(
						'chain' => array(
							'type'  => 'array',
							'items' => $slug_and_existence,
						),
						'next'  => array( 'type' => array( 'string', 'null' ) ),
					),
				),
			),
		);
	}
}
