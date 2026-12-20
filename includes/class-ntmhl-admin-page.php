<?php
/**
 * Template hierarchy screen: Appearance > Template hierarchy (SPEC F6, 6.3,
 * 7.7).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the admin page that shows the template hierarchy
 * with the templates that do not exist, as a logical tree or in fallback
 * order. Plain PHP and links: no script, no form, nothing is written.
 */
final class NTMHL_Admin_Page {

	/**
	 * Slug of the page, the `page` parameter of its URL.
	 */
	const SLUG = 'ntmhl-hierarchy';

	/**
	 * Handle of the stylesheet of the page.
	 */
	const STYLE_HANDLE = 'next-template-hierarchy-lens-admin-page';

	/**
	 * Capability needed to see the page, as for the Site Editor.
	 */
	const CAPABILITY = 'edit_theme_options';

	/**
	 * Indentation of one level of the tree, in em (as in the Site Editor).
	 */
	const INDENT_EM = 1.25;

	/**
	 * Number of related post types shown before "and N more".
	 */
	const MAX_RELATED = 3;

	/**
	 * Hook suffix of the page, once registered.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_style' ) );
	}

	/**
	 * Adds the page under Appearance, for block themes only: classic themes
	 * have no template hierarchy of block templates (F6-1).
	 *
	 * @return void
	 */
	public static function add_page() {
		self::$hook_suffix = '';
		if ( ! wp_is_block_theme() ) {
			return;
		}

		$hook_suffix = add_theme_page(
			__( 'Template hierarchy', 'next-template-hierarchy-lens' ),
			__( 'Template hierarchy', 'next-template-hierarchy-lens' ),
			self::CAPABILITY,
			self::SLUG,
			array( __CLASS__, 'render' )
		);

		self::$hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';
	}

	/**
	 * Whether an admin page is this one.
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return bool
	 */
	public static function is_page( $hook_suffix ) {
		return '' !== self::$hook_suffix && self::$hook_suffix === $hook_suffix;
	}

	/**
	 * Loads the stylesheet of the page, after the one of the badges and the
	 * tree (NTMHL_Entity_Fields::enqueue_style() loads it on this page too).
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public static function enqueue_style( $hook_suffix ) {
		if ( ! self::is_page( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			NTMHL_URL . 'assets/css/admin-page.css',
			array( NTMHL_Entity_Fields::STYLE_HANDLE ),
			NTMHL_Entity_Fields::asset_version( 'assets/css/admin-page.css' )
		);
	}

	/**
	 * Returns the URL of the page.
	 *
	 * @param string $mode            Display mode.
	 * @param bool   $include_missing Whether to show the missing templates.
	 * @return string
	 */
	public static function url( $mode = NTMHL_Template_Tree::MODE_LOGICAL, $include_missing = true ) {
		$args = array( 'page' => self::SLUG );
		if ( NTMHL_Template_Tree::MODE_FALLBACK === $mode ) {
			$args['mode'] = NTMHL_Template_Tree::MODE_FALLBACK;
		}
		if ( ! $include_missing ) {
			$args['missing'] = '0';
		}

		return add_query_arg( $args, admin_url( 'themes.php' ) );
	}

	/**
	 * Returns the id of the row of a template, the target of the link of the
	 * admin bar (F7-3-5).
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	public static function anchor( $slug ) {
		return 'ntmhl-template-' . $slug;
	}

	/**
	 * Returns the URL of the page in fallback order, at the row of a
	 * template (F7-3-5).
	 *
	 * @param string $slug Template slug, or '' for the top of the page.
	 * @return string
	 */
	public static function row_url( $slug ) {
		$url = self::url( NTMHL_Template_Tree::MODE_FALLBACK );

		return '' === $slug ? $url : $url . '#' . rawurlencode( self::anchor( $slug ) );
	}

	/**
	 * Returns the display mode of the request: `logical` unless `fallback`
	 * is asked for (F6-3).
	 *
	 * @return string
	 */
	public static function requested_mode() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display option.
		$mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '';

		return NTMHL_Template_Tree::MODE_FALLBACK === $mode ? NTMHL_Template_Tree::MODE_FALLBACK : NTMHL_Template_Tree::MODE_LOGICAL;
	}

	/**
	 * Whether the request shows the missing templates: yes unless
	 * `missing=0` (F6-4).
	 *
	 * @return bool
	 */
	public static function requested_missing() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display option.
		return ! ( isset( $_GET['missing'] ) && '0' === sanitize_key( wp_unslash( $_GET['missing'] ) ) );
	}

	/**
	 * Renders the page of the current request.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		self::render_tree(
			new NTMHL_Template_Tree( NTMHL_Site_Context::from_wordpress() ),
			self::requested_mode(),
			self::requested_missing()
		);
	}

	/**
	 * Renders the page with a tree.
	 *
	 * @param NTMHL_Template_Tree $tree            Tree of the site.
	 * @param string              $mode            Display mode.
	 * @param bool                $include_missing Whether to show the missing templates.
	 * @return void
	 */
	public static function render_tree( NTMHL_Template_Tree $tree, $mode, $include_missing ) {
		$fallback = NTMHL_Template_Tree::MODE_FALLBACK === $mode;
		$sections = $fallback
			? array(
				array(
					'group' => null,
					'rows'  => $tree->fallback( $include_missing ),
				),
			)
			: $tree->logical( $include_missing );

		echo '<div class="wrap ntmhl-hierarchy">';

		printf(
			'<h1 class="wp-heading-inline">%1$s</h1> <a href="%2$s" class="page-title-action">%3$s</a><hr class="wp-header-end">',
			esc_html__( 'Template hierarchy', 'next-template-hierarchy-lens' ),
			esc_url( add_query_arg( 'p', rawurlencode( '/template' ), admin_url( 'site-editor.php' ) ) ),
			esc_html__( 'Open in the Site Editor', 'next-template-hierarchy-lens' )
		);

		printf(
			'<p class="ntmhl-hierarchy__description">%s</p>',
			esc_html(
				$fallback
					? __( 'Templates are arranged in the order WordPress uses them instead of a template that does not exist.', 'next-template-hierarchy-lens' )
					: __( 'Templates are arranged by the post type and the screen they are for.', 'next-template-hierarchy-lens' )
			)
		);

		self::render_navigation( $fallback, $include_missing );
		self::render_count( $sections, $include_missing );
		self::render_table( $sections );

		echo '</div>';
	}

	/**
	 * Renders the links switching the mode and the missing templates
	 * (F6-3, F6-4).
	 *
	 * @param bool $fallback        Whether the fallback order is shown.
	 * @param bool $include_missing Whether the missing templates are shown.
	 * @return void
	 */
	private static function render_navigation( $fallback, $include_missing ) {
		$modes   = array(
			NTMHL_Template_Tree::MODE_LOGICAL  => __( 'Logical tree', 'next-template-hierarchy-lens' ),
			NTMHL_Template_Tree::MODE_FALLBACK => __( 'Fallback order', 'next-template-hierarchy-lens' ),
		);
		$current = $fallback ? NTMHL_Template_Tree::MODE_FALLBACK : NTMHL_Template_Tree::MODE_LOGICAL;

		$items = array();
		foreach ( $modes as $mode => $label ) {
			$items[] = sprintf(
				'<li class="%1$s"><a href="%2$s"%3$s>%4$s</a>',
				esc_attr( $mode ),
				esc_url( self::url( $mode, $include_missing ) ),
				$mode === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label )
			);
		}

		printf(
			'<div class="ntmhl-hierarchy__nav"><ul class="subsubsub">%1$s</ul><p class="ntmhl-hierarchy__toggle"><a href="%2$s">%3$s</a></p></div>',
			implode( " |</li>\n", $items ) . '</li>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			esc_url( self::url( $current, ! $include_missing ) ),
			esc_html(
				$include_missing
					? __( 'Hide missing templates', 'next-template-hierarchy-lens' )
					: __( 'Show missing templates', 'next-template-hierarchy-lens' )
			)
		);
	}

	/**
	 * Renders the number of templates (F6-6).
	 *
	 * @param array[] $sections        Sections of rows.
	 * @param bool    $include_missing Whether the missing templates are shown.
	 * @return void
	 */
	private static function render_count( array $sections, $include_missing ) {
		$total   = 0;
		$missing = 0;
		foreach ( $sections as $section ) {
			foreach ( $section['rows'] as $row ) {
				++$total;
				if ( ! $row['exists'] ) {
					++$missing;
				}
			}
		}

		$text = $include_missing
			? sprintf(
				/* translators: 1: Number of templates. 2: Number of them that do not exist. */
				_n( '%1$s template (%2$s not created)', '%1$s templates (%2$s not created)', $total, 'next-template-hierarchy-lens' ),
				number_format_i18n( $total ),
				number_format_i18n( $missing )
			)
			: sprintf(
				/* translators: %s: Number of templates. */
				_n( '%s template', '%s templates', $total, 'next-template-hierarchy-lens' ),
				number_format_i18n( $total )
			);

		printf( '<p class="ntmhl-hierarchy__count">%s</p>', esc_html( $text ) );
	}

	/**
	 * Renders the table, a body per group (F6-5).
	 *
	 * @param array[] $sections Sections of rows, with their group or null.
	 * @return void
	 */
	private static function render_table( array $sections ) {
		printf(
			'<table class="widefat ntmhl-hierarchy__table"><thead><tr><th scope="col" class="column-template">%1$s</th><th scope="col" class="column-status">%2$s</th><th scope="col" class="column-uses">%3$s</th></tr></thead>',
			esc_html__( 'Template', 'next-template-hierarchy-lens' ),
			esc_html__( 'Customization', 'next-template-hierarchy-lens' ),
			esc_html__( 'Used instead', 'next-template-hierarchy-lens' )
		);

		$empty = true;
		$seen  = array();
		foreach ( $sections as $section ) {
			if ( array() === $section['rows'] ) {
				continue;
			}
			$empty = false;

			echo '<tbody>';
			if ( null !== $section['group'] ) {
				printf(
					'<tr class="ntmhl-hierarchy__group"><th scope="rowgroup" colspan="3">%s</th></tr>',
					esc_html( $section['group']['label'] )
				);
			}
			foreach ( $section['rows'] as $row ) {
				// Ids are unique: the first row of a template is the target.
				self::render_row( $row, ! isset( $seen[ $row['slug'] ] ) );
				$seen[ $row['slug'] ] = true;
			}
			echo '</tbody>';
		}

		if ( $empty ) {
			printf(
				'<tbody><tr class="no-items"><td colspan="3">%s</td></tr></tbody>',
				esc_html__( 'No templates found.', 'next-template-hierarchy-lens' )
			);
		}

		echo '</table>';
	}

	/**
	 * Renders the row of a template.
	 *
	 * @param array $row    Row of NTMHL_Template_Tree.
	 * @param bool  $anchor Whether the row gets the id of the template.
	 * @return void
	 */
	private static function render_row( array $row, $anchor = true ) {
		$depth = (int) $row['depth'];

		// On narrow screens the cells stack: the indentation of the node
		// also applies to the cells below it (admin-page.css).
		printf(
			'<tr%1$s class="%2$s" data-slug="%3$s" data-parent="%4$s"%5$s><td class="column-template">',
			$anchor ? ' id="' . esc_attr( self::anchor( $row['slug'] ) ) . '"' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
			esc_attr( $row['exists'] ? 'ntmhl-hierarchy__row' : 'ntmhl-hierarchy__row is-missing' ),
			esc_attr( $row['slug'] ),
			esc_attr( (string) $row['parent'] ),
			$depth > 0 ? ' style="' . esc_attr( '--ntmhl-indent: ' . ( $depth * self::INDENT_EM ) . 'em' ) . '"' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
		);
		self::render_node( $row );
		printf( '</td><td class="column-status" data-colname="%s">', esc_attr__( 'Customization', 'next-template-hierarchy-lens' ) );
		self::render_status( $row['status'] );
		printf( '</td><td class="column-uses" data-colname="%s">', esc_attr__( 'Used instead', 'next-template-hierarchy-lens' ) );
		self::render_uses( $row );
		echo '</td></tr>';
	}

	/**
	 * Renders a template as a node of the tree: indented by its depth, with
	 * its title and slug, as the hierarchy view of the Site Editor (F3-2).
	 *
	 * @param array $row Row of NTMHL_Template_Tree.
	 * @return void
	 */
	private static function render_node( array $row ) {
		$depth = (int) $row['depth'];

		printf(
			'<span class="ntmhl-tree"%1$s><span class="ntmhl-visually-hidden">%2$s</span>%3$s<span class="ntmhl-tree__body"><span class="ntmhl-tree__name">',
			$depth > 0 ? ' style="' . esc_attr( 'padding-inline-start: ' . ( $depth * self::INDENT_EM ) . 'em' ) . '"' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
			esc_html(
				sprintf(
					/* translators: %d: Level in the template hierarchy, 1 for the top. */
					__( 'Hierarchy level %d', 'next-template-hierarchy-lens' ),
					$depth + 1
				)
			),
			$depth > 0 ? '<span class="ntmhl-tree__branch" aria-hidden="true">└</span>' : ''
		);

		if ( null !== $row['id'] ) {
			printf(
				'<a class="ntmhl-tree__title" href="%1$s">%2$s</a>',
				esc_url( self::edit_url( $row['id'] ) ),
				esc_html( $row['title'] )
			);
		} else {
			printf( '<span class="ntmhl-tree__title">%s</span>', esc_html( $row['title'] ) );
		}

		if ( ! $row['exists'] ) {
			printf( '<span class="ntmhl-hierarchy__missing">%s</span>', esc_html__( 'Not created', 'next-template-hierarchy-lens' ) );
		}

		printf( '<code class="ntmhl-tree__slug">%s</code></span>', esc_html( $row['slug'] ) );

		if ( isset( $row['group']['key'] ) && NTMHL_Hierarchy_Builder::GROUP_SHARED_TAX === $row['group']['key'] ) {
			self::render_related( $row['related_post_types'] );
		}

		echo '</span></span>';
	}

	/**
	 * Returns the URL that opens a template in the Site Editor, as a click
	 * on its row in the templates list (F6-5).
	 *
	 * @param string $id        Template id, e.g. `twentytwentyfive//index`.
	 * @param string $post_type `wp_template`, or `wp_template_part` (F7-3-3).
	 * @return string
	 */
	public static function edit_url( $id, $post_type = 'wp_template' ) {
		return add_query_arg(
			array(
				'p'      => rawurlencode( '/' . $post_type . '/' . $id ),
				'canvas' => 'edit',
			),
			admin_url( 'site-editor.php' )
		);
	}

	/**
	 * Renders the post types a shared taxonomy belongs to (F3-5).
	 *
	 * @param array[] $post_types Related post types (`name`, `label`), posts first.
	 * @return void
	 */
	private static function render_related( array $post_types ) {
		if ( array() === $post_types ) {
			return;
		}

		/* translators: Separator of a list of post types, e.g. "Posts, News". */
		$separator = __( ', ', 'next-template-hierarchy-lens' );
		$labels    = array_column( $post_types, 'label' );
		$shown     = implode( $separator, array_slice( $labels, 0, self::MAX_RELATED ) );
		$rest      = count( $labels ) - self::MAX_RELATED;

		$list = $rest > 0
			? sprintf(
				/* translators: 1: Post types, e.g. "Posts, News, Events". 2: Number of other post types. */
				_n( '%1$s and %2$d more', '%1$s and %2$d more', $rest, 'next-template-hierarchy-lens' ),
				$shown,
				$rest
			)
			: $shown;

		printf(
			'<span class="ntmhl-tree__related"%1$s>%2$s</span>',
			$rest > 0 ? ' title="' . esc_attr( implode( $separator, $labels ) ) . '"' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
			esc_html(
				sprintf(
					/* translators: %s: Post types a taxonomy belongs to, e.g. "Posts, News". */
					__( 'Related: %s', 'next-template-hierarchy-lens' ),
					$list
				)
			)
		);
	}

	/**
	 * Renders the badge of an edited template, nothing otherwise (F1).
	 *
	 * @param string|null $status Status of the template, null if missing.
	 * @return void
	 */
	private static function render_status( $status ) {
		if ( null === $status || ! NTMHL_Status_Resolver::is_edited( $status ) ) {
			return;
		}

		$labels = array_column( NTMHL_Entity_Fields::status_elements(), 'label', 'value' );

		printf(
			'<span class="%1$s">%2$s</span>',
			esc_attr( 'ntmhl-badge is-' . $status ),
			esc_html( $labels[ $status ] )
		);
	}

	/**
	 * Renders the template WordPress uses instead: the next one for an
	 * existing template, the one actually used for a missing one, with the
	 * whole chain as tooltip (F4, F6-5).
	 *
	 * @param array $row Row of NTMHL_Template_Tree.
	 * @return void
	 */
	private static function render_uses( array $row ) {
		$next = $row['fallback']['next'];
		if ( null === $next ) {
			return;
		}

		$chain = array( $row['slug'] . ( $row['exists'] ? ' ✓' : ' ✗' ) );
		foreach ( $row['fallback']['chain'] as $link ) {
			$chain[] = $link['slug'] . ( $link['exists'] ? ' ✓' : ' ✗' );
		}

		printf(
			'<code class="ntmhl-fallback" title="%1$s">%2$s</code>',
			esc_attr(
				sprintf(
					/* translators: %s: Templates in the order WordPress looks for them, e.g. "taxonomy-genre ✓ › taxonomy ✗ › archive ✓". */
					__( 'Order of use (✓ exists, ✗ not created): %s', 'next-template-hierarchy-lens' ),
					implode( ' › ', $chain )
				)
			),
			esc_html( $next )
		);
	}
}
