const { request } = require( '@playwright/test' );
const { RequestUtils } = require( '@wordpress/e2e-test-utils-playwright' );

module.exports = async function globalSetup( config ) {
	const { baseURL, storageState } = config.projects[ 0 ].use;
	const storageStatePath = typeof storageState === 'string' ? storageState : undefined;
	const requestContext = await request.newContext( { baseURL } );

	try {
		const requestUtils = new RequestUtils( requestContext, { storageStatePath } );
		await requestUtils.setupRest();
	} finally {
		await requestContext.dispose();
	}
};
