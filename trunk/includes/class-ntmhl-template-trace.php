<?php
/**
 * Record of the templates used to display a public page (SPEC F7, 7.8).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records, while WordPress displays a page, the templates it looked for, the
 * template it used, and the template parts and patterns it rendered. Then
 * arranges the record for the admin bar (SPEC F7-2, F7-3).
 *
 * The `record_*()` methods are the callbacks of the hooks of SPEC 7.8 and
 * return what they are given. The class calls no WordPress function, so the
 * record and its arrangement can be tested without WordPress.
 */
final class NTMHL_Template_Trace {

	/**
	 * The `$type` of every call to get_query_template() in WordPress 7.2:
	 * the `{$type}_template` filters to record.
	 */
	const QUERY_TYPES = array( 'embed', '404', 'search', 'frontpage', 'home', 'privacypolicy', 'archive', 'taxonomy', 'attachment', 'single', 'page', 'singular', 'category', 'tag', 'author', 'date', 'index' );

	/**
	 * A template displayed with the block template canvas.
	 */
	const BLOCK = 'block';

	/**
	 * A template displayed with a PHP file.
	 */
	const PHP = 'php';

	/**
	 * A template part loaded from the database (edited or created by a user).
	 */
	const PART_DATABASE = 'database';

	/**
	 * A template part loaded from a file of the theme.
	 */
	const PART_THEME = 'theme';

	/**
	 * A template part found neither in the database nor in the theme.
	 */
	const PART_MISSING = 'missing';

	/**
	 * Path of `wp-includes/template-canvas.php`, normalized.
	 *
	 * @var string
	 */
	private $canvas;

	/**
	 * Path of `wp-content`, normalized, with a trailing slash.
	 *
	 * @var string
	 */
	private $content_dir;

	/**
	 * Calls of get_query_template(), in order: `type`, `candidates` (file
	 * names, as passed to the filter) and `result` (the path found, or '').
	 *
	 * @var array[]
	 */
	private $queries = array();

	/**
	 * Path of the template WordPress includes, from `template_include`;
	 * null until the filter runs.
	 *
	 * @var string|null
	 */
	private $template = null;

	/**
	 * Template parts, by id, in the order they were loaded.
	 *
	 * @var array[]
	 */
	private $parts = array();

	/**
	 * Slugs of the patterns, as keys, in the order they were rendered.
	 *
	 * @var true[]
	 */
	private $patterns = array();

	/**
	 * Creates an empty record.
	 *
	 * @param string $canvas      Path of `wp-includes/template-canvas.php`.
	 * @param string $content_dir Path of `wp-content`: PHP templates are shown
	 *                            relative to it, never as absolute paths.
	 */
	public function __construct( $canvas, $content_dir ) {
		$this->canvas      = self::normalize( $canvas );
		$this->content_dir = rtrim( self::normalize( $content_dir ), '/' ) . '/';
	}

	/**
	 * Records a call of get_query_template(). Callback of the
	 * `{$type}_template` filters, run last.
	 *
	 * Calls after `template_include` are not part of the template loader and
	 * are ignored.
	 *
	 * @param string   $template  Path found, or ''.
	 * @param string   $type      Template type, e.g. `single` or `frontpage`.
	 * @param string[] $templates Candidates, most specific first, e.g.
	 *                            `single-post-hello.php`.
	 * @return string The path, unchanged.
	 */
	public function record_query( $template, $type = '', $templates = array() ) {
		if ( null === $this->template ) {
			$this->queries[] = array(
				'type'       => (string) $type,
				'candidates' => array_values( array_filter( (array) $templates, 'is_string' ) ),
				'result'     => is_string( $template ) ? $template : '',
			);
		}

		return $template;
	}

	/**
	 * Records the template WordPress includes. Callback of
	 * `template_include`, run last.
	 *
	 * @param string $template Path of the template.
	 * @return string The path, unchanged.
	 */
	public function record_include( $template ) {
		if ( null === $this->template ) {
			$this->template = is_string( $template ) ? $template : '';
		}

		return $template;
	}

	/**
	 * Records a template part loaded from the database. Callback of
	 * `render_block_core_template_part_post`.
	 *
	 * @param string $id         Template part id, `{theme}//{slug}`.
	 * @param array  $attributes Attributes of the block.
	 */
	public function record_part_post( $id, $attributes = array() ) {
		$this->add_part( self::PART_DATABASE, $id, $attributes );
	}

	/**
	 * Records a template part loaded from a file of the theme. Callback of
	 * `render_block_core_template_part_file`.
	 *
	 * @param string $id         Template part id, `{theme}//{slug}`.
	 * @param array  $attributes Attributes of the block.
	 */
	public function record_part_file( $id, $attributes = array() ) {
		$this->add_part( self::PART_THEME, $id, $attributes );
	}

	/**
	 * Records a template part that was not found. Callback of
	 * `render_block_core_template_part_none`.
	 *
	 * @param string $id         Template part id, `{theme}//{slug}`.
	 * @param array  $attributes Attributes of the block.
	 */
	public function record_part_none( $id, $attributes = array() ) {
		$this->add_part( self::PART_MISSING, $id, $attributes );
	}

	/**
	 * Records the pattern of a `core/pattern` block. Callback of
	 * `render_block_data`.
	 *
	 * @param array $parsed_block The block being rendered.
	 * @return array The block, unchanged.
	 */
	public function record_block( $parsed_block ) {
		if (
			is_array( $parsed_block )
			&& isset( $parsed_block['blockName'], $parsed_block['attrs']['slug'] )
			&& 'core/pattern' === $parsed_block['blockName']
			&& is_string( $parsed_block['attrs']['slug'] )
			&& '' !== $parsed_block['attrs']['slug']
		) {
			$this->patterns[ $parsed_block['attrs']['slug'] ] = true;
		}

		return $parsed_block;
	}

	/**
	 * Returns the template the page was displayed with (SPEC F7-2, F7-3-1),
	 * or null when the template loader did not run.
	 *
	 * @param string $block_template_id Id of the block template WordPress
	 *                                  resolved (`$_wp_current_template_id`),
	 *                                  `{theme}//{slug}`, or ''.
	 * @return array|null {
	 *     @type string $kind     `block` or `php`.
	 *     @type string $id       Block template id; '' for PHP templates.
	 *     @type string $slug     Slug of the template, e.g. `single`; '' when
	 *                            unknown.
	 *     @type string $path     PHP templates: path relative to `wp-content`,
	 *                            e.g. `themes/unitone/single.php`; '' for
	 *                            block templates.
	 *     @type bool   $replaced Whether `template_include` replaced the
	 *                            template found by the template hierarchy.
	 * }
	 */
	public function template( $block_template_id = '' ) {
		if ( null === $this->template || '' === $this->template ) {
			return null;
		}

		$include  = self::normalize( $this->template );
		$found    = $this->found();
		$result   = null === $found ? '' : self::normalize( $this->queries[ $found ]['result'] );
		$replaced = $result !== $include;

		if ( $include === $this->canvas ) {
			$id = (string) $block_template_id;

			return array(
				'kind'     => self::BLOCK,
				'id'       => $id,
				'slug'     => self::slug_of_id( $id ),
				'path'     => '',
				'replaced' => $replaced,
			);
		}

		return array(
			'kind'     => self::PHP,
			'id'       => '',
			'slug'     => $replaced ? '' : $this->php_slug( $include, $found ),
			'path'     => self::relative_path( $include, array( $this->content_dir ) ),
			'replaced' => $replaced,
		);
	}

	/**
	 * Returns the candidates WordPress looked for, across the template types
	 * it tried, without the `.php` suffix: the templates whose existence the
	 * caller checks for {@see self::chain()}.
	 *
	 * @return string[]
	 */
	public function candidates() {
		$slugs = array();
		foreach ( $this->loader_queries() as $query ) {
			foreach ( $query['candidates'] as $candidate ) {
				$slugs[] = self::strip_suffix( $candidate );
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Returns the order WordPress looked for templates in (SPEC F7-3-2): the
	 * candidates of the template types it tried, most specific first, each
	 * once, up to the template it used.
	 *
	 * @param string   $block_template_id Id of the block template WordPress
	 *                                    resolved, or ''.
	 * @param string[] $existing          Slugs of the templates that exist.
	 * @return array[] Items with `slug`, `exists` and `used`.
	 */
	public function chain( $block_template_id = '', array $existing = array() ) {
		$template = $this->template( $block_template_id );
		$used     = null === $template || $template['replaced'] ? '' : $template['slug'];
		$found    = $this->found();
		$existing = array_flip( $existing );
		$chain    = array();
		$seen     = array();

		foreach ( $this->loader_queries() as $index => $query ) {
			foreach ( $query['candidates'] as $candidate ) {
				$slug    = self::strip_suffix( $candidate );
				$is_used = '' !== $used && $index === $found && $slug === $used;

				if ( isset( $seen[ $slug ] ) ) {
					if ( ! $is_used ) {
						continue;
					}
					// Used, but listed by an earlier type: end the chain there.
					$chain = array_slice( $chain, 0, $seen[ $slug ] );
				}

				$seen[ $slug ] = count( $chain );
				$chain[]       = array(
					'slug'   => $slug,
					'exists' => $is_used || isset( $existing[ $slug ] ),
					'used'   => $is_used,
				);

				if ( $is_used ) {
					return $chain;
				}
			}
		}

		return $chain;
	}

	/**
	 * Returns the template parts loaded to display the page, nested ones
	 * included, each once, in the order they were loaded (SPEC F7-3-3).
	 *
	 * @return array[] Parts with `id`, `slug`, `theme`, `source` (one of the
	 *                 `PART_*` constants) and `area` (from the attributes of
	 *                 the block, '' if not set).
	 */
	public function parts() {
		return array_values( $this->parts );
	}

	/**
	 * Returns the slugs of the patterns rendered with `core/pattern` blocks,
	 * each once, in the order they were rendered (SPEC F7-3-4).
	 *
	 * @return string[]
	 */
	public function patterns() {
		return array_map( 'strval', array_keys( $this->patterns ) );
	}

	/**
	 * Returns a path relative to the first base directory that contains it,
	 * or its file name: never an absolute path of the server.
	 *
	 * @param string   $path  Path of a file.
	 * @param string[] $bases Directories, e.g. the child theme then the parent
	 *                        theme.
	 * @return string
	 */
	public static function relative_path( $path, array $bases ) {
		$path = self::normalize( $path );

		foreach ( $bases as $base ) {
			$base = rtrim( self::normalize( $base ), '/' ) . '/';
			if ( '/' !== $base && 0 === strpos( $path, $base ) ) {
				return substr( $path, strlen( $base ) );
			}
		}

		return basename( $path );
	}

	/**
	 * Removes the `.php` or `.html` suffix of a template file name, as
	 * _strip_template_file_suffix() does.
	 *
	 * @param string $file File name, e.g. `single-post.php`.
	 * @return string
	 */
	public static function strip_suffix( $file ) {
		return (string) preg_replace( '/\.(php|html)$/', '', $file );
	}

	/**
	 * Adds a template part, once per id.
	 *
	 * @param string $source     One of the `PART_*` constants.
	 * @param string $id         Template part id, `{theme}//{slug}`.
	 * @param array  $attributes Attributes of the block.
	 */
	private function add_part( $source, $id, $attributes ) {
		if ( ! is_string( $id ) || '' === $id || isset( $this->parts[ $id ] ) ) {
			return;
		}

		$theme = '';
		$slug  = $id;
		if ( false !== strpos( $id, '//' ) ) {
			list( $theme, $slug ) = explode( '//', $id, 2 );
		}

		$this->parts[ $id ] = array(
			'id'     => $id,
			'slug'   => $slug,
			'theme'  => $theme,
			'source' => $source,
			'area'   => is_array( $attributes ) && isset( $attributes['area'] ) && is_string( $attributes['area'] ) ? $attributes['area'] : '',
		);
	}

	/**
	 * Returns the calls of get_query_template() made by the template loader:
	 * those before `template_include`, up to the first that found a template.
	 *
	 * @return array[] Queries, by their index in the record.
	 */
	private function loader_queries() {
		$found = $this->found();

		return null === $found ? $this->queries : array_slice( $this->queries, 0, $found + 1, true );
	}

	/**
	 * Returns the index of the first query that found a template: the
	 * template loader stops there.
	 *
	 * @return int|null
	 */
	private function found() {
		foreach ( $this->queries as $index => $query ) {
			if ( '' !== $query['result'] ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Returns the slug of the candidate a PHP template was found for, e.g.
	 * `single` for `…/themes/unitone/single.php`.
	 *
	 * @param string   $path  Normalized path of the template.
	 * @param int|null $found Index of the query that found it.
	 * @return string The slug, or '' if no candidate matches.
	 */
	private function php_slug( $path, $found ) {
		if ( null === $found ) {
			return '';
		}

		foreach ( $this->queries[ $found ]['candidates'] as $candidate ) {
			$suffix = '/' . ltrim( self::normalize( $candidate ), '/' );
			if ( substr( $path, -strlen( $suffix ) ) === $suffix ) {
				return self::strip_suffix( $candidate );
			}
		}

		return '';
	}

	/**
	 * Returns the slug of a template id, `{theme}//{slug}`.
	 *
	 * @param string $id Template id.
	 * @return string
	 */
	private static function slug_of_id( $id ) {
		$position = strpos( $id, '//' );

		return false === $position ? $id : substr( $id, $position + 2 );
	}

	/**
	 * Normalizes the separators of a path, as wp_normalize_path() does for
	 * the cases that matter here.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function normalize( $path ) {
		$path = str_replace( '\\', '/', (string) $path );

		return (string) preg_replace( '|(?<=.)/+|', '/', $path );
	}
}
