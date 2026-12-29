/**
 * Depublication — Gutenberg editor sidebar panel.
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

const MODE_OPTIONS = [
	{ label: __( "Don't plan", 'presswow-miscellaneous' ), value: 'none' },
	{
		label: __( 'Plan depublication', 'presswow-miscellaneous' ),
		value: 'plan',
	},
];

function DepublicationPanelFields( { postType } ) {
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
	const depublicationDate = meta?._pwmisc_depublication_date || '';
	const isEnabled = depublicationDate !== '';
	const siteTimezone = window.pwmiscDepublication?.timezone || '';
	const setDate = ( value ) =>
		setMeta( { _pwmisc_depublication_date: value } );

	return (
		<PluginDocumentSettingPanel
			name="pwmisc-depublication"
			title={ __( 'Depublication', 'presswow-miscellaneous' ) }
			className="pwmisc-depublication-panel"
		>
			<Flex direction="column" gap={ 4 } align="stretch">
				<RadioControl
					selected={ isEnabled ? 'plan' : 'none' }
					options={ MODE_OPTIONS }
					onChange={ ( value ) => {
						if ( value === 'none' ) {
							setDate( '' );
						} else if ( value === 'plan' && ! depublicationDate ) {
							setDate(
								createDefaultDepublicationDate(
									new Date(),
									siteTimezone
								)
							);
						}
					} }
				/>
				{ isEnabled && (
					<DateTimePicker
						currentDate={ depublicationDate }
						onChange={ ( next ) =>
							setDate(
								next
									? normalizeDepublicationDate(
											next,
											siteTimezone
										)
									: ''
							)
						}
						is12Hour={ false }
					/>
				) }
			</Flex>
		</PluginDocumentSettingPanel>
	);
}

function DepublicationPanel() {
	const { postType, postId } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postType: editor.getCurrentPostType(),
			postId: editor.getCurrentPostId(),
		};
	}, [] );

	return shouldRenderDepublicationPanel( {
		postType,
		postId,
		supportedPostTypes:
			window.pwmiscDepublication?.supportedPostTypes || [],
	} ) ? (
		<DepublicationPanelFields postType={ postType } />
	) : null;
}

registerPlugin( 'pwmisc-depublication', {
	render: DepublicationPanel,
	icon: null,
} );
