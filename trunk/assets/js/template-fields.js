/**
 * JavaScript parts of the template fields of NExT Template Hierarchy Lens.
 *
 * The editor imports this script module through the Entity Fields API of
 * WordPress 7.2 and merges its default export, which maps field ids to the
 * properties that cannot be declared in PHP (`getValue`, `render`, `sort`),
 * into the field definitions registered in PHP.
 *
 * It is a plain ES module, without a build step: the WordPress packages are
 * read from `window.wp` when the fields render, as the editor has loaded
 * them by then.
 *
 * Everything shown here is computed in PHP, in the `ntmhl` REST field of
 * templates and template parts (SPEC 7.2). This module only displays it.
 * Template parts only use the status field (SPEC F5).
 */

/** Statuses in display order, as NTMHL_Status_Resolver::all(). */
const STATUS_ORDER = [ 'theme', 'plugin', 'customized', 'user' ];

/** Statuses that get a badge: the templates stored in the database. */
const BADGE_STATUSES = [ 'customized', 'user' ];

/** Indentation of one level of the tree, in em (SPEC F3-2). */
const INDENT_EM = 1.25;

/** Related post types shown before "and N more" (SPEC F3-5). */
const MAX_RELATED = 3;

/**
 * Groups seen so far, by heading. DataViews sorts groups with the values of
 * the group field, which are the headings: this map gives the order of a
 * heading back. It is filled by `getValue`, which DataViews calls on both
 * items before it compares them.
 *
 * @type {Map<string, {order: number, sort: string}>}
 */
const groupsByLabel = new Map();

/**
 * Shortcut to `createElement` of the editor.
 *
 * @param {...*} args Arguments of `createElement`.
 * @return {Element} The element.
 */
function el( ...args ) {
	return window.wp.element.createElement( ...args );
}

/**
 * Returns the translation functions, with a passthrough fallback.
 *
 * Call sites use `__()` and `_n()` with a literal domain, so that
 * `wp i18n make-pot` finds the strings.
 *
 * @return {Object} `__`, `_n` and `sprintf`.
 */
function i18n() {
	return window.wp.i18n;
}

/**
 * Compares two strings by code point, as PHP `strcmp()` does on the sort
 * keys. `localeCompare()` would ignore the separators of the keys.
 *
 * @param {string} a First string.
 * @param {string} b Second string.
 * @return {number} Negative, zero or positive.
 */
function compareCodePoints( a, b ) {
	if ( a === b ) {
		return 0;
	}
	return a < b ? -1 : 1;
}

/**
 * Applies the sort direction to a comparison.
 *
 * @param {number} difference Ascending comparison.
 * @param {string} direction  `asc` or `desc`.
 * @return {number} The comparison in that direction.
 */
function inDirection( difference, direction ) {
	return 'desc' === direction ? -difference : difference;
}

/**
 * Returns the status of a template.
 *
 * @param {Object} item Template record.
 * @return {string} Status, or an empty string.
 */
function getStatus( item ) {
	return item?.ntmhl?.status ?? '';
}

/**
 * Returns the title of a template, as the title field of core shows it.
 *
 * @param {Object} item Template record.
 * @return {string} The title, or the slug without a title.
 */
function getTitle( item ) {
	const title = item?.title?.rendered || item?.title?.raw || '';
	const decode = window.wp.htmlEntities?.decodeEntities;
	const decoded = decode ? decode( title ) : title;

	return decoded || item?.slug || '';
}

/**
 * Returns the "Last modified" text of a template, for the badge tooltip.
 *
 * @param {Object} item Template record.
 * @return {string|undefined} The text, or undefined without a date.
 */
function getLastModified( item ) {
	const { date } = window.wp;
	if ( ! item?.modified || ! date?.dateI18n ) {
		return undefined;
	}

	const { __, sprintf } = i18n();
	const format = date.getSettings?.()?.formats?.datetime || 'Y-m-d H:i';

	return sprintf(
		/* translators: %s: Date and time of the last change. */
		__( 'Last modified: %s', 'next-template-hierarchy-lens' ),
		date.dateI18n( format, item.modified )
	);
}

/**
 * Renders the badge of an edited template, nothing for an unchanged one.
 *
 * @param {Object} props       Field render props.
 * @param {Object} props.item  Template record.
 * @param {Object} props.field Normalized field, with the `elements` declared in PHP.
 * @return {Element|null} The badge.
 */
function StatusBadge( { item, field } ) {
	const status = getStatus( item );
	if ( ! BADGE_STATUSES.includes( status ) ) {
		return null;
	}

	const label =
		field?.elements?.find( ( element ) => element.value === status )
			?.label ?? status;

	return el(
		'span',
		{
			className: `ntmhl-badge is-${ status }`,
			title: getLastModified( item ),
		},
		label
	);
}

/**
 * Returns the ancestors to show before the title: the missing ones after
 * the nearest existing ancestor. That ancestor has its own row above, which
 * already shows the ancestors before it.
 *
 * @param {Object[]} ancestors Ancestors, from the root.
 * @return {Object[]} The missing ancestors to show.
 */
function getMissingAncestors( ancestors ) {
	const list = Array.isArray( ancestors ) ? ancestors : [];
	let start = 0;
	list.forEach( ( ancestor, index ) => {
		if ( ancestor.exists ) {
			start = index + 1;
		}
	} );
	return list.slice( start );
}

/**
 * Renders the post types a shared taxonomy belongs to (SPEC F3-5).
 *
 * @param {Object[]} postTypes Related post types, posts first.
 * @return {Element|null} The text.
 */
function RelatedPostTypes( { postTypes } ) {
	if ( ! postTypes?.length ) {
		return null;
	}

	const { __, _n, sprintf } = i18n();
	/* translators: Separator of a list of post types, e.g. "Posts, News". */
	const separator = __( ', ', 'next-template-hierarchy-lens' );
	const labels = postTypes.map( ( postType ) => postType.label );
	const shown = labels.slice( 0, MAX_RELATED ).join( separator );
	const rest = labels.length - MAX_RELATED;

	const list =
		rest > 0
			? sprintf(
					/* translators: 1: Post types, e.g. "Posts, News, Events". 2: Number of other post types. */
					_n(
						'%1$s and %2$d more',
						'%1$s and %2$d more',
						rest,
						'next-template-hierarchy-lens'
					),
					shown,
					rest
			  )
			: shown;

	return el(
		'span',
		{
			className: 'ntmhl-tree__related',
			title: rest > 0 ? labels.join( separator ) : undefined,
		},
		sprintf(
			/* translators: %s: Post types a taxonomy belongs to, e.g. "Posts, News". */
			__( 'Related: %s', 'next-template-hierarchy-lens' ),
			list
		)
	);
}

/**
 * Renders a template as a node of the tree: indented by its depth, after
 * its missing ancestors, with its title and slug (SPEC F3-2).
 *
 * @param {Object} props      Field render props.
 * @param {Object} props.item Template record.
 * @return {Element} The node.
 */
function TreeNode( { item } ) {
	const node = item?.ntmhl;
	const depth = node?.depth ?? 0;
	const { __, sprintf } = i18n();

	const missing = getMissingAncestors( node?.ancestors ).map( ( ancestor ) =>
		el(
			'span',
			{ key: ancestor.slug, className: 'ntmhl-tree__missing' },
			sprintf(
				/* translators: %s: Slug of a template that does not exist, e.g. "archive-news". */
				__( '(not created) %s', 'next-template-hierarchy-lens' ),
				ancestor.slug
			),
			el( 'span', { 'aria-hidden': true }, ' › ' )
		)
	);

	return el(
		'span',
		{
			className: 'ntmhl-tree',
			style: { paddingInlineStart: `${ depth * INDENT_EM }em` },
		},
		el(
			'span',
			{ className: 'ntmhl-visually-hidden' },
			sprintf(
				/* translators: %d: Level in the template hierarchy, 1 for the top. */
				__( 'Hierarchy level %d', 'next-template-hierarchy-lens' ),
				depth + 1
			)
		),
		depth > 0 &&
			el(
				'span',
				{ className: 'ntmhl-tree__branch', 'aria-hidden': true },
				'└'
			),
		// In a narrow column, the parts wrap after the branch, never inside
		// the title and slug.
		el(
			'span',
			{ className: 'ntmhl-tree__body' },
			...missing,
			el(
				'span',
				{ className: 'ntmhl-tree__name' },
				el(
					'span',
					{ className: 'ntmhl-tree__title' },
					getTitle( item )
				),
				el(
					'code',
					{ className: 'ntmhl-tree__slug' },
					item?.slug ?? ''
				)
			),
			'shared-tax' === node?.group?.key &&
				el( RelatedPostTypes, { postTypes: node.related_post_types } )
		)
	);
}

/**
 * Returns the heading of the group of a template, and remembers its order.
 *
 * @param {Object} item Template record.
 * @return {string} The heading.
 */
function getGroupLabel( item ) {
	const group = item?.ntmhl?.group;
	if ( ! group?.label ) {
		return '';
	}

	groupsByLabel.set( group.label, group );
	return group.label;
}

/**
 * Compares two group headings by the order of their groups (SPEC 5.2).
 *
 * @param {string} a         First heading.
 * @param {string} b         Second heading.
 * @param {string} direction `asc` or `desc`.
 * @return {number} Negative, zero or positive.
 */
function compareGroups( a, b, direction ) {
	const groupA = groupsByLabel.get( a );
	const groupB = groupsByLabel.get( b );
	// Headings of unknown groups last, as the "Other" group.
	let difference = ( groupA?.order ?? 999 ) - ( groupB?.order ?? 999 );

	if ( 0 === difference ) {
		// Post type groups share an order: then by label, as the PHP sort.
		difference = ( groupA?.sort ?? a ).localeCompare(
			groupB?.sort ?? b,
			undefined,
			{ numeric: true, sensitivity: 'base' }
		);
	}
	return inDirection( difference, direction );
}

/**
 * Returns the tooltip of the fallback: the whole chain, from the template
 * itself, with whether each template exists (SPEC F4).
 *
 * @param {Object} item Template record.
 * @return {string} The tooltip.
 */
function getFallbackChain( item ) {
	const { __, sprintf } = i18n();
	const chain = [
		{ slug: item?.slug ?? '', exists: true },
		...( item?.ntmhl?.fallback?.chain ?? [] ),
	]
		.map( ( { slug, exists } ) => `${ slug } ${ exists ? '✓' : '✗' }` )
		.join( ' › ' );

	return sprintf(
		/* translators: %s: Templates in the order WordPress looks for them, e.g. "taxonomy-genre ✓ › taxonomy ✗ › archive ✓". */
		__(
			'Order of use (✓ exists, ✗ not created): %s',
			'next-template-hierarchy-lens'
		),
		chain
	);
}

/**
 * Renders the next template WordPress would use (SPEC F4).
 *
 * @param {Object} props      Field render props.
 * @param {Object} props.item Template record.
 * @return {Element|null} The slug of the fallback.
 */
function Fallback( { item } ) {
	const next = item?.ntmhl?.fallback?.next;
	if ( ! next ) {
		return null;
	}

	return el(
		'code',
		{ className: 'ntmhl-fallback', title: getFallbackChain( item ) },
		next
	);
}

export default {
	ntmhl_status: {
		getValue: ( { item } ) => getStatus( item ),
		render: StatusBadge,
		// Receives the values of two items, not the items.
		sort: ( a, b, direction ) =>
			inDirection(
				STATUS_ORDER.indexOf( a ) - STATUS_ORDER.indexOf( b ),
				direction
			),
	},
	ntmhl_tree: {
		getValue: ( { item } ) => item?.ntmhl?.sort_key ?? '',
		render: TreeNode,
		sort: ( a, b, direction ) =>
			inDirection( compareCodePoints( a, b ), direction ),
	},
	ntmhl_group: {
		getValue: ( { item } ) => getGroupLabel( item ),
		sort: compareGroups,
	},
	ntmhl_fallback: {
		getValue: ( { item } ) => item?.ntmhl?.fallback?.next ?? '',
		render: Fallback,
	},
};
