const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const SETTINGS_URL = '/wp-admin/admin.php?page=fundrik_settings';
const GATEWAY_CHECKBOX = '#fundrik_yookassa_enabled_setting';

test.describe( 'Public campaign', () => {
	let campaignId;
	let gatewayWasEnabled;

	test.beforeEach( async ( { requestUtils } ) => {
		campaignId = null;
		gatewayWasEnabled = null;
		await requestUtils.activatePlugin( 'fundrik' );
	} );

	test.afterEach( async ( { page, requestUtils } ) => {
		if ( campaignId !== null ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/fundrik_campaign/${ campaignId }`,
				params: { force: true },
			} );
		}

		if ( gatewayWasEnabled === false ) {
			await page.goto( SETTINGS_URL );
			await page.locator( GATEWAY_CHECKBOX ).uncheck();
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		}
	} );

	test( 'renders a synchronized campaign and submits the donation form', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		test.setTimeout( 90_000 );

		await page.goto( SETTINGS_URL );
		const gatewayCheckbox = page.locator( GATEWAY_CHECKBOX );
		gatewayWasEnabled = await gatewayCheckbox.isChecked();

		if ( ! gatewayWasEnabled ) {
			await gatewayCheckbox.check();
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();
			await expect( page.locator( GATEWAY_CHECKBOX ) ).toBeChecked();
		}

		await admin.createNewPost( {
			postType: 'fundrik_campaign',
			showWelcomeGuide: false,
			fullscreenMode: false,
		} );
		await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).fill(
			'E2E public campaign',
		);
		campaignId = await page.evaluate( () => wp.data.select( 'core/editor' ).getCurrentPostId() );
		expect( campaignId ).toBeGreaterThan( 0 );
		const saveResponsePromise = page.waitForResponse( ( response ) =>
			response.request().method() === 'POST' &&
			response.url().includes( `/wp/v2/fundrik_campaign/${ campaignId }` ) &&
			! response.url().includes( '/autosaves' )
		);
		await page.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save draft' } ).click();
		expect( ( await saveResponsePromise ).ok() ).toBe( true );

		await editor.canvas.getByLabel( 'Accepts Donations' ).check();
		await editor.canvas.getByLabel( 'Has Target' ).check();
		await editor.canvas.getByLabel( 'Target Amount' ).fill( '25' );
		await editor.publishPost();

		const campaign = await requestUtils.rest( {
			path: `/wp/v2/fundrik_campaign/${ campaignId }`,
			params: { context: 'edit' },
		} );
		expect( campaign.status ).toBe( 'publish' );
		const redirectUrl = new URL( '/?fundrik_e2e_checkout=1', campaign.link ).href;
		let checkoutAttempts = 0;

		await page.route( ( url ) => url.href.includes( '/fundrik/v1/checkout' ), async ( route ) => {
			checkoutAttempts++;
			await route.fulfill( {
				status: checkoutAttempts === 1 ? 422 : 200,
				contentType: 'application/json',
				body: JSON.stringify( checkoutAttempts === 1
					? { message: 'Checkout is unavailable.' }
					: { redirect_url: redirectUrl } ),
			} );
		} );

		await page.goto( campaign.link, { waitUntil: 'domcontentloaded' } );
		await expect( page.getByRole( 'heading', { name: 'E2E public campaign' } ) ).toBeVisible();
		await expect( page.locator( '.fundrik-campaign-summary' ) ).toHaveAttribute(
			'data-campaign-id',
			String( campaignId ),
		);
		await expect( page.locator( '.fundrik-campaign-summary [data-metric="goal"]' ) ).toContainText(
			'25',
		);

		const form = page.locator( 'form.fundrik-donation-form' );
		await expect( form ).toBeVisible();
		await expect( form ).toHaveAttribute( 'data-campaign-id', String( campaignId ) );
		await form.getByRole( 'spinbutton' ).fill( '12' );

		const requestPromise = page.waitForRequest( ( request ) =>
			request.method() === 'POST' && request.url().includes( '/fundrik/v1/checkout' )
		);
		await form.getByRole( 'button', { name: 'Donate' } ).click();
		const checkoutRequest = await requestPromise;
		const payload = checkoutRequest.postDataJSON();

		expect( payload ).toEqual( {
			donation_id: expect.any( String ),
			campaign_id: campaignId,
			amount: 1200,
		} );
		await expect( form.locator( '.fundrik-donation-form__message' ) ).toHaveText(
			'Checkout is unavailable.',
		);
		await expect( form.getByRole( 'button', { name: 'Donate' } ) ).toBeEnabled();

		await form.getByRole( 'button', { name: 'Donate' } ).click();
		await page.waitForURL( redirectUrl );
	} );
} );
