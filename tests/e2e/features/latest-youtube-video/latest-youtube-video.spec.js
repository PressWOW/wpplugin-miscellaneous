/**
 * Latest YouTube Video E2E tests.
 *
 * @package
 */

const {
	activateMiscellaneous,
	expect,
	resetMiscellaneousState,
	test,
	youtubeTransientKey,
} = require( '../helpers' );

test.describe( 'Latest YouTube Video', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		await resetMiscellaneousState( requestUtils, {
			delete_post_types: [ 'post' ],
		} );
	} );

	test( 'inserts the block in the editor and renders frontend output from the cached video id', async ( {
		page,
		admin,
		editor,
		requestUtils,
	} ) => {
		const channelId = 'UCpwmiscE2EChannel';
		await resetMiscellaneousState( requestUtils, {
			transients: {
				[ youtubeTransientKey( channelId ) ]: {
					value: 'dQw4w9WgXcQ',
					ttl: 900,
				},
			},
		} );

		await admin.createNewPost( { title: 'PressWOW YouTube Editor Check' } );
		await editor.insertBlock( { name: 'pwmisc/latest-youtube-video' } );
		await expect( editor.canvas.getByLabel( 'Channel ID' ) ).toBeVisible();

		const post = await requestUtils.createPost( {
			title: 'PressWOW YouTube Cached Frontend',
			status: 'publish',
			content: `<!-- wp:pwmisc/latest-youtube-video {"channelId":"${ channelId }","caption":"Latest cached video"} /-->`,
		} );

		await page.goto( post.link );
		await expect( page.locator( '.wp-block-embed-youtube' ) ).toBeVisible();
		await expect(
			page.locator( 'iframe[src*="youtube.com/embed/"]' )
		).toBeVisible();
		await expect( page.locator( 'figcaption' ) ).toContainText(
			'Latest cached video'
		);
	} );
} );
