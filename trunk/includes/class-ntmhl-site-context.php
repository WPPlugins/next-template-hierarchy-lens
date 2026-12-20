<?php
/**
 * The facts about the site the hierarchy is built from.
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Holds the post types, taxonomies and templates of the site.
 *
 * The hierarchy builder reads the site only through this object, so tests
 * can describe a site with plain arrays instead of registering post types.
 * {@see NTMHL_Site_Context::from_wordpress()} builds it from WordPress.
 */
final class NTMHL_Site_Context {

	/**
	 * Viewable post types (attachment excluded), keyed by name.
	 *
	 * @var array<string, array{label: string, has_archive: bool}>
	 */
	private $post_types;

	/**
	 * Viewable taxonomies, keyed by name.
	 *
	 * @var array<string, array{label: string, object_types: string[]}>
	 */
	private $taxonomies;

	/**
	 * Existing `wp_template` templates, keyed by slug.
	 *
	 * @var array<string, array{title: string, id: string, is_custom: bool, source: string, origin: string, has_theme_file: bool}>
	 */
	private $templates;

	/**
	 * Titles of the default template types of WordPress, keyed by slug.
	 *
	 * @var array<string, string>
	 */
	private $default_titles;

	/**
	 * Returns the fallback chain of a slug, like get_template_hierarchy().
	 *
	 * @var callable
	 */
	private $hierarchy;

	/**
	 * Constructor.
	 *
	 * @param array    $post_types     Viewable post types, `name => [ 'label' => string, 'has_archive' => bool ]`,
	 *                                 optionally with `singular_label`.
	 * @param array    $taxonomies     Viewable taxonomies, `name => [ 'label' => string, 'object_types' => string[] ]`.
	 * @param array    $templates      Existing templates, `slug => title` or `slug => [ 'title', 'id', 'is_custom',
	 *                                 'source', 'origin', 'has_theme_file' ]`.
	 * @param callable $hierarchy      `function ( string $slug, bool $is_custom ): string[]`.
	 * @param array    $default_titles Titles of the default template types, `slug => title`.
	 */
	public function __construct( array $post_types, array $taxonomies, array $templates, callable $hierarchy, array $default_titles = array() ) {
		$this->post_types     = $post_types;
		$this->taxonomies     = $taxonomies;
		$this->hierarchy      = $hierarchy;
		$this->default_titles = array_map( 'strval', $default_titles );

		$this->templates = array();
		foreach ( $templates as $slug => $template ) {
			$this->templates[ (string) $slug ] = self::template_record( $template );
		}
	}

	/**
	 * Normalizes the description of an existing template.
	 *
	 * @param string|array $template A title, or the properties of the template.
	 * @return array{title: string, id: string, is_custom: bool, source: string, origin: string, has_theme_file: bool}
	 */
	private static function template_record( $template ) {
		if ( ! is_array( $template ) ) {
			$template = array( 'title' => $template );
		}

		return array(
			'title'          => isset( $template['title'] ) ? (string) $template['title'] : '',
			'id'             => isset( $template['id'] ) ? (string) $template['id'] : '',
			'is_custom'      => ! empty( $template['is_custom'] ),
			'source'         => isset( $template['source'] ) ? (string) $template['source'] : 'theme',
			'origin'         => isset( $template['origin'] ) ? (string) $template['origin'] : '',
			'has_theme_file' => ! empty( $template['has_theme_file'] ),
		);
	}

	/**
	 * Builds the context of the current site.
	 *
	 * @return self
	 */
	public static function from_wordpress() {
		$post_types = array();
		foreach ( get_post_types( array(), 'objects' ) as $name => $post_type ) {
			if ( 'attachment' === $name || ! is_post_type_viewable( $post_type ) ) {
				continue;
			}
			$post_types[ $name ] = array(
				'label'          => (string) $post_type->labels->name,
				'singular_label' => (string) $post_type->labels->singular_name,
				'has_archive'    => 'post' === $name || ! empty( $post_type->has_archive ),
			);
		}

		$taxonomies = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $name => $taxonomy ) {
			if ( ! is_taxonomy_viewable( $taxonomy ) ) {
				continue;
			}
			$taxonomies[ $name ] = array(
				'label'        => (string) $taxonomy->labels->name,
				'object_types' => array_values( (array) $taxonomy->object_type ),
			);
		}

		$templates = array();
		foreach ( get_block_templates( array(), 'wp_template' ) as $template ) {
			$templates[ $template->slug ] = array(
				'title'          => (string) $template->title,
				'id'             => (string) $template->id,
				'is_custom'      => ! empty( $template->is_custom ),
				'source'         => (string) $template->source,
				'origin'         => (string) $template->origin,
				'has_theme_file' => ! empty( $template->has_theme_file ),
			);
		}

		$default_titles = array();
		foreach ( get_default_block_template_types() as $slug => $type ) {
			if ( isset( $type['title'] ) ) {
				$default_titles[ $slug ] = (string) $type['title'];
			}
		}

		return new self(
			$post_types,
			$taxonomies,
			$templates,
			static function ( $slug, $is_custom ) {
				return get_template_hierarchy( $slug, $is_custom );
			},
			$default_titles
		);
	}

	/**
	 * Returns the viewable post types.
	 *
	 * @return array<string, array{label: string, has_archive: bool}>
	 */
	public function post_types() {
		return $this->post_types;
	}

	/**
	 * Returns a viewable post type, or null.
	 *
	 * @param string $name Post type name.
	 * @return array{label: string, has_archive: bool, singular_label?: string}|null
	 */
	public function post_type( $name ) {
		return isset( $this->post_types[ $name ] ) ? $this->post_types[ $name ] : null;
	}

	/**
	 * Returns the viewable taxonomies.
	 *
	 * @return array<string, array{label: string, object_types: string[]}>
	 */
	public function taxonomies() {
		return $this->taxonomies;
	}

	/**
	 * Returns a viewable taxonomy, or null.
	 *
	 * @param string $name Taxonomy name.
	 * @return array{label: string, object_types: string[]}|null
	 */
	public function taxonomy( $name ) {
		return isset( $this->taxonomies[ $name ] ) ? $this->taxonomies[ $name ] : null;
	}

	/**
	 * Whether a template with this slug exists.
	 *
	 * @param string $slug Template slug.
	 * @return bool
	 */
	public function template_exists( $slug ) {
		return isset( $this->templates[ $slug ] );
	}

	/**
	 * Returns the title of an existing template, or an empty string.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	public function template_title( $slug ) {
		return isset( $this->templates[ $slug ] ) ? $this->templates[ $slug ]['title'] : '';
	}

	/**
	 * Returns the existing templates, keyed by slug.
	 *
	 * @return array<string, array{title: string, id: string, is_custom: bool, source: string, origin: string, has_theme_file: bool}>
	 */
	public function templates() {
		return $this->templates;
	}

	/**
	 * Returns an existing template, or null.
	 *
	 * @param string $slug Template slug.
	 * @return array{title: string, id: string, is_custom: bool, source: string, origin: string, has_theme_file: bool}|null
	 */
	public function template( $slug ) {
		return isset( $this->templates[ $slug ] ) ? $this->templates[ $slug ] : null;
	}

	/**
	 * Returns the title WordPress gives a default template type, or an
	 * empty string.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	public function default_title( $slug ) {
		return isset( $this->default_titles[ $slug ] ) ? $this->default_titles[ $slug ] : '';
	}

	/**
	 * Returns the fallback chain of a slug, the slug itself first when the
	 * hierarchy includes it.
	 *
	 * @param string $slug      Template slug.
	 * @param bool   $is_custom Whether the template is a custom template.
	 * @return string[]
	 */
	public function hierarchy( $slug, $is_custom ) {
		return array_values( (array) call_user_func( $this->hierarchy, $slug, $is_custom ) );
	}
}
