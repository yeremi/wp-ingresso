import { registerBlockType } from '@wordpress/blocks';
import { createEdit } from '../shared/edit';
import metadata from './block.json';

// Dynamic block: rendered in PHP, nothing is saved in the post content.
registerBlockType( metadata.name, {
	edit: createEdit( metadata.name, 12 ),
	save: () => null,
} );
