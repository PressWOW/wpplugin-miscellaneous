/**
 * Latest YouTube Video — Gutenberg editor UI.
 *
 * Fetches the latest video ID via REST, renders a live YouTube player
 * as a direct iframe (with an overlay to prevent interaction),
 * and provides the same sidebar controls as core YouTube embeds.
 *
 * @package
 */

import { registerBlockType } from '@wordpress/blocks';
import {
	BlockControls,
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	Placeholder,
	ToggleControl,
	ToolbarButton,
	Spinner,
	Button,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { SVG, Path } from '@wordpress/primitives';
import apiFetch from '@wordpress/api-fetch';

import metadata from '../../../blocks/latest-youtube-video/block.json';

/**
 * Caption icon — matches the one used by core/embed.
 */
const captionIcon = (
	<SVG viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
		<Path
			fillRule="evenodd"
			clipRule="evenodd"
			d="M6 5.5h12a.5.5 0 0 1 .5.5v12a.5.5 0 0 1-.5.5H6a.5.5 0 0 1-.5-.5V6a.5.5 0 0 1 .5-.5ZM4 6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6Zm4 10h2v-1.5H8V16Zm5 0h-2v-1.5h2V16Zm1 0h2v-1.5h-2V16Z"
		/>
	</SVG>
);

/**
 * Edit component.
 *
 * @param {Object}                          props
 * @param {Object}                          props.attributes
 * @param {(...args: unknown[]) => unknown} props.setAttributes
 * @param {boolean}                         props.isSelected
 */
function Edit( { attributes, setAttributes, isSelected } ) {
	const { channelId, caption, allowResponsive } = attributes;
	const [ videoId, setVideoId ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ inputValue, setInputValue ] = useState( '' );
	const blockProps = useBlockProps();

	// Caption toggle — mirrors core/embed behavior.
	const isCaptionEmpty = ! caption || caption.length === 0;
	const [ showCaption, setShowCaption ] = useState( ! isCaptionEmpty );
	const captionRef = useRef( null );

	// Show caption when it gets content.
	useEffect( () => {
		if ( ! isCaptionEmpty ) {
			setShowCaption( true );
		}
	}, [ isCaptionEmpty ] );

	// Hide caption when deselected and empty.
	useEffect( () => {
		if ( ! isSelected && isCaptionEmpty ) {
			setShowCaption( false );
		}
	}, [ isSelected, isCaptionEmpty ] );

	// Focus caption field when toggled on while empty.
	useEffect( () => {
		if ( showCaption && isCaptionEmpty && captionRef.current ) {
			captionRef.current.focus();
		}
	}, [ showCaption, isCaptionEmpty ] );

	// Fetch latest video ID when channelId changes.
	useEffect( () => {
		if ( ! channelId ) {
			setVideoId( null );
			return;
		}

		setLoading( true );
		setError( null );

		apiFetch( {
			path: `/pwmisc/v1/youtube-latest?channel_id=${ encodeURIComponent(
				channelId
			) }`,
		} )
			.then( ( data ) => {
				setVideoId( data.videoId );
				setLoading( false );
			} )
			.catch( ( err ) => {
				setError(
					err.message ||
						__( 'Failed to load video.', 'presswow-miscellaneous' )
				);
				setLoading( false );
			} );
	}, [ channelId ] );

	const onSubmitChannelId = useCallback( () => {
		if ( inputValue.trim() ) {
			setAttributes( { channelId: inputValue.trim() } );
		}
	}, [ inputValue, setAttributes ] );

	// No channel ID yet — show placeholder.
	if ( ! channelId ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon="video-alt3"
					label={ __(
						'Latest YouTube Video',
						'presswow-miscellaneous'
					) }
					instructions={ __(
						'Enter a YouTube channel ID to display the latest video from that channel.',
						'presswow-miscellaneous'
					) }
				>
					<form
						onSubmit={ ( event ) => {
							event.preventDefault();
							onSubmitChannelId();
						} }
						style={ {
							display: 'flex',
							alignItems: 'flex-end',
							gap: '8px',
							width: '100%',
						} }
					>
						<div style={ { flexGrow: 1 } }>
							<TextControl
								label={ __(
									'Channel ID',
									'presswow-miscellaneous'
								) }
								value={ inputValue }
								onChange={ setInputValue }
								placeholder="UCxxxxxxxxxxxxxxxxxxxxxx"
							/>
						</div>
						<Button
							type="submit"
							variant="primary"
							__next40pxDefaultSize
						>
							{ __( 'Use channel', 'presswow-miscellaneous' ) }
						</Button>
					</form>
				</Placeholder>
			</div>
		);
	}

	const responsiveClasses = allowResponsive
		? ' wp-has-aspect-ratio wp-embed-aspect-16-9'
		: '';

	return (
		<div { ...blockProps }>
			<BlockControls group="block">
				<ToolbarButton
					onClick={ () => {
						setShowCaption( ! showCaption );
						if ( showCaption && caption ) {
							setAttributes( { caption: undefined } );
						}
					} }
					icon={ captionIcon }
					isPressed={ showCaption }
					label={
						showCaption
							? __( 'Remove caption', 'presswow-miscellaneous' )
							: __( 'Add caption', 'presswow-miscellaneous' )
					}
				/>
			</BlockControls>

			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'presswow-miscellaneous' ) }>
					<TextControl
						label={ __( 'Channel ID', 'presswow-miscellaneous' ) }
						value={ channelId }
						onChange={ ( value ) =>
							setAttributes( { channelId: value } )
						}
					/>
				</PanelBody>
				<PanelBody
					title={ __( 'Media settings', 'presswow-miscellaneous' ) }
				>
					<ToggleControl
						label={ __(
							'Resize for smaller devices',
							'presswow-miscellaneous'
						) }
						checked={ allowResponsive }
						help={
							allowResponsive
								? __(
										'This embed will preserve its aspect ratio when the browser is resized.',
										'presswow-miscellaneous'
									)
								: __(
										'This embed may not preserve its aspect ratio when the browser is resized.',
										'presswow-miscellaneous'
									)
						}
						onChange={ () =>
							setAttributes( {
								allowResponsive: ! allowResponsive,
							} )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<figure
				className={ `wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube${ responsiveClasses }` }
			>
				<div
					className="wp-block-embed__wrapper"
					style={ { position: 'relative' } }
				>
					{ loading && (
						<div
							style={ {
								display: 'flex',
								justifyContent: 'center',
								alignItems: 'center',
								padding: '40px',
							} }
						>
							<Spinner />
						</div>
					) }
					{ error && ! loading && (
						<Placeholder
							icon="warning"
							label={ __( 'Error', 'presswow-miscellaneous' ) }
						>
							<p>{ error }</p>
						</Placeholder>
					) }
					{ videoId && ! loading && ! error && (
						<>
							<iframe
								title={ __(
									'Latest YouTube Video',
									'presswow-miscellaneous'
								) }
								width="560"
								height="315"
								src={ `https://www.youtube.com/embed/${ videoId }` }
								frameBorder="0"
								allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
								allowFullScreen
								style={ {
									width: '100%',
									aspectRatio: '16 / 9',
									height: 'auto',
								} }
							/>
							{ /* Overlay prevents iframe interaction in editor, matching core/embed pattern. */ }
							<div
								className="block-library-embed__interactive-overlay"
								style={ {
									position: 'absolute',
									top: 0,
									right: 0,
									bottom: 0,
									left: 0,
								} }
							/>
						</>
					) }
				</div>
				{ showCaption && ( ! isCaptionEmpty || isSelected ) && (
					<RichText
						ref={ captionRef }
						tagName="figcaption"
						className="wp-element-caption"
						value={ caption }
						onChange={ ( value ) =>
							setAttributes( { caption: value } )
						}
						placeholder={ __(
							'Add caption',
							'presswow-miscellaneous'
						) }
					/>
				) }
			</figure>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
