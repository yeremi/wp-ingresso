/**
 * Editor side of the film blocks: a server-side preview and a film id control. Without an id
 * the block shows the film of the current /cinema/{id} page (used in block templates).
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	Placeholder,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

export function createFilmEdit( blockName, title ) {
	return function Edit( { attributes, setAttributes } ) {
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody title={ __( 'Settings', 'wp-ingresso' ) }>
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Film ID', 'wp-ingresso' ) }
							help={ __(
								'Leave empty to show the film of the current /cinema page.',
								'wp-ingresso'
							) }
							value={ attributes.filmId }
							onChange={ ( filmId ) =>
								setAttributes( { filmId } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Hide when the film is not available',
								'wp-ingresso'
							) }
							checked={ attributes.hideWhenEmpty }
							onChange={ ( hideWhenEmpty ) =>
								setAttributes( { hideWhenEmpty } )
							}
						/>
					</PanelBody>
				</InspectorControls>
				{ attributes.filmId ? (
					// The server adds no second wrapper: useBlockProps() already has the supports.
					<ServerSideRender
						block={ blockName }
						attributes={ attributes }
						skipBlockSupportAttributes
					/>
				) : (
					// No film in the editor: the preview would only say "not available".
					<Placeholder
						icon="video-alt3"
						label={ title }
						instructions={ __(
							'Shows the film of the current /cinema page. Set a film ID to show a specific film.',
							'wp-ingresso'
						) }
					/>
				) }
			</div>
		);
	};
}
