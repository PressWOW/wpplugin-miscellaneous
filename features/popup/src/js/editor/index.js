/**
 * Popup — Gutenberg editor sidebar panels.
 *
 * Registers document sidebar panels for popup settings:
 * behavior, styles, triggers, targeting, and frequency.
 *
 * @package
 */

import { __ } from '@wordpress/i18n';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { useEntityProp, store as coreStore } from '@wordpress/core-data';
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

/**
 * Hook to read/write a single meta key.
 */
function usePopupMeta() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );

	const get = ( key ) => meta?.[ key ];
	const set = ( key, value ) => setMeta( { [ key ]: value } );

	return { get, set, meta, setMeta };
}

/* ── Display Panel ───────────────────────────────────────── */

function DisplayPanel() {
	const { get, set, meta, setMeta } = usePopupMeta();
	return (
		<>
			<PluginDocumentSettingPanel
				name="pwmisc-popup-display"
				title={ __( 'Popup settings', 'presswow-miscellaneous' ) }
				className="pwmisc-popup-panel"
			>
				<Flex direction="column" gap={ 4 } align="stretch">
					<ToggleControl
						label={ __(
							'Show background overlay',
							'presswow-miscellaneous'
						) }
						checked={ get( '_pwmisc_popup_show_overlay' ) ?? true }
						onChange={ ( next ) =>
							set( '_pwmisc_popup_show_overlay', next )
						}
					/>
					<ToggleControl
						label={ __(
							'Show close button',
							'presswow-miscellaneous'
						) }
						checked={
							get( '_pwmisc_popup_show_close_button' ) ?? true
						}
						onChange={ ( next ) =>
							set( '_pwmisc_popup_show_close_button', next )
						}
					/>
					<ToggleControl
						label={ __(
							'Close on outside click',
							'presswow-miscellaneous'
						) }
						checked={
							get( '_pwmisc_popup_close_on_outside' ) ?? true
						}
						onChange={ ( next ) =>
							set( '_pwmisc_popup_close_on_outside', next )
						}
					/>
				</Flex>
			</PluginDocumentSettingPanel>
			<PopupStylePanels meta={ meta } setMeta={ setMeta } />
		</>
	);
}

/* ── Triggers Panel ──────────────────────────────────────── */

function TriggersPanel() {
	const { get, set } = usePopupMeta();

	const triggers = get( '_pwmisc_popup_triggers' ) || [ 'time_delay' ];
	const hasTrigger = ( t ) => triggers.includes( t );

	const toggleTrigger = ( t ) => {
		const updated = hasTrigger( t )
			? triggers.filter( ( x ) => x !== t )
			: [ ...triggers, t ];
		set(
			'_pwmisc_popup_triggers',
			updated.length ? updated : [ 'time_delay' ]
		);
	};

	return (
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

				<CheckboxControl
					label={ __( 'Time Delay', 'presswow-miscellaneous' ) }
					checked={ hasTrigger( 'time_delay' ) }
					onChange={ () => toggleTrigger( 'time_delay' ) }
				/>
				{ hasTrigger( 'time_delay' ) && (
					<TextControl
						label={ __(
							'Delay (seconds)',
							'presswow-miscellaneous'
						) }
						type="number"
						value={ get( '_pwmisc_popup_time_delay' ) ?? 5 }
						min={ 0 }
						max={ 3600 }
						onChange={ ( v ) =>
							set(
								'_pwmisc_popup_time_delay',
								v ? parseInt( v, 10 ) : 0
							)
						}
					/>
				) }

				<CheckboxControl
					label={ __( 'User Activity', 'presswow-miscellaneous' ) }
					checked={ hasTrigger( 'user_activity' ) }
					onChange={ () => toggleTrigger( 'user_activity' ) }
				/>
				{ hasTrigger( 'user_activity' ) && (
					<TextControl
						label={ __(
							'Delay after activity (seconds)',
							'presswow-miscellaneous'
						) }
						type="number"
						value={ get( '_pwmisc_popup_activity_delay' ) ?? 0 }
						min={ 0 }
						max={ 3600 }
						onChange={ ( v ) =>
							set(
								'_pwmisc_popup_activity_delay',
								v ? parseInt( v, 10 ) : 0
							)
						}
					/>
				) }

				<CheckboxControl
					label={ __( 'Exit Intent', 'presswow-miscellaneous' ) }
					checked={ hasTrigger( 'exit_intent' ) }
					onChange={ () => toggleTrigger( 'exit_intent' ) }
				/>

				<CheckboxControl
					label={ __( 'Scroll Position', 'presswow-miscellaneous' ) }
					checked={ hasTrigger( 'scroll_percent' ) }
					onChange={ () => toggleTrigger( 'scroll_percent' ) }
				/>
				{ hasTrigger( 'scroll_percent' ) && (
					<TextControl
						label={ __(
							'Scroll percentage',
							'presswow-miscellaneous'
						) }
						type="number"
						value={ get( '_pwmisc_popup_scroll_percent' ) ?? 50 }
						min={ 1 }
						max={ 100 }
						onChange={ ( v ) =>
							set(
								'_pwmisc_popup_scroll_percent',
								v ? parseInt( v, 10 ) : 50
							)
						}
					/>
				) }
				<Flex direction="column" gap={ 2 } align="stretch">
					<CheckboxControl
						label={ __( 'Anchor', 'presswow-miscellaneous' ) }
						checked={ hasTrigger( 'anchor' ) }
						onChange={ () => toggleTrigger( 'anchor' ) }
					/>
					{ hasTrigger( 'anchor' ) && (
						<TextControl
							label={ __( 'Anchor', 'presswow-miscellaneous' ) }
							help={ __(
								'Enter a fragment with or without #. Matching links always open this popup, even after dismissal or a frequency limit. Page and language targeting still apply.',
								'presswow-miscellaneous'
							) }
							value={ get( '_pwmisc_popup_anchor' ) || '' }
							onChange={ ( value ) =>
								set( '_pwmisc_popup_anchor', value )
							}
						/>
					) }
				</Flex>
			</Flex>
		</PluginDocumentSettingPanel>
	);
}

/* ── Targeting Panel ─────────────────────────────────────── */

function PageSearch( { selectedIds, onChange } ) {
	const [ searchTerm, setSearchTerm ] = useState( '' );

	const searchResults = useSelect(
		( select ) => {
			if ( searchTerm.length < 2 ) {
				return [];
			}
			return (
				select( coreStore ).getEntityRecords( 'postType', 'page', {
					search: searchTerm,
					per_page: 20,
					_fields: 'id,title',
				} ) || []
			);
		},
		[ searchTerm ]
	);

	const selectedPosts = useSelect(
		( select ) => {
			if ( ! selectedIds?.length ) {
				return [];
			}
			return (
				select( coreStore ).getEntityRecords( 'postType', 'page', {
					include: selectedIds,
					per_page: 100,
					_fields: 'id,title',
				} ) || []
			);
		},
		[ selectedIds ]
	);

	const suggestions = searchResults.map(
		( p ) => p.title?.rendered || `#${ p.id }`
	);

	const selectedTitles = selectedPosts.map(
		( p ) => p.title?.rendered || `#${ p.id }`
	);

	const handleChange = ( tokens ) => {
		const allPosts = [ ...selectedPosts, ...searchResults ];
		const ids = tokens
			.map( ( token ) => {
				const found = allPosts.find(
					( p ) => ( p.title?.rendered || `#${ p.id }` ) === token
				);
				return found ? found.id : null;
			} )
			.filter( Boolean );
		onChange( ids );
	};

	return (
		<FormTokenField
			label={ __( 'Pages', 'presswow-miscellaneous' ) }
			value={ selectedTitles }
			suggestions={ suggestions }
			onInputChange={ setSearchTerm }
			onChange={ handleChange }
			__experimentalExpandOnFocus
		/>
	);
}

function TargetingPanel() {
	const { get, set } = usePopupMeta();

	const showOn = get( '_pwmisc_popup_show_on' ) || 'all_pages';

	return (
		<PluginDocumentSettingPanel
			name="pwmisc-popup-targeting"
			title={ __( 'Targeting', 'presswow-miscellaneous' ) }
			className="pwmisc-popup-panel"
		>
			<Flex direction="column" gap={ 4 } align="stretch">
				<SelectControl
					label={ __( 'Show On', 'presswow-miscellaneous' ) }
					value={ showOn }
					options={ [
						{
							label: __( 'All Pages', 'presswow-miscellaneous' ),
							value: 'all_pages',
						},
						{
							label: __(
								'Homepage Only',
								'presswow-miscellaneous'
							),
							value: 'homepage_only',
						},
						{
							label: __(
								'Specific Pages',
								'presswow-miscellaneous'
							),
							value: 'specific_pages',
						},
						{
							label: __(
								'Specific Post Types',
								'presswow-miscellaneous'
							),
							value: 'specific_post_types',
						},
						{
							label: __(
								'URL Parameter',
								'presswow-miscellaneous'
							),
							value: 'url_parameter',
						},
					] }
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
	);
}

function PostTypeCheckboxes( { selected, onChange } ) {
	const allTypes = useSelect(
		( select ) => select( coreStore ).getPostTypes( { per_page: -1 } ),
		[]
	);
	const postTypes = useMemo( () => {
		if ( ! allTypes ) {
			return [];
		}
		return allTypes.filter(
			( pt ) =>
				pt.viewable &&
				pt.slug !== POST_TYPE &&
				! [
					'attachment',
					'wp_block',
					'wp_template',
					'wp_template_part',
					'wp_navigation',
				].includes( pt.slug )
		);
	}, [ allTypes ] );

	const toggle = ( slug ) => {
		const updated = selected.includes( slug )
			? selected.filter( ( s ) => s !== slug )
			: [ ...selected, slug ];
		onChange( updated );
	};

	return (
		<Flex direction="column" gap={ 2 } align="stretch">
			{ postTypes.map( ( pt ) => (
				<CheckboxControl
					key={ pt.slug }
					label={ pt.labels?.name || pt.slug }
					checked={ selected.includes( pt.slug ) }
					onChange={ () => toggle( pt.slug ) }
				/>
			) ) }
		</Flex>
	);
}

/* ── Frequency & Priority Panel ──────────────────────────── */

function FrequencyPanel() {
	const { get, set } = usePopupMeta();

	return (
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
						get( '_pwmisc_popup_frequency' ) || 'once_per_session'
					}
					options={ [
						{
							label: __(
								'Every Visit',
								'presswow-miscellaneous'
							),
							value: 'every_visit',
						},
						{
							label: __(
								'Once Per Session',
								'presswow-miscellaneous'
							),
							value: 'once_per_session',
						},
						{
							label: __(
								'Once Per Day',
								'presswow-miscellaneous'
							),
							value: 'once_per_day',
						},
						{
							label: __(
								'Once Per Week',
								'presswow-miscellaneous'
							),
							value: 'once_per_week',
						},
						{
							label: __( 'Once Ever', 'presswow-miscellaneous' ),
							value: 'once_ever',
						},
					] }
					onChange={ ( v ) => set( '_pwmisc_popup_frequency', v ) }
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
					checked={ get( '_pwmisc_popup_require_close' ) ?? true }
					onChange={ ( v ) =>
						set( '_pwmisc_popup_require_close', v )
					}
				/>
				{ ( get( '_pwmisc_popup_require_close' ) ?? true ) && (
					<SelectControl
						label={ __( 'Reopen Mode', 'presswow-miscellaneous' ) }
						value={
							get( '_pwmisc_popup_require_close_reopen_mode' ) ||
							'next_eligible_page_load'
						}
						options={ [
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
						] }
						onChange={ ( v ) =>
							set( '_pwmisc_popup_require_close_reopen_mode', v )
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
	);
}

/* ── Register plugin ─────────────────────────────────────── */

function PopupSettingsPanels() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);

	if ( postType !== POST_TYPE ) {
		return null;
	}

	return (
		<>
			<DisplayPanel />
			<TriggersPanel />
			<TargetingPanel />
			<FrequencyPanel />
		</>
	);
}

registerPlugin( 'pwmisc-popup', {
	render: PopupSettingsPanels,
	icon: null,
} );
