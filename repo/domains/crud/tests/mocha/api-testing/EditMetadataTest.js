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
const { assertValidError } = require( '../helpers/responseValidator' );
const { getLatestEditMetadata } = require( '../helpers/entityHelper' );

describeWithTestData( 'Edit metadata requests', (
	itemRequestInputs,
	propertyRequestInputs,
	describeEachRouteWithReset
) => {
	const allRoutes = [
		...getItemEditRequests( itemRequestInputs ),
		...getPropertyEditRequests( propertyRequestInputs ),
		getItemCreateRequest( itemRequestInputs ),
		getPropertyCreateRequest( propertyRequestInputs )
	];
	describeEachRouteWithReset( allRoutes, ( newRequestBuilder, requestInputs ) => {
		it( 'comment too long', async () => {
			const requestBuilder = newRequestBuilder()
				.withJsonBodyParam( 'comment', 'x'.repeat( 501 ) );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'value-too-long', { path: '/comment', limit: 500 } );
			assert.strictEqual( response.body.message, 'The input value is too long' );
		} );

		it( 'invalid edit tag', async () => {
			const requestBuilder = newRequestBuilder()
				.withJsonBodyParam( 'tags', [ 'invalid tag' ] );
			expect( requestBuilder ).to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			assertValidError( response, 400, 'invalid-value', { path: '/tags/0' } );
		} );

		it( 'invalid edit tag type', async () => {
			const requestBuilder = newRequestBuilder()
				.withJsonBodyParam( 'tags', 'not an array' );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'invalid-value' );
			assert.deepEqual( response.body.context, { path: '/tags' } );
		} );

		it( 'invalid bot flag', async () => {
			const requestBuilder = newRequestBuilder()
				.withJsonBodyParam( 'bot', 'should be a boolean' );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'invalid-value' );
			assert.deepEqual( response.body.context, { path: '/bot' } );
		} );

		it( 'bot flag is accepted without bot right and edit is not marked as bot', async () => {
			const response = await newRequestBuilder()
				.withJsonBodyParam( 'bot', true )
				.makeRequest();

			expect( response ).status.to.be.within( 200, 299 );

			const entityId = requestInputs?.mainTestSubject || response.body.id;
			const editMetadata = await getLatestEditMetadata( entityId );
			assert.notProperty( editMetadata, 'bot' );
		} );

		it( 'invalid comment', async () => {
			const requestBuilder = newRequestBuilder()
				.withJsonBodyParam( 'comment', 123 );
			expect( requestBuilder ).not.to.be.validRequest();
			const response = await requestBuilder.makeRequest();

			expect( response ).to.have.status( 400 );
			assert.strictEqual( response.body.code, 'invalid-value' );
			assert.deepEqual( response.body.context, { path: '/comment' } );
		} );
	} );
} );
