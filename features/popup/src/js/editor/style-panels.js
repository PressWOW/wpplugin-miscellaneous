import { __ } from '@wordpress/i18n';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
// These native inspector controls have no stable exports; verified on WordPress 7.0 and 7.1.
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	SelectControl,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
	__experimentalUnitControl as UnitControl,
} from '@wordpress/components';
import {
	__experimentalColorGradientSettingsDropdown as ColorGradientSettingsDropdown,
	__experimentalUseMultipleOriginColorsAndGradients as useMultipleOriginColorsAndGradients,
} from '@wordpress/block-editor';
/* eslint-enable @wordpress/no-unsafe-wp-apis */

const LAYOUT_KEYS = [
	'position_desktop',
	'position_mobile',
	'width_desktop',
	'rounded_corners',
];
const COLOR_KEYS = [ 'overlay_color', 'close_button_color' ];
const WIDTH_UNITS = [ { value: 'px', label: 'px' } ];

export default function PopupStylePanels( { meta, setMeta } ) {
	const overrides = meta?._pwmisc_popup_style_overrides || [];
	const { colors, disableCustomColors } =
		useMultipleOriginColorsAndGradients();
	const hasStyle = ( key ) => overrides.includes( key );
	const value = ( key ) =>
		hasStyle( key ) ? meta[ `_pwmisc_popup_${ key }` ] : undefined;
	const resetStyles = ( keys ) =>
		setMeta( {
			_pwmisc_popup_style_overrides: overrides.filter(
				( key ) => ! keys.includes( key )
			),
		} );
	const setStyle = ( key, nextValue ) => {
		if ( nextValue === undefined || nextValue === '' ) {
			resetStyles( [ key ] );
			return;
		}
		setMeta( {
			[ `_pwmisc_popup_${ key }` ]: nextValue,
			_pwmisc_popup_style_overrides: hasStyle( key )
				? overrides
				: [ ...overrides, key ],
		} );
	};
	const defaultOption = {
		label: __( 'Default', 'presswow-miscellaneous' ),
		value: '',
	};
	let corners = '';
	if ( hasStyle( 'rounded_corners' ) ) {
		corners = value( 'rounded_corners' ) ? 'rounded' : 'square';
	}
	const layoutItem = ( key, label, control ) => (
		<ToolsPanelItem
			key={ key }
			panelId="pwmisc-popup-layout"
			label={ label }
			hasValue={ () => hasStyle( key ) }
			onDeselect={ () => resetStyles( [ key ] ) }
			isShownByDefault
		>
			{ control }
		</ToolsPanelItem>
	);
	const colorSettings = [
		{
			key: 'overlay_color',
			label: __( 'Overlay', 'presswow-miscellaneous' ),
			isVisible: meta?._pwmisc_popup_show_overlay ?? true,
		},
		{
			key: 'close_button_color',
			label: __( 'Close button', 'presswow-miscellaneous' ),
			isVisible: meta?._pwmisc_popup_show_close_button ?? true,
		},
	];

	return (
		<PluginDocumentSettingPanel
			name="pwmisc-popup-styles"
			title={ __( 'Popup styles', 'presswow-miscellaneous' ) }
			className="pwmisc-popup-panel pwmisc-popup-styles"
		>
			<ToolsPanel
				label={ __( 'Layout', 'presswow-miscellaneous' ) }
				panelId="pwmisc-popup-layout"
				resetAll={ () => resetStyles( LAYOUT_KEYS ) }
				style={ { padding: '0 0 16px', borderTop: 0, marginTop: 0 } }
			>
				{ layoutItem(
					'position_desktop',
					__( 'Desktop position', 'presswow-miscellaneous' ),
					<SelectControl
						label={ __(
							'Desktop position',
							'presswow-miscellaneous'
						) }
						value={ value( 'position_desktop' ) ?? '' }
						onChange={ ( next ) =>
							setStyle( 'position_desktop', next )
						}
						options={ [
							defaultOption,
							{
								label: __( 'Center', 'presswow-miscellaneous' ),
								value: 'center',
							},
							{
								label: __(
									'Top left',
									'presswow-miscellaneous'
								),
								value: 'top-left',
							},
							{
								label: __(
									'Top center',
									'presswow-miscellaneous'
								),
								value: 'top-center',
							},
							{
								label: __(
									'Top right',
									'presswow-miscellaneous'
								),
								value: 'top-right',
							},
							{
								label: __(
									'Middle left',
									'presswow-miscellaneous'
								),
								value: 'middle-left',
							},
							{
								label: __(
									'Middle center',
									'presswow-miscellaneous'
								),
								value: 'middle-center',
							},
							{
								label: __(
									'Middle right',
									'presswow-miscellaneous'
								),
								value: 'middle-right',
							},
							{
								label: __(
									'Bottom left',
									'presswow-miscellaneous'
								),
								value: 'bottom-left',
							},
							{
								label: __(
									'Bottom center',
									'presswow-miscellaneous'
								),
								value: 'bottom-center',
							},
							{
								label: __(
									'Bottom right',
									'presswow-miscellaneous'
								),
								value: 'bottom-right',
							},
						] }
					/>
				) }
				{ layoutItem(
					'position_mobile',
					__( 'Mobile position', 'presswow-miscellaneous' ),
					<SelectControl
						label={ __(
							'Mobile position',
							'presswow-miscellaneous'
						) }
						value={ value( 'position_mobile' ) ?? '' }
						onChange={ ( next ) =>
							setStyle( 'position_mobile', next )
						}
						options={ [
							defaultOption,
							{
								label: __( 'Top', 'presswow-miscellaneous' ),
								value: 'top',
							},
							{
								label: __( 'Middle', 'presswow-miscellaneous' ),
								value: 'middle',
							},
							{
								label: __( 'Bottom', 'presswow-miscellaneous' ),
								value: 'bottom',
							},
						] }
					/>
				) }
				{ layoutItem(
					'width_desktop',
					__( 'Width', 'presswow-miscellaneous' ),
					<UnitControl
						label={ __( 'Width', 'presswow-miscellaneous' ) }
						help={ __(
							'Desktop and tablet.',
							'presswow-miscellaneous'
						) }
						placeholder={ __(
							'Default',
							'presswow-miscellaneous'
						) }
						value={
							hasStyle( 'width_desktop' )
								? `${ value( 'width_desktop' ) }px`
								: ''
						}
						units={ WIDTH_UNITS }
						min={ 200 }
						max={ 1600 }
						step={ 10 }
						isPressEnterToChange
						onChange={ ( next ) => {
							if ( next === '' || next === undefined ) {
								resetStyles( [ 'width_desktop' ] );
							} else {
								const width = Number.parseInt( next, 10 );
								if ( Number.isFinite( width ) ) {
									setStyle( 'width_desktop', width );
								}
							}
						} }
					/>
				) }
				{ layoutItem(
					'rounded_corners',
					__( 'Corners', 'presswow-miscellaneous' ),
					<SelectControl
						label={ __( 'Corners', 'presswow-miscellaneous' ) }
						value={ corners }
						onChange={ ( next ) =>
							setStyle(
								'rounded_corners',
								next === '' ? undefined : next === 'rounded'
							)
						}
						options={ [
							defaultOption,
							{
								label: __( 'Square', 'presswow-miscellaneous' ),
								value: 'square',
							},
							{
								label: __(
									'Rounded',
									'presswow-miscellaneous'
								),
								value: 'rounded',
							},
						] }
					/>
				) }
			</ToolsPanel>
			<ToolsPanel
				label={ __( 'Color', 'presswow-miscellaneous' ) }
				panelId="pwmisc-popup-color"
				resetAll={ () => resetStyles( COLOR_KEYS ) }
				style={ { padding: '16px 0 0' } }
				hasInnerWrapper
				className="color-block-support-panel"
			>
				<div className="color-block-support-panel__inner-wrapper">
					{ colorSettings.map( ( setting ) =>
						setting.isVisible ? (
							<ColorGradientSettingsDropdown
								key={ setting.key }
								hasValue={ () => hasStyle( setting.key ) }
								onDeselect={ () =>
									resetStyles( [ setting.key ] )
								}
								panelId="pwmisc-popup-color"
								colors={ colors }
								disableCustomColors={ disableCustomColors }
								enableAlpha
								__experimentalIsRenderedInSidebar
								settings={ [
									{
										label: setting.label,
										colorValue:
											value( setting.key ) || undefined,
										onColorChange: ( next ) =>
											setStyle( setting.key, next ),
										clearable: true,
										isShownByDefault: true,
									},
								] }
							/>
						) : (
							<ToolsPanelItem
								key={ setting.key }
								panelId="pwmisc-popup-color"
								label={ setting.label }
								hasValue={ () => hasStyle( setting.key ) }
								onDeselect={ () =>
									resetStyles( [ setting.key ] )
								}
								isShownByDefault
								style={ { display: 'none' } }
							/>
						)
					) }
				</div>
				{ ! colorSettings.some( ( setting ) => setting.isVisible ) && (
					<p
						className="components-base-control__help"
						style={ { gridColumn: '1 / -1', margin: 0 } }
					>
						{ __(
							'Enable an overlay or close button in Popup settings to edit its color.',
							'presswow-miscellaneous'
						) }
					</p>
				) }
			</ToolsPanel>
		</PluginDocumentSettingPanel>
	);
}
