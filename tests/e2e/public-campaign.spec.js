const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const SETTINGS_URL = '/wp-admin/admin.php?page=fundrik_settings';
const GATEWAY_SELECT = '#fundrik_checkout_selected_gateway_setting';
const SHOP_ID_INPUT = '#fundrik_yookassa_shop_id_setting';
const SECRET_KEY_INPUT = '#fundrik_yookassa_secret_key_setting';
const RETURN_URL_INPUT = '#fundrik_yookassa_return_url_setting';

test.describe( 'Public campaign', () => {
	let campaignId;
	let gatewaySettings;

	test.beforeEach( async ( { requestUtils } ) => {
		campaignId = null;
		gatewaySettings = null;
		await requestUtils.activatePlugin( 'fundrik' );
	} );

	test.afterEach( async ( { page, requestUtils } ) => {
		if ( gatewaySettings?.changed ) {
			await page.goto( SETTINGS_URL );
			await page.locator( GATEWAY_SELECT ).selectOption( gatewaySettings.selectedGateway );
			await page.locator( SHOP_ID_INPUT ).fill( gatewaySettings.shopId );
			await page.locator( SECRET_KEY_INPUT ).fill( gatewaySettings.secretKey );
			await page.locator( RETURN_URL_INPUT ).fill( gatewaySettings.returnUrl );
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		}

		if ( campaignId !== null ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/fundrik_campaign/${ campaignId }`,
				params: { force: true },
			} );
		}
	} );

	test( 'renders a synchronized campaign and submits the donation form', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		test.setTimeout( 120_000 );

		await page.goto( SETTINGS_URL );
		gatewaySettings = {
			selectedGateway: await page.locator( GATEWAY_SELECT ).inputValue(),
			shopId: await page.locator( SHOP_ID_INPUT ).inputValue(),
			secretKey: await page.locator( SECRET_KEY_INPUT ).inputValue(),
			returnUrl: await page.locator( RETURN_URL_INPUT ).inputValue(),
			changed: false,
		};

		if ( gatewaySettings.selectedGateway !== 'yookassa' ||
			! gatewaySettings.shopId.trim() || ! gatewaySettings.secretKey.trim() ||
			! gatewaySettings.returnUrl.trim() ) {
			gatewaySettings.changed = true;
			await page.locator( GATEWAY_SELECT ).selectOption( 'yookassa' );
			await page.locator( SHOP_ID_INPUT ).fill( gatewaySettings.shopId.trim() || 'test-shop-id' );
			await page.locator( SECRET_KEY_INPUT ).fill( gatewaySettings.secretKey.trim() || 'test-secret-key' );
			await page.locator( RETURN_URL_INPUT ).fill(
				gatewaySettings.returnUrl.trim() || 'https://example.test/return',
			);
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();
			await expect( page.locator( GATEWAY_SELECT ) ).toHaveValue( 'yookassa' );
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
		const checkoutError = '<b>Checkout is unavailable.</b>';
		let checkoutAttempts = 0;

		await page.route( ( url ) => url.href.includes( '/fundrik/v1/checkout' ), async ( route ) => {
			checkoutAttempts++;
			await route.fulfill( {
				status: checkoutAttempts === 1 ? 422 : 200,
				contentType: 'application/json',
				body: JSON.stringify( checkoutAttempts === 1
					? { message: checkoutError }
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
			checkoutError,
		);
		await expect( form.locator( '.fundrik-donation-form__message b' ) ).toHaveCount( 0 );
		await expect( form.getByRole( 'button', { name: 'Donate' } ) ).toBeEnabled();

		await form.getByRole( 'button', { name: 'Donate' } ).click();
		await page.waitForURL( redirectUrl );
	} );
} );
