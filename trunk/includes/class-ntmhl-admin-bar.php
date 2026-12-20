<?php
/**
 * The template of a public page in the admin bar (SPEC F7).
 *
 * @package NextTemplateHierarchyLens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows, in the admin bar of public pages, the template the page was
 * displayed with and, in its dropdown, the order WordPress looked for
 * templates in and the template parts and patterns it rendered (SPEC F7,
 * 6.4, 7.8).
 *
 * The page is recorded by {@see NTMHL_Template_Trace}, on the requests that
 * show the item only: the pages of visitors do not change.
 */
final class NTMHL_Admin_Bar {

	/**
	 * Id of the node of the admin bar.
	 */
	const NODE = 'ntmhl-current-template';

	/**
	 * Handle of the stylesheet of the node.
	 */
	const STYLE_HANDLE = 'next-template-hierarchy-lens-admin-bar';

	/**
	 * Default capability: the one of "Edit Site" in the admin bar (Q11).
	 */
	const CAPABILITY = 'edit_theme_options';

	/**
	 * Icon of the node.
	 */
	const ICON = 'core-admin/layout';

	/**
	 * Record of the current request, null when the node is not shown.
	 *
	 * @var NTMHL_Template_Trace|null
	 */
	private static $trace = null;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		// Last, so that template lookups of other callbacks are not recorded.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_trace' ), PHP_INT_MAX );
		// Right of "Edit Site" (40).
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_nodes' ), 41 );
	}

	/**
	 * Returns the capability needed to see the node (F7-1).
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed to see, in the admin bar of public
		 * pages, the template the page was displayed with.
		 *
		 * The links to the Site Editor and to the template hierarchy screen
		 * are shown only to users who can edit the theme
		 * (`edit_theme_options`).
		 *
		 * @since 0.4.0
		 *
		 * @param string $capability Capability, `edit_theme_options` by default.
		 */
		$capability = apply_filters( 'ntmhl_admin_bar_capability', self::CAPABILITY );

		return is_string( $capability ) && '' !== $capability ? $capability : self::CAPABILITY;
	}

	/**
	 * Whether the current request shows the node (F7-1): a public page with
	 * the admin bar, not an embed or a feed, with a block theme, for a user
	 * with the capability.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return ! is_admin()
			&& ! is_embed()
			&& ! is_feed()
			&& is_admin_bar_showing()
			&& wp_is_block_theme()
			&& current_user_can( self::capability() );
	}

	/**
	 * Starts recording the page when it shows the node.
	 *
	 * @return void
	 */
	public static function maybe_trace() {
		self::stop();

		if ( ! self::is_enabled() ) {
			return;
		}

		self::$trace = new NTMHL_Template_Trace( ABSPATH . WPINC . '/template-canvas.php', WP_CONTENT_DIR );
		foreach ( self::hooks( self::$trace ) as $hook ) {
			add_filter( $hook[0], $hook[1], $hook[2], $hook[3] );
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_style' ) );
	}

	/**
	 * Stops recording and forgets the record.
	 *
	 * @return void
	 */
	public static function stop() {
		if ( null !== self::$trace ) {
			foreach ( self::hooks( self::$trace ) as $hook ) {
				remove_filter( $hook[0], $hook[1], $hook[2] );
			}
			remove_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_style' ) );
		}

		self::$trace = null;
	}

	/**
	 * Returns the hooks of a record (SPEC 7.8): hook name, callback,
	 * priority and number of arguments.
	 *
	 * @param NTMHL_Template_Trace $trace Record.
	 * @return array[]
	 */
	private static function hooks( NTMHL_Template_Trace $trace ) {
		$hooks = array();
		foreach ( NTMHL_Template_Trace::QUERY_TYPES as $type ) {
			// Last: the path the other filters settled on.
			$hooks[] = array( "{$type}_template", array( $trace, 'record_query' ), PHP_INT_MAX, 3 );
		}
		$hooks[] = array( 'template_include', array( $trace, 'record_include' ), PHP_INT_MAX, 1 );
		$hooks[] = array( 'render_block_core_template_part_post', array( $trace, 'record_part_post' ), 10, 2 );
		$hooks[] = array( 'render_block_core_template_part_file', array( $trace, 'record_part_file' ), 10, 2 );
		$hooks[] = array( 'render_block_core_template_part_none', array( $trace, 'record_part_none' ), 10, 2 );
		$hooks[] = array( 'render_block_data', array( $trace, 'record_block' ), 10, 1 );

		return $hooks;
	}

	/**
	 * Returns the record of the current request, null when the node is not
	 * shown.
	 *
	 * @return NTMHL_Template_Trace|null
	 */
	public static function trace() {
		return self::$trace;
	}

	/**
	 * Loads the stylesheet of the node.
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		wp_enqueue_style(
			self::STYLE_HANDLE,
			NTMHL_URL . 'assets/css/admin-bar.css',
			array( 'admin-bar' ),
			NTMHL_Entity_Fields::asset_version( 'assets/css/admin-bar.css' )
		);
	}

	/**
	 * Adds the node and its dropdown to the admin bar (F7-2, F7-3).
	 *
	 * @param WP_Admin_Bar $wp_admin_bar The admin bar.
	 * @return void
	 */
	public static function add_nodes( $wp_admin_bar ) {
		if ( null === self::$trace || is_admin() || ! $wp_admin_bar instanceof WP_Admin_Bar ) {
			return;
		}

		foreach ( self::nodes() as $node ) {
			$wp_admin_bar->add_node( $node );
		}
	}

	/**
	 * Returns the nodes to add: the node, then the sections of its dropdown.
	 *
	 * @return array[] Arguments of WP_Admin_Bar::add_node().
	 */
	public static function nodes() {
		global $_wp_current_template_id;

		if ( null === self::$trace ) {
			return array();
		}

		$current  = is_string( $_wp_current_template_id ) ? $_wp_current_template_id : '';
		$template = self::$trace->template( $current );
		if ( null === $template ) {
			return array();
		}

		// The Site Editor and the template hierarchy screen need this, even
		// when the filter lets other users see the node.
		$can_edit = current_user_can( 'edit_theme_options' );
		$block    = NTMHL_Template_Trace::BLOCK === $template['kind'] && '' !== $template['id'] ? get_block_template( $template['id'], 'wp_template' ) : null;

		$nodes = array( self::top_node( $template, $block, $can_edit ) );
		$nodes = array_merge(
			$nodes,
			self::template_section( $template, $block, $can_edit ),
			self::chain_section( $current, $can_edit ),
			self::parts_section( $can_edit ),
			self::patterns_section()
		);

		if ( $can_edit ) {
			$nodes[] = self::group( 'screen' );
			$nodes[] = array(
				'id'     => self::NODE . '-screen-link',
				'parent' => self::NODE . '-screen',
				'title'  => esc_html__( 'View in the template hierarchy screen', 'next-template-hierarchy-lens' ),
				'href'   => NTMHL_Admin_Page::row_url( $template['slug'] ),
			);
		}

		return $nodes;
	}

	/**
	 * Returns the node in the admin bar: the template, with its status, as a
	 * link to the Site Editor; or the file of a PHP template (F7-2).
	 *
	 * @param array                  $template Template of NTMHL_Template_Trace::template().
	 * @param WP_Block_Template|null $block    The block template.
	 * @param bool                   $can_edit Whether the user can edit the theme.
	 * @return array
	 */
	private static function top_node( array $template, $block, $can_edit ) {
		if ( NTMHL_Template_Trace::PHP === $template['kind'] ) {
			$label = sprintf(
				/* translators: %s: File name of a PHP template, e.g. "single.php". */
				__( 'PHP template: %s', 'next-template-hierarchy-lens' ),
				basename( $template['path'] )
			);
			$href = false;
		} else {
			$label = sprintf(
				/* translators: %s: Title of a template, e.g. "Single Posts". */
				__( 'Template: %s', 'next-template-hierarchy-lens' ),
				$block instanceof WP_Block_Template ? self::title( $block ) : $template['slug']
			);
			$status = $block instanceof WP_Block_Template ? self::status( $block, 'wp_template' ) : null;
			if ( null !== $status && NTMHL_Status_Resolver::is_edited( $status ) ) {
				$label = sprintf(
					/* translators: 1: "Template: …" label of the admin bar. 2: Customization status, e.g. "Customized". */
					__( '%1$s (%2$s)', 'next-template-hierarchy-lens' ),
					$label,
					self::status_label( $status )
				);
			}
			$href = $can_edit && $block instanceof WP_Block_Template ? NTMHL_Admin_Page::edit_url( $block->id ) : false;
		}

		return array(
			'id'    => self::NODE,
			'title' => esc_html( $label ),
			'icon'  => self::ICON,
			'href'  => $href,
			'meta'  => array(
				'class'      => 'ntmhl-admin-bar',
				'menu_title' => $label,
			),
		);
	}

	/**
	 * Returns the section "Template": the title, slug and status, where the
	 * template comes from, and the theme (F7-3-1).
	 *
	 * @param array                  $template Template of NTMHL_Template_Trace::template().
	 * @param WP_Block_Template|null $block    The block template.
	 * @param bool                   $can_edit Whether the user can edit the theme.
	 * @return array[]
	 */
	private static function template_section( array $template, $block, $can_edit ) {
		$nodes = array(
			self::group( 'template' ),
			self::heading( 'template', __( 'Template', 'next-template-hierarchy-lens' ) ),
		);
		$items = array();

		if ( NTMHL_Template_Trace::PHP === $template['kind'] ) {
			$items['file'] = array(
				'title' => self::code( $template['path'] ),
			);
			if ( $template['replaced'] ) {
				$items['replaced'] = array(
					'title' => esc_html__( 'Replaced with the template_include filter', 'next-template-hierarchy-lens' ),
				);
			}
		} elseif ( $block instanceof WP_Block_Template ) {
			$items['name']   = array(
				'title' => self::name( self::title( $block ), $block->slug, self::status( $block, 'wp_template' ) ),
				'href'  => $can_edit ? NTMHL_Admin_Page::edit_url( $block->id ) : false,
			);
			$items['source'] = array(
				'title' => self::source( $block ),
			);
		} else {
			$items['name'] = array(
				'title' => self::name( $template['slug'], $template['slug'], null ),
			);
		}

		$items['theme'] = array(
			'title' => esc_html( self::theme_label() ),
		);

		return array_merge( $nodes, self::items( 'template', $items ) );
	}

	/**
	 * Returns the section "Order of use": the candidates WordPress looked
	 * for, up to the template it used (F7-3-2).
	 *
	 * @param string $current  Id of the block template WordPress resolved.
	 * @param bool   $can_edit Whether the user can edit the theme.
	 * @return array[]
	 */
	private static function chain_section( $current, $can_edit ) {
		$existing = self::templates_by( 'slug', self::$trace->candidates(), 'wp_template' );
		$nodes    = array(
			self::group( 'chain' ),
			self::heading( 'chain', __( 'Order of use', 'next-template-hierarchy-lens' ) ),
		);
		$items    = array();

		foreach ( self::$trace->chain( $current, array_keys( $existing ) ) as $index => $item ) {
			$title = sprintf(
				'<span class="ntmhl-admin-bar__mark" aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span> %3$s',
				$item['exists'] ? '✓' : '✗',
				esc_html( $item['exists'] ? __( 'Exists:', 'next-template-hierarchy-lens' ) : __( 'Not created:', 'next-template-hierarchy-lens' ) ),
				self::code( $item['slug'] )
			);
			if ( $item['used'] ) {
				$title .= sprintf( ' <span class="ntmhl-admin-bar__label is-used">%s</span>', esc_html__( 'In use', 'next-template-hierarchy-lens' ) );
			}

			$items[ (string) $index ] = array(
				'title' => $title,
				'href'  => $can_edit && isset( $existing[ $item['slug'] ] ) ? NTMHL_Admin_Page::edit_url( $existing[ $item['slug'] ]->id ) : false,
				'class' => $item['exists'] ? '' : 'is-missing',
			);
		}

		return array_merge( $nodes, self::items( 'chain', $items ) );
	}

	/**
	 * Returns the section "Template parts": the parts loaded, in order, with
	 * their area and status (F7-3-3).
	 *
	 * @param bool $can_edit Whether the user can edit the theme.
	 * @return array[]
	 */
	private static function parts_section( $can_edit ) {
		$parts = self::$trace->parts();
		$found = self::templates_by( 'id', array_column( $parts, 'slug' ), 'wp_template_part' );
		$areas = array_column( get_allowed_block_template_part_areas(), 'label', 'area' );
		$nodes = array(
			self::group( 'parts' ),
			self::heading(
				'parts',
				sprintf(
					/* translators: %s: Number of template parts. */
					__( 'Template parts (%s)', 'next-template-hierarchy-lens' ),
					number_format_i18n( count( $parts ) )
				)
			),
		);
		$items = array();

		foreach ( $parts as $index => $part ) {
			$block = NTMHL_Template_Trace::PART_MISSING === $part['source'] || ! isset( $found[ $part['id'] ] ) ? null : $found[ $part['id'] ];

			if ( null === $block ) {
				$items[ (string) $index ] = array(
					'title' => self::name( $part['slug'], $part['slug'], null ) . sprintf( ' <span class="ntmhl-admin-bar__label is-missing">%s</span>', esc_html__( 'Not found', 'next-template-hierarchy-lens' ) ),
					'class' => 'is-missing',
				);
				continue;
			}

			$area  = '' !== (string) $block->area ? (string) $block->area : $part['area'];
			$title = self::name( self::title( $block ), $block->slug, self::status( $block, 'wp_template_part' ), isset( $areas[ $area ] ) ? $areas[ $area ] : $area );

			$items[ (string) $index ] = array(
				'title' => $title,
				'href'  => $can_edit ? NTMHL_Admin_Page::edit_url( $block->id, 'wp_template_part' ) : false,
			);
		}

		return array_merge( $nodes, self::items( 'parts', $items ) );
	}

	/**
	 * Returns the section "Patterns": the patterns rendered, with the file of
	 * the theme they were registered from (F7-3-4).
	 *
	 * @return array[]
	 */
	private static function patterns_section() {
		$slugs    = self::$trace->patterns();
		$registry = WP_Block_Patterns_Registry::get_instance();
		$files    = self::theme_pattern_files();
		$nodes    = array(
			self::group( 'patterns' ),
			self::heading(
				'patterns',
				sprintf(
					/* translators: %s: Number of patterns. */
					__( 'Patterns (%s)', 'next-template-hierarchy-lens' ),
					number_format_i18n( count( $slugs ) )
				)
			),
		);
		$items    = array();

		foreach ( $slugs as $index => $slug ) {
			$pattern = $registry->get_registered( $slug );

			if ( ! is_array( $pattern ) ) {
				$items[ (string) $index ] = array(
					'title' => self::name( $slug, $slug, null ) . sprintf( ' <span class="ntmhl-admin-bar__label is-missing">%s</span>', esc_html__( 'Not found', 'next-template-hierarchy-lens' ) ),
					'class' => 'is-missing',
				);
				continue;
			}

			$title = self::name( isset( $pattern['title'] ) ? (string) $pattern['title'] : $slug, $slug, null );
			$path  = isset( $files[ $slug ] ) ? $files[ $slug ] : '';
			if ( '' !== $path ) {
				$title .= sprintf( '<span class="ntmhl-admin-bar__path">%s</span>', self::code( $path ) );
			}

			$items[ (string) $index ] = array(
				'title' => $title,
				'class' => '' === $path ? '' : 'has-path',
			);
		}

		return array_merge( $nodes, self::items( 'patterns', $items ) );
	}

	/**
	 * Returns a group of the dropdown.
	 *
	 * @param string $section Section key.
	 * @return array
	 */
	private static function group( $section ) {
		return array(
			'id'     => self::NODE . '-' . $section,
			'parent' => self::NODE,
			'group'  => true,
			'meta'   => array( 'class' => 'ntmhl-admin-bar__section' ),
		);
	}

	/**
	 * Returns the heading of a section: not a link, muted.
	 *
	 * @param string $section Section key.
	 * @param string $text    Heading.
	 * @return array
	 */
	private static function heading( $section, $text ) {
		return array(
			'id'     => self::NODE . '-' . $section . '-heading',
			'parent' => self::NODE . '-' . $section,
			'title'  => esc_html( $text ),
			'meta'   => array( 'class' => 'ntmhl-admin-bar__heading' ),
		);
	}

	/**
	 * Returns the items of a section.
	 *
	 * @param string  $section Section key.
	 * @param array[] $items   Items by key, with `title` (escaped HTML), and
	 *                         optionally `href` and `class`.
	 * @return array[]
	 */
	private static function items( $section, array $items ) {
		$nodes = array();
		foreach ( $items as $key => $item ) {
			$nodes[] = array(
				'id'     => self::NODE . '-' . $section . '-' . $key,
				'parent' => self::NODE . '-' . $section,
				'title'  => $item['title'],
				'href'   => isset( $item['href'] ) ? $item['href'] : false,
				'meta'   => array( 'class' => trim( 'ntmhl-admin-bar__item ' . ( isset( $item['class'] ) ? $item['class'] : '' ) ) ),
			);
		}

		return $nodes;
	}

	/**
	 * Returns a title, slug, optional area and status label, as HTML.
	 *
	 * @param string      $title  Title.
	 * @param string      $slug   Slug.
	 * @param string|null $status Customization status, null for none.
	 * @param string      $area   Area of a template part, '' for none.
	 * @return string
	 */
	private static function name( $title, $slug, $status, $area = '' ) {
		$html = sprintf( '<span class="ntmhl-admin-bar__title">%1$s</span> %2$s', esc_html( $title ), self::code( $slug ) );

		if ( '' !== $area ) {
			$html .= ' ' . esc_html(
				sprintf(
					/* translators: %s: Area of a template part, e.g. "Header". */
					__( '(%s)', 'next-template-hierarchy-lens' ),
					$area
				)
			);
		}

		if ( null !== $status && NTMHL_Status_Resolver::is_edited( $status ) ) {
			$html .= sprintf(
				' <span class="%1$s">%2$s</span>',
				esc_attr( 'ntmhl-admin-bar__label is-' . $status ),
				esc_html( self::status_label( $status ) )
			);
		}

		return $html;
	}

	/**
	 * Returns where a block template comes from: a file of the theme, the
	 * database, or a plugin (F7-3-1).
	 *
	 * @param WP_Block_Template $block Block template.
	 * @return string HTML.
	 */
	private static function source( WP_Block_Template $block ) {
		if ( 'theme' === $block->source ) {
			$file = self::theme_file( $block->slug );

			return esc_html__( 'Source: theme file', 'next-template-hierarchy-lens' ) . ( '' === $file ? '' : ' ' . self::code( $file ) );
		}

		if ( 'plugin' === $block->source ) {
			$plugin = isset( $block->plugin ) && '' !== (string) $block->plugin ? (string) $block->plugin : (string) $block->theme;

			return esc_html(
				sprintf(
					/* translators: %s: Name of the plugin that registered a template. */
					__( 'Source: plugin %s', 'next-template-hierarchy-lens' ),
					$plugin
				)
			);
		}

		return esc_html__( 'Source: database', 'next-template-hierarchy-lens' );
	}

	/**
	 * Returns the file of a template in the theme, e.g.
	 * `templates/single.html`, or '' if the theme has none.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	private static function theme_file( $slug ) {
		$folders = get_block_theme_folders();
		$file    = $folders['wp_template'] . '/' . $slug . '.html';

		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $directory ) {
			if ( is_readable( $directory . '/' . $file ) ) {
				return $file;
			}
		}

		return '';
	}

	/**
	 * Returns the files of the patterns of the active theme and its parent,
	 * by slug, relative to the theme: e.g. `patterns/header.php`.
	 *
	 * The registry is not used: it drops the `filePath` of a pattern once it
	 * reads its content, that is once the pattern was rendered.
	 *
	 * @return string[]
	 */
	private static function theme_pattern_files() {
		$files = array();
		$theme = wp_get_theme();

		// The child theme first: WordPress registers its patterns first.
		foreach ( array_filter( array( $theme, $theme->parent() ) ) as $item ) {
			foreach ( $item->get_block_patterns() as $file => $pattern ) {
				if ( isset( $pattern['slug'] ) && is_string( $pattern['slug'] ) && ! isset( $files[ $pattern['slug'] ] ) ) {
					$files[ $pattern['slug'] ] = 'patterns/' . $file;
				}
			}
		}

		return $files;
	}

	/**
	 * Returns the active theme, and its parent for a child theme.
	 *
	 * @return string
	 */
	private static function theme_label() {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		if ( $parent instanceof WP_Theme ) {
			return sprintf(
				/* translators: 1: Name of the active theme. 2: Name of its parent theme. */
				__( 'Theme: %1$s (child theme of %2$s)', 'next-template-hierarchy-lens' ),
				$theme->get( 'Name' ),
				$parent->get( 'Name' )
			);
		}

		return sprintf(
			/* translators: %s: Name of the active theme. */
			__( 'Theme: %s', 'next-template-hierarchy-lens' ),
			$theme->get( 'Name' )
		);
	}

	/**
	 * Returns the templates or template parts with some slugs, by slug or id.
	 *
	 * @param string   $key       `slug` or `id`.
	 * @param string[] $slugs     Slugs.
	 * @param string   $post_type `wp_template` or `wp_template_part`.
	 * @return WP_Block_Template[]
	 */
	private static function templates_by( $key, array $slugs, $post_type ) {
		if ( array() === $slugs ) {
			return array();
		}

		$templates = array();
		foreach ( get_block_templates( array( 'slug__in' => array_values( array_unique( $slugs ) ) ), $post_type ) as $template ) {
			$templates[ $template->$key ] = $template;
		}

		return $templates;
	}

	/**
	 * Returns the status of a template or template part, after the
	 * `ntmhl_template_status` filter, as on the template hierarchy screen.
	 *
	 * @param WP_Block_Template $block     Block template.
	 * @param string            $post_type `wp_template` or `wp_template_part`.
	 * @return string
	 */
	private static function status( WP_Block_Template $block, $post_type ) {
		return NTMHL_Status_Resolver::filtered(
			array(
				'id'             => (string) $block->id,
				'slug'           => (string) $block->slug,
				'title'          => self::title( $block ),
				'source'         => (string) $block->source,
				'origin'         => (string) $block->origin,
				'has_theme_file' => ! empty( $block->has_theme_file ),
				'is_custom'      => ! empty( $block->is_custom ),
			),
			$post_type
		);
	}

	/**
	 * Returns the label of a status, e.g. "Customized".
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function status_label( $status ) {
		$labels = array_column( NTMHL_Entity_Fields::status_elements(), 'label', 'value' );

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Returns the title of a template, or its slug when it has none.
	 *
	 * @param WP_Block_Template $block Block template.
	 * @return string
	 */
	private static function title( WP_Block_Template $block ) {
		return '' !== (string) $block->title ? (string) $block->title : (string) $block->slug;
	}

	/**
	 * Returns a slug or a path, in monospace.
	 *
	 * @param string $text Slug or path.
	 * @return string
	 */
	private static function code( $text ) {
		return '<code class="ntmhl-admin-bar__code">' . esc_html( $text ) . '</code>';
	}
}
