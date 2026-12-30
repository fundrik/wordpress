const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const campaignRoute = ( postId ) => `/wp/v2/fundrik_campaign/${ postId }`;

const saveButton = ( page ) =>
	page
		.getByRole( 'region', { name: 'Editor top bar' } )
		.getByRole( 'button', { name: /^(Save draft|Save)$/ } );

const saveAndWaitForResponse = async ( page, postId ) => {
	const responsePromise = page.waitForResponse( ( response ) =>
		response.request().method() === 'POST' &&
		decodeURIComponent( response.url() ).includes( campaignRoute( postId ) ) &&
		! response.url().includes( '/autosaves' )
	);

	await saveButton( page ).click();
	return responsePromise;
};

test.describe( 'Campaign editor', () => {
	let postId;

	test.beforeEach( async ( { requestUtils } ) => {
		postId = null;
		await requestUtils.activatePlugin( 'fundrik' );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		if ( postId !== null ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: campaignRoute( postId ),
				params: { force: true },
			} );
		}
	} );

	const openNewCampaign = async ( admin, page, editor, title ) => {
		await admin.createNewPost( {
			postType: 'fundrik_campaign',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );

		await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).fill( title );
		postId = await page.evaluate( () => wp.data.select( 'core/editor' ).getCurrentPostId() );
		expect( postId ).toBeGreaterThan( 0 );
	};

	test( 'shows the campaign list in the Fundrik admin menu', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=fundrik_campaign' );

		await expect( page.locator( 'h1.wp-heading-inline' ) ).toHaveText( 'Campaigns' );
		await expect( page.locator( '#toplevel_page_fundrik' ) ).toBeVisible();
	} );

	test( 'shows campaign blocks in a new editor', async ( { admin, editor, page } ) => {
		await openNewCampaign( admin, page, editor, 'E2E campaign template' );

		await expect( editor.canvas.locator( '[data-type="fundrik/campaign-settings"]' ) ).toBeVisible();
		await expect( editor.canvas.locator( '[data-type="fundrik/campaign-summary"]' ) ).toBeVisible();
		await expect( editor.canvas.locator( '[data-type="fundrik/donation-form"]' ) ).toBeVisible();
		await expect( editor.canvas.getByLabel( 'Has Target' ) ).toBeVisible();
	} );

	test( 'saves a campaign target from the editor', async ( { admin, editor, page, requestUtils } ) => {
		test.setTimeout( 90_000 );
		await openNewCampaign( admin, page, editor, 'E2E campaign with target' );
		expect( ( await saveAndWaitForResponse( page, postId ) ).ok() ).toBe( true );

		await editor.canvas.getByLabel( 'Has Target' ).check();
		await editor.canvas.getByLabel( 'Target Amount' ).fill( '25' );

		const response = await saveAndWaitForResponse( page, postId );
		expect( response.ok() ).toBe( true );

		const campaign = await requestUtils.rest( {
			path: campaignRoute( postId ),
			params: { context: 'edit' },
		} );

		expect( campaign.title.raw ).toBe( 'E2E campaign with target' );
		expect( campaign.meta.fundrik_campaign_has_target ).toBe( true );
		expect( campaign.meta.fundrik_campaign_target_amount ).toBe( 25 );
	} );

	test( 'rejects an invalid target without changing the saved campaign', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		test.setTimeout( 90_000 );
		await openNewCampaign( admin, page, editor, 'E2E campaign invalid target' );
		expect( ( await saveAndWaitForResponse( page, postId ) ).ok() ).toBe( true );
		const savedCampaign = await requestUtils.rest( {
			path: campaignRoute( postId ),
			params: { context: 'edit' },
		} );

		await editor.canvas.getByLabel( 'Has Target' ).check();
		await editor.canvas.getByLabel( 'Target Amount' ).fill( '0' );

		const response = await saveAndWaitForResponse( page, postId );
		expect( response.status() ).toBe( 422 );
		expect( ( await response.json() ).code ).toBe( 'fundrik_campaign_validation_failed' );

		const campaign = await requestUtils.rest( {
			path: campaignRoute( postId ),
			params: { context: 'edit' },
		} );

		expect( campaign.meta.fundrik_campaign_has_target ).toBe(
			savedCampaign.meta.fundrik_campaign_has_target,
		);
		expect( campaign.meta.fundrik_campaign_target_amount ).toBe(
			savedCampaign.meta.fundrik_campaign_target_amount,
		);
	} );

	test( 'rejects a stale save from another editor tab', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		test.setTimeout( 90_000 );
		await openNewCampaign( admin, page, editor, 'E2E campaign concurrent edit' );
		expect( ( await saveAndWaitForResponse( page, postId ) ).ok() ).toBe( true );

		const secondPage = await page.context().newPage();

		try {
			await secondPage.goto( `/wp-admin/post.php?post=${ postId }&action=edit` );
			await secondPage.frameLocator( '[name="editor-canvas"]' )
				.getByRole( 'textbox', { name: 'Add title' } )
				.fill( 'E2E updated elsewhere' );
			expect( ( await saveAndWaitForResponse( secondPage, postId ) ).ok() ).toBe( true );

			await editor.canvas.getByLabel( 'Has Target' ).check();
			await editor.canvas.getByLabel( 'Target Amount' ).fill( '50' );
			const staleResponse = await saveAndWaitForResponse( page, postId );

			expect( staleResponse.status() ).toBe( 409 );
			expect( ( await staleResponse.json() ).code ).toBe( 'fundrik_campaign_version_mismatch' );

			const campaign = await requestUtils.rest( {
				path: campaignRoute( postId ),
				params: { context: 'edit' },
			} );
			expect( campaign.title.raw ).toBe( 'E2E updated elsewhere' );
			expect( campaign.meta.fundrik_campaign_has_target ).toBe( false );
		} finally {
			await secondPage.close();
		}
	} );
} );
