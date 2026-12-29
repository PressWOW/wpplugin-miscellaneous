/**
 * Group Alignment — Editor script.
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
const WIDTH_MARKS = [
	{ value: 25, label: '25%' },
	{ value: 33, label: '' },
	{ value: 50, label: '50%' },
	{ value: 66, label: '' },
	{ value: 75, label: '75%' },
];
const isSideAligned = ( { name, attributes } ) =>
	name === BLOCK_NAME &&
	( attributes.align === 'left' || attributes.align === 'right' );

addFilter(
	'blocks.registerBlockType',
	'pwmisc/group-alignment-attribute',
	( settings, name ) =>
		name !== BLOCK_NAME
			? settings
			: {
					...settings,
					attributes: {
						...settings.attributes,
						sideAlignWidth: {
							type: 'number',
							default: DEFAULT_WIDTH,
						},
					},
				}
);

addFilter(
	'editor.BlockEdit',
	'pwmisc/group-alignment-controls',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) =>
			! isSideAligned( props ) ? (
				<BlockEdit { ...props } />
			) : (
				<>
					<BlockEdit { ...props } />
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
								value={
									props.attributes.sideAlignWidth ||
									DEFAULT_WIDTH
								}
								onChange={ ( sideAlignWidth ) =>
									props.setAttributes( { sideAlignWidth } )
								}
								min={ 20 }
								max={ 80 }
								step={ 1 }
								marks={ WIDTH_MARKS }
							/>
						</PanelBody>
					</InspectorControls>
				</>
			),
		'withGroupAlignmentControls'
	)
);

addFilter(
	'editor.BlockListBlock',
	'pwmisc/group-alignment-editor-style',
	createHigherOrderComponent(
		( BlockListBlock ) => ( props ) =>
			! isSideAligned( props ) ? (
				<BlockListBlock { ...props } />
			) : (
				<BlockListBlock
					{ ...props }
					wrapperProps={ {
						...props.wrapperProps,
						style: {
							...props.wrapperProps?.style,
							maxWidth: `${
								props.attributes.sideAlignWidth || DEFAULT_WIDTH
							}%`,
						},
					} }
				/>
			),
		'withGroupAlignmentEditorStyle'
	)
);
