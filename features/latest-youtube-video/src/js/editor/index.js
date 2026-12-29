/**
 * Latest YouTube Video — Gutenberg editor UI.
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
	Button,
	Flex,
	FlexBlock,
	PanelBody,
	Placeholder,
	Spinner,
	TextControl,
	ToggleControl,
	ToolbarButton,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import {
	caption as captionIcon,
	caution as warningIcon,
	video as videoIcon,
} from '@wordpress/icons';
import apiFetch from '@wordpress/api-fetch';

import metadata from '../../../blocks/latest-youtube-video/block.json';

function Edit( { attributes, setAttributes, isSelected } ) {
	const { channelId, caption, allowResponsive } = attributes;
	const [ state, setState ] = useState( {
		videoId: null,
		loading: false,
		error: null,
	} );
	const [ inputValue, setInputValue ] = useState( '' );
	const blockProps = useBlockProps();

	const isCaptionEmpty = ! caption;
	const [ showCaption, setShowCaption ] = useState( ! isCaptionEmpty );
	const captionRef = useRef( null );

	useEffect( () => {
		if ( ! isCaptionEmpty ) {
			setShowCaption( true );
		} else if ( ! isSelected ) {
			setShowCaption( false );
		}
	}, [ isSelected, isCaptionEmpty ] );

	useEffect( () => {
		if ( showCaption && isCaptionEmpty ) {
			captionRef.current?.focus();
		}
	}, [ showCaption, isCaptionEmpty ] );

	useEffect( () => {
		if ( ! channelId ) {
			setState( { videoId: null, loading: false, error: null } );
			return;
		}

		let cancelled = false;
		setState( { videoId: null, loading: true, error: null } );

		apiFetch( {
			path: `/pwmisc/v1/youtube-latest?channel_id=${ encodeURIComponent(
				channelId
			) }`,
		} )
			.then( ( data ) => {
				if ( ! cancelled ) {
					setState( {
						videoId: data.videoId,
						loading: false,
						error: null,
					} );
				}
			} )
			.catch( ( err ) => {
				if ( ! cancelled ) {
					setState( {
						videoId: null,
						loading: false,
						error:
							err.message ||
							__(
								'Failed to load video.',
								'presswow-miscellaneous'
							),
					} );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [ channelId ] );

	if ( ! channelId ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon={ videoIcon }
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
							if ( inputValue.trim() ) {
								setAttributes( {
									channelId: inputValue.trim(),
								} );
							}
						} }
						style={ { width: '100%' } }
					>
						<Flex align="flex-end" gap={ 2 }>
							<FlexBlock>
								<TextControl
									label={ __(
										'Channel ID',
										'presswow-miscellaneous'
									) }
									value={ inputValue }
									onChange={ setInputValue }
									placeholder="UCxxxxxxxxxxxxxxxxxxxxxx"
								/>
							</FlexBlock>
							<Button
								type="submit"
								variant="primary"
								__next40pxDefaultSize
							>
								{ __(
									'Use channel',
									'presswow-miscellaneous'
								) }
							</Button>
						</Flex>
					</form>
				</Placeholder>
			</div>
		);
	}

	const { videoId, loading, error } = state;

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
				className={ `wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube${
					allowResponsive
						? ' wp-has-aspect-ratio wp-embed-aspect-16-9'
						: ''
				}` }
			>
				<div
					className="wp-block-embed__wrapper"
					style={ { position: 'relative' } }
				>
					{ loading && (
						<Flex
							justify="center"
							align="center"
							style={ { padding: '40px' } }
						>
							<Spinner />
						</Flex>
					) }
					{ error && ! loading && (
						<Placeholder
							icon={ warningIcon }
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
								allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
								allowFullScreen
								style={ {
									border: 0,
									width: '100%',
									aspectRatio: '16 / 9',
									height: 'auto',
								} }
							/>
							<div
								className="block-library-embed__interactive-overlay"
								style={ { position: 'absolute', inset: 0 } }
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
	icon: videoIcon,
	edit: Edit,
	save: () => null,
} );
