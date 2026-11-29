import { registerBlockType } from '@wordpress/blocks';
import { createFilmEdit } from '../shared/film-edit';
import metadata from './block.json';

// Dynamic block: rendered in PHP, nothing is saved in the post content.
registerBlockType( metadata.name, {
	edit: createFilmEdit( metadata.name, metadata.title ),
	save: () => null,
} );
