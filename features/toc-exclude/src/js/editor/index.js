/**
 * TOC Exclude — Editor script.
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
import { listView } from '@wordpress/icons';

addFilter(
	'blocks.registerBlockType',
	'pwmisc/toc-exclude-heading-attribute',
	( settings, name ) =>
		name !== 'core/heading'
			? settings
			: {
					...settings,
					attributes: {
						...settings.attributes,
						excludeFromToc: { type: 'boolean', default: false },
					},
				}
);

addFilter(
	'editor.BlockEdit',
	'pwmisc/toc-exclude-heading-no-auto-anchor',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			if ( props.name !== 'core/heading' ) {
				return <BlockEdit { ...props } />;
			}
			const filteredSetAttributes = ( next ) => {
				if (
					next &&
					Object.hasOwn( next, 'anchor' ) &&
					! props.attributes?.anchor &&
					! Object.hasOwn( next, 'excludeFromToc' )
				) {
					const { anchor: _ignored, ...rest } = next;
					void _ignored;
					return Object.keys( rest ).length
						? props.setAttributes( rest )
						: undefined;
				}
				return props.setAttributes( next );
			};
			return (
				<>
					<BlockEdit
						{ ...props }
						setAttributes={ filteredSetAttributes }
					/>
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
								checked={ Boolean(
									props.attributes.excludeFromToc
								) }
								onChange={ ( excludeFromToc ) =>
									props.setAttributes( { excludeFromToc } )
								}
							/>
						</PanelBody>
					</InspectorControls>
				</>
			);
		},
		'withTocExcludeHeading'
	),
	1
);

const stripHeadingMarkup = ( content ) => {
	if ( ! content.includes( '<' ) && ! content.includes( '&' ) ) {
		return content;
	}
	const div = document.createElement( 'div' );
	div.innerHTML = content;
	return div.textContent || '';
};

const generateHeadingAnchor = ( content ) =>
	content
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.replace( /[^\p{L}\p{N}]+/gu, '-' )
		.toLowerCase()
		.replace( /(^-+)|(-+$)/g, '' );

const reserveAnchor = ( base, used ) => {
	if ( ! base ) {
		return '';
	}
	let anchor = base;
	let suffix = 2;
	while ( used[ anchor ] ) {
		anchor = `${ base }-${ suffix++ }`;
	}
	used[ anchor ] = true;
	return anchor;
};

function collectVisibleHeadings( blocks, maxLevel = 6, used = {} ) {
	const headings = [];
	for ( const block of blocks ) {
		if ( block.name === 'core/heading' ) {
			const level = block.attributes.level || 2;
			const explicit = block.attributes.anchor || '';
			if ( block.attributes.excludeFromToc ) {
				if ( explicit ) {
					used[ explicit ] = true;
				}
			} else {
				const content = stripHeadingMarkup(
					block.attributes.content || ''
				).trim();
				if ( content ) {
					const anchor =
						explicit ||
						reserveAnchor( generateHeadingAnchor( content ), used );
					if ( explicit ) {
						used[ explicit ] = true;
					}
					if ( level <= maxLevel && anchor ) {
						headings.push( { content, level, anchor } );
					}
				}
			}
		}
		if ( block.innerBlocks?.length ) {
			headings.push(
				...collectVisibleHeadings( block.innerBlocks, maxLevel, used )
			);
		}
	}
	return headings;
}

function linearToNestedHeadingList( headings ) {
	const result = [];
	const stack = [];
	for ( const heading of headings ) {
		const entry = { heading, children: [] };
		while (
			stack.length &&
			stack[ stack.length - 1 ].heading.level >= heading.level
		) {
			stack.pop();
		}
		( stack.length ? stack[ stack.length - 1 ].children : result ).push(
			entry
		);
		stack.push( entry );
	}
	return result;
}

function TableOfContentsList( { nodes, ordered } ) {
	const Tag = ordered ? 'ol' : 'ul';
	return nodes.map( ( { heading, children } ) => (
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
	) );
}

function TocEdit( { attributes, setAttributes } ) {
	const { ordered = true, maxLevel = 6 } = attributes;
	const blockProps = useBlockProps();
	const allBlocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks(),
		[]
	);
	const nestedHeadings = useMemo(
		() =>
			linearToNestedHeadingList(
				collectVisibleHeadings( allBlocks, maxLevel )
			),
		[ allBlocks, maxLevel ]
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
				{ nestedHeadings.length === 0 ? (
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

addFilter(
	'blocks.registerBlockType',
	'pwmisc/toc-exclude-override-toc',
	( settings, name ) =>
		name !== 'core/table-of-contents'
			? settings
			: { ...settings, edit: TocEdit, save: () => null }
);

if (
	window.pwmiscTocExclude?.shouldRegisterFallbackToc !== false &&
	! getBlockType( 'core/table-of-contents' )
) {
	registerBlockType( 'core/table-of-contents', {
		icon: listView,
		edit: TocEdit,
		save: () => null,
	} );
}
