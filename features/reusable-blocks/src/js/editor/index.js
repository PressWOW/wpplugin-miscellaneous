/**
 * Reusable Block editor script.
 *
 * @package
 */

import { registerBlockType, parse } from '@wordpress/blocks';
import {
	useBlockProps,
	useInnerBlocksProps,
	BlockControls,
	InspectorControls,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	Flex,
	Placeholder,
	SelectControl,
	Spinner,
	Notice,
	ToolbarGroup,
	ToolbarButton,
	PanelBody,
	Button,
} from '@wordpress/components';
import { useSelect, useDispatch } from '@wordpress/data';
import { useEntityRecord, store as coreStore } from '@wordpress/core-data';
import { store as editorStore } from '@wordpress/editor';
import { useState, useEffect, useMemo, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __ } from '@wordpress/i18n';
import { layout as icon } from '@wordpress/icons';

import metadata from '../../../blocks/reusable-block/block.json';
import { GROUP_SETTING_KEYS, filterGroupSettings } from './overrides';
import {
	createFailedSourceState,
	deriveSourceState,
	diffGroupSettings,
	mergePendingLocalSettings,
	nextLinkedSource,
	shouldHydrateSource,
	shouldSaveOverrides,
} from './state';

const POST_TYPE = 'pwmisc_reuse_block';
const TAG_OPTIONS = [
	{ label: 'Default (<div>)', value: 'div' },
	...[ 'header', 'main', 'section', 'article', 'aside', 'footer' ].map(
		( tag ) => ( { label: `<${ tag }>`, value: tag } )
	),
];

const localSettingsPatch = ( settings = {} ) =>
	Object.fromEntries(
		GROUP_SETTING_KEYS.map( ( key ) => [
			key,
			Object.hasOwn( settings, key ) ? settings[ key ] : undefined,
		] )
	);

const currentGroupSettings = ( attributes ) => ( {
	tagName: attributes.tagName || 'div',
	...filterGroupSettings( attributes ),
} );

function useReusableBlockOptions( currentPostId ) {
	const [ state, setState ] = useState( { options: [], loading: true } );

	useEffect( () => {
		let cancelled = false;
		setState( ( prev ) => ( { ...prev, loading: true } ) );
		apiFetch( {
			path: addQueryArgs(
				'/pwmisc/v1/reusable-blocks',
				currentPostId ? { post: currentPostId } : {}
			),
		} )
			.then( ( items ) => {
				if ( ! cancelled ) {
					setState( {
						options: ( items || [] ).map( ( item ) => ( {
							value: String( item.id ),
							label: item.title || `#${ item.id }`,
						} ) ),
						loading: false,
					} );
				}
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setState( { options: [], loading: false } );
				}
			} );
		return () => {
			cancelled = true;
		};
	}, [ currentPostId ] );

	return state;
}

function useSourceBlocks( refId, reloadKey ) {
	const { record, hasResolved, status } = useEntityRecord(
		'postType',
		POST_TYPE,
		refId,
		{ enabled: Boolean( refId ) }
	);
	const failed = hasResolved && ( status === 'ERROR' || ! record );
	const rawContent = record?.content?.raw ?? '';
	const modified = record?.modified_gmt || record?.modified || '';

	return useMemo( () => {
		const signature = hasResolved
			? `${ refId }:${ failed ? 'error' : modified }:${ reloadKey }`
			: '';
		return {
			refId,
			resolved: hasResolved,
			failed,
			blocks: hasResolved && ! failed ? parse( rawContent ) : [],
			signature,
		};
	}, [ refId, hasResolved, failed, rawContent, modified, reloadKey ] );
}

function LinkedReusableBlock( {
	clientId,
	attributes,
	setAttributes,
	options,
} ) {
	const { ref: refId, overrides = {} } = attributes;
	const [ reloadKey, setReloadKey ] = useState( 0 );
	const source = useSourceBlocks( refId, reloadKey );
	const { invalidateResolution } = useDispatch( coreStore );
	const { setBlockEditingMode, __unstableMarkNextChangeAsNotPersistent } =
		useDispatch( blockEditorStore );

	const [ localBlocks, setLocalBlocks ] = useState( [] );
	const [ sourceContainerClassName, setSourceContainerClassName ] =
		useState( 'wp-block-group' );
	const sourceBaseSettings = useRef( {} );
	const hydrationTarget = useRef( {} );
	const hydrating = useRef( false );
	const hydratedSignature = useRef( '' );
	const previousRef = useRef( refId );
	const localSettings = currentGroupSettings( attributes );
	const requestStartSettings = useRef( localSettings );
	const localSettingsSignature = JSON.stringify(
		GROUP_SETTING_KEYS.map( ( key ) => localSettings[ key ] )
	);

	useEffect( () => {
		if ( previousRef.current === refId ) {
			return;
		}
		previousRef.current = refId;
		sourceBaseSettings.current = {};
		hydratedSignature.current = '';
		hydrationTarget.current = {};
		hydrating.current = true;
		requestStartSettings.current = { tagName: 'div' };
		setLocalBlocks( [] );
		setSourceContainerClassName( 'wp-block-group' );
		setAttributes( { overrides: undefined, ...localSettingsPatch() } );
	}, [ refId, setAttributes ] );

	useEffect( () => {
		if (
			source.refId !== refId ||
			! shouldHydrateSource(
				hydratedSignature.current,
				source.signature,
				source.resolved
			)
		) {
			return;
		}

		const state = source.failed
			? createFailedSourceState( overrides )
			: deriveSourceState( source.blocks, overrides );
		const base = source.failed
			? state.baseSettings
			: { tagName: 'div', ...state.baseSettings };
		let effective = source.failed
			? state.effectiveSettings
			: { tagName: 'div', ...state.effectiveSettings };
		let pendingChanges = {};

		if ( ! source.failed ) {
			const pending = mergePendingLocalSettings(
				effective,
				requestStartSettings.current,
				localSettings
			);
			effective = pending.effectiveSettings;
			pendingChanges = pending.pendingChanges;
		}

		sourceBaseSettings.current = base;
		hydratedSignature.current = source.signature;
		hydrationTarget.current = effective;
		hydrating.current = true;
		setLocalBlocks( state.previewBlocks );
		setSourceContainerClassName(
			state.sourceContainerClassName || 'wp-block-group'
		);
		requestStartSettings.current = effective;

		const hydratedAttributes = localSettingsPatch( effective );
		if ( Object.keys( pendingChanges ).length ) {
			const nextOverrides = diffGroupSettings(
				effective,
				base,
				overrides
			);
			if ( shouldSaveOverrides( nextOverrides, overrides ) ) {
				hydratedAttributes.overrides = nextOverrides;
			}
		} else {
			__unstableMarkNextChangeAsNotPersistent();
		}
		setAttributes( hydratedAttributes );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ source.signature, source.resolved ] );

	useEffect( () => {
		if (
			source.refId !== refId ||
			! source.resolved ||
			source.failed ||
			hydratedSignature.current !== source.signature
		) {
			return;
		}
		if ( hydrating.current ) {
			if (
				! shouldSaveOverrides( localSettings, hydrationTarget.current )
			) {
				hydrating.current = false;
			}
			return;
		}
		const nextOverrides = diffGroupSettings(
			localSettings,
			sourceBaseSettings.current,
			overrides
		);
		if ( shouldSaveOverrides( nextOverrides, overrides ) ) {
			setAttributes( { overrides: nextOverrides } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ localSettingsSignature, source.failed, source.signature ] );

	const blockProps = useBlockProps( {
		className: `${ sourceContainerClassName } pwrb-reusable-block`,
	} );
	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		value: localBlocks,
		onInput: setLocalBlocks,
		onChange: setLocalBlocks,
		templateLock: 'all',
		renderAppender: false,
	} );

	const { order, getClientIdsOfDescendants } = useSelect(
		( select ) => {
			const editor = select( blockEditorStore );
			return {
				order: editor.getBlockOrder( clientId ),
				getClientIdsOfDescendants: editor.getClientIdsOfDescendants,
			};
		},
		[ clientId ]
	);

	useEffect( () => {
		if ( ! order?.length || ! setBlockEditingMode ) {
			return;
		}
		order.forEach( ( rootId ) => {
			setBlockEditingMode( rootId, 'disabled' );
			( getClientIdsOfDescendants( [ rootId ] ) || [] ).forEach( ( id ) =>
				setBlockEditingMode( id, 'disabled' )
			);
		} );
	}, [ order, getClientIdsOfDescendants, setBlockEditingMode ] );

	const TagName = attributes.tagName || 'div';
	const reloadSource = () => {
		requestStartSettings.current = localSettings;
		invalidateResolution( 'getEntityRecord', [
			'postType',
			POST_TYPE,
			refId,
		] );
		setReloadKey( ( current ) => current + 1 );
	};

	return (
		<>
			<BlockControls>
				<ToolbarGroup>
					<ToolbarButton
						onClick={ () =>
							setAttributes( {
								ref: undefined,
								overrides: undefined,
								...localSettingsPatch(),
							} )
						}
					>
						{ __( 'Change', 'presswow-miscellaneous' ) }
					</ToolbarButton>
				</ToolbarGroup>
			</BlockControls>

			<InspectorControls>
				<PanelBody
					title={ __( 'Reusable Block', 'presswow-miscellaneous' ) }
					initialOpen
				>
					<Flex direction="column" gap={ 4 } align="stretch">
						<SelectControl
							label={ __(
								'Linked block',
								'presswow-miscellaneous'
							) }
							value={ String( refId ) }
							options={ options }
							onChange={ ( value ) =>
								value &&
								setAttributes(
									nextLinkedSource( parseInt( value, 10 ) )
								)
							}
						/>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							href={ `post.php?post=${ refId }&action=edit` }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'Edit source', 'presswow-miscellaneous' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							onClick={ reloadSource }
						>
							{ __( 'Reload preview', 'presswow-miscellaneous' ) }
						</Button>
						<p className="pwrb-hint">
							{ __(
								'Use this block’s Group controls for instance settings. Preview content is managed centrally in the source.',
								'presswow-miscellaneous'
							) }
						</p>
					</Flex>
				</PanelBody>
			</InspectorControls>

			<InspectorControls group="advanced">
				<SelectControl
					label={ __( 'HTML element', 'presswow-miscellaneous' ) }
					value={ TagName }
					options={ TAG_OPTIONS }
					onChange={ ( tagName ) => setAttributes( { tagName } ) }
				/>
			</InspectorControls>

			{ source.resolved && localBlocks.length > 0 && (
				<TagName { ...innerBlocksProps } />
			) }
			{ ! source.resolved && (
				<div { ...blockProps }>
					<Spinner />
				</div>
			) }
			{ source.resolved && localBlocks.length === 0 && (
				<div { ...blockProps }>
					<Notice status="warning" isDismissible={ false }>
						<Flex
							align="center"
							justify="space-between"
							gap={ 3 }
							wrap
						>
							<span>
								{ __(
									'The linked reusable block is empty or unavailable.',
									'presswow-miscellaneous'
								) }
							</span>
							<Button
								variant="secondary"
								onClick={ reloadSource }
							>
								{ __( 'Retry', 'presswow-miscellaneous' ) }
							</Button>
						</Flex>
					</Notice>
				</div>
			) }
		</>
	);
}

function Edit( { attributes, setAttributes, clientId } ) {
	const currentPostId = useSelect(
		( select ) => select( editorStore ).getCurrentPostId(),
		[]
	);
	const { options, loading } = useReusableBlockOptions( currentPostId );
	const blockProps = useBlockProps();

	if ( ! attributes.ref ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ icon }
					label={ __( 'Reusable Block', 'presswow-miscellaneous' ) }
					instructions={ __(
						'Select a reusable block to embed. It stays linked and updates when the source changes.',
						'presswow-miscellaneous'
					) }
				>
					{ loading ? (
						<Spinner />
					) : (
						<SelectControl
							label={ __(
								'Reusable block',
								'presswow-miscellaneous'
							) }
							hideLabelFromVision
							value=""
							options={ [
								{
									value: '',
									label: options.length
										? __(
												'Select a reusable block…',
												'presswow-miscellaneous'
											)
										: __(
												'No reusable blocks found for this language',
												'presswow-miscellaneous'
											),
									disabled: ! options.length,
								},
								...options,
							] }
							onChange={ ( value ) =>
								value &&
								setAttributes(
									nextLinkedSource( parseInt( value, 10 ) )
								)
							}
						/>
					) }
				</Placeholder>
			</div>
		);
	}

	return (
		<LinkedReusableBlock
			clientId={ clientId }
			attributes={ {
				...attributes,
				overrides: attributes.overrides || {},
			} }
			setAttributes={ setAttributes }
			options={ options }
		/>
	);
}

registerBlockType( metadata.name, { icon, edit: Edit, save: () => null } );
