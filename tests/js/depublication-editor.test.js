import {
	createDefaultDepublicationDate,
	isTemplateEntityId,
	normalizeDepublicationDate,
	shouldRenderDepublicationPanel,
} from '../../features/depublication/src/js/editor/entity-support';

describe( 'depublication editor entity support', () => {
	it( 'detects template slug IDs without rejecting numeric post IDs', () => {
		expect( isTemplateEntityId( 'theme//single' ) ).toBe( true );
		expect( isTemplateEntityId( 'wp-custom-template-example' ) ).toBe(
			true
		);
		expect( isTemplateEntityId( '42' ) ).toBe( false );
		expect( isTemplateEntityId( 42 ) ).toBe( false );
		expect( isTemplateEntityId( null ) ).toBe( false );
	} );

	it( 'renders only for supported non-template editor entities', () => {
		const supportedPostTypes = [ 'post', 'page' ];

		expect(
			shouldRenderDepublicationPanel( {
				postType: 'page',
				postId: 42,
				supportedPostTypes,
			} )
		).toBe( true );

		expect(
			shouldRenderDepublicationPanel( {
				postType: 'page',
				postId: null,
				supportedPostTypes,
			} )
		).toBe( true );

		expect(
			shouldRenderDepublicationPanel( {
				postType: 'page',
				postId: 'theme//page',
				supportedPostTypes,
			} )
		).toBe( false );

		expect(
			shouldRenderDepublicationPanel( {
				postType: 'wp_template',
				postId: 'theme//page',
				supportedPostTypes,
			} )
		).toBe( false );
	} );

	it( 'converts explicit UTC and offset strings into the WordPress site timezone without double shifting local strings', () => {
		expect(
			normalizeDepublicationDate(
				'2026-06-15T10:00:00.000Z',
				'Europe/Zurich'
			)
		).toBe( '2026-06-15T12:00:00' );

		expect(
			normalizeDepublicationDate(
				'2026-01-15T10:00:00Z',
				'Europe/Zurich'
			)
		).toBe( '2026-01-15T11:00:00' );

		expect(
			normalizeDepublicationDate(
				'2026-06-15T10:00:00-04:00',
				'Europe/Zurich'
			)
		).toBe( '2026-06-15T16:00:00' );

		expect(
			normalizeDepublicationDate( '2026-06-15T10:00:00Z', '+05:30' )
		).toBe( '2026-06-15T15:30:00' );

		// Timezoneless picker values must remain unchanged in site-local wall-clock time.
		expect(
			normalizeDepublicationDate( '2026-06-15T10:30:00', 'Europe/Zurich' )
		).toBe( '2026-06-15T10:30:00' );

		expect(
			normalizeDepublicationDate( '2026-06-15 10:30', '+05:30' )
		).toBe( '2026-06-15T10:30:00' );

		expect(
			createDefaultDepublicationDate(
				new Date( '2026-05-16T22:30:00Z' ),
				'Europe/Zurich'
			)
		).toBe( '2026-06-16T00:30:00' );
	} );
} );
