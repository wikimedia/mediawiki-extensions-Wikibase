'use strict';

const { describeWithTestData } = require( '../helpers/describeWithTestData' );
const { assert } = require( 'api-testing' );
const { expect } = require( '../../../../../rest-api/tests/mocha/helpers/chaiHelper' );
const {
	getItemEditRequests,
	getPropertyEditRequests,
	getItemCreateRequest,
	getPropertyCreateRequest
} = require( '../helpers/happyPathRequestBuilders' );

describeWithTestData( 'Maxlag', ( itemRequestInputs, propertyRequestInputs ) => {
	const editAndCreateRoutes = [
		...getItemEditRequests( itemRequestInputs ),
		...getPropertyEditRequests( propertyRequestInputs ),
		getItemCreateRequest( itemRequestInputs ),
		getPropertyCreateRequest( propertyRequestInputs )
	];

	editAndCreateRoutes.forEach( ( { newRequestBuilder } ) => {
		describe( newRequestBuilder().getRouteDescription(), () => {
			it( 'responds 503 if the server lag is greater than the requested maxlag', async () => {
				// The lag is -1 if there are no replicas, so -2 is always exceeded.
				const response = await newRequestBuilder().withHeader( 'Maxlag', '-2' ).makeRequest();

				expect( response ).to.have.status( 503 );
				assert.header( response, 'Content-Language', 'en' );
				assert.header( response, 'Retry-After', '5' );
				assert.property( response.headers, 'x-database-lag' );
				assert.strictEqual( response.body.code, 'maxlag-exceeded' );
				assert.strictEqual( response.body.message, 'Current server lag greater than requested maxlag' );
				assert.includeMembers( Object.keys( response.body.context ), [ 'host', 'lag', 'type' ] );
			} );
		} );
	} );
} );
