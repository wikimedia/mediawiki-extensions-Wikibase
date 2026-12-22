'use strict';

const { describeWithTestData } = require( '../helpers/describeWithTestData' );
const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const {
	getItemGetRequests,
	getPropertyGetRequests,
	getItemEditRequests,
	getPropertyEditRequests,
	getItemCreateRequest,
	getPropertyCreateRequest
} = require( '../helpers/happyPathRequestBuilders' );

function assertValid400Response( response ) {
	expect( response ).to.have.status( 400 );
	assert.header( response, 'Content-Language', 'en' );
	assert.strictEqual( response.body.code, 'missing-user-agent' );
	assert.include( response.body.message, 'User-Agent' );
}

describeWithTestData( 'User-Agent requests', (
	itemRequestInputs,
	propertyRequestInputs,
	describeEachRouteWithReset
) => {
	const allRoutes = [
		...getItemEditRequests( itemRequestInputs ),
		...getPropertyEditRequests( propertyRequestInputs ),
		...getItemGetRequests( itemRequestInputs ),
		...getPropertyGetRequests( propertyRequestInputs ),
		getItemCreateRequest( itemRequestInputs ),
		getPropertyCreateRequest( propertyRequestInputs )
	];
	describeEachRouteWithReset( allRoutes, ( newRequestBuilder ) => {
		it( 'No User-Agent header provided', async () => {
			const requestBuilder = newRequestBuilder();
			delete requestBuilder.headers[ 'user-agent' ];
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid400Response( response );
		} );

		it( 'Empty User-Agent header provided', async () => {
			const requestBuilder = newRequestBuilder()
				.withHeader( 'user-agent', '' );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValid400Response( response );
		} );
	} );
} );
