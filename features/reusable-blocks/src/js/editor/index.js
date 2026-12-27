/**
 * Reusable Block editor script.
 *
 * Lets an editor pick a reusable block, filtered by the host language when
 * available, and embed it. The selected source is shown as a content-locked
 * preview: its blocks are loaded and rendered as controlled inner blocks that
 * cannot be selected or edited. The reusable block itself exposes native Group
 * controls. Their effective values are temporary local attributes hydrated
 * from the normalized source container plus saved instance overrides. The host
 * post stores the source reference and any non-empty override diff, never a copy
 * of the linked source content.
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
import { store as editorStore } from '@wordpress/editor';
import { useState, useEffect, useRef } from '@wordpress/element';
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
const REST_PATH = '/pwmisc/v1/reusable-blocks';

/**
 * Fetch reusable block options for the current post's language.
 *
 * @param {number|null} currentPostId Post being edited (for language scoping).
 * @return {{options: Array, loading: boolean}} Select options and load state.
 */
function useReusableBlockOptions( currentPostId ) {
	const [ options, setOptions ] = useState( [] );
	const [ loading, setLoading ] = useState( true );

	useEffect( () => {
		let cancelled = false;
		setLoading( true );

		apiFetch( {
			path: addQueryArgs(
				REST_PATH,
				currentPostId ? { post: currentPostId } : {}
			),
		} )
			.then( ( items ) => {
				if ( cancelled ) {
					return;
				}
				setOptions(
					( items || [] ).map( ( item ) => ( {
						value: String( item.id ),
						label: item.title || `#${ item.id }`,
					} ) )
				);
				setLoading( false );
			} )
			.catch( () => {
				if ( cancelled ) {
					return;
				}
				setOptions( [] );
				setLoading( false );
			} );

		return () => {
			cancelled = true;
		};
	}, [ currentPostId ] );

	return { options, loading };
}

/**
 * Placeholder shown when no reusable block has been selected yet.
 *
 * @param {Object}                          props
 * @param {boolean}                         props.loading  Whether options are still loading.
 * @param {Array}                           props.options  Select options.
 * @param {(...args: unknown[]) => unknown} props.onSelect Called with the chosen post ID.
 */
function SelectPlaceholder( { loading, options, onSelect } ) {
	const blockProps = useBlockProps();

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
							value && onSelect( parseInt( value, 10 ) )
						}
					/>
				) }
			</Placeholder>
		</div>
	);
}

/**
 * Load a reusable block's parsed blocks via REST.
 *
 * @param {number} refId     Source post ID.
 * @param {number} reloadKey Incremented to retry or reload the same source.
 * @return {{refId: number|null, resolved: boolean, failed: boolean, blocks: Array, signature: string}} Source state.
 */
function useSourceBlocks( refId, reloadKey ) {
	const [ source, setSource ] = useState( {
		refId: null,
		resolved: false,
		failed: false,
		blocks: [],
		signature: '',
	} );

	useEffect( () => {
		let cancelled = false;
		setSource( {
			refId,
			resolved: false,
			failed: false,
			blocks: [],
			signature: '',
		} );

		apiFetch( { path: `/wp/v2/${ POST_TYPE }/${ refId }?context=edit` } )
			.then( ( record ) => {
				if ( cancelled ) {
					return;
				}
				setSource( {
					refId,
					resolved: true,
					failed: false,
					blocks: parse( record?.content?.raw ?? '' ),
					signature: `${ refId }:${ record?.modified ?? '' }`,
				} );
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setSource( {
						refId,
						resolved: true,
						failed: true,
						blocks: [],
						signature: `${ refId }:error:${ reloadKey }`,
					} );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [ refId, reloadKey ] );

	return source;
}

/**
 * Build a complete local-attribute update, explicitly clearing absent keys.
 *
 * @param {Object} settings Effective Group settings.
 * @return {Object} Local attribute patch.
 */
function localSettingsPatch( settings = {} ) {
	const patch = {};

	GROUP_SETTING_KEYS.forEach( ( key ) => {
		patch[ key ] = Object.prototype.hasOwnProperty.call( settings, key )
			? settings[ key ]
			: undefined;
	} );

	return patch;
}

/**
 * Read the effective Group settings currently exposed to block supports.
 *
 * `tagName` has a block-metadata default, so include it when WordPress omits the
 * key from the raw attributes object.
 *
 * @param {Object} attributes Current block attributes.
 * @return {Object} Effective local Group settings.
 */
function currentGroupSettings( attributes ) {
	return {
		tagName: attributes.tagName || 'div',
		...filterGroupSettings( attributes ),
	};
}

/**
 * Linked, content-locked preview with Group controls on the outer block.
 *
 * @param {Object}                          props
 * @param {string}                          props.clientId      This block's client ID.
 * @param {Object}                          props.attributes    Current block attributes.
 * @param {(...args: unknown[]) => unknown} props.setAttributes Attribute setter.
 * @param {Array}                           props.options       Select options for re-selecting.
 */
function LinkedReusableBlock( {
	clientId,
	attributes,
	setAttributes,
	options,
} ) {
	const { ref: refId, overrides = {} } = attributes;
	const [ reloadKey, setReloadKey ] = useState( 0 );
	const source = useSourceBlocks( refId, reloadKey );

	const [ localBlocks, setLocalBlocks ] = useState( [] );
	const sourceBaseSettings = useRef( {} );
	const hydrationTarget = useRef( {} );
	const hydrating = useRef( false );
	const hydratedSignature = useRef( '' );
	const previousRef = useRef( refId );
	const localSettings = currentGroupSettings( attributes );
	const requestStartSettings = useRef( localSettings );
	const [ sourceContainerClassName, setSourceContainerClassName ] =
		useState( 'wp-block-group' );
	const localSettingsSignature = JSON.stringify(
		GROUP_SETTING_KEYS.map( ( key ) => localSettings[ key ] )
	);

	// Clear source-derived temporary state as soon as the reference changes.
	// Persisted overrides are cleared by the source-selection handlers.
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
		setAttributes( {
			overrides: undefined,
			...localSettingsPatch(),
		} );
	}, [ refId, setAttributes ] );

	// Hydrate Group support attributes and the controlled preview whenever the
	// selected source resolves or its modified timestamp changes.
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
		const editorBaseSettings = source.failed
			? state.baseSettings
			: { tagName: 'div', ...state.baseSettings };
		let editorEffectiveSettings = source.failed
			? state.effectiveSettings
			: { tagName: 'div', ...state.effectiveSettings };
		let pendingChanges = {};

		if ( ! source.failed ) {
			const pending = mergePendingLocalSettings(
				editorEffectiveSettings,
				requestStartSettings.current,
				localSettings
			);
			editorEffectiveSettings = pending.effectiveSettings;
			pendingChanges = pending.pendingChanges;
		}

		sourceBaseSettings.current = editorBaseSettings;
		hydratedSignature.current = source.signature;
		hydrationTarget.current = editorEffectiveSettings;
		// Always pause capture for the hydration commit. Local metadata defaults
		// can already equal the effective value while representing a saved null
		// deletion marker, so visual equality must not skip this guard.
		hydrating.current = true;
		setLocalBlocks( state.previewBlocks );
		setSourceContainerClassName(
			state.sourceContainerClassName || 'wp-block-group'
		);
		requestStartSettings.current = editorEffectiveSettings;

		const hydratedAttributes = localSettingsPatch(
			editorEffectiveSettings
		);

		if ( Object.keys( pendingChanges ).length ) {
			const nextOverrides = diffGroupSettings(
				editorEffectiveSettings,
				editorBaseSettings,
				overrides
			);

			if ( shouldSaveOverrides( nextOverrides, overrides ) ) {
				hydratedAttributes.overrides = nextOverrides;
			}
		}

		setAttributes( hydratedAttributes );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ source.signature, source.resolved ] );

	// Capture only user changes to the local Group settings. A hydration target
	// guard absorbs the setAttributes render used to seed native controls.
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
		// The saved override object is deliberately not watched: this effect is
		// driven only by local Group settings after source hydration.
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

	// Every source preview block is disabled. The reusable outer block remains
	// the only selectable Group-like control target.
	const order = useSelect(
		( select ) => select( blockEditorStore ).getBlockOrder( clientId ),
		[ clientId ]
	);
	const getClientIdsOfDescendants = useSelect(
		( select ) => select( blockEditorStore ).getClientIdsOfDescendants,
		[]
	);
	const { setBlockEditingMode } = useDispatch( blockEditorStore );

	useEffect( () => {
		if ( ! order || ! order.length || ! setBlockEditingMode ) {
			return;
		}

		order.forEach( ( rootId ) => {
			setBlockEditingMode( rootId, 'disabled' );
			( getClientIdsOfDescendants( [ rootId ] ) || [] ).forEach(
				( descendantId ) =>
					setBlockEditingMode( descendantId, 'disabled' )
			);
		} );
	}, [ order, getClientIdsOfDescendants, setBlockEditingMode ] );

	const TagName = attributes.tagName || 'div';
	const changeSource = ( nextRef ) => {
		setAttributes( nextLinkedSource( nextRef ) );
	};
	const reloadSource = () => {
		requestStartSettings.current = localSettings;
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
					<div
						style={ {
							display: 'flex',
							flexDirection: 'column',
							gap: '16px',
						} }
					>
						<SelectControl
							label={ __(
								'Linked block',
								'presswow-miscellaneous'
							) }
							value={ String( refId ) }
							options={ options }
							onChange={ ( value ) =>
								value && changeSource( parseInt( value, 10 ) )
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
					</div>
				</PanelBody>
			</InspectorControls>

			<InspectorControls group="advanced">
				<SelectControl
					label={ __( 'HTML element', 'presswow-miscellaneous' ) }
					value={ TagName }
					options={ [
						{ label: 'Default (<div>)', value: 'div' },
						{ label: '<header>', value: 'header' },
						{ label: '<main>', value: 'main' },
						{ label: '<section>', value: 'section' },
						{ label: '<article>', value: 'article' },
						{ label: '<aside>', value: 'aside' },
						{ label: '<footer>', value: 'footer' },
					] }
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
			{ source.resolved && 0 === localBlocks.length && (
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

/**
 * Block edit component.
 *
 * @param {Object}                          props               Block props.
 * @param {Object}                          props.attributes    Block attributes.
 * @param {(...args: unknown[]) => unknown} props.setAttributes Attribute setter.
 * @param {string}                          props.clientId      Block client ID.
 */
function Edit( { attributes, setAttributes, clientId } ) {
	const { ref, overrides } = attributes;
	const currentPostId = useSelect(
		( select ) => select( editorStore ).getCurrentPostId(),
		[]
	);
	const { options, loading } = useReusableBlockOptions( currentPostId );

	if ( ! ref ) {
		return (
			<SelectPlaceholder
				loading={ loading }
				options={ options }
				onSelect={ ( id ) => setAttributes( nextLinkedSource( id ) ) }
			/>
		);
	}

	return (
		<LinkedReusableBlock
			clientId={ clientId }
			attributes={ { ...attributes, overrides: overrides || {} } }
			setAttributes={ setAttributes }
			options={ options }
		/>
	);
}

registerBlockType( metadata.name, {
	icon,
	edit: Edit,
	// Dynamic block: save no source markup. The server flattens a sole Group or
	// Columns container and wraps every other non-empty source shape in a Group.
	save: () => null,
} );
