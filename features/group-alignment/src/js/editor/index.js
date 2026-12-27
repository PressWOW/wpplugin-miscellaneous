/**
 * Group Alignment — Editor script.
 *
 * Adds a width slider to the Group block inspector panel when aligned left or right.
 * The width is stored as a block attribute and applied via inline style.
 *
 * @package
 */

import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, RangeControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const BLOCK_NAME = 'core/group';
const DEFAULT_WIDTH = 50;

/**
 * Add sideAlignWidth attribute to the Group block.
 */
addFilter(
	'blocks.registerBlockType',
	'pwmisc/group-alignment-attribute',
	( settings, name ) => {
		if ( name !== BLOCK_NAME ) {
			return settings;
		}

		return {
			...settings,
			attributes: {
				...settings.attributes,
				sideAlignWidth: {
					type: 'number',
					default: DEFAULT_WIDTH,
				},
			},
		};
	}
);

/**
 * Add width slider to Inspector Controls when Group block is aligned left or right.
 */
addFilter(
	'editor.BlockEdit',
	'pwmisc/group-alignment-controls',
	createHigherOrderComponent( ( BlockEdit ) => {
		return ( props ) => {
			if ( props.name !== BLOCK_NAME ) {
				return <BlockEdit { ...props } />;
			}

			const { attributes, setAttributes } = props;
			const { align, sideAlignWidth } = attributes;
			const isSideAligned = align === 'left' || align === 'right';

			return (
				<>
					<BlockEdit { ...props } />
					{ isSideAligned && (
						<InspectorControls>
							<PanelBody
								title={ __(
									'Side Alignment',
									'presswow-miscellaneous'
								) }
								initialOpen
							>
								<RangeControl
									label={ __(
										'Width',
										'presswow-miscellaneous'
									) }
									help={ __(
										'Percentage of the container width.',
										'presswow-miscellaneous'
									) }
									value={ sideAlignWidth || DEFAULT_WIDTH }
									onChange={ ( value ) =>
										setAttributes( {
											sideAlignWidth: value,
										} )
									}
									min={ 20 }
									max={ 80 }
									step={ 1 }
									marks={ [
										{ value: 25, label: '25%' },
										{ value: 33, label: '' },
										{ value: 50, label: '50%' },
										{ value: 66, label: '' },
										{ value: 75, label: '75%' },
									] }
								/>
							</PanelBody>
						</InspectorControls>
					) }
				</>
			);
		};
	}, 'withGroupAlignmentControls' )
);

/**
 * Apply width to the editor block wrapper when aligned left or right.
 */
addFilter(
	'editor.BlockListBlock',
	'pwmisc/group-alignment-editor-style',
	createHigherOrderComponent( ( BlockListBlock ) => {
		return ( props ) => {
			if ( props.name !== BLOCK_NAME ) {
				return <BlockListBlock { ...props } />;
			}

			const { attributes } = props;
			const { align, sideAlignWidth } = attributes;

			if ( align !== 'left' && align !== 'right' ) {
				return <BlockListBlock { ...props } />;
			}

			const width = sideAlignWidth || DEFAULT_WIDTH;

			return (
				<BlockListBlock
					{ ...props }
					wrapperProps={ {
						...props.wrapperProps,
						style: {
							...( props.wrapperProps?.style || {} ),
							maxWidth: `${ width }%`,
						},
					} }
				/>
			);
		};
	}, 'withGroupAlignmentEditorStyle' )
);
