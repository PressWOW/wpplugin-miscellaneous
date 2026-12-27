import {
	GROUP_SETTING_KEYS,
	deepDiff,
	filterGroupSettings,
	mergeOverrides,
	stripTrailingEmptyParagraphs,
} from '../../features/reusable-blocks/src/js/editor/overrides';

describe( 'reusable blocks override helpers', () => {
	describe( 'deepDiff', () => {
		it( 'returns undefined for equal values', () => {
			expect( deepDiff( { a: 1 }, { a: 1 } ) ).toBeUndefined();
		} );

		it( 'returns the changed scalar', () => {
			expect( deepDiff( 'full', 'wide' ) ).toBe( 'full' );
		} );

		it( 'emits null deletion markers for missing current keys', () => {
			expect(
				deepDiff(
					{ spacing: { padding: '2px' } },
					{ spacing: { margin: '1px', padding: '2px' } }
				)
			).toEqual( { spacing: { margin: null } } );
		} );
	} );

	describe( 'mergeOverrides', () => {
		it( 'deep-merges overrides onto base attributes', () => {
			const base = {
				align: 'wide',
				style: { spacing: { margin: '1px', padding: '2px' } },
			};
			const overrides = {
				align: 'full',
				style: { spacing: { padding: '9px' } },
			};

			expect( mergeOverrides( base, overrides ) ).toEqual( {
				align: 'full',
				style: { spacing: { margin: '1px', padding: '9px' } },
			} );
		} );

		it( 'applies a direct override fixture', () => {
			const source = {
				align: 'wide',
				style: { color: { text: '#111' } },
			};
			const edited = {
				align: 'full',
				style: { color: { text: '#111' } },
			};
			const overrides = { align: 'full' };

			expect( mergeOverrides( source, overrides ) ).toEqual( edited );
		} );

		it( 'recursively deletes null leaves and replaces arrays', () => {
			const base = {
				style: {
					spacing: { margin: '1px', padding: '2px' },
					elements: [ 'one', 'two' ],
				},
			};
			const overrides = {
				style: {
					spacing: { margin: null },
					elements: [ 'three' ],
				},
			};

			expect( mergeOverrides( base, overrides ) ).toEqual( {
				style: {
					spacing: { padding: '2px' },
					elements: [ 'three' ],
				},
			} );
		} );
	} );

	describe( 'stripTrailingEmptyParagraphs', () => {
		const paragraph = ( content ) => ( {
			name: 'core/paragraph',
			attributes: { content },
		} );

		it( 'removes all consecutive trailing empty paragraph blocks', () => {
			const blocks = [
				paragraph( 'Keep me' ),
				paragraph( '<strong></strong>' ),
				paragraph( ' &nbsp; ' ),
				paragraph( '\t\u00a0\n' ),
			];

			expect( stripTrailingEmptyParagraphs( blocks ) ).toEqual( [
				paragraph( 'Keep me' ),
			] );
		} );

		it( 'preserves leading and internal empty paragraphs', () => {
			const blocks = [
				paragraph( '' ),
				paragraph( 'First' ),
				paragraph( '<em> </em>' ),
				paragraph( 'Last' ),
			];

			expect( stripTrailingEmptyParagraphs( blocks ) ).toEqual( blocks );
		} );
	} );

	describe( 'Group settings', () => {
		it( 'uses exactly the supported core/group setting keys', () => {
			expect( GROUP_SETTING_KEYS ).toEqual( [
				'tagName',
				'align',
				'className',
				'style',
				'backgroundColor',
				'textColor',
				'gradient',
				'fontSize',
				'fontFamily',
				'borderColor',
				'layout',
				'ariaLabel',
				'anchor',
			] );
		} );

		it( 'filters out unknown keys', () => {
			expect(
				filterGroupSettings( {
					tagName: 'section',
					align: 'wide',
					content: 'not a setting',
					unknown: true,
				} )
			).toEqual( { tagName: 'section', align: 'wide' } );
		} );
	} );
} );
