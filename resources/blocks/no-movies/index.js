import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';

// Dynamic block: rendered in PHP, nothing is saved in the post content.
registerBlockType( metadata.name, {
	edit: function Edit( { attributes } ) {
		return (
			<div { ...useBlockProps() }>
				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
					skipBlockSupportAttributes
				/>
			</div>
		);
	},
	save: () => null,
} );
