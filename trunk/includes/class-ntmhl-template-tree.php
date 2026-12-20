<?php
/**
 * The whole template tree of the template hierarchy screen (SPEC F6).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists every template of the template hierarchy screen as rows of a tree:
 * the existing templates, and the templates that do not exist yet (SPEC
 * 5.6), either in the logical tree (SPEC chapter 5) or in fallback order
 * (SPEC 5.5).
 *
 * It reads the site only through {@see NTMHL_Site_Context} and places the
 * templates with {@see NTMHL_Hierarchy_Builder}, so it can be tested without
 * WordPress.
 */
final class NTMHL_Template_Tree {

	/**
	 * The logical tree, grouped by post type.
	 */
	const MODE_LOGICAL = 'logical';

	/**
	 * The tree of the fallback order, from `index`.
	 */
	const MODE_FALLBACK = 'fallback';

	/**
	 * The default template types of WordPress, in the order of
	 * get_default_block_template_types(): the candidates of every site, and
	 * the order of siblings in the fallback tree (SPEC 5.5, 5.6).
	 */
	const DEFAULT_TYPES = array( 'index', 'home', 'front-page', 'singular', 'single', 'page', 'archive', 'author', 'category', 'taxonomy', 'date', 'tag', 'attachment', 'search', 'privacy-policy', '404' );

	/**
	 * Taxonomies without a `taxonomy-{tax}` candidate: categories and tags
	 * have their own templates, and post formats are not offered by the
	 * Site Editor either.
	 */
	const EXCLUDED_TAXONOMIES = array( 'category', 'post_tag', 'post_format' );

	/**
	 * Bounds the walk up the fallback chain.
	 */
	const MAX_DEPTH = 10;

	/**
	 * The site.
	 *
	 * @var NTMHL_Site_Context
	 */
	private $context;

	/**
	 * Places templates in the logical tree.
	 *
	 * @var NTMHL_Hierarchy_Builder
	 */
	private $builder;

	/**
	 * Constructor.
	 *
	 * @param NTMHL_Site_Context           $context The site.
	 * @param NTMHL_Hierarchy_Builder|null $builder Builder on the same site, created when omitted.
	 */
	public function __construct( NTMHL_Site_Context $context, $builder = null ) {
		$this->context = $context;
		$this->builder = $builder instanceof NTMHL_Hierarchy_Builder ? $builder : new NTMHL_Hierarchy_Builder( $context );
	}

	/**
	 * Returns the templates shown even when they do not exist (SPEC 5.6).
	 *
	 * @return string[] Slugs.
	 */
	public function candidates() {
		$slugs = self::DEFAULT_TYPES;

		foreach ( $this->context->post_types() as $name => $post_type ) {
			if ( 'post' === $name || 'page' === $name ) {
				continue;
			}
			if ( ! empty( $post_type['has_archive'] ) ) {
				$slugs[] = 'archive-' . $name;
			}
			$slugs[] = 'single-' . $name;
		}

		foreach ( array_keys( $this->context->taxonomies() ) as $name ) {
			if ( ! in_array( $name, self::EXCLUDED_TAXONOMIES, true ) ) {
				$slugs[] = 'taxonomy-' . $name;
			}
		}

		/**
		 * Filters the templates the template hierarchy screen shows even
		 * when they do not exist.
		 *
		 * @since 0.3.0
		 *
		 * @param string[] $slugs Template slugs: the default template types,
		 *                        and the templates of each post type and taxonomy.
		 */
		$filtered = apply_filters( 'ntmhl_candidate_templates', $slugs );
		if ( ! is_array( $filtered ) ) {
			return $slugs;
		}

		// Not array keys: PHP would turn the slug `404` into an integer.
		$candidates = array();
		foreach ( $filtered as $slug ) {
			if ( is_string( $slug ) && '' !== $slug && ! in_array( $slug, $candidates, true ) ) {
				$candidates[] = $slug;
			}
		}
		return $candidates;
	}

	/**
	 * Returns the logical tree, grouped (SPEC chapter 5, F6).
	 *
	 * @param bool $include_missing Whether to show the templates that do not
	 *                              exist. Without them, each template sits
	 *                              under its nearest existing ancestor.
	 * @return array<int, array{group: array, rows: array[]}> Groups in display order.
	 */
	public function logical( $include_missing = true ) {
		$nodes = $this->initial_nodes( $include_missing );
		$built = array();
		$queue = array_keys( $nodes );

		while ( array() !== $queue ) {
			$slug = (string) array_shift( $queue );
			if ( isset( $built[ $slug ] ) ) {
				continue;
			}

			$built[ $slug ] = $this->builder->build(
				array(
					'slug'      => $slug,
					'is_custom' => $nodes[ $slug ],
				)
			);

			if ( $include_missing ) {
				foreach ( $built[ $slug ]['ancestors'] as $ancestor ) {
					if ( ! isset( $nodes[ $ancestor['slug'] ] ) ) {
						$nodes[ $ancestor['slug'] ] = false;
						$queue[]                    = $ancestor['slug'];
					}
				}
			}
		}

		$rows = array();
		foreach ( $built as $slug => $node ) {
			$ancestors = $node['ancestors'];
			if ( ! $include_missing ) {
				$ancestors = array_values(
					array_filter(
						$ancestors,
						static function ( $ancestor ) {
							return $ancestor['exists'];
						}
					)
				);
			}
			$parent = array() === $ancestors ? null : $ancestors[ count( $ancestors ) - 1 ]['slug'];

			$rows[] = $this->row( (string) $slug, $nodes[ $slug ], count( $ancestors ), $parent ) + array(
				'group'              => $node['group'],
				'related_post_types' => $node['related_post_types'],
				'sort_key'           => $node['sort_key'],
			);
		}

		// Removing nodes from a depth-first order keeps it depth-first, so
		// the full sort key also orders the tree without missing templates.
		usort(
			$rows,
			static function ( $a, $b ) {
				$by_key = strcmp( $a['sort_key'], $b['sort_key'] );
				return 0 !== $by_key ? $by_key : strcmp( $a['slug'], $b['slug'] );
			}
		);

		$groups = array();
		foreach ( $rows as $row ) {
			$last = count( $groups ) - 1;
			if ( $last < 0 || $groups[ $last ]['group']['key'] !== $row['group']['key'] ) {
				$groups[] = array(
					'group' => $row['group'],
					'rows'  => array(),
				);
				++$last;
			}
			$groups[ $last ]['rows'][] = $row;
		}

		return $groups;
	}

	/**
	 * Returns the tree of the fallback order, from `index` (SPEC 5.5, F6).
	 *
	 * @param bool $include_missing Whether to show the templates that do not
	 *                              exist. Without them, the parent of each
	 *                              template is the template used instead of it.
	 * @return array[] Rows in display order.
	 */
	public function fallback( $include_missing = true ) {
		$nodes = $this->initial_nodes( $include_missing );
		$paths = array();
		$queue = array_keys( $nodes );

		while ( array() !== $queue ) {
			$slug = (string) array_shift( $queue );
			if ( isset( $paths[ $slug ] ) ) {
				continue;
			}

			$paths[ $slug ] = $this->fallback_path( $slug, $nodes[ $slug ] );

			if ( $include_missing ) {
				foreach ( $paths[ $slug ] as $ancestor ) {
					if ( ! isset( $nodes[ $ancestor ] ) ) {
						$nodes[ $ancestor ] = false;
						$queue[]            = $ancestor;
					}
				}
			}
		}

		$children = array();
		foreach ( $paths as $slug => $path ) {
			$parent = '';
			foreach ( $path as $ancestor ) {
				if ( isset( $nodes[ $ancestor ] ) ) {
					$parent = $ancestor;
					break;
				}
			}
			$children[ $parent ][] = (string) $slug;
		}

		$rows    = array();
		$visited = array();
		$this->walk_fallback( '', 0, $children, $nodes, $rows, $visited );

		// Templates out of reach of the roots (a cycle in the chains) are
		// listed at the root, so none is lost.
		foreach ( array_keys( $paths ) as $slug ) {
			$slug = (string) $slug;
			if ( ! isset( $visited[ $slug ] ) ) {
				$visited[ $slug ] = true;
				$rows[]           = $this->row( $slug, $nodes[ $slug ], 0, null );
				$this->walk_fallback( $slug, 1, $children, $nodes, $rows, $visited );
			}
		}

		return $rows;
	}

	/**
	 * Adds the rows of the children of a template, depth first.
	 *
	 * @param string $parent_slug Slug of the parent, '' for the roots.
	 * @param int    $depth       Depth of the children.
	 * @param array  $children    Children slugs, keyed by parent.
	 * @param array  $nodes       Whether each template is a custom template, keyed by slug.
	 * @param array  $rows        Rows, appended to.
	 * @param array  $visited     Slugs already listed.
	 * @return void
	 */
	private function walk_fallback( $parent_slug, $depth, array $children, array $nodes, array &$rows, array &$visited ) {
		if ( empty( $children[ $parent_slug ] ) || $depth > self::MAX_DEPTH ) {
			return;
		}

		$slugs = $children[ $parent_slug ];
		usort(
			$slugs,
			function ( $a, $b ) {
				return strcmp( $this->fallback_order( $a ), $this->fallback_order( $b ) );
			}
		);

		foreach ( $slugs as $slug ) {
			if ( isset( $visited[ $slug ] ) ) {
				continue;
			}
			$visited[ $slug ] = true;

			$rows[] = $this->row( $slug, $nodes[ $slug ], $depth, '' === $parent_slug ? null : $parent_slug );
			$this->walk_fallback( $slug, $depth + 1, $children, $nodes, $rows, $visited );
		}
	}

	/**
	 * Returns the ancestors of a template in the fallback order, nearest
	 * first: its parent, the parent of its parent, and so on to `index`.
	 *
	 * @param string $slug      Template slug.
	 * @param bool   $is_custom Whether it is a custom template.
	 * @return string[]
	 */
	private function fallback_path( $slug, $is_custom ) {
		$path    = array();
		$seen    = array( $slug => true );
		$current = $slug;
		$custom  = $is_custom;

		for ( $i = 0; $i < self::MAX_DEPTH; $i++ ) {
			$parent = $this->fallback_parent( $current, $custom );
			if ( null === $parent || isset( $seen[ $parent ] ) ) {
				break;
			}

			$path[]          = $parent;
			$seen[ $parent ] = true;
			$current         = $parent;
			$custom          = false;
		}

		return $path;
	}

	/**
	 * Returns the parent of a template in the fallback order: the template
	 * after it in its chain, or the first of the chain when the chain does
	 * not hold it (custom templates).
	 *
	 * @param string $slug      Template slug.
	 * @param bool   $is_custom Whether it is a custom template.
	 * @return string|null
	 */
	private function fallback_parent( $slug, $is_custom ) {
		$chain = array_map( 'strval', $this->context->hierarchy( $slug, $is_custom ) );
		$index = array_search( $slug, $chain, true );

		if ( false === $index ) {
			$next = isset( $chain[0] ) ? $chain[0] : null;
		} else {
			$next = isset( $chain[ $index + 1 ] ) ? $chain[ $index + 1 ] : null;
		}

		return null === $next || '' === $next || $slug === $next ? null : $next;
	}

	/**
	 * Returns the sort key of a template among its siblings in the fallback
	 * tree: the default types in their order, then the others by slug.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	private function fallback_order( $slug ) {
		$position = array_search( $slug, self::DEFAULT_TYPES, true );
		return false === $position ? '1:' . $slug : sprintf( '0:%03d', $position );
	}

	/**
	 * Returns the templates the tree starts from: the existing ones, and the
	 * candidates when the missing templates are shown.
	 *
	 * @param bool $include_missing Whether to add the candidates.
	 * @return array<string, bool> Whether each template is a custom template, keyed by slug.
	 */
	private function initial_nodes( $include_missing ) {
		$nodes = array();
		foreach ( $this->context->templates() as $slug => $template ) {
			$nodes[ (string) $slug ] = $template['is_custom'];
		}

		if ( $include_missing ) {
			foreach ( $this->candidates() as $slug ) {
				if ( ! isset( $nodes[ $slug ] ) ) {
					$nodes[ $slug ] = false;
				}
			}
		}

		return $nodes;
	}

	/**
	 * Builds the part of a row shared by both trees.
	 *
	 * @param string      $slug        Template slug.
	 * @param bool        $is_custom   Whether it is a custom template.
	 * @param int         $depth       Depth in the tree.
	 * @param string|null $parent_slug Slug of the parent in the tree.
	 * @return array{slug: string, title: string, exists: bool, is_custom: bool, id: string|null, status: string|null, depth: int, parent: string|null, fallback: array}
	 */
	private function row( $slug, $is_custom, $depth, $parent_slug ) {
		$template = $this->context->template( $slug );

		if ( null === $template ) {
			$title  = $this->missing_title( $slug );
			$id     = null;
			$status = null;
		} else {
			$title  = '' !== $template['title'] ? $template['title'] : $slug;
			$id     = '' !== $template['id'] ? $template['id'] : null;
			$status = NTMHL_Status_Resolver::filtered( array( 'slug' => $slug ) + $template, 'wp_template' );
		}

		return array(
			'slug'      => $slug,
			'title'     => $title,
			'exists'    => null !== $template,
			'is_custom' => $is_custom,
			'id'        => $id,
			'status'    => $status,
			'depth'     => $depth,
			'parent'    => $parent_slug,
			'fallback'  => $this->builder->fallback( $slug, $is_custom ),
		);
	}

	/**
	 * Returns the title of a template that does not exist: the title
	 * WordPress gives its type, or one made from its post type or taxonomy.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	private function missing_title( $slug ) {
		$title = $this->context->default_title( $slug );
		if ( '' !== $title ) {
			return $title;
		}

		if ( 0 === strpos( $slug, 'archive-' ) ) {
			$post_type = $this->context->post_type( substr( $slug, 8 ) );
			if ( null !== $post_type ) {
				/* translators: %s: Post type label, e.g. "News". */
				return sprintf( __( 'Archive: %s', 'next-template-hierarchy-lens' ), $post_type['label'] );
			}
		}

		if ( 0 === strpos( $slug, 'single-' ) ) {
			$post_type = $this->context->post_type( substr( $slug, 7 ) );
			if ( null !== $post_type ) {
				// As core names the template once created.
				$label = isset( $post_type['singular_label'] ) && '' !== $post_type['singular_label'] ? $post_type['singular_label'] : $post_type['label'];
				/* translators: %s: Singular post type label, e.g. "News item". */
				return sprintf( __( 'Single item: %s', 'next-template-hierarchy-lens' ), $label );
			}
		}

		if ( 0 === strpos( $slug, 'taxonomy-' ) ) {
			$taxonomy = $this->context->taxonomy( substr( $slug, 9 ) );
			if ( null !== $taxonomy ) {
				return $taxonomy['label'];
			}
		}

		return $slug;
	}
}
