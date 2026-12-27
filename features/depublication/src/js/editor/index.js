/**
 * Depublication — Gutenberg editor sidebar panel.
 *
 * Adds a "Depublication" panel to the post sidebar with radio buttons
 * to enable/disable scheduled depublication and a DateTimePicker.
 *
 * @package
 */

import { __ } from '@wordpress/i18n';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import { RadioControl, DateTimePicker, Flex } from '@wordpress/components';
import { registerPlugin } from '@wordpress/plugins';
import {
	createDefaultDepublicationDate,
	normalizeDepublicationDate,
	shouldRenderDepublicationPanel,
} from './entity-support';

/**
 * Depublication sidebar panel component.
 */
function DepublicationPanel() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const postId = useSelect(
		( select ) => select( editorStore ).getCurrentPostId(),
		[]
	);

	const supportedPostTypes =
		window.pwmiscDepublication?.supportedPostTypes || [];

	if (
		! shouldRenderDepublicationPanel( {
			postType,
			postId,
			supportedPostTypes,
		} )
	) {
		return null;
	}

	return <DepublicationPanelFields postType={ postType } />;
}

/**
 * Depublication panel fields for supported post types.
 *
 * @param {Object} props          Component props.
 * @param {string} props.postType Current post type.
 */
function DepublicationPanelFields( { postType } ) {
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );

	const depublicationDate = meta?._pwmisc_depublication_date || '';
	const isEnabled = depublicationDate !== '';
	const siteTimezone = window.pwmiscDepublication?.timezone || '';

	const handleModeChange = ( value ) => {
		if ( value === 'none' ) {
			setMeta( { _pwmisc_depublication_date: '' } );
		} else if ( value === 'plan' && ! depublicationDate ) {
			// Set a default date 30 days from now in the WordPress site timezone.
			setMeta( {
				_pwmisc_depublication_date: createDefaultDepublicationDate(
					new Date(),
					siteTimezone
				),
			} );
		}
	};

	const handleDateChange = ( newDate ) => {
		if ( ! newDate ) {
			setMeta( { _pwmisc_depublication_date: '' } );
			return;
		}
		setMeta( {
			_pwmisc_depublication_date: normalizeDepublicationDate(
				newDate,
				siteTimezone
			),
		} );
	};

	return (
		<PluginDocumentSettingPanel
			name="pwmisc-depublication"
			title={ __( 'Depublication', 'presswow-miscellaneous' ) }
			className="pwmisc-depublication-panel"
		>
			<Flex direction="column" gap={ 4 } align="stretch">
				<RadioControl
					selected={ isEnabled ? 'plan' : 'none' }
					options={ [
						{
							label: __( "Don't plan", 'presswow-miscellaneous' ),
							value: 'none',
						},
						{
							label: __(
								'Plan depublication',
								'presswow-miscellaneous'
							),
							value: 'plan',
						},
					] }
					onChange={ handleModeChange }
				/>
				{ isEnabled && (
					<DateTimePicker
						currentDate={ depublicationDate }
						onChange={ handleDateChange }
						is12Hour={ false }
					/>
				) }
			</Flex>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'pwmisc-depublication', {
	render: DepublicationPanel,
	icon: null,
} );
