/**
 * TOC Exclude — Editor script.
 *
 * 1. Extends core/heading with an "Exclude from Table of Contents" toggle
 *    in the Advanced section.
 * 2. Overrides core/table-of-contents edit component via blocks.registerBlockType
 *    filter — works whether the block comes from the Gutenberg plugin or our
 *    fallback PHP registration.
 *
 * @package
 */

import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import {
	InspectorControls,
	useBlockProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	Flex,
	PanelBody,
	ToggleControl,
	RangeControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { getBlockType, registerBlockType } from '@wordpress/blocks';

/* ─────────────────────────────────────────────────────────────────────────────
 * Part 1: Extend core/heading with excludeFromToc attribute
 * ───────────────────────────────────────────────────────────────────────────── */

/**
 * Add excludeFromToc attribute to the Heading block without overriding its core edit UI.
 */
addFilter(
	'blocks.registerBlockType',
	'pwmisc/toc-exclude-heading-attribute',
	( settings, name ) => {
		if ( name !== 'core/heading' ) {
			return settings;
		}

		return {
			...settings,
			attributes: {
				...settings.attributes,
				excludeFromToc: {
					type: 'boolean',
					default: false,
				},
			},
		};
	}
);

/**
 * Strip core's auto-generated anchor updates from inside core/heading while keeping
 * core's toolbars, heading levels, block bindings, and manual HTML anchor edits intact.
 */
addFilter(
	'editor.BlockEdit',
	'pwmisc/toc-exclude-heading-no-auto-anchor',
	createHigherOrderComponent( ( BlockEdit ) => {
		return ( props ) => {
			if ( props.name !== 'core/heading' ) {
				return <BlockEdit { ...props } />;
			}

			const filteredSetAttributes = ( nextAttributes ) => {
				if (
					nextAttributes &&
					Object.prototype.hasOwnProperty.call(
						nextAttributes,
						'anchor'
					) &&
					! props.attributes?.anchor &&
					! Object.prototype.hasOwnProperty.call(
						nextAttributes,
						'excludeFromToc'
					)
				) {
					const { anchor: ignoredAnchor, ...rest } = nextAttributes;
					void ignoredAnchor;

					if ( Object.keys( rest ).length === 0 ) {
						return;
					}

					return props.setAttributes( rest );
				}

				return props.setAttributes( nextAttributes );
			};

			return (
				<BlockEdit
					{ ...props }
					setAttributes={ filteredSetAttributes }
				/>
			);
		};
	}, 'withHeadingNoAutoAnchor' ),
	1
);

/**
 * Add toggle in the Heading block's settings sidebar.
 */
addFilter(
	'editor.BlockEdit',
	'pwmisc/toc-exclude-heading-controls',
	createHigherOrderComponent( ( BlockEdit ) => {
		return ( props ) => {
			if ( props.name !== 'core/heading' ) {
				return <BlockEdit { ...props } />;
			}

			const { attributes, setAttributes } = props;

			return (
				<>
					<BlockEdit { ...props } />
					<InspectorControls>
						<PanelBody
							title={ __(
								'Table of Contents',
								'presswow-miscellaneous'
							) }
							initialOpen
						>
							<ToggleControl
								label={ __(
									'Exclude from Table of Contents',
									'presswow-miscellaneous'
								) }
								help={ __(
									'Hide this heading from all Table of Contents blocks.',
									'presswow-miscellaneous'
								) }
								checked={ !! attributes.excludeFromToc }
								onChange={ ( value ) =>
									setAttributes( { excludeFromToc: value } )
								}
							/>
						</PanelBody>
					</InspectorControls>
				</>
			);
		};
	}, 'withTocExcludeHeadingControls' )
);

/* ─────────────────────────────────────────────────────────────────────────────
 * Part 2: Heading collection utilities
 * ───────────────────────────────────────────────────────────────────────────── */

/**
 * Recursively collect visible heading blocks (not excluded).
 *
 * @param {Array}  blocks      Block instances from the editor store.
 * @param {number} maxLevel    Maximum heading level to include.
 * @param {Object} usedAnchors Anchors already used in this content render.
 * @return {Array} Flat list of { content, level, anchor } objects.
 */
function collectVisibleHeadings( blocks, maxLevel = 6, usedAnchors = {} ) {
	const headings = [];

	for ( const block of blocks ) {
		if ( block.name === 'core/heading' ) {
			const level = block.attributes.level || 2;
			const explicitAnchor = block.attributes.anchor || '';

			if ( block.attributes.excludeFromToc ) {
				if ( explicitAnchor ) {
					usedAnchors[ explicitAnchor ] = true;
				}
			} else {
				const content = stripHeadingMarkup(
					block.attributes.content || ''
				);

				if ( content.trim() ) {
					const anchor =
						explicitAnchor ||
						reserveAnchor(
							generateHeadingAnchor( content ),
							usedAnchors
						);

					if ( explicitAnchor ) {
						usedAnchors[ explicitAnchor ] = true;
					}

					if ( level <= maxLevel && anchor ) {
						headings.push( {
							content: content.trim(),
							level,
							anchor,
						} );
					}
				}
			}
		}

		if ( block.innerBlocks && block.innerBlocks.length ) {
			headings.push(
				...collectVisibleHeadings(
					block.innerBlocks,
					maxLevel,
					usedAnchors
				)
			);
		}
	}

	return headings;
}

/**
 * Remove markup from heading content.
 *
 * @param {string} content Heading content.
 * @return {string} Plain text.
 */
function stripHeadingMarkup( content ) {
	const container = document.createElement( 'div' );
	container.innerHTML = content;

	return container.textContent || container.innerText || '';
}

/**
 * Generate a frontend-style base anchor for editor preview links.
 *
 * @param {string} content Heading text.
 * @return {string} Base anchor.
 */
function generateHeadingAnchor( content ) {
	return content
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.replace( /[^\p{L}\p{N}]+/gu, '-' )
		.toLowerCase()
		.replace( /(^-+)|(-+$)/g, '' );
}

/**
 * Reserve a generated anchor with a numeric suffix when needed.
 *
 * @param {string} baseAnchor  Base anchor.
 * @param {Object} usedAnchors Anchors already used in this content render.
 * @return {string} Unique anchor.
 */
function reserveAnchor( baseAnchor, usedAnchors ) {
	if ( ! baseAnchor ) {
		return '';
	}

	let anchor = baseAnchor;
	let suffix = 2;

	while ( usedAnchors[ anchor ] ) {
		anchor = `${ baseAnchor }-${ suffix }`;
		suffix += 1;
	}

	usedAnchors[ anchor ] = true;

	return anchor;
}

/**
 * Convert a flat heading list into a nested tree structure.
 *
 * @param {Array} headings Flat list of { content, level, anchor } objects.
 * @return {Array} Nested tree where each node has { heading, children }.
 */
function linearToNestedHeadingList( headings ) {
	const result = [];
	const stack = [];

	for ( const heading of headings ) {
		const entry = { heading, children: [] };

		while (
			stack.length > 0 &&
			stack[ stack.length - 1 ].heading.level >= heading.level
		) {
			stack.pop();
		}

		if ( stack.length === 0 ) {
			result.push( entry );
		} else {
			stack[ stack.length - 1 ].children.push( entry );
		}

		stack.push( entry );
	}

	return result;
}

/**
 * Render a nested heading tree as list items.
 *
 * @param {Object}  props
 * @param {Array}   props.nodes   Nested heading tree nodes.
 * @param {boolean} props.ordered Use ordered list for nested children.
 */
function TableOfContentsList( { nodes, ordered } ) {
	const Tag = ordered ? 'ol' : 'ul';

	return nodes.map( ( node ) => {
		const { heading, children } = node;

		return (
			<li key={ heading.anchor }>
				<a
					className="wp-block-table-of-contents__entry"
					href={ `#${ heading.anchor }` }
					onClick={ ( event ) => event.preventDefault() }
				>
					{ heading.content }
				</a>
				{ children.length > 0 && (
					<Tag>
						<TableOfContentsList
							nodes={ children }
							ordered={ ordered }
						/>
					</Tag>
				) }
			</li>
		);
	} );
}

/* ─────────────────────────────────────────────────────────────────────────────
 * Part 3: Override core/table-of-contents edit component
 * ───────────────────────────────────────────────────────────────────────────── */

/**
 * Replace the edit component for core/table-of-contents with our own.
 *
 * Uses blocks.registerBlockType which fires synchronously when the block is
 * registered — before the editor parses saved content — avoiding the
 * "unexpected content" validation error that domReady caused.
 *
 * Also sets save to return null (dynamic block) so the editor never expects
 * static HTML in the saved content.
 */
addFilter(
	'blocks.registerBlockType',
	'pwmisc/toc-exclude-override-toc',
	( settings, name ) => {
		if ( name !== 'core/table-of-contents' ) {
			return settings;
		}

		return {
			...settings,
			edit: TocEdit,
			save: () => null,
		};
	}
);

/**
 * Custom edit component for the Table of Contents block.
 *
 * @param {Object}                          props               Block edit props.
 * @param {Object}                          props.attributes    Block attributes.
 * @param {(...args: unknown[]) => unknown} props.setAttributes Attribute setter.
 */
function TocEdit( { attributes, setAttributes } ) {
	const { ordered = true } = attributes;
	const maxLevel = attributes.maxLevel ?? 6;

	const blockProps = useBlockProps();

	const allBlocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks(),
		[]
	);

	const headings = useMemo(
		() => collectVisibleHeadings( allBlocks, maxLevel ),
		[ allBlocks, maxLevel ]
	);

	const nestedHeadings = useMemo(
		() => linearToNestedHeadingList( headings ),
		[ headings ]
	);

	const ListTag = ordered ? 'ol' : 'ul';

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'presswow-miscellaneous' ) }>
					<Flex direction="column" gap={ 4 } align="stretch">
						<ToggleControl
							label={ __(
								'Ordered list',
								'presswow-miscellaneous'
							) }
							checked={ ordered }
							onChange={ ( value ) =>
								setAttributes( { ordered: value } )
							}
						/>
						<RangeControl
							label={ __(
								'Include headings down to level',
								'presswow-miscellaneous'
							) }
							value={ maxLevel }
							onChange={ ( value ) =>
								setAttributes( { maxLevel: value } )
							}
							min={ 1 }
							max={ 6 }
						/>
					</Flex>
				</PanelBody>
			</InspectorControls>
			<nav { ...blockProps }>
				{ headings.length === 0 ? (
					<p>
						{ __(
							'No headings were found on this page.',
							'presswow-miscellaneous'
						) }
					</p>
				) : (
					<ListTag>
						<TableOfContentsList
							nodes={ nestedHeadings }
							ordered={ ordered }
						/>
					</ListTag>
				) }
			</nav>
		</>
	);
}

/* ─────────────────────────────────────────────────────────────────────────────
 * Part 4: Fallback client-side block registration
 * ───────────────────────────────────────────────────────────────────────────── */

/**
 * Register core/table-of-contents client-side when no other script has.
 *
 * This runs at module evaluation time (before the editor parses content),
 * ensuring the block is known to the editor from the start. When the
 * Gutenberg plugin is active, it registers the block first and our
 * blocks.registerBlockType filter (Part 3) handles the override instead.
 */
if (
	window.pwmiscTocExclude?.shouldRegisterFallbackToc !== false &&
	! getBlockType( 'core/table-of-contents' )
) {
	registerBlockType( 'core/table-of-contents', {
		edit: TocEdit,
		save: () => null,
	} );
}
