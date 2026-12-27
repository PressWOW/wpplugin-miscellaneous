/**
 * Latest YouTube Video E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	activateMiscellaneous,
	resetMiscellaneousState,
	setLatestYoutubeTransient,
} = require( '../helpers' );

test.describe( 'Latest YouTube Video', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await activateMiscellaneous( requestUtils );
		resetMiscellaneousState();
		await requestUtils.deleteAllPosts();
	} );

	test( 'renders frontend output from the cached video id', async ( {
		page,
		requestUtils,
	} ) => {
		const channelId = 'UCpwmiscE2EChannel';
		setLatestYoutubeTransient( channelId, 'dQw4w9WgXcQ' );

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
