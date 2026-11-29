/**
 * Editor side of the plugin's blocks: a server-side preview and a "number of movies" control.
 * The markup itself is rendered in PHP (src/Presentation/Blocks), so the editor shows what the
 * site shows, including the empty state when the Ingresso API has no data.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, RangeControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

export function createEdit( blockName, maxCount ) {
	return function Edit( { attributes, setAttributes } ) {
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody title={ __( 'Settings', 'wp-ingresso' ) }>
						<RangeControl
							label={ __( 'Number of movies', 'wp-ingresso' ) }
							value={ attributes.count }
							onChange={ ( count ) => setAttributes( { count } ) }
							min={ 1 }
							max={ maxCount }
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Hide when there are no movies',
								'wp-ingresso'
							) }
							checked={ attributes.hideWhenEmpty }
							onChange={ ( hideWhenEmpty ) =>
								setAttributes( { hideWhenEmpty } )
							}
						/>
					</PanelBody>
				</InspectorControls>
				{ /* The server adds no second wrapper: useBlockProps() already has the supports. */ }
				<ServerSideRender
					block={ blockName }
					attributes={ attributes }
					skipBlockSupportAttributes
				/>
			</div>
		);
	};
}
