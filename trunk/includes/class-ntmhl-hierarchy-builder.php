<?php
/**
 * The logical template tree (SPEC chapter 5).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Places templates in the logical tree and computes their fallback.
 *
 * The tree groups templates by the content they display (post type, then
 * archive, taxonomy and single screens). It follows the fallback chain of
 * get_template_hierarchy(), except that taxonomy templates move under the
 * archive of the post type their taxonomy belongs to, see SPEC 5.1.
 *
 * It reads the site only through {@see NTMHL_Site_Context}, so it can be
 * tested without WordPress.
 */
final class NTMHL_Hierarchy_Builder {

	const GROUP_SITE       = 'site';
	const GROUP_POST       = 'post';
	const GROUP_PAGE       = 'page';
	const GROUP_POST_TYPE  = 'pt:';
	const GROUP_SHARED_TAX = 'shared-tax';
	const GROUP_CUSTOM     = 'custom';
	const GROUP_OTHER      = 'other';

	/**
	 * The templates of the `site` group, in display order (SPEC 5.2).
	 */
	const SITE_SLUGS = array( 'index', 'front-page', 'archive', 'singular', 'taxonomy', 'search', '404', 'privacy-policy', 'attachment' );

	/**
	 * Separator of the segments of a sort key. It sorts before every
	 * character a slug can hold (`-`, `%`, digits, letters), so a template
	 * always sorts before the subtree of a sibling whose slug extends its own.
	 */
	const SORT_SEPARATOR = ' > ';

	/**
	 * Bounds the walk up the ancestors, in case a filter makes a cycle.
	 */
	const MAX_DEPTH = 8;

	/**
	 * The site.
	 *
	 * @var NTMHL_Site_Context
	 */
	private $context;

	/**
	 * Placements already computed, keyed by `slug|is_custom`.
	 *
	 * @var array<string, array>
	 */
	private $placements = array();

	/**
	 * Constructor.
	 *
	 * @param NTMHL_Site_Context $context The site.
	 */
	public function __construct( NTMHL_Site_Context $context ) {
		$this->context = $context;
	}

	/**
	 * Returns the node of a template, the shape of the `ntmhl` REST field
	 * without its `status` (SPEC 7.2).
	 *
	 * @param array $template Template properties: `slug`, `is_custom`.
	 * @return array {
	 *     @type array       $group              `key`, `label`, `order`, `sort`.
	 *     @type string|null $parent             Slug of the logical parent.
	 *     @type array[]     $ancestors          `slug`, `title`, `exists`, root first.
	 *     @type int         $depth              Number of ancestors.
	 *     @type string      $sort_key           Depth-first order within the tree.
	 *     @type array[]     $related_post_types `name`, `label`, for taxonomy templates.
	 *     @type array       $fallback           `chain` (`slug`, `exists`) and `next`.
	 * }
	 */
	public function build( array $template ) {
		$slug      = isset( $template['slug'] ) ? (string) $template['slug'] : '';
		$is_custom = ! empty( $template['is_custom'] );
		$placement = $this->place( $slug, $is_custom );
		$group     = $this->group( $placement['group'] );

		$ancestors = array();
		$segments  = array( $this->segment( $placement['weight'], $slug ) );
		$seen      = array( $slug => true );
		$parent    = $placement['parent'];
		$depth     = 0;

		while ( null !== $parent && ! isset( $seen[ $parent ] ) && $depth < self::MAX_DEPTH ) {
			++$depth;
			$seen[ $parent ]  = true;
			$parent_placement = $this->place( $parent, false );

			array_unshift(
				$ancestors,
				array(
					'slug'   => $parent,
					'title'  => $this->context->template_title( $parent ),
					'exists' => $this->context->template_exists( $parent ),
				)
			);
			array_unshift( $segments, $this->segment( $parent_placement['weight'], $parent ) );

			$parent = $parent_placement['parent'];
		}

		return array(
			'group'              => $group,
			'parent'             => $placement['parent'],
			'ancestors'          => $ancestors,
			'depth'              => count( $ancestors ),
			'sort_key'           => $group['sort'] . self::SORT_SEPARATOR . implode( self::SORT_SEPARATOR, $segments ),
			'related_post_types' => null === $placement['taxonomy'] ? array() : $this->related_post_types( $placement['taxonomy'] ),
			'fallback'           => $this->fallback( $slug, $is_custom ),
		);
	}

	/**
	 * Returns the fallback of a template: the chain after the template
	 * itself, and the first existing template of that chain.
	 *
	 * @param string $slug      Template slug.
	 * @param bool   $is_custom Whether the template is a custom template.
	 * @return array{chain: array[], next: string|null}
	 */
	public function fallback( $slug, $is_custom ) {
		$chain = array();
		$next  = null;

		foreach ( $this->context->hierarchy( $slug, $is_custom ) as $candidate ) {
			$candidate = (string) $candidate;
			if ( $candidate === $slug ) {
				continue;
			}

			$exists  = $this->context->template_exists( $candidate );
			$chain[] = array(
				'slug'   => $candidate,
				'exists' => $exists,
			);

			if ( $exists && null === $next ) {
				$next = $candidate;
			}
		}

		return array(
			'chain' => $chain,
			'next'  => $next,
		);
	}

	/**
	 * Returns where a template sits in the tree (SPEC 5.3).
	 *
	 * @param string $slug      Template slug.
	 * @param bool   $is_custom Whether the template is a custom template.
	 * @return array{group: string, parent: string|null, weight: int, taxonomy: string|null}
	 */
	public function place( $slug, $is_custom ) {
		$key = $slug . '|' . ( $is_custom ? '1' : '0' );
		if ( ! isset( $this->placements[ $key ] ) ) {
			$placement = $this->resolve_placement( $slug, $is_custom );

			/**
			 * Filters where a template sits in the logical tree.
			 *
			 * It is also applied to the ancestors of a template, so a change
			 * of parent is reflected in the depth and order of its subtree.
			 *
			 * @param array  $placement {
			 *     @type string      $group    Group key: `site`, `post`, `page`, `pt:{name}`, `shared-tax`, `custom` or `other`.
			 *     @type string|null $parent   Slug of the parent, null at the root of the group.
			 *     @type int         $weight   Order among siblings, lower first.
			 *     @type string|null $taxonomy Taxonomy the template displays, if any.
			 * }
			 * @param string $slug      Template slug.
			 * @param bool   $is_custom Whether the template is a custom template.
			 */
			$filtered = apply_filters( 'ntmhl_template_node', $placement, $slug, $is_custom );

			$this->placements[ $key ] = $this->sanitize_placement( $filtered, $placement );
		}

		return $this->placements[ $key ];
	}

	/**
	 * Returns the description of a group (SPEC 5.2).
	 *
	 * @param string $key Group key.
	 * @return array{key: string, label: string, order: int, sort: string}
	 */
	public function group( $key ) {
		switch ( $key ) {
			case self::GROUP_SITE:
				return $this->group_entry( $key, __( 'Site-wide', 'next-template-hierarchy-lens' ), 10 );

			case self::GROUP_POST:
				return $this->group_entry( $key, $this->post_type_label( 'post', __( 'Posts', 'next-template-hierarchy-lens' ) ), 20 );

			case self::GROUP_PAGE:
				return $this->group_entry( $key, $this->post_type_label( 'page', __( 'Pages', 'next-template-hierarchy-lens' ) ), 30 );

			case self::GROUP_SHARED_TAX:
				return $this->group_entry( $key, __( 'Shared taxonomies', 'next-template-hierarchy-lens' ), 80 );

			case self::GROUP_CUSTOM:
				return $this->group_entry( $key, __( 'Custom templates', 'next-template-hierarchy-lens' ), 90 );
		}

		if ( 0 === strpos( $key, self::GROUP_POST_TYPE ) ) {
			$name  = substr( $key, strlen( self::GROUP_POST_TYPE ) );
			$label = $this->post_type_label( $name, $name );

			return $this->group_entry(
				$key,
				/* translators: 1: Post type label, e.g. "News". 2: Post type name, e.g. "news". */
				sprintf( __( '%1$s (%2$s)', 'next-template-hierarchy-lens' ), $label, $name ),
				40,
				$label . ':' . $name
			);
		}

		return $this->group_entry( self::GROUP_OTHER, __( 'Other', 'next-template-hierarchy-lens' ), 99 );
	}

	/**
	 * Returns the viewable post types a taxonomy belongs to: posts first,
	 * then by label (SPEC F3-5).
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int, array{name: string, label: string}>
	 */
	public function related_post_types( $taxonomy ) {
		$definition = $this->context->taxonomy( $taxonomy );
		if ( null === $definition ) {
			return array();
		}

		$related = array();
		foreach ( $definition['object_types'] as $name ) {
			$post_type = $this->context->post_type( $name );
			if ( null !== $post_type && ! isset( $related[ $name ] ) ) {
				$related[ $name ] = array(
					'name'  => $name,
					'label' => $post_type['label'],
				);
			}
		}

		usort(
			$related,
			static function ( $a, $b ) {
				if ( 'post' === $a['name'] || 'post' === $b['name'] ) {
					return 'post' === $a['name'] ? -1 : 1;
				}
				$by_label = strnatcasecmp( $a['label'], $b['label'] );
				return 0 !== $by_label ? $by_label : strcmp( $a['name'], $b['name'] );
			}
		);

		return array_values( $related );
	}

	/**
	 * Computes the placement of a template before filters.
	 *
	 * @param string $slug      Template slug.
	 * @param bool   $is_custom Whether the template is a custom template.
	 * @return array{group: string, parent: string|null, weight: int, taxonomy: string|null}
	 */
	private function resolve_placement( $slug, $is_custom ) {
		// Rule 1: custom templates.
		if ( $is_custom ) {
			return $this->placement( self::GROUP_CUSTOM, null, 10 );
		}

		// Rule 2: site-wide templates, flat, in the order of SITE_SLUGS.
		$site_index = array_search( $slug, self::SITE_SLUGS, true );
		if ( false !== $site_index ) {
			return $this->placement( self::GROUP_SITE, null, ( (int) $site_index + 1 ) * 10 );
		}

		// Rules 3, 4, 8: fixed slugs of posts and pages.
		switch ( $slug ) {
			case 'home':
				return $this->placement( self::GROUP_POST, null, 10 );
			case 'single':
				return $this->placement( self::GROUP_POST, null, 20 );
			case 'category':
				return $this->placement( self::GROUP_POST, 'home', 10, 'category' );
			case 'tag':
				return $this->placement( self::GROUP_POST, 'home', 20, 'post_tag' );
			case 'author':
				return $this->placement( self::GROUP_POST, 'home', 40 );
			case 'date':
				return $this->placement( self::GROUP_POST, 'home', 50 );
			case 'page':
				return $this->placement( self::GROUP_PAGE, null, 10 );
		}

		// Rule 5: a specific category, tag or author.
		if ( preg_match( '/^(category|tag|author)-.+$/', $slug, $matches ) ) {
			$taxonomies = array(
				'category' => 'category',
				'tag'      => 'post_tag',
				'author'   => null,
			);
			return $this->placement( self::GROUP_POST, $matches[1], 10, $taxonomies[ $matches[1] ] );
		}

		// Rule 9: a specific page.
		if ( 0 === strpos( $slug, 'page-' ) && strlen( $slug ) > 5 ) {
			return $this->placement( self::GROUP_PAGE, 'page', 10 );
		}

		// Rule 10: the archive of a post type.
		if ( 0 === strpos( $slug, 'archive-' ) ) {
			$post_type = substr( $slug, 8 );
			if ( null !== $this->context->post_type( $post_type ) ) {
				return $this->placement( $this->post_type_group( $post_type ), null, 10 );
			}
			return $this->placement( self::GROUP_OTHER, null, 10 );
		}

		// Rules 6, 7, 11, 12: single templates.
		if ( 0 === strpos( $slug, 'single-' ) ) {
			$match = $this->match_name( substr( $slug, 7 ), array_keys( $this->context->post_types() ) );
			if ( null === $match ) {
				return $this->placement( self::GROUP_OTHER, null, 10 );
			}

			list( $post_type, $rest ) = $match;
			$group                    = $this->post_type_group( $post_type );

			if ( '' !== $rest ) {
				return $this->placement( $group, 'single-' . $post_type, 10 );
			}
			return $this->placement( $group, 'post' === $post_type ? 'single' : null, 20 );
		}

		// Rules 13 to 16: taxonomy templates.
		if ( 0 === strpos( $slug, 'taxonomy-' ) ) {
			$match = $this->match_name( substr( $slug, 9 ), array_keys( $this->context->taxonomies() ) );
			if ( null === $match ) {
				return $this->placement( self::GROUP_OTHER, null, 10 );
			}

			list( $taxonomy, $rest ) = $match;
			$taxonomy_placement      = $this->taxonomy_placement( $taxonomy );

			if ( '' !== $rest ) {
				return $this->placement( $taxonomy_placement['group'], 'taxonomy-' . $taxonomy, 10, $taxonomy );
			}
			return $taxonomy_placement;
		}

		// Rule 17: anything else.
		return $this->placement( self::GROUP_OTHER, null, 10 );
	}

	/**
	 * Places a `taxonomy-{tax}` template under the archive of the post type
	 * it belongs to (rules 13 to 15).
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array{group: string, parent: string|null, weight: int, taxonomy: string|null}
	 */
	private function taxonomy_placement( $taxonomy ) {
		$related = array_column( $this->related_post_types( $taxonomy ), 'name' );
		$primary = 1 === count( $related ) ? $related[0] : null;

		/**
		 * Filters the post type a taxonomy template is placed under.
		 *
		 * Return a post type name to place the template under the archive of
		 * that post type, or null to place it in the shared taxonomies group
		 * (when it belongs to several post types).
		 *
		 * @param string|null $primary  The post type, by default the only one the taxonomy belongs to.
		 * @param string      $taxonomy Taxonomy name.
		 * @param string[]    $related  The viewable post types the taxonomy belongs to.
		 */
		$primary = apply_filters( 'ntmhl_taxonomy_post_type', $primary, $taxonomy, $related );

		if ( is_string( $primary ) && null !== $this->context->post_type( $primary ) ) {
			if ( 'post' === $primary ) {
				return $this->placement( self::GROUP_POST, 'home', 30, $taxonomy );
			}
			if ( 'page' === $primary ) {
				return $this->placement( self::GROUP_PAGE, null, 20, $taxonomy );
			}

			$post_type = $this->context->post_type( $primary );
			if ( $post_type['has_archive'] ) {
				return $this->placement( $this->post_type_group( $primary ), 'archive-' . $primary, 10, $taxonomy );
			}
			return $this->placement( $this->post_type_group( $primary ), null, 15, $taxonomy );
		}

		if ( count( $related ) >= 2 ) {
			return $this->placement( self::GROUP_SHARED_TAX, null, 10, $taxonomy );
		}

		return $this->placement( self::GROUP_OTHER, null, 10, $taxonomy );
	}

	/**
	 * Splits `{name}` or `{name}-{rest}` against a list of names, preferring
	 * the longest name, so that `my-cpt-foo` is `my-cpt` + `foo` rather than
	 * `my` + `cpt-foo`.
	 *
	 * @param string   $value The slug without its prefix.
	 * @param string[] $names Registered names.
	 * @return array{0: string, 1: string}|null The name and the rest, or null.
	 */
	private function match_name( $value, array $names ) {
		$best = null;
		foreach ( $names as $name ) {
			$name = (string) $name;
			if ( '' === $name || ( null !== $best && strlen( $name ) <= strlen( $best ) ) ) {
				continue;
			}
			if ( $value === $name || 0 === strpos( $value, $name . '-' ) ) {
				$best = $name;
			}
		}

		if ( null === $best ) {
			return null;
		}

		$rest = (string) substr( $value, strlen( $best ) + 1 );
		return array( $best, $rest );
	}

	/**
	 * Returns the group of a post type.
	 *
	 * @param string $post_type Post type name.
	 * @return string Group key.
	 */
	private function post_type_group( $post_type ) {
		if ( 'post' === $post_type ) {
			return self::GROUP_POST;
		}
		if ( 'page' === $post_type ) {
			return self::GROUP_PAGE;
		}
		return self::GROUP_POST_TYPE . $post_type;
	}

	/**
	 * Returns the label of a post type, or a default.
	 *
	 * @param string $name           Post type name.
	 * @param string $fallback_label Label when the post type is unknown.
	 * @return string
	 */
	private function post_type_label( $name, $fallback_label ) {
		$post_type = $this->context->post_type( $name );
		return null !== $post_type && '' !== $post_type['label'] ? $post_type['label'] : $fallback_label;
	}

	/**
	 * Builds a placement.
	 *
	 * @param string      $group       Group key.
	 * @param string|null $parent_slug Parent slug.
	 * @param int         $weight      Order among siblings.
	 * @param string|null $taxonomy    Taxonomy the template displays.
	 * @return array{group: string, parent: string|null, weight: int, taxonomy: string|null}
	 */
	private function placement( $group, $parent_slug, $weight, $taxonomy = null ) {
		return array(
			'group'    => $group,
			'parent'   => $parent_slug,
			'weight'   => $weight,
			'taxonomy' => $taxonomy,
		);
	}

	/**
	 * Keeps a filtered placement only where it has the expected types.
	 *
	 * @param mixed $filtered The filtered placement.
	 * @param array $original The placement before filters.
	 * @return array{group: string, parent: string|null, weight: int, taxonomy: string|null}
	 */
	private function sanitize_placement( $filtered, array $original ) {
		if ( ! is_array( $filtered ) ) {
			return $original;
		}

		$group    = isset( $filtered['group'] ) && is_string( $filtered['group'] ) && '' !== $filtered['group'] ? $filtered['group'] : $original['group'];
		$parent   = array_key_exists( 'parent', $filtered ) && ( null === $filtered['parent'] || is_string( $filtered['parent'] ) ) ? $filtered['parent'] : $original['parent'];
		$weight   = isset( $filtered['weight'] ) && is_numeric( $filtered['weight'] ) ? (int) $filtered['weight'] : $original['weight'];
		$taxonomy = array_key_exists( 'taxonomy', $filtered ) && ( null === $filtered['taxonomy'] || is_string( $filtered['taxonomy'] ) ) ? $filtered['taxonomy'] : $original['taxonomy'];

		return $this->placement( $group, '' === $parent ? null : $parent, max( 0, min( 999, $weight ) ), $taxonomy );
	}

	/**
	 * Builds the description of a group.
	 *
	 * @param string $key   Group key.
	 * @param string $label Group heading.
	 * @param int    $order Order of the group.
	 * @param string $tie   Order among groups of the same order.
	 * @return array{key: string, label: string, order: int, sort: string}
	 */
	private function group_entry( $key, $label, $order, $tie = '' ) {
		return array(
			'key'   => $key,
			'label' => $label,
			'order' => $order,
			'sort'  => sprintf( '%02d', $order ) . ( '' === $tie ? '' : ':' . $tie ),
		);
	}

	/**
	 * Builds a segment of a sort key.
	 *
	 * @param int    $weight Order among siblings.
	 * @param string $slug   Template slug.
	 * @return string
	 */
	private function segment( $weight, $slug ) {
		return sprintf( '%03d:%s', $weight, $slug );
	}
}
