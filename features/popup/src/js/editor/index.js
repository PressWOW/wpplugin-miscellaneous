/**
 * Popup — Gutenberg editor sidebar panels.
 *
 * @package
 */

import { __ } from '@wordpress/i18n';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import {
	useEntityProp,
	useEntityRecords,
	store as coreStore,
} from '@wordpress/core-data';
import {
	SelectControl,
	ToggleControl,
	TextControl,
	CheckboxControl,
	FormTokenField,
	Flex,
} from '@wordpress/components';
import { registerPlugin } from '@wordpress/plugins';
import { useState, useMemo } from '@wordpress/element';
import PopupStylePanels from './style-panels';

const POST_TYPE = 'pwmisc_popup';
const EXCLUDED_TARGET_TYPES = new Set( [
	POST_TYPE,
	'attachment',
	'wp_block',
	'wp_template',
	'wp_template_part',
	'wp_navigation',
] );

const SHOW_ON_OPTIONS = [
	{ label: __( 'All Pages', 'presswow-miscellaneous' ), value: 'all_pages' },
	{
		label: __( 'Homepage Only', 'presswow-miscellaneous' ),
		value: 'homepage_only',
	},
	{
		label: __( 'Specific Pages', 'presswow-miscellaneous' ),
		value: 'specific_pages',
	},
	{
		label: __( 'Specific Post Types', 'presswow-miscellaneous' ),
		value: 'specific_post_types',
	},
	{
		label: __( 'URL Parameter', 'presswow-miscellaneous' ),
		value: 'url_parameter',
	},
];

const FREQUENCY_OPTIONS = [
	{
		label: __( 'Every Visit', 'presswow-miscellaneous' ),
		value: 'every_visit',
	},
	{
		label: __( 'Once Per Session', 'presswow-miscellaneous' ),
		value: 'once_per_session',
	},
	{
		label: __( 'Once Per Day', 'presswow-miscellaneous' ),
		value: 'once_per_day',
	},
	{
		label: __( 'Once Per Week', 'presswow-miscellaneous' ),
		value: 'once_per_week',
	},
	{ label: __( 'Once Ever', 'presswow-miscellaneous' ), value: 'once_ever' },
];

const REOPEN_MODE_OPTIONS = [
	{
		label: __(
			'Show again on the next eligible page load until closed again',
			'presswow-miscellaneous'
		),
		value: 'next_eligible_page_load',
	},
	{
		label: __(
			'Require the trigger condition again before it can reopen',
			'presswow-miscellaneous'
		),
		value: 'match_trigger_again',
	},
];

const DISPLAY_TOGGLES = [
	[
		'_pwmisc_popup_show_overlay',
		__( 'Show background overlay', 'presswow-miscellaneous' ),
	],
	[
		'_pwmisc_popup_show_close_button',
		__( 'Show close button', 'presswow-miscellaneous' ),
	],
	[
		'_pwmisc_popup_close_on_outside',
		__( 'Close on outside click', 'presswow-miscellaneous' ),
	],
];

const AUTOMATIC_TRIGGERS = [
	{
		key: 'time_delay',
		label: __( 'Time Delay', 'presswow-miscellaneous' ),
		field: {
			metaKey: '_pwmisc_popup_time_delay',
			label: __( 'Delay (seconds)', 'presswow-miscellaneous' ),
			defaultValue: 5,
			fallback: 0,
			min: 0,
			max: 3600,
		},
	},
	{
		key: 'user_activity',
		label: __( 'User Activity', 'presswow-miscellaneous' ),
		field: {
			metaKey: '_pwmisc_popup_activity_delay',
			label: __(
				'Delay after activity (seconds)',
				'presswow-miscellaneous'
			),
			defaultValue: 0,
			fallback: 0,
			min: 0,
			max: 3600,
		},
	},
	{
		key: 'exit_intent',
		label: __( 'Exit Intent', 'presswow-miscellaneous' ),
	},
	{
		key: 'scroll_percent',
		label: __( 'Scroll Position', 'presswow-miscellaneous' ),
		field: {
			metaKey: '_pwmisc_popup_scroll_percent',
			label: __( 'Scroll percentage', 'presswow-miscellaneous' ),
			defaultValue: 50,
			fallback: 50,
			min: 1,
			max: 100,
		},
	},
];

const formatTitle = ( post ) => post.title?.rendered || `#${ post.id }`;

function PageSearch( { selectedIds, onChange } ) {
	const [ searchTerm, setSearchTerm ] = useState( '' );
	const { records: searchResults } = useEntityRecords(
		'postType',
		'page',
		{ search: searchTerm, per_page: 20, _fields: 'id,title' },
		{ enabled: searchTerm.length >= 2 }
	);
	const { records: selectedPosts } = useEntityRecords(
		'postType',
		'page',
		{ include: selectedIds, per_page: 100, _fields: 'id,title' },
		{ enabled: Boolean( selectedIds?.length ) }
	);

	const results = searchResults || [];
	const selected = selectedPosts || [];
	const allPosts = [ ...selected, ...results ];

	return (
		<FormTokenField
			label={ __( 'Pages', 'presswow-miscellaneous' ) }
			value={ selected.map( formatTitle ) }
			suggestions={ results.map( formatTitle ) }
			onInputChange={ setSearchTerm }
			onChange={ ( tokens ) =>
				onChange(
					tokens
						.map(
							( token ) =>
								allPosts.find(
									( post ) => formatTitle( post ) === token
								)?.id
						)
						.filter( Boolean )
				)
			}
			__experimentalExpandOnFocus
		/>
	);
}

function PostTypeCheckboxes( { selected, onChange } ) {
	const allTypes = useSelect(
		( select ) => select( coreStore ).getPostTypes( { per_page: -1 } ),
		[]
	);
	const postTypes = useMemo(
		() =>
			( allTypes || [] ).filter(
				( pt ) => pt.viewable && ! EXCLUDED_TARGET_TYPES.has( pt.slug )
			),
		[ allTypes ]
	);

	return (
		<Flex direction="column" gap={ 2 } align="stretch">
			{ postTypes.map( ( pt ) => (
				<CheckboxControl
					key={ pt.slug }
					label={ pt.labels?.name || pt.slug }
					checked={ selected.includes( pt.slug ) }
					onChange={ () =>
						onChange(
							selected.includes( pt.slug )
								? selected.filter(
										( item ) => item !== pt.slug
									)
								: [ ...selected, pt.slug ]
						)
					}
				/>
			) ) }
		</Flex>
	);
}

function PopupPanelsContent() {
	const [ meta, setRawMeta ] = useEntityProp( 'postType', POST_TYPE, 'meta' );
	// Pass the full merged meta snapshot so core-data's undo manager records
	// complete `to` states when multiple meta keys are edited before Undo/Redo.
	const setMeta = ( patch ) => setRawMeta( { ...( meta || {} ), ...patch } );
	const get = ( key ) => meta?.[ key ];
	const set = ( key, value ) => setMeta( { [ key ]: value } );

	const triggers = get( '_pwmisc_popup_triggers' ) || [ 'time_delay' ];
	const hasTrigger = ( key ) => triggers.includes( key );
	const toggleTrigger = ( key ) => {
		const updated = hasTrigger( key )
			? triggers.filter( ( item ) => item !== key )
			: [ ...triggers, key ];
		set(
			'_pwmisc_popup_triggers',
			updated.length ? updated : [ 'time_delay' ]
		);
	};

	const showOn = get( '_pwmisc_popup_show_on' ) || 'all_pages';
	const requireClose = get( '_pwmisc_popup_require_close' ) ?? true;

	return (
		<>
			<PluginDocumentSettingPanel
				name="pwmisc-popup-display"
				title={ __( 'Popup settings', 'presswow-miscellaneous' ) }
				className="pwmisc-popup-panel"
			>
				<Flex direction="column" gap={ 4 } align="stretch">
					{ DISPLAY_TOGGLES.map( ( [ key, label ] ) => (
						<ToggleControl
							key={ key }
							label={ label }
							checked={ get( key ) ?? true }
							onChange={ ( next ) => set( key, next ) }
						/>
					) ) }
				</Flex>
			</PluginDocumentSettingPanel>

			<PopupStylePanels meta={ meta } setMeta={ setMeta } />

			<PluginDocumentSettingPanel
				name="pwmisc-popup-triggers"
				title={ __( 'Triggers', 'presswow-miscellaneous' ) }
				className="pwmisc-popup-panel"
			>
				<Flex direction="column" gap={ 4 } align="stretch">
					<p
						className="components-base-control__help"
						style={ { margin: 0 } }
					>
						{ __(
							'The popup shows when any selected condition is met.',
							'presswow-miscellaneous'
						) }
					</p>
					{ AUTOMATIC_TRIGGERS.map( ( { key, label, field } ) => (
						<div key={ key }>
							<CheckboxControl
								label={ label }
								checked={ hasTrigger( key ) }
								onChange={ () => toggleTrigger( key ) }
							/>
							{ field && hasTrigger( key ) && (
								<TextControl
									label={ field.label }
									type="number"
									value={
										get( field.metaKey ) ??
										field.defaultValue
									}
									min={ field.min }
									max={ field.max }
									onChange={ ( v ) =>
										set(
											field.metaKey,
											v
												? parseInt( v, 10 )
												: field.fallback
										)
									}
								/>
							) }
						</div>
					) ) }
					<Flex direction="column" gap={ 2 } align="stretch">
						<CheckboxControl
							label={ __( 'Anchor', 'presswow-miscellaneous' ) }
							checked={ hasTrigger( 'anchor' ) }
							onChange={ () => toggleTrigger( 'anchor' ) }
						/>
						{ hasTrigger( 'anchor' ) && (
							<TextControl
								label={ __(
									'Anchor',
									'presswow-miscellaneous'
								) }
								help={ __(
									'Enter a fragment with or without #. Matching links always open this popup, even after dismissal or a frequency limit. Page and language targeting still apply.',
									'presswow-miscellaneous'
								) }
								value={ get( '_pwmisc_popup_anchor' ) || '' }
								onChange={ ( v ) =>
									set( '_pwmisc_popup_anchor', v )
								}
							/>
						) }
					</Flex>
				</Flex>
			</PluginDocumentSettingPanel>

			<PluginDocumentSettingPanel
				name="pwmisc-popup-targeting"
				title={ __( 'Targeting', 'presswow-miscellaneous' ) }
				className="pwmisc-popup-panel"
			>
				<Flex direction="column" gap={ 4 } align="stretch">
					<SelectControl
						label={ __( 'Show On', 'presswow-miscellaneous' ) }
						value={ showOn }
						options={ SHOW_ON_OPTIONS }
						onChange={ ( v ) => set( '_pwmisc_popup_show_on', v ) }
					/>
					{ showOn === 'specific_pages' && (
						<PageSearch
							selectedIds={
								get( '_pwmisc_popup_specific_pages' ) || []
							}
							onChange={ ( ids ) =>
								set( '_pwmisc_popup_specific_pages', ids )
							}
						/>
					) }
					{ showOn === 'specific_post_types' && (
						<PostTypeCheckboxes
							selected={
								get( '_pwmisc_popup_specific_post_types' ) || []
							}
							onChange={ ( v ) =>
								set( '_pwmisc_popup_specific_post_types', v )
							}
						/>
					) }
					{ showOn === 'url_parameter' && (
						<>
							<TextControl
								label={ __(
									'Parameter Name',
									'presswow-miscellaneous'
								) }
								value={
									get( '_pwmisc_popup_url_param_name' ) || ''
								}
								onChange={ ( v ) =>
									set( '_pwmisc_popup_url_param_name', v )
								}
							/>
							<TextControl
								label={ __(
									'Parameter Value (optional)',
									'presswow-miscellaneous'
								) }
								help={ __(
									'Leave empty to match any value.',
									'presswow-miscellaneous'
								) }
								value={
									get( '_pwmisc_popup_url_param_value' ) || ''
								}
								onChange={ ( v ) =>
									set( '_pwmisc_popup_url_param_value', v )
								}
							/>
						</>
					) }
				</Flex>
			</PluginDocumentSettingPanel>

			<PluginDocumentSettingPanel
				name="pwmisc-popup-frequency"
				title={ __( 'Frequency & Priority', 'presswow-miscellaneous' ) }
				className="pwmisc-popup-panel"
			>
				<Flex direction="column" gap={ 4 } align="stretch">
					<SelectControl
						label={ __(
							'Display Frequency',
							'presswow-miscellaneous'
						) }
						help={ __(
							'How often automatic triggers show this popup to the same visitor. Anchor links always open it.',
							'presswow-miscellaneous'
						) }
						value={
							get( '_pwmisc_popup_frequency' ) ||
							'once_per_session'
						}
						options={ FREQUENCY_OPTIONS }
						onChange={ ( v ) =>
							set( '_pwmisc_popup_frequency', v )
						}
					/>
					<ToggleControl
						label={ __(
							'Require Active Close',
							'presswow-miscellaneous'
						) }
						help={ __(
							'For automatic triggers, the popup reappears on eligible page loads until actively closed. Anchor links do not create this pending state.',
							'presswow-miscellaneous'
						) }
						checked={ requireClose }
						onChange={ ( v ) =>
							set( '_pwmisc_popup_require_close', v )
						}
					/>
					{ requireClose && (
						<SelectControl
							label={ __(
								'Reopen Mode',
								'presswow-miscellaneous'
							) }
							value={
								get(
									'_pwmisc_popup_require_close_reopen_mode'
								) || 'next_eligible_page_load'
							}
							options={ REOPEN_MODE_OPTIONS }
							onChange={ ( v ) =>
								set(
									'_pwmisc_popup_require_close_reopen_mode',
									v
								)
							}
						/>
					) }
					<TextControl
						label={ __( 'Priority', 'presswow-miscellaneous' ) }
						help={ __(
							'Lower numbers take priority for automatic popups and shared anchors. Anchor links can replace the visible popup. Only one popup is visible at a time.',
							'presswow-miscellaneous'
						) }
						type="number"
						value={ get( '_pwmisc_popup_priority' ) ?? 10 }
						min={ 1 }
						max={ 100 }
						onChange={ ( v ) =>
							set(
								'_pwmisc_popup_priority',
								v ? parseInt( v, 10 ) : 10
							)
						}
					/>
				</Flex>
			</PluginDocumentSettingPanel>
		</>
	);
}

function PopupSettingsPanels() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	return postType === POST_TYPE ? <PopupPanelsContent /> : null;
}

registerPlugin( 'pwmisc-popup', {
	render: PopupSettingsPanels,
	icon: null,
} );
